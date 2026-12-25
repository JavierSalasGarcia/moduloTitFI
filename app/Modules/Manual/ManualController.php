<?php
declare(strict_types=1);

namespace App\Modules\Manual;

use App\Core\{Auth, Controller, View};
use App\Modules\Mcp\Llaves;

/** Manual de uso dentro del sitio: cada persona ve lo de su menú y sus roles (docs/MANUAL.md). */
final class ManualController extends Controller
{
    private function mcp(): bool
    {
        return Auth::tieneRol('admin') || Llaves::permitida((string) (Auth::usuario()['email'] ?? ''));
    }

    private function noExiste(): never
    {
        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
        exit;
    }

    public function index(): void
    {
        $roles = Auth::roles();
        $pdfs = [];
        $temas = Manual::temas($roles, $this->mcp());
        $ver = [];
        foreach ($this->pdfsPermitidos($temas) as $clave => $nombre) {
            $ruta = Manual::pdf($clave);
            if ($ruta) {
                $pdfs[$clave] = $nombre;
                // Marca de versión (fecha del archivo): hace que el navegador pida el PDF nuevo y no sirva el de la caché.
                $ver[$clave] = (string) @filemtime($ruta);
            }
        }
        $this->vista('index', ['titulo' => 'Manual de uso', 'guias' => Manual::guias($roles), 'menu' => Manual::menu(), 'temas' => $temas, 'pdfs' => $pdfs, 'ver' => $ver]);
    }

    /** PDF que la persona puede descargar: el de sus roles y el de cada tema de actor o del MCP que puede leer. @return array<string,string> */
    private function pdfsPermitidos(array $temas): array
    {
        $r = [];
        foreach (Manual::ROLES as $rol => $nombre) {
            if (in_array($rol, Auth::roles(), true) || Auth::tieneRol('admin')) {
                $r[$rol] = $nombre;
            }
        }
        foreach ($temas as $slug => $t) {
            if ($slug === 'mcp' || str_starts_with($slug, 'actor-')) {
                $r[$slug === 'mcp' ? 'mcp' : substr($slug, 6)] = $t['titulo'];
            }
        }
        return $r;
    }

    public function guia(string $numero): void
    {
        $g = Manual::guia($numero, Auth::roles());
        if (!$g) {
            $this->noExiste();
        }
        $this->vista('guia', ['titulo' => (string) $g['titulo'], 'g' => $g]);
    }

    public function tema(string $slug): void
    {
        $temas = preg_match('/^[a-z0-9-]{2,40}$/D', $slug) ? Manual::temas(Auth::roles(), $this->mcp()) : [];
        if (!isset($temas[$slug])) {
            $this->noExiste();
        }
        // El título del tema ya lo pone la página: se omite el primer «# Título» del archivo.
        $cuerpo = (string) preg_replace('/\A\s*#\s+[^\n]*\n/u', '', $temas[$slug]['cuerpo'], 1);
        $this->vista('tema', ['titulo' => $temas[$slug]['titulo'], 'html' => Markdown::html($cuerpo, Manual::camino(...))]);
    }

    public function pdf(string $rol): void
    {
        $archivo = isset($this->pdfsPermitidos(Manual::temas(Auth::roles(), $this->mcp()))[$rol]) ? Manual::pdf($rol) : null;
        if (!$archivo) {
            $this->noExiste();
        }
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
        // Se descarga (no se abre incrustado): así el navegador no deja atrapada una copia vieja en su visor de PDF.
        header('Content-Disposition: attachment; filename="manual-traza-fi-' . $rol . '.pdf"');
        header('Content-Length: ' . filesize($archivo));
        header('Cache-Control: private, no-store');
        readfile($archivo);
        exit;
    }
}

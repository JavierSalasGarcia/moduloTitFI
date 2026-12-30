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
        View::render('errores/404', ['titulo' => 'Página no encontrada'], Auth::usuario() ? 'app' : 'auth');
        exit;
    }

    public function index(): void
    {
        $pdfs = [];
        $temas = Manual::temas(Auth::roles(), $this->mcp());
        $ver = [];
        foreach ($this->pdfsPermitidos($temas) as $clave => $nombre) {
            $ruta = Manual::pdf($clave);
            if ($ruta) {
                $pdfs[$clave] = $nombre;
                // Marca de versión (fecha del archivo): hace que el navegador pida el PDF nuevo y no sirva el de la caché.
                $ver[$clave] = (string) @filemtime($ruta);
            }
        }
        $this->vista('index', ['titulo' => 'Manual de uso', 'pdfs' => $pdfs, 'ver' => $ver]);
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

    /**
     * Redirección a YouTube por token no adivinable: /ayuda/video/<token>. En celular lleva al video vertical y en
     * computadora al horizontal; ?f=v o ?f=h lo elige a mano (los dos botones del PDF). Sin URL, «video en preparación».
     */
    public function video(string $token): void
    {
        if (!preg_match('/^[A-Za-z0-9]{8,32}$/D', $token)) {
            $this->noExiste();
        }
        $formato = $_GET['f'] ?? '';
        $url = Videos::urlDeToken($token, $formato === 'v' || ($formato !== 'h' && Videos::esCelular()));
        if ($url !== null) {
            header('Cache-Control: private, no-store'); // La misma dirección lleva a otro video según el dispositivo.
            header('Location: ' . $url, true, 302);
            exit;
        }
        // Sin URL: solo se muestra «en preparación» si el token corresponde a una guía real; si no, no existe.
        $guia = Videos::guiaDeToken($token);
        if ($guia === null) {
            $this->noExiste();
        }
        // Enlace público (se abre desde el PDF): sin sesión usa el layout público.
        $layout = Auth::usuario() ? 'app' : 'publico';
        $this->vista('video_preparacion', ['titulo' => 'Video del tutorial', 'guia' => $guia, 'conSesion' => (bool) Auth::usuario()], $layout);
    }

    /** Quién administra los enlaces de video: la Subdirección (titular) y la administración. */
    private function puedeEditarVideos(): bool
    {
        return Auth::tieneRol('admin') || Auth::tieneRol('titular');
    }

    public function videos(): void
    {
        if (!$this->puedeEditarVideos()) {
            $this->noExiste();
        }
        $this->vista('videos', ['titulo' => 'Videos de los tutoriales', 'catalogo' => Videos::catalogo(), 'enlaces' => Videos::todos()]);
    }

    /** Fijar (o quitar) el enlace de YouTube de UN tutorial. Pensada para el MCP: campos guia, url (horizontal) y url_vertical; el que no se envía no cambia. */
    public function videosFijar(): void
    {
        if (!$this->puedeEditarVideos()) {
            $this->noExiste();
        }
        $guia = $this->post('guia');
        if (!preg_match('/^[A-Za-z0-9-]{1,16}$/D', $guia)) {
            flash('error', 'Falta el número de guía o no es válido.');
            redirigir('manual/videos');
        }
        $titulo = $this->post('titulo');
        if ($titulo === '') {
            foreach (Videos::catalogo() as $g) {
                if ($g['numero'] === $guia) {
                    $titulo = $g['titulo'];
                    break;
                }
            }
        }
        $url = isset($_POST['url']) ? $this->post('url') : null;
        $vertical = isset($_POST['url_vertical']) ? $this->post('url_vertical') : null;
        if ($url === null && $vertical === null) {
            flash('error', 'Falta el enlace: url (horizontal) o url_vertical.');
            redirigir('manual/videos');
        }
        $ok = Videos::guardar($guia, $url, $titulo, $vertical);
        flash($ok ? 'exito' : 'error', $ok
            ? ((string) $url . (string) $vertical === '' ? 'Se quitó el enlace del tutorial ' . $guia . '.' : 'Enlace del tutorial ' . $guia . ' guardado.')
            : 'No se guardó: la dirección debe ser de YouTube (o deja el campo vacío para quitarla).');
        redirigir('manual/videos');
    }

    public function videosGuardar(): void
    {
        if (!$this->puedeEditarVideos()) {
            $this->noExiste();
        }
        $urls = is_array($_POST['url'] ?? null) ? $_POST['url'] : [];
        $verticales = is_array($_POST['url_vertical'] ?? null) ? $_POST['url_vertical'] : [];
        $titulos = is_array($_POST['titulo'] ?? null) ? $_POST['titulo'] : [];
        $guardados = 0;
        $rechazados = [];
        foreach ($urls as $clave => $url) {
            $clave = (string) $clave;
            if (!preg_match('/^[A-Za-z0-9-]{1,16}$/D', $clave)) {
                continue;
            }
            $url = trim((string) $url);
            $vertical = is_string($verticales[$clave] ?? null) ? trim($verticales[$clave]) : null;
            if (Videos::guardar($clave, $url, (string) ($titulos[$clave] ?? ''), $vertical)) {
                $guardados += ($url !== '' ? 1 : 0) + ((string) $vertical !== '' ? 1 : 0);
            } else {
                $rechazados[] = $clave;
            }
        }
        $msg = $rechazados
            ? 'Se guardaron ' . $guardados . ' enlaces. No se guardaron (no eran direcciones de YouTube): ' . implode(', ', $rechazados) . '.'
            : 'Enlaces de video guardados (' . $guardados . ').';
        flash($rechazados ? 'alerta' : 'exito', $msg);
        redirigir('manual/videos');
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

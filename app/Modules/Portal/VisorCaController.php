<?php
declare(strict_types=1);

namespace App\Modules\Portal;

use App\Core\Controller;

/**
 * Visor CA-DSyC: sitio estático en `ca_dsyc/` (no versionado) que solo se entrega con sesión iniciada.
 * El `.htaccess` raíz manda aquí todo `ca_dsyc/` salvo los ejecutores temporales de `tools/subir/subir.py`.
 */
final class VisorCaController extends Controller
{
    private const TIPOS = [
        'html' => 'text/html; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8', 'css' => 'text/css; charset=UTF-8',
        'db' => 'application/octet-stream', 'wasm' => 'application/wasm', 'json' => 'application/json; charset=UTF-8',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
    ];

    public function inicio(): void
    {
        // Las rutas relativas del visor necesitan la barra final.
        $camino = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (!str_ends_with($camino, '/')) {
            header('Location: ' . url('ca_dsyc') . '/', true, 301);
            exit;
        }
        $this->entregar('index.html');
    }

    public function archivo(string $archivo): void
    {
        $this->entregar($archivo);
    }

    public function recurso(string $archivo): void
    {
        $this->entregar('assets/' . $archivo);
    }

    private function entregar(string $relativa): never
    {
        $base = realpath(dirname(APP_RAIZ) . '/ca_dsyc');
        $ruta = $base !== false ? realpath($base . '/' . $relativa) : false;
        $tipo = self::TIPOS[strtolower(pathinfo($relativa, PATHINFO_EXTENSION))] ?? null;
        if ($ruta === false || $tipo === null || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) || !is_file($ruta)) {
            http_response_code(404);
            exit('No encontrado.');
        }
        session_write_close();
        // El visor es un programa aparte: no se le aplica la política de contenido del sitio.
        header('Content-Security-Policy: upgrade-insecure-requests');
        header_remove('Pragma');
        header_remove('Expires');
        // Nada de esto debe quedar en cachés compartidas (CDN); los recursos con nombre versionado, solo en el navegador.
        header('Cache-Control: ' . (str_starts_with($relativa, 'assets/') ? 'private, max-age=86400' : 'private, no-store'));
        header('Content-Type: ' . $tipo);
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }
}

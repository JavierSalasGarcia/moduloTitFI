<?php
declare(strict_types=1);

namespace App\Modules\Notificaciones;

use App\Core\{App, Database};

/**
 * Buzón del asistente personal (docs/API_ASISTENTE.md): un dispositivo deja mensajes cifrados y el asistente los recoge.
 *   POST /api/asistente/buzon          deja mensajes  (llave «deja»)   cuerpo JSON {"cargas": ["<base64>", …]}
 *   POST /api/asistente/buzon/recoger  entrega todo y vacía el buzón (llave «recoge»)
 * Se atiende en App::run antes del router: sin sesión ni CSRF. Cada llave se compara con su huella SHA-256 guardada en
 * los ajustes «buzon_asistente_deja» y «buzon_asistente_recoge»; sin esos ajustes el buzón no existe.
 * El sitio no puede leer los mensajes: llegan cifrados de extremo a extremo y aquí solo se guardan como texto opaco, en
 * storage/ (fuera de public_html), hasta que el asistente los recoge. No toca la base salvo para leer las dos huellas.
 * A quien no trae una llave válida se le responde «no encontrado», igual que a cualquier dirección inexistente.
 */
final class ApiBuzon
{
    private const RUTA = '/api/asistente/buzon';
    private const MAX_CARGA = 2000;     // caracteres por mensaje
    private const MAX_POR_ENVIO = 100;  // mensajes por petición
    private const MAX_EN_ESPERA = 5000; // mensajes guardados; al pasar, se van los más viejos

    public static function dispatch(): bool
    {
        $base = rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/\\');
        $ruta = '/' . trim(rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)), '/');
        if ($base !== '' && str_starts_with($ruta, $base)) {
            $ruta = '/' . trim(substr($ruta, strlen($base)), '/');
        }
        if ($ruta !== self::RUTA && $ruta !== self::RUTA . '/recoger') {
            return false;
        }
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        $recoger = $ruta !== self::RUTA;
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !self::llaveValida($recoger ? 'buzon_asistente_recoge' : 'buzon_asistente_deja')) {
                usleep(400000); // frena la adivinanza de llaves
                return self::responder(404, ['error' => 'No encontrado.']);
            }
            return $recoger ? self::recoger() : self::dejar();
        } catch (\Throwable $e) {
            error_log('Buzón del asistente: ' . $e->getMessage());
            return self::responder(500, ['error' => 'No se pudo completar.']);
        }
    }

    private static function llaveValida(string $ajuste): bool
    {
        $h = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/^Bearer\s+([A-Za-z0-9_-]{40,100})$/D', trim($h), $m)) {
            return false;
        }
        $huella = (string) Database::valor('SELECT valor FROM ajustes WHERE clave = ?', [$ajuste]);
        return strlen($huella) === 64 && hash_equals($huella, hash('sha256', $m[1]));
    }

    private static function dejar(): bool
    {
        $datos = json_decode((string) file_get_contents('php://input', false, null, 0, 300000), true);
        $cargas = is_array($datos) && is_array($datos['cargas'] ?? null) ? $datos['cargas'] : [];
        $buenas = [];
        foreach (array_slice($cargas, 0, self::MAX_POR_ENVIO) as $c) {
            if (is_string($c) && $c !== '' && strlen($c) <= self::MAX_CARGA && preg_match('#^[A-Za-z0-9+/=_-]+$#D', $c)) {
                $buenas[] = $c;
            }
        }
        if (!$buenas) {
            return self::responder(400, ['error' => 'Sin mensajes válidos.']);
        }
        $f = self::abrir();
        try {
            $lineas = self::leer($f);
            foreach ($buenas as $c) {
                $lineas[] = time() . ' ' . $c;
            }
            self::escribir($f, array_slice($lineas, -self::MAX_EN_ESPERA));
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
        return self::responder(200, ['ok' => true, 'recibidos' => count($buenas)]);
    }

    private static function recoger(): bool
    {
        $f = self::abrir();
        try {
            $lineas = self::leer($f);
            self::escribir($f, []);
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
        $mensajes = [];
        foreach ($lineas as $l) {
            [$cuando, $carga] = explode(' ', $l, 2) + [1 => ''];
            if ($carga !== '') {
                $mensajes[] = ['recibido' => (int) $cuando, 'carga' => $carga];
            }
        }
        return self::responder(200, ['ok' => true, 'mensajes' => $mensajes]);
    }

    /** @return resource el archivo del buzón, con candado exclusivo */
    private static function abrir()
    {
        $dir = rtrim((string) App::config('archivos.storage'), '/\\') . '/buzon_asistente';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear la carpeta del buzón.');
        }
        $f = fopen($dir . '/cola.txt', 'c+');
        if (!$f || !flock($f, LOCK_EX)) {
            throw new \RuntimeException('No se pudo abrir el buzón.');
        }
        return $f;
    }

    /** @param resource $f @return string[] */
    private static function leer($f): array
    {
        rewind($f);
        return array_values(array_filter(explode("\n", (string) stream_get_contents($f)), 'strlen'));
    }

    /** @param resource $f @param string[] $lineas */
    private static function escribir($f, array $lineas): void
    {
        rewind($f);
        ftruncate($f, 0);
        if ($lineas) {
            fwrite($f, implode("\n", $lineas) . "\n");
        }
        fflush($f);
    }

    private static function responder(int $codigo, array $cuerpo): bool
    {
        http_response_code($codigo);
        echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return true;
    }
}

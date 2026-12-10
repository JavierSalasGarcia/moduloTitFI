<?php
declare(strict_types=1);

namespace App\Modules\Notificaciones;

use App\Core\{AccessControl, Database};

/**
 * Resumen de solo lectura para el asistente personal (docs/API_ASISTENTE.md): GET /api/asistente/resumen.
 * Se atiende en App::run antes del router: sin sesión ni CSRF, solo la llave «Samy» (oficios_api_tokens).
 * Devuelve las notificaciones sin leer de la persona dueña de la llave (y de sus otras cuentas, listadas en el ajuste
 * «api_asistente_cuentas_<id del dueño>») y, si es quien firma por la Subdirección Académica, los oficios que esperan
 * su firma. No marca nada como leído.
 */
final class ApiResumen
{
    private const RUTA = '/api/asistente/resumen';

    public static function dispatch(): bool
    {
        $base = rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/\\');
        $ruta = '/' . trim(rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)), '/');
        if ($base !== '' && str_starts_with($ruta, $base)) {
            $ruta = '/' . trim(substr($ruta, strlen($base)), '/');
        }
        if ($ruta !== self::RUTA) {
            return false;
        }
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            return self::responder(405, ['error' => 'Usa GET.']);
        }
        try {
            $u = self::autenticar();
            if (!$u) {
                usleep(400000); // frena la adivinanza de llaves
                header('WWW-Authenticate: Bearer');
                return self::responder(401, ['error' => 'Llave ausente, vencida o revocada.']);
            }
            $datos = self::resumen($u);
            self::auditar($u, count($datos['notificaciones']) . ' notificación(es), ' . count($datos['oficios_por_firmar']) . ' oficio(s) por firmar');
            return self::responder(200, $datos);
        } catch (\Throwable $e) {
            error_log('API asistente: ' . $e->getMessage());
            return self::responder(500, ['error' => 'No se pudo completar la consulta.']);
        }
    }

    /** @param array<string,mixed> $u @return array<string,mixed> */
    private static function resumen(array $u): array
    {
        $email = strtolower(trim((string) $u['email']));
        $correos = self::correos((int) $u['id'], $email);
        $notificaciones = Database::todas(
            'SELECT MAX(id) AS id, titulo, cuerpo, enlace, origen, MAX(creado_en) AS creado_en FROM notificaciones
              WHERE email IN (' . implode(',', array_fill(0, count($correos), '?')) . ')
                AND leida_en IS NULL AND creado_en >= CURDATE() - INTERVAL 30 DAY
              GROUP BY titulo, cuerpo, enlace, origen
              ORDER BY id DESC LIMIT 30',
            $correos
        );
        $porFirmar = [];
        if (\App\Modules\Titulacion\Services\SubdireccionFirma::correoSubdirector() !== ''
            && $email === strtolower(\App\Modules\Titulacion\Services\SubdireccionFirma::correoSubdirector())) {
            $porFirmar = Database::todas(
                "SELECT id, numero_texto AS numero, asunto, enviado_en FROM ofs_oficios WHERE estado = 'en_firma' ORDER BY enviado_en DESC LIMIT 30"
            );
        }
        return ['ok' => true, 'notificaciones' => $notificaciones, 'oficios_por_firmar' => $porFirmar];
    }

    /** Correo del dueño de la llave y los de sus otras cuentas (ids separados por coma en el ajuste). @return string[] */
    public static function correos(int $duenoId, string $email): array
    {
        $extra = (string) Database::valor('SELECT valor FROM ajustes WHERE clave = ?', ['api_asistente_cuentas_' . $duenoId]);
        $ids = array_values(array_map('intval', array_filter(array_map('trim', explode(',', $extra)), 'ctype_digit')));
        $correos = [$email];
        if ($ids) {
            foreach (Database::todas('SELECT email FROM usuarios WHERE activo = 1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $f) {
                $correos[] = strtolower(trim((string) $f['email']));
            }
        }
        return array_values(array_unique($correos));
    }

    /** @return array<string,mixed>|null */
    /** También la usa Asuntos\ApiCasos. */
    public static function autenticar(): ?array
    {
        $h = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/^Bearer\s+(ofi_[0-9a-f]{48})$/D', trim($h), $m)) {
            return null;
        }
        $u = Database::una(
            "SELECT t.id AS token_id, u.id, u.email FROM oficios_api_tokens t JOIN usuarios u ON u.id = t.usuario_id
              WHERE t.token_hash = ? AND t.nombre = 'Samy' AND t.revocado_en IS NULL AND t.vence_en >= CURDATE() AND u.activo = 1",
            [hash('sha256', $m[1])]
        );
        if ($u) {
            AccessControl::internal(fn () => Database::ejecutar('UPDATE oficios_api_tokens SET ultimo_uso = NOW() WHERE id = ?', [$u['token_id']]));
        }
        return $u;
    }

    /** @param array<string,mixed> $u */
    private static function auditar(array $u, string $detalle): void
    {
        try {
            AccessControl::internal(fn () => Database::ejecutar(
                'INSERT INTO auditoria_acciones (actor_id,actor_email,usuario_id,usuario_email,accion,resultado,detalle,creado_en) VALUES (?,?,?,?,?,?,?,NOW())',
                [$u['id'], $u['email'], $u['id'], $u['email'], 'api_asistente_resumen', 'correcto', mb_substr($detalle, 0, 500)]
            ));
        } catch (\Throwable) {
        }
    }

    private static function responder(int $codigo, array $cuerpo): bool
    {
        http_response_code($codigo);
        echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return true;
    }
}

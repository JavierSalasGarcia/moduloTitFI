<?php
declare(strict_types=1);

namespace App\Core;

use App\Modules\Reuniones\Services\HostingerMailer;

/**
 * Correo que acompaña a una notificación de Traza FI (Notificaciones::crear(..., correo: true) y PorHacer::avisar). Sale después de responder.
 *
 * La cuenta de correo admite 1000 destinatarios en 24 horas corridas. Estos avisos se detienen en TOPE para dejar lugar a los códigos de
 * verificación, los accesos y las firmas; lo que no cabe espera y sale cuando vuelve a haber lugar. Las vacaciones no los
 * detienen. Lo que ya se leyó en Traza FI no se envía, y lo que una persona tiene en espera se junta en un solo correo.
 */
final class CorreoAviso
{
    public const TOPE = 800;
    private const INTENTOS = 3;
    private static bool $programado = false;

    public static function encolar(int $notificacionId): void
    {
        try {
            Database::ejecutar('INSERT IGNORE INTO avisos_correo (notificacion_id) VALUES (?)', [$notificacionId]);
            if (!self::$programado) {
                self::$programado = true;
                Despues::agregar(static function (): void {
                    self::$programado = false;
                    AccessControl::internal(static fn() => self::enviar());
                });
            }
        } catch (\Throwable $e) {
            error_log('Correo de aviso: ' . $e->getMessage());
        }
    }

    /** Lo llaman HostingerMailer y AuthController (códigos de acceso y contraseña) con cada envío aceptado. Solo cuenta: a esos correos nada los detiene. */
    public static function contar(int $destinatarios): void
    {
        try {
            // Interno: quien pide su código aún no verifica el correo y no puede escribir; sin esto, AccessControl lo manda a «modo lectura».
            AccessControl::internal(static fn() => Database::ejecutar("INSERT INTO correos_conteo (hora, enviados) VALUES (DATE_FORMAT(NOW(), '%Y-%m-%d %H:00:00'), ?) ON DUPLICATE KEY UPDATE enviados = enviados + VALUES(enviados)", [$destinatarios]));
        } catch (\Throwable $e) {
            error_log('Conteo de correos: ' . $e->getMessage());
        }
    }

    /** Destinatarios de las últimas 24 horas. */
    public static function enviados24h(): int
    {
        return (int) Database::valor('SELECT COALESCE(SUM(enviados), 0) FROM correos_conteo WHERE hora >= NOW() - INTERVAL 25 HOUR');
    }

    /** ¿Hay correos en espera que ya puedan salir? */
    public static function hay(): bool
    {
        return Database::valor("SELECT 1 FROM avisos_correo WHERE estado = 'pendiente' LIMIT 1") && self::enviados24h() < self::TOPE;
    }

    /** @return int correos enviados (uno por persona) */
    public static function enviar(int $maximo = 40): int
    {
        $porPersona = [];
        foreach (Database::todas("SELECT a.id, a.intentos, n.id AS notificacion, n.email, n.titulo, n.cuerpo, n.leida_en FROM avisos_correo a LEFT JOIN notificaciones n ON n.id = a.notificacion_id
            WHERE a.estado = 'pendiente' ORDER BY a.id LIMIT 400") as $f) {
            $porPersona[(string) $f['email']][] = $f;
        }
        $n = 0;
        foreach (array_slice($porPersona, 0, $maximo, true) as $email => $filas) {
            if (self::enviados24h() >= self::TOPE) {
                break;
            }
            // Se apartan antes de enviar: dos visitas a la vez no mandan el mismo correo.
            $mias = [];
            foreach ($filas as $f) {
                $st = Database::pdo()->prepare("UPDATE avisos_correo SET estado = 'enviando', intentos = intentos + 1 WHERE id = ? AND estado = 'pendiente'");
                $st->execute([(int) $f['id']]);
                if ($st->rowCount() === 1) {
                    $mias[] = $f;
                }
            }
            $u = $mias ? Database::una('SELECT nombre, email FROM usuarios WHERE email = ? AND activo = 1', [(string) $email]) : null;
            $vigentes = $u ? array_values(array_filter($mias, static fn(array $f): bool => $f['leida_en'] === null)) : [];
            $ok = $vigentes && self::mandar($u, $vigentes);
            $n += (int) $ok;
            foreach ($mias as $f) {
                $vigente = in_array($f, $vigentes, true);
                $estado = !$vigente ? 'omitido' : ($ok ? 'enviado' : ((int) $f['intentos'] + 1 < self::INTENTOS ? 'pendiente' : 'fallido'));
                Database::ejecutar('UPDATE avisos_correo SET estado = ?, resuelto_en = NOW() WHERE id = ?', [$estado, (int) $f['id']]);
            }
        }
        return $n;
    }

    private static function mandar(array $u, array $avisos): bool
    {
        $total = count($avisos);
        $base = rtrim((string) App::config('app.url_publica', ''), '/');
        $ruta = $total === 1 ? 'notificaciones/' . (int) $avisos[0]['notificacion'] : 'notificaciones';
        $enlace = $base !== '' ? $base . '/' . $ruta : url($ruta);
        $asunto = $total === 1 ? (string) $avisos[0]['titulo'] : "Tienes $total avisos en Traza FI";
        $texto = $total === 1 ? (string) $avisos[0]['cuerpo']
            : implode("\n", array_map(static fn(array $a): string => '• ' . $a['titulo'], array_slice($avisos, 0, 15))) . ($total > 15 ? "\n… y " . ($total - 15) . ' más.' : '');
        $esc = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $html = "<div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:8px'>"
            . "<h2 style='color:#2C5234;margin-top:0;font-size:18px'>" . $esc($asunto) . '</h2>'
            . "<p style='color:#334155;font-size:14px'><strong>Hola, " . $esc((string) $u['nombre']) . '</strong>:</p>'
            . "<div style='color:#334155;font-size:14px;line-height:1.5'>" . nl2br($esc($texto)) . '</div>'
            . "<p style='margin:22px 0'><a href='" . $esc($enlace) . "' style='background:#2C5234;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:bold'>Abrir en Traza FI</a></p>"
            . "<p style='color:#64748b;font-size:12px'>Si el botón no funciona, copia este enlace en tu navegador:<br>" . $esc($enlace) . '</p>'
            . "<hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0'><p style='color:#94a3b8;font-size:11px;text-align:center'>Traza FI · Facultad de Ingeniería · UAEMéx</p></div>";
        $plano = 'Hola, ' . $u['nombre'] . ":\n\n$texto\n\nAbrir en Traza FI: $enlace\n\nTraza FI · Facultad de Ingeniería UAEMéx";
        if ((string) App::config('correo.api_token', '') !== '') {
            try {
                return (new HostingerMailer())->enviar((string) $u['email'], $asunto, $plano, $html);
            } catch (\Throwable $e) {
                error_log('Correo de aviso: ' . $e->getMessage());
                return false;
            }
        }
        if (App::config('app.debug')) {   // pruebas locales: el mensaje queda en storage/logs, no sale
            $dir = rtrim((string) App::config('archivos.storage'), '/\\') . '/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            return @file_put_contents($dir . '/avisos-correos.log', '=== ' . date('c') . ' a ' . $u['email'] . " ===\n$asunto\n$plano\n\n", FILE_APPEND) !== false;
        }
        return false;
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\App;
use Throwable;

/**
 * Entrega de un oficio recién firmado a su destinatario: aviso por correo con enlace a la plataforma (el envío de correo no admite adjuntos,
 * el PDF firmado se descarga desde «Avisos y eventos → Oficios») y notificación en su bandeja. La bandeja de Oficios se alimenta aparte
 * (Destinatarios::indexar). Sin correo, el oficio queda anotado para que se haga llegar por otro medio. Un fallo nunca interrumpe la firma.
 */
final class Entrega
{
    /** @return string 'enviado' | 'sin_correo' | 'fallo' */
    public static function enviar(array $o): string
    {
        $id = (int) $o['id'];
        $d = $o['dest'][0] ?? null;
        $correo = $d ? strtolower(Destinatarios::correoDe($d)) : '';
        if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            OficiosSub::anotar($id, 'sin_correo', 'Sin correo del destinatario: hacerle llegar el oficio por otro medio.');
            return 'sin_correo';
        }
        $enlace = rtrim((string) App::config('app.url_publica', ''), '/') . '/eventos/oficios';
        $asunto = 'Oficio ' . $o['numero_texto'] . ' de la Subdirección Académica';
        $nombre = (string) ($d['nombre'] ?? '');
        $texto = 'La Subdirección Académica de la Facultad de Ingeniería le envía el oficio ' . $o['numero_texto'] . ".\nAsunto: " . $o['asunto']
            . (self::esReenvio($id) ? "\n\nEste oficio sustituye a la versión que se le envió antes; la anterior queda sin efecto." : '')
            . "\n\nPara verlo y descargar el PDF firmado, ingrese a https://fingenieria.mx (si aún no tiene cuenta, regístrese con este mismo correo: " . $correo . ") y abra en el menú «Avisos y eventos → Oficios». Ahí le aparecerá el oficio.";
        try {
            if (class_exists(\App\Modules\Notificaciones\Notificaciones::class)) {
                \App\Modules\Notificaciones\Notificaciones::crear($correo, $asunto, 'Oficio ' . $o['numero_texto'] . ': ' . $o['asunto'], $enlace, 'oficios', null);
            }
        } catch (Throwable $e) {
            error_log('Oficios: no se dejó la notificación: ' . $e->getMessage());
        }
        $ok = self::correo($correo, $asunto, $nombre, $texto, $enlace, $o);
        // Copia siempre para el titular de la oficina que emite el oficio (Subdirección Académica) y para quien lo redactó y lo firmó
        // (si son personas distintas del destinatario).
        $copias = [];
        $titular = \App\Modules\Titulacion\Services\Autoridades::subdirector();
        $correos = [strtolower((string) ($titular['email'] ?? ''))];
        foreach ([(int) ($o['creado_por'] ?? 0), (int) \App\Core\Auth::id()] as $uid) {
            $correos[] = $uid > 0 ? strtolower((string) \App\Core\Database::valor('SELECT email FROM usuarios WHERE id = ?', [$uid])) : '';
        }
        foreach ($correos as $mail) {
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) && $mail !== $correo && !isset($copias[$mail])) {
                $copias[$mail] = true;
            }
        }
        foreach (array_keys($copias) as $mail) {
            self::correo($mail, 'Copia · ' . $asunto, 'Oficio ' . $o['numero_texto'], 'Copia para su conocimiento: el oficio ' . $o['numero_texto'] . ' (' . $o['asunto'] . ') fue firmado y enviado a ' . $nombre . ($ok ? ' por correo.' : ', pero el correo NO pudo enviarse: hágaselo llegar por otro medio.') . "\n\nPuede consultarlo y descargar el PDF firmado en Traza FI, en «Oficios».", rtrim((string) App::config('app.url_publica', ''), '/') . '/oficios/subdireccion/' . $id, $o);
        }
        OficiosSub::anotar($id, $ok ? 'correo' : 'correo_fallo', $ok ? 'Enviado por correo al destinatario.' : 'No se pudo enviar el correo: hacerle llegar el oficio por otro medio.');
        return $ok ? 'enviado' : 'fallo';
    }

    private static function esReenvio(int $id): bool
    {
        return \App\Core\Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion = 'reabierto'", [$id]) > 0;
    }

    private static function correo(string $para, string $asunto, string $nombre, string $texto, string $enlace, array $o): bool
    {
        $ok = false;
        try {
            $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            $html = "<div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:8px'>"
                . "<h2 style='color:#2C5234;margin-top:0'>Oficio " . $esc((string) $o['numero_texto']) . "</h2>"
                . "<p style='color:#334155;font-size:14px'><strong>" . $esc($nombre) . '</strong>:</p>'
                . "<div style='color:#334155;font-size:14px;line-height:1.5'>" . nl2br($esc($texto)) . '</div>'
                . "<p style='margin:22px 0'><a href='" . $esc($enlace) . "' style='background:#2C5234;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:bold'>Ver mis oficios</a></p>"
                . "<p style='color:#64748b;font-size:12px'>Verificación pública: " . $esc(OficiosSub::urlVerificacion((string) $o['codigo'])) . '</p>'
                . "<hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0'><p style='color:#94a3b8;font-size:11px;text-align:center'>Traza FI · Facultad de Ingeniería · UAEMéx</p></div>";
            $plano = $nombre . ":\n\n" . $texto . "\n\nVer mis oficios: " . $enlace . "\nVerificación pública: " . OficiosSub::urlVerificacion((string) $o['codigo']);
            if ((string) App::config('correo.api_token', '') !== '' && class_exists(\App\Modules\Reuniones\Services\HostingerMailer::class)) {
                $ok = (new \App\Modules\Reuniones\Services\HostingerMailer())->enviar($para, $asunto, $plano, $html);
            } elseif (App::config('app.debug')) {
                $dir = rtrim((string) App::config('archivos.storage'), '/\\') . '/logs';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0750, true);
                }
                @file_put_contents($dir . '/oficios-correos.log', '=== ' . date('c') . " ===\n$asunto\n$plano\n\n", FILE_APPEND);
                $ok = true;
            }
        } catch (Throwable $e) {
            error_log('Oficios: no se envió el correo: ' . $e->getMessage());
        }
        return $ok;
    }
}

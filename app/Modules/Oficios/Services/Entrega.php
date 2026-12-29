<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use Throwable;

/**
 * Entrega de un oficio recién firmado a su destinatario: correo con el PDF firmado adjunto y enlace a la plataforma, más una notificación
 * en su bandeja. La bandeja de Oficios se alimenta aparte (Destinatarios::indexar). El mismo correo lleva copia (cc) al titular de la
 * Subdirección, a quien redactó el oficio y a quien lo firmó, para que sepan que sí salió. Si el correo falla o el destinatario no tiene
 * correo, esas personas reciben un aviso (con el PDF cuando hace falta entregarlo por otro medio). Un fallo nunca interrumpe la firma.
 */
final class Entrega
{
    /** @return string 'enviado' | 'sin_correo' | 'fallo' | 'externa' (oficio por lote que se entrega por fuera: sin correo; la notificación, solo si el lote la pide, AvisoLote) */
    public static function enviar(array $o): string
    {
        $id = (int) $o['id'];
        if (Lote::entregaExterna($o)) {
            $avisa = !empty(Lote::datos($o)['avisar']);
            OficiosSub::anotar($id, 'entrega_externa', $avisa ? 'Firmado sin enviar correo: el envío se hace por fuera de la plataforma. La notificación en Traza FI sale en la fecha del oficio.'
                : 'Firmado sin enviar correo ni notificación: el envío se hace por fuera de la plataforma.');
            try {
                AvisoLote::avisar(OficiosSub::obtener($id) ?? $o);   // ya firmado: $o es de antes de la firma
            } catch (Throwable $e) {
                error_log('Oficios: no se dejó la notificación del lote: ' . $e->getMessage());
            }
            return 'externa';
        }
        $d = $o['dest'][0] ?? null;
        $correo = $d ? strtolower(Destinatarios::correoDe($d)) : '';
        $nombre = (string) ($d['nombre'] ?? '');
        $pdf = self::pdf($id);
        $adjuntos = $pdf !== null ? [['nombre' => $pdf['nombre'], 'contenido' => $pdf['bytes'], 'tipo' => 'application/pdf']] : [];
        $copias = self::copias($o, $correo);
        $verif = OficiosSub::urlVerificacion((string) $o['codigo']);
        $url = rtrim((string) App::config('app.url_publica', ''), '/');

        if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            OficiosSub::anotar($id, 'sin_correo', 'Sin correo del destinatario: hacerle llegar el oficio por otro medio.');
            self::aviso($copias, $o, 'Oficio ' . $o['numero_texto'] . ' SIN CORREO del destinatario', 'El oficio ' . $o['numero_texto'] . ' (' . $o['asunto'] . ') se firmó, pero ' . ($nombre !== '' ? $nombre : 'el destinatario') . ' no tiene correo registrado: no se envió. Se adjunta el PDF firmado para hacérselo llegar por otro medio.', $adjuntos);
            return 'sin_correo';
        }

        $enlace = $url . '/eventos/oficios';
        $area = Areas::de((string) ($o['serie'] ?? ''))['nombre'] ?? 'Subdirección Académica';
        $asunto = 'Oficio ' . $o['numero_texto'] . ' de la ' . $area;
        $reenvio = Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion IN ('reabierto','sustituido')", [$id]) > 0;
        $texto = 'La ' . $area . ' de la Facultad de Ingeniería le envía el oficio ' . $o['numero_texto'] . ".\nAsunto: " . $o['asunto']
            . ($pdf !== null ? "\n\nSe adjunta el PDF firmado." : '')
            . ($reenvio ? "\n\nEste oficio sustituye a la versión que se le envió antes; la anterior queda sin efecto." : '')
            . "\n\nTambién puede verlo y descargarlo en https://fingenieria.mx (si aún no tiene cuenta, regístrese con este mismo correo: " . $correo . ") en el menú «Avisos y eventos → Oficios».";
        try {
            if (class_exists(\App\Modules\Notificaciones\Notificaciones::class)) {
                \App\Modules\Notificaciones\Notificaciones::crear($correo, $asunto, 'Oficio ' . $o['numero_texto'] . ': ' . $o['asunto'], $enlace, 'oficios', null);
            }
        } catch (Throwable $e) {
            error_log('Oficios: no se dejó la notificación: ' . $e->getMessage());
        }

        $ok = self::correo([$correo], $copias, $asunto, $nombre, $texto, $enlace, $verif, $adjuntos, (string) $o['numero_texto']);
        if ($ok) {
            OficiosSub::anotar($id, 'correo', 'Enviado por correo al destinatario' . ($pdf !== null ? ' con el PDF adjunto' : '') . ($copias ? ' y con copia a ' . count($copias) . ' persona(s) del área.' : '.'));
        } else {
            OficiosSub::anotar($id, 'correo_fallo', 'No se pudo enviar el correo: hacerle llegar el oficio por otro medio.');
            self::aviso($copias, $o, 'Oficio ' . $o['numero_texto'] . ': NO se pudo enviar el correo', 'El oficio ' . $o['numero_texto'] . ' (' . $o['asunto'] . ') se firmó, pero el correo a ' . $nombre . ' no pudo enviarse. Se adjunta el PDF firmado para hacérselo llegar por otro medio.', $adjuntos);
        }
        return $ok ? 'enviado' : 'fallo';
    }

    /** Titular del área, quien redactó y quien firmó (sin repetir ni incluir al destinatario). @return string[] */
    private static function copias(array $o, string $destinatario): array
    {
        $titular = Areas::de((string) ($o['serie'] ?? ''))['firmante'] ?? null;
        $lista = [strtolower((string) ($titular['email'] ?? ''))];
        foreach ([(int) ($o['creado_por'] ?? 0), (int) Auth::id()] as $uid) {
            $lista[] = $uid > 0 ? strtolower((string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$uid])) : '';
        }
        $r = [];
        foreach ($lista as $m) {
            if ($m !== '' && $m !== $destinatario && filter_var($m, FILTER_VALIDATE_EMAIL) && !in_array($m, $r, true)) {
                $r[] = $m;
            }
        }
        return $r;
    }

    private static function pdf(int $id): ?array
    {
        $o = OficiosSub::obtener($id);
        if (!$o || !$o['pdf_firmado']) {
            return null;
        }
        $f = rtrim((string) App::config('archivos')['storage'], '/\\') . '/oficios_sub/' . basename((string) $o['pdf_firmado']);
        $bytes = is_file($f) ? file_get_contents($f) : false;
        if ($bytes === false) {
            return null;
        }
        return ['nombre' => preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $o['numero_texto']) . '.pdf', 'bytes' => $bytes];
    }

    /** Aviso a las personas con copia (sin el cuerpo del oficio para el destinatario). */
    private static function aviso(array $para, array $o, string $asunto, string $texto, array $adjuntos): void
    {
        if (!$para) {
            return;
        }
        self::correo($para, [], $asunto, (string) (Areas::de((string) ($o['serie'] ?? ''))['nombre'] ?? 'Subdirección Académica'), $texto, rtrim((string) App::config('app.url_publica', ''), '/') . '/oficios/subdireccion/' . (int) $o['id'], OficiosSub::urlVerificacion((string) $o['codigo']), $adjuntos, (string) $o['numero_texto']);
    }

    private static function correo(array $para, array $cc, string $asunto, string $nombre, string $texto, string $enlace, string $verif, array $adjuntos, string $numero): bool
    {
        $ok = false;
        try {
            $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            $html = "<div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:8px'>"
                . "<h2 style='color:#2C5234;margin-top:0'>Oficio " . $esc($numero) . "</h2>"
                . "<p style='color:#334155;font-size:14px'><strong>" . $esc($nombre) . '</strong>:</p>'
                . "<div style='color:#334155;font-size:14px;line-height:1.5'>" . nl2br($esc($texto)) . '</div>'
                . "<p style='margin:22px 0'><a href='" . $esc($enlace) . "' style='background:#2C5234;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:bold'>Abrir en Traza FI</a></p>"
                . "<p style='color:#64748b;font-size:12px'>Verificación pública: " . $esc($verif) . '</p>'
                . "<hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0'><p style='color:#94a3b8;font-size:11px;text-align:center'>Traza FI · Facultad de Ingeniería · UAEMéx</p></div>";
            $plano = $nombre . ":\n\n" . $texto . "\n\nAbrir en Traza FI: " . $enlace . "\nVerificación pública: " . $verif;
            if ((string) App::config('correo.api_token', '') !== '' && class_exists(\App\Modules\Reuniones\Services\HostingerMailer::class)) {
                $ok = (new \App\Modules\Reuniones\Services\HostingerMailer())->enviarCompleto($para, $asunto, $plano, $html, $adjuntos, $cc);
            } elseif (App::config('app.debug')) {
                $dir = rtrim((string) App::config('archivos.storage'), '/\\') . '/logs';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0750, true);
                }
                @file_put_contents($dir . '/oficios-correos.log', '=== ' . date('c') . ' · para ' . implode(',', $para) . ' · cc ' . implode(',', $cc) . ' · adjuntos ' . count($adjuntos) . " ===\n$asunto\n$plano\n\n", FILE_APPEND);
                $ok = true;
            }
        } catch (Throwable $e) {
            error_log('Oficios: no se envió el correo: ' . $e->getMessage());
        }
        return $ok;
    }
}

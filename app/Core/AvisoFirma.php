<?php
declare(strict_types=1);

namespace App\Core;

use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Reuniones\Services\HostingerMailer;

/**
 * Aviso a quien le toca firmar: notificación en Traza FI y, además, correo, porque hay quien no tiene habilitadas las
 * notificaciones (docs/FIRMAS_UNICA.md, «Aviso por correo»). Todo sale después de responder a quien envió a firma, y lo que
 * una misma petición le manda a una persona se junta en un solo aviso. Un fallo nunca interrumpe el envío a firma.
 *
 * En vacaciones no se le manda correo a nadie (docs/DIRECTIVAS_DEL_RESPONSABLE.md): queda «retenido» y sale al terminar el
 * periodo, si el documento sigue esperando su firma. La notificación en Traza FI sí se deja en el momento.
 */
final class AvisoFirma
{
    /** @var array<int,array<int,array{origen:string,titulo:string,pide:string,ruta:string,notificar:bool}>> por usuario */
    private static array $cola = [];
    /** Minutos sin repetir correo cuando los documentos llegan uno por uno (oficios por lote o por la API). */
    private const ESPERA = ['oficios' => 60];
    private const REVISAR_CADA = 1800;

    /** @param bool $notificar false si quien llama ya dejó la notificación en la bandeja */
    public static function pedir(int $usuarioId, string $origen, string $titulo, string $ruta, bool $notificar = true, ?string $pide = null): bool
    {
        if ($usuarioId <= 0 || $usuarioId === (int) Auth::id()) {
            return false;   // quien lo envía y también firma ya lo sabe
        }
        if (!self::$cola) {
            Despues::agregar([self::class, 'despachar']);
        }
        self::$cola[$usuarioId][] = ['origen' => $origen, 'titulo' => mb_substr($titulo, 0, 200), 'pide' => mb_substr($pide ?? (string) (Auth::usuario()['nombre'] ?? ''), 0, 160),
            'ruta' => $ruta, 'notificar' => $notificar];
        return true;
    }

    /** Avisa a quienes les toca firmar ahora una solicitud de Firmas de documentos: todos si es paralela, el paso actual si va en orden.
     *  @return int personas a las que se avisará */
    public static function solicitud(int $solicitudId, bool $notificar = true): int
    {
        $n = 0;
        try {
            foreach (Database::todas("SELECT f.usuario_id, s.titulo, u.nombre AS creador FROM firma_firmantes f JOIN firma_solicitudes s ON s.id = f.solicitud_id JOIN usuarios u ON u.id = s.creador_id
                WHERE s.id = ? AND s.estado = 'en_ruta' AND f.estado = 'pendiente' AND (s.modo = 'paralela' OR f.orden = s.paso_actual)", [$solicitudId]) as $f) {
                $n += (int) self::pedir((int) $f['usuario_id'], 'firmas', (string) $f['titulo'], 'firmas/' . $solicitudId, $notificar, (string) $f['creador']);
            }
        } catch (\Throwable $e) {
            error_log('Aviso de firma: ' . $e->getMessage());
        }
        return $n;
    }

    /**
     * Notificación en Traza FI a quien envió a firma una solicitud de Firmas: ya firmaron todos (sin correo) o alguien la rechazó (con correo).
     * El motivo del rechazo se lee en la solicitud, no viaja en la notificación.
     */
    public static function aCreador(int $solicitudId, bool $rechazo): bool
    {
        try {
            $s = Database::una('SELECT s.titulo, s.creador_id, s.modo, u.email FROM firma_solicitudes s JOIN usuarios u ON u.id = s.creador_id AND u.activo = 1 WHERE s.id = ?', [$solicitudId]);
            if (!$s || (int) $s['creador_id'] === (int) Auth::id()) {
                return false;   // si lo cerró quien lo envió, ya lo sabe
            }
            $quien = (string) (Auth::usuario()['nombre'] ?? 'Una de las personas firmantes');
            [$titulo, $texto] = $rechazo
                ? ['Rechazaron firmar: ' . $s['titulo'], $quien . ' rechazó firmar «' . $s['titulo'] . '».' . ($s['modo'] === 'secuencial' ? ' La solicitud se detuvo.' : '') . ' Puede leer el motivo en la solicitud.']
                : ['Ya firmaron todos: ' . $s['titulo'], 'Ya firmaron todas las personas de «' . $s['titulo'] . '». El documento firmado está en la solicitud.'];
            Despues::agregar(static fn() => Notificaciones::crear((string) $s['email'], $titulo, $texto, 'firmas/' . $solicitudId, 'firmas', null, $rechazo));
            return true;
        } catch (\Throwable $e) {
            error_log('Aviso de firma: ' . $e->getMessage());
            return false;
        }
    }

    public static function despachar(): void
    {
        $cola = self::$cola;
        self::$cola = [];
        AccessControl::internal(static function () use ($cola): void {
            foreach ($cola as $uid => $avisos) {
                try {
                    self::aPersona((int) $uid, $avisos);
                } catch (\Throwable $e) {
                    error_log('Aviso de firma: ' . $e->getMessage());
                }
            }
        });
    }

    private static function aPersona(int $uid, array $avisos): void
    {
        $avisos = array_values(array_filter($avisos, static fn(array $a): bool => self::sigueEsperando($a['ruta'], $uid)));
        $u = Database::una('SELECT nombre, email FROM usuarios WHERE id = ? AND activo = 1', [$uid]);
        if (!$avisos || !$u || !filter_var((string) $u['email'], FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $nuevos = array_values(array_filter($avisos, static fn(array $a): bool => $a['notificar']));
        if ($nuevos) {
            [$asunto, $texto, $ruta] = self::mensaje($nuevos);
            Notificaciones::crear((string) $u['email'], $asunto, $texto, $ruta, 'firmas');
        }
        if (CalendarioEscolar::enVacaciones()) {
            self::registrar($uid, $avisos, 'retenido');
            return;
        }
        $espera = self::ESPERA[$avisos[0]['origen']] ?? 0;
        if ($espera && Database::valor("SELECT 1 FROM avisos_firma WHERE usuario_id = ? AND origen = ? AND estado = 'enviado' AND enviado_en > NOW() - INTERVAL $espera MINUTE LIMIT 1", [$uid, $avisos[0]['origen']])) {
            self::registrar($uid, $avisos, 'omitido');
            return;
        }
        self::registrar($uid, $avisos, self::correo($u, $avisos) ? 'enviado' : 'fallido');
    }

    /** Al terminar las vacaciones salen los correos retenidos. Sin cron: lo dispara el uso del sitio, a lo más cada media hora por sesión. */
    public static function liberar(): void
    {
        if (!Auth::id() || (int) ($_SESSION['_avisos_firma_en'] ?? 0) > time() - self::REVISAR_CADA) {
            return;
        }
        $_SESSION['_avisos_firma_en'] = time();
        try {
            if (!CalendarioEscolar::enVacaciones() && AccessControl::internal(static fn() => Database::valor("SELECT 1 FROM avisos_firma WHERE estado = 'retenido' LIMIT 1") || CorreoRetenido::hay() || CorreoAviso::hay())) {
                Despues::agregar(static fn() => AccessControl::internal(static fn() => self::enviarRetenidos() + CorreoRetenido::enviar() + CorreoAviso::enviar()));
            }
        } catch (\Throwable $e) {
            error_log('Aviso de firma: ' . $e->getMessage());
        }
    }

    /** @return int personas a las que se les envió */
    public static function enviarRetenidos(): int
    {
        if (CalendarioEscolar::enVacaciones()) {
            return 0;
        }
        $n = 0;
        foreach (Database::todas("SELECT DISTINCT usuario_id FROM avisos_firma WHERE estado = 'retenido' LIMIT 60") as $p) {
            $uid = (int) $p['usuario_id'];
            // Se apartan antes de enviar: dos visitas a la vez no mandan el mismo correo.
            $ids = array_map('intval', array_column(Database::todas("SELECT id FROM avisos_firma WHERE usuario_id = ? AND estado = 'retenido'", [$uid]), 'id'));
            $lista = implode(',', $ids ?: [0]);
            $st = Database::pdo()->prepare("UPDATE avisos_firma SET estado = 'enviando' WHERE id IN ($lista) AND estado = 'retenido'");
            $st->execute();
            if ($st->rowCount() !== count($ids) || !$ids) {
                continue;
            }
            $avisos = array_values(array_filter(Database::todas("SELECT origen, titulo, pide, ruta FROM avisos_firma WHERE id IN ($lista) ORDER BY id"), static fn(array $a): bool => self::sigueEsperando((string) $a['ruta'], $uid)));
            $u = Database::una('SELECT nombre, email FROM usuarios WHERE id = ? AND activo = 1', [$uid]);
            $estado = !$avisos || !$u ? 'omitido' : (self::correo($u, $avisos) ? 'enviado' : 'fallido');
            Database::ejecutar("UPDATE avisos_firma SET estado = ?, enviado_en = IF(? = 'enviado', NOW(), NULL) WHERE id IN ($lista)", [$estado, $estado]);
            $n += $estado === 'enviado' ? 1 : 0;
        }
        return $n;
    }

    /** ¿El documento sigue esperando la firma de esta persona? Lo firmado, cancelado o rechazado mientras tanto no se avisa. */
    private static function sigueEsperando(string $ruta, int $uid): bool
    {
        if (preg_match('#^firmas/(\d+)$#D', $ruta, $m)) {
            return (bool) Database::valor("SELECT 1 FROM firma_firmantes f JOIN firma_solicitudes s ON s.id = f.solicitud_id WHERE s.id = ? AND f.usuario_id = ? AND f.estado = 'pendiente'
                AND s.estado = 'en_ruta' AND (s.vence_en IS NULL OR s.vence_en > NOW()) AND (s.modo = 'paralela' OR f.orden = s.paso_actual) LIMIT 1", [(int) $m[1], $uid]);
        }
        if (preg_match('#^oficios/subdireccion/(\d+)$#D', $ruta, $m)) {
            return Database::valor('SELECT estado FROM ofs_oficios WHERE id = ?', [(int) $m[1]]) === 'en_firma';
        }
        return true;
    }

    private static function registrar(int $uid, array $avisos, string $estado): void
    {
        foreach ($avisos as $a) {
            Database::ejecutar("INSERT INTO avisos_firma (usuario_id, origen, titulo, pide, ruta, estado, enviado_en) VALUES (?, ?, ?, ?, ?, ?, IF(? = 'enviado', NOW(), NULL))",
                [$uid, $a['origen'], $a['titulo'], $a['pide'], $a['ruta'], $estado, $estado]);
        }
    }

    /** @return array{0:string,1:string,2:string} asunto, texto y ruta: la del documento o, si son varios, la bandeja «Por firmar» */
    private static function mensaje(array $avisos): array
    {
        $n = count($avisos);
        if ($n === 1) {
            $a = $avisos[0];
            return ['Te toca firmar: ' . $a['titulo'], ($a['pide'] !== '' ? $a['pide'] . ' envió a firma' : 'Se envió a firma') . ' «' . $a['titulo'] . '» y espera tu firma. Puedes firmar desde tu computadora o tu celular.', $a['ruta']];
        }
        $lista = implode("\n", array_map(static fn(array $a): string => '• ' . $a['titulo'], array_slice($avisos, 0, 15))) . ($n > 15 ? "\n… y " . ($n - 15) . ' más.' : '');
        return ["Te toca firmar $n documentos", "Estos documentos esperan tu firma:\n$lista\n\nPuedes firmarlos desde tu computadora o tu celular.", 'firmas'];
    }

    private static function correo(array $u, array $avisos): bool
    {
        [$asunto, $texto, $ruta] = self::mensaje($avisos);
        $publica = rtrim((string) App::config('app.url_publica', ''), '/');
        $enlace = $publica !== '' ? $publica . '/' . $ruta : url($ruta);
        $esc = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $html = "<div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:8px'>"
            . "<h2 style='color:#2C5234;margin-top:0'>Firmas de documentos · Facultad de Ingeniería</h2>"
            . "<p style='color:#334155;font-size:14px'><strong>Hola, " . $esc((string) $u['nombre']) . '</strong>:</p>'
            . "<div style='color:#334155;font-size:14px;line-height:1.5'>" . nl2br($esc($texto)) . '</div>'
            . "<p style='margin:22px 0'><a href='" . $esc($enlace) . "' style='background:#2C5234;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:bold'>Revisar y firmar</a></p>"
            . "<p style='color:#64748b;font-size:12px'>Si el botón no funciona, copia este enlace en tu navegador:<br>" . $esc($enlace) . '</p>'
            . "<hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0'><p style='color:#94a3b8;font-size:11px;text-align:center'>Traza FI · Facultad de Ingeniería · UAEMéx</p></div>";
        $plano = 'Hola, ' . $u['nombre'] . ":\n\n$texto\n\nRevisar y firmar: $enlace\n\nTraza FI · Facultad de Ingeniería UAEMéx";
        if ((string) App::config('correo.api_token', '') !== '') {
            try {
                return (new HostingerMailer())->enviar((string) $u['email'], $asunto, $plano, $html);
            } catch (\Throwable $e) {
                error_log('Aviso de firma: no se envió el correo: ' . $e->getMessage());
                return false;
            }
        }
        if (App::config('app.debug')) {   // pruebas locales: el mensaje queda en storage/logs, no sale
            $dir = rtrim((string) App::config('archivos.storage'), '/\\') . '/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            return @file_put_contents($dir . '/firmas-correos.log', '=== ' . date('c') . ' a ' . $u['email'] . " ===\n$asunto\n$plano\n\n", FILE_APPEND) !== false;
        }
        return false;
    }
}

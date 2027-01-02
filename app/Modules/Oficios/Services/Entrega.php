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
    /** Solo para pruebas: recibe (para, cc, asunto, texto, adjuntos, enlace del botón) y devuelve si «salió»; con él no se envía ningún correo. */
    public static ?\Closure $prueba = null;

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
        if (Implicados::de($o)) {
            $r = self::aImplicados($o, 'firma');
            return $r['fallo'] ? 'fallo' : ($r['sin_correo'] ? 'sin_correo' : 'enviado');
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

    /** Solo a quienes les falló el correo. @return array{enviado:string[],fallo:string[],sin_correo:string[]} */
    public static function reintentar(array $o): array
    {
        return $o['estado'] === 'firmado' && Implicados::de($o) ? self::aImplicados($o, 'fallidos') : ['enviado' => [], 'fallo' => [], 'sin_correo' => []];
    }

    /** Solo a esa persona: su correo se acaba de capturar o se le reenvía. @return array{enviado:string[],fallo:string[],sin_correo:string[]} */
    public static function aUna(array $o, string $clave): array
    {
        return self::aImplicados($o, 'una', $clave);
    }

    /** Correo a quien coordina Estudios Avanzados con lo que falta entregar. */
    public static function aCoordinacion(string $correo, string $nombre, string $asunto, string $texto): bool
    {
        return self::correo([$correo], [], $asunto, $nombre, $texto, rtrim((string) App::config('app.url_publica', ''), '/') . '/oficios/subdireccion/entregas', '', [], '', 'Abrir las entregas pendientes', 'Entregas pendientes');
    }

    /** Cómo va la entrega de la versión firmada vigente, con los enlaces personales de quien no tiene cuenta. @return array<int,array<string,mixed>> */
    public static function avance(array $o): array
    {
        return Database::todas('SELECT e.nombre, e.estado, e.actualizado_en, e.clave, COUNT(l.id) AS enlaces, SUM(l.id IS NOT NULL AND l.anulado_en IS NULL) AS vigentes, COALESCE(SUM(l.descargas), 0) AS descargas, MAX(l.ultima_descarga) AS ultima_descarga
              FROM ofs_entregas e LEFT JOIN ofs_enlaces l ON l.oficio_id = e.oficio_id AND l.version = e.version AND l.clave = e.clave
             WHERE e.oficio_id = ? AND e.version = ? GROUP BY e.oficio_id, e.version, e.clave, e.nombre, e.estado, e.actualizado_en ORDER BY e.nombre', [(int) $o['id'], substr((string) $o['sha256'], 0, 16)]);
    }

    /**
     * El destinatario, si tiene correo, y cada implicado: notificación y un correo aparte para cada quien, así nadie ve los correos de los demás.
     * Lo ya enviado queda anotado y no se repite; un fallo con una persona no detiene a las otras. Quien no tiene cuenta recibe además su enlace
     * personal de descarga (Externos). $modo: firma | fallidos | una (solo $solo, sin resumen al área).
     * @return array{enviado:string[],fallo:string[],sin_correo:string[]}
     */
    private static function aImplicados(array $o, string $modo, string $solo = ''): array
    {
        $id = (int) $o['id'];
        $r = ['enviado' => [], 'fallo' => [], 'sin_correo' => []];
        $candado = 'traza_entrega_' . $id;
        if ((int) Database::valor('SELECT GET_LOCK(?, 20)', [$candado]) !== 1) {
            return $r;      // otra sesión la está haciendo
        }
        try {
            $o = OficiosSub::obtener($id) ?? $o;      // ya firmado: con la huella de esta versión
            $version = substr((string) $o['sha256'], 0, 16);
            $pdf = self::pdf($id);
            $adjuntos = $pdf !== null ? [['nombre' => $pdf['nombre'], 'contenido' => $pdf['bytes'], 'tipo' => 'application/pdf']] : [];
            $verif = OficiosSub::urlVerificacion((string) $o['codigo']);
            $enlace = rtrim((string) App::config('app.url_publica', ''), '/') . '/eventos/oficios';
            $area = Areas::de((string) ($o['serie'] ?? ''))['nombre'] ?? 'Subdirección Académica';
            $asunto = 'Oficio ' . $o['numero_texto'] . ' de la ' . $area;
            $reenvio = Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion IN ('reabierto','sustituido')", [$id]) > 0;
            $personas = [];
            foreach ([...array_filter((array) $o['dest'], static fn(array $d): bool => Destinatarios::correoDe($d) !== ''), ...Implicados::de($o)] as $d) {
                $personas[Entregas::clave($d)] ??= [(string) $d['nombre'], strtolower(Destinatarios::correoDe($d))];
            }
            foreach ($personas as $clave => [$nombre, $correo]) {
                if ($modo === 'una' && $clave !== $solo) {
                    continue;
                }
                $de = [$id, $version, $clave];
                Database::ejecutar('INSERT IGNORE INTO ofs_entregas (oficio_id, version, clave, nombre, actualizado_en) VALUES (?, ?, ?, ?, NOW())', [...$de, mb_substr($nombre, 0, 160)]);
                $e = Database::una('SELECT estado, avisado FROM ofs_entregas WHERE oficio_id = ? AND version = ? AND clave = ?', $de);
                if ($modo === 'fallidos' ? $e['estado'] !== 'fallo' : $e['estado'] !== 'pendiente') {
                    continue;
                }
                $marcar = static fn(string $estado) => Database::ejecutar('UPDATE ofs_entregas SET estado = ?, actualizado_en = NOW() WHERE oficio_id = ? AND version = ? AND clave = ?', [$estado, ...$de]);
                if ($correo === '') {
                    $marcar('sin_correo');
                    $r['sin_correo'][] = $nombre;
                    continue;
                }
                // Si el proceso se corta a la mitad queda «enviando»: no se sabe si salió, así que no se repite solo.
                Database::ejecutar("UPDATE ofs_entregas SET estado = 'enviando', avisado = 1, intentos = LEAST(intentos + 1, 200), actualizado_en = NOW() WHERE oficio_id = ? AND version = ? AND clave = ?", $de);
                if (!$e['avisado']) {
                    try {
                        \App\Modules\Notificaciones\Notificaciones::crear($correo, $asunto, 'Oficio ' . $o['numero_texto'] . ': ' . $o['asunto'], $enlace, 'oficios', null);
                    } catch (Throwable $x) {
                        error_log('Oficios: no se dejó la notificación: ' . $x->getMessage());
                    }
                }
                $externa = $pdf !== null && !Externos::tieneCuenta($correo);
                [$enlaceId, $personal] = $externa ? Externos::crearEnlace($id, $version, $clave, $nombre) : [0, $enlace];
                $texto = 'La ' . $area . ' de la Facultad de Ingeniería le envía el oficio ' . $o['numero_texto'] . ".\nAsunto: " . $o['asunto']
                    . ($pdf !== null ? "\n\nSe adjunta el PDF firmado." : '')
                    . ($reenvio ? "\n\nEste oficio sustituye a la versión que se le envió antes; la anterior queda sin efecto." : '')
                    . ($externa ? "\n\nTambién puede descargarlo con el botón de este correo. Es un enlace personal: no necesita cuenta y abre solo este documento, así que le pedimos no compartirlo." : '')
                    . (!$externa || Externos::puedeRegistrarse($correo) ? "\n\n" . ($externa ? 'Si lo prefiere, lo encuentra' : 'También puede verlo y descargarlo') . ' en https://fingenieria.mx (si aún no tiene cuenta, regístrese con este mismo correo: ' . $correo . ") en el menú «Avisos y eventos → Oficios»." : '');
                $ok = self::correo([$correo], [], $asunto, $nombre, $texto, $personal, $verif, $adjuntos, (string) $o['numero_texto'], $externa ? 'Descargar el documento' : 'Abrir en Traza FI');
                $marcar($ok ? 'enviado' : 'fallo');
                if ($externa) {
                    try {
                        $ok ? Externos::guardar($nombre, $correo) : Externos::descartar($enlaceId);
                    } catch (Throwable $x) {
                        error_log('Oficios: no se guardó a la persona externa: ' . $x->getMessage());
                    }
                }
                $r[$ok ? 'enviado' : 'fallo'][] = $nombre;
            }
            foreach (['enviado' => ['correo', 'Enviado por correo y a su bandeja: '], 'fallo' => ['correo_fallo', 'No se pudo enviar el correo a: '], 'sin_correo' => ['sin_correo', 'Sin correo, hacerles llegar el oficio por otro medio: ']] as $k => [$accion, $t]) {
                if ($r[$k]) {
                    OficiosSub::anotar($id, $accion, mb_substr($t . implode(', ', $r[$k]) . '.', 0, 250));
                }
            }
            if ($modo === 'firma' && array_filter($r)) {
                $falta = [...$r['fallo'], ...$r['sin_correo']];
                // La Coordinación de Estudios Avanzados, cuando da la segunda firma, recibe un solo correo con todo lo pendiente (Entregas::avisar).
                $coord = strtolower((string) (Entregas::coordinacion($o)['email'] ?? ''));
                self::aviso(array_values(array_diff(self::copias($o, ''), [$coord])), $o, 'Oficio ' . $o['numero_texto'] . ($falta ? ': falta entregarlo a ' . count($falta) . ' persona(s)' : ' entregado'),
                    'El oficio ' . $o['numero_texto'] . ' (' . $o['asunto'] . ') quedó firmado.' . ($r['enviado'] ? "\n\nSe envió a: " . implode(', ', $r['enviado']) . '.' : '')
                    . ($r['fallo'] ? "\n\nNo se pudo enviar a: " . implode(', ', $r['fallo']) . '. Se puede reintentar desde el oficio.' : '')
                    . ($r['sin_correo'] ? "\n\nSin correo: " . implode(', ', $r['sin_correo']) . '. Escríbelo en el oficio y Traza FI se lo envía, o entrégalo por otro medio.' : ''), $adjuntos);
            }
        } finally {
            Database::valor('SELECT RELEASE_LOCK(?)', [$candado]);
        }
        return $r;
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

    private static function correo(array $para, array $cc, string $asunto, string $nombre, string $texto, string $enlace, string $verif, array $adjuntos, string $numero, string $boton = 'Abrir en Traza FI', string $titulo = ''): bool
    {
        if (self::$prueba !== null) {
            return (bool) (self::$prueba)($para, $cc, $asunto, $texto, $adjuntos, $enlace);
        }
        $ok = false;
        try {
            $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            $html = "<div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:8px'>"
                . "<h2 style='color:#2C5234;margin-top:0'>" . $esc($titulo ?: 'Oficio ' . $numero) . "</h2>"
                . "<p style='color:#334155;font-size:14px'><strong>" . $esc($nombre) . '</strong>:</p>'
                . "<div style='color:#334155;font-size:14px;line-height:1.5'>" . nl2br($esc($texto)) . '</div>'
                . "<p style='margin:22px 0'><a href='" . $esc($enlace) . "' style='background:#2C5234;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:bold'>" . $esc($boton) . '</a></p>'
                . ($verif !== '' ? "<p style='color:#64748b;font-size:12px'>Verificación pública: " . $esc($verif) . '</p>' : '')
                . "<hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0'><p style='color:#94a3b8;font-size:11px;text-align:center'>Traza FI · Facultad de Ingeniería · UAEMéx</p></div>";
            $plano = $nombre . ":\n\n" . $texto . "\n\n" . $boton . ': ' . $enlace . ($verif !== '' ? "\nVerificación pública: " . $verif : '');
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

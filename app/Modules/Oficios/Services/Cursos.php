<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\CalendarioEscolar;
use App\Core\Database;
use App\Core\Despues;
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Reuniones\Services\HostingerMailer;

/**
 * Oficios por lote que proponen cursos (docs/OFICIOS.md, «Recibido y elección de cursos»). En su enlace personal (Confirmacion), sin cuenta,
 * el profesor da por recibido el oficio y dice a cuáles de SUS cursos asistirá; puede cambiarlo. Aquí no se inscribe a nadie.
 *
 * Los cursos van en `ofs_oficios.datos`: cursos = [{clave, titulo, linea, modalidad, inicio, fin, horario, sesiones: [[fecha, hora, hora]]}], en el orden del oficio, e
 * `inscripcion` = dirección donde se inscriben. Lo elegido queda en el historial (`cursos`: claves separadas por comas; vale el último) y
 * cada recordatorio también (`recordado`: su clave), así que a nadie se le recuerda dos veces el mismo curso.
 */
final class Cursos
{
    public const LEYENDA = 'Confirme de recibido y elija sus cursos: escanee el código o pulse aquí. Enlace personal; no requiere cuenta.';
    public const MUESTRA = 'muestra-cursos';
    /** El recordatorio sale cuando faltan estos días o menos para el inicio. */
    public const DIAS_ANTES = 3;
    /** De cada grupo de líneas, al menos un curso: es lo que pide el oficio. */
    private const LINEAS = [['Didáctica', 'Digital'], ['Disciplinar', 'Transversal']];
    private const AJUSTE = 'oficios_cursos_recordados';
    private const REVISAR_CADA = 1800;
    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** Cursos que propone el oficio: clave => curso; [] si el oficio no es de estos. @return array<string,array> */
    public static function de(array $o): array
    {
        return array_column((array) (Lote::datos($o)['cursos'] ?? []), null, 'clave');
    }

    public static function inscripcion(array $o): string
    {
        $u = (string) (Lote::datos($o)['inscripcion'] ?? '');
        return url_externa($u) === '#' ? '' : $u;
    }

    public static function fecha(string $iso): string
    {
        return (int) substr($iso, 8, 2) . ' de ' . self::MESES[(int) substr($iso, 5, 2)];
    }

    /** «En línea · 10 de febrero al 25 de junio · Mayormente asíncrono». */
    public static function detalle(array $c): string
    {
        return implode(' · ', array_filter([(string) $c['modalidad'], self::fecha((string) $c['inicio']) . ' al ' . self::fecha((string) $c['fin']), (string) ($c['horario'] ?? '')]));
    }

    /** Lo que eligió cada quien: id del oficio => claves. Quien aún no elige no aparece. @param int[] $ids @return array<int,string[]> */
    public static function elegidos(array $ids): array
    {
        $r = [];
        foreach (self::historial($ids, 'cursos') as $h) {
            $r[(int) $h['oficio_id']] = array_values(array_filter(explode(',', (string) $h['nota'])));
        }
        return $r;
    }

    /** @return array<int,array{oficio_id:int,nota:string}> */
    private static function historial(array $ids, string $accion): array
    {
        return $ids ? Database::todas('SELECT oficio_id, nota FROM ofs_historial WHERE accion = ? AND oficio_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id',
            array_merge([$accion], array_values($ids))) : [];
    }

    /** Qué falta para que la elección cumpla lo que pide el oficio, o '' si está bien. @param string[] $claves */
    public static function falta(array $cursos, array $claves): string
    {
        $lineas = array_map(static fn(string $k): string => (string) $cursos[$k]['linea'], $claves);
        foreach (self::LINEAS as $g) {
            if (!array_intersect($g, $lineas) && array_intersect($g, array_column($cursos, 'linea'))) {
                return 'Elige por lo menos dos cursos: uno de la línea didáctica o digital y otro de la línea disciplinar o transversal.';
            }
        }
        return count($claves) < min(2, count($cursos)) ? 'Elige por lo menos dos cursos.' : '';
    }

    /** Guarda la elección y da el oficio por recibido. @param string[] $claves ya comprobadas con falta() */
    public static function elegir(array $o, array $claves): void
    {
        $id = (int) $o['id'];
        Confirmacion::poner($id, true, 'El destinatario confirmó de recibido en su enlace.');
        if ((self::elegidos([$id])[$id] ?? null) !== $claves) {
            OficiosSub::anotar($id, 'cursos', implode(',', $claves));
            Audit::record('oficios_sub', 'correcto', 'Oficio ' . $id . ': cursos elegidos ' . implode(', ', $claves));
        }
    }

    // ------------------------------------------------------------------ calendario

    /** Archivo de calendario con los cursos dados: cada sesión con su hora o, si el curso no tiene horario fijo, el día en que inicia y el día en que termina. */
    public static function ics(array $o, array $cursos): string
    {
        $t = static fn(string $s): string => str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $s);
        $l = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Traza FI//Cursos//ES', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
        $evento = static function (string $uid, array $cuando, string $titulo, array $c, string $aviso) use (&$l, $t, $o): void {
            array_push($l, 'BEGIN:VEVENT', 'UID:' . $uid . '@fingenieria.mx', 'DTSTAMP:' . gmdate('Ymd\THis\Z'), ...$cuando);
            array_push($l, 'SUMMARY:' . $t($titulo), 'DESCRIPTION:' . $t(self::detalle($c) . "\nOficio " . $o['numero_texto'] . (self::inscripcion($o) !== '' ? "\nInscripción: " . self::inscripcion($o) : '')),
                'TRANSP:' . (str_starts_with($cuando[0], 'DTSTART;VALUE=DATE') ? 'TRANSPARENT' : 'OPAQUE'),
                'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . $t($titulo), 'TRIGGER:' . $aviso, 'END:VALARM', 'END:VEVENT');
        };
        $utc = static fn(string $f, string $h): string => (new \DateTimeImmutable($f . ' ' . $h, new \DateTimeZone('America/Mexico_City')))->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        foreach ($cursos as $c) {
            $uid = 'oficio-' . (int) $o['id'] . '-' . strtolower((string) $c['clave']);
            foreach ((array) ($c['sesiones'] ?? []) as $i => [$f, $de, $a]) {
                $evento($uid . '-' . $i, ['DTSTART:' . $utc($f, $de), 'DTEND:' . $utc($f, $a)], (string) $c['titulo'], $c, '-P1D');
            }
            if (empty($c['sesiones'])) {
                foreach (['inicio' => 'Inicia curso: ', 'fin' => 'Termina curso: '] as $k => $que) {
                    $f = new \DateTimeImmutable((string) $c[$k]);
                    $evento($uid . '-' . $k, ['DTSTART;VALUE=DATE:' . $f->format('Ymd'), 'DTEND;VALUE=DATE:' . $f->modify('+1 day')->format('Ymd')], $que . $c['titulo'], $c, '-PT15H');
                }
            }
        }
        $l[] = 'END:VCALENDAR';
        // Un renglón lleva hasta 75 octetos; lo que sigue va en renglones que empiezan con espacio.
        return implode("\r\n", array_map(static function (string $x): string {
            $r = '';
            while (strlen($x) > 73) {
                $parte = mb_strcut($x, 0, 73, 'UTF-8');
                $r .= $parte . "\r\n ";
                $x = substr($x, strlen($parte));
            }
            return $r . $x;
        }, $l)) . "\r\n";
    }

    /** Fechas de los cursos que eligió la persona, para su calendario de Traza FI. @return array<int,array{inicio:string,titulo:string,lugar:string,descripcion:string,enlace:string}> */
    public static function agenda(int $usuarioId, string $desde, string $hasta): array
    {
        $ficha = (int) Database::valor('SELECT id FROM profesores WHERE usuario_id = ? LIMIT 1', [$usuarioId]);
        $r = [];
        foreach (self::vigentes() as [$o, $claves]) {
            $d = self::destinatario($o);
            if ((int) ($d['usuario_id'] ?? 0) !== $usuarioId && (!$ficha || (int) ($d['profesor_id'] ?? 0) !== $ficha)) {
                continue;
            }
            foreach (array_intersect_key(self::de($o), array_flip($claves)) as $c) {
                $fechas = array_map(static fn(array $s): array => [$s[0] . ' ' . $s[1] . ':00', ''], (array) ($c['sesiones'] ?? []))
                    ?: [[$c['inicio'] . ' 00:00:00', 'Inicia: '], [$c['fin'] . ' 00:00:00', 'Termina: ']];
                foreach ($fechas as [$f, $que]) {
                    if (substr($f, 0, 10) >= $desde && substr($f, 0, 10) <= $hasta) {
                        $r[] = ['inicio' => $f, 'titulo' => $que . $c['titulo'], 'lugar' => (string) $c['modalidad'], 'descripcion' => self::detalle($c), 'enlace' => 'oficios/confirmar/' . basename(Confirmacion::enlace((int) $o['id']))];
                    }
                }
            }
        }
        return $r;
    }

    // ------------------------------------------------------------------ recordatorios

    private static function destinatario(array $o): array
    {
        return (json_decode((string) $o['destinatarios'], true) ?: [])[0] ?? [];
    }

    /** Oficios firmados con cursos elegidos. @return array<int,array{0:array,1:string[]}> */
    private static function vigentes(): array
    {
        $os = Database::todas("SELECT id, serie, plantilla, datos, numero_texto, fecha, destinatarios FROM ofs_oficios o WHERE plantilla = ? AND estado = 'firmado'
            AND EXISTS (SELECT 1 FROM ofs_historial h WHERE h.oficio_id = o.id AND h.accion = 'cursos')", [Lote::PLANTILLA]);
        $e = self::elegidos(array_map('intval', array_column($os, 'id')));
        return array_map(static fn(array $o): array => [$o, $e[(int) $o['id']] ?? []], $os);
    }

    /** Sin cron: lo dispara el uso del sitio, una vez al día desde las 8:00, después de responder. En vacaciones no sale nada. */
    public static function revisar(): void
    {
        if ((int) date('G') < 8 || (int) ($_SESSION['_oficios_cursos_en'] ?? 0) > time() - self::REVISAR_CADA) {
            return;
        }
        $_SESSION['_oficios_cursos_en'] = time();
        try {
            $toca = !CalendarioEscolar::enVacaciones() && AccessControl::internal(static function (): bool {
                $hoy = date('Y-m-d');
                if (Database::valor('SELECT valor FROM ajustes WHERE clave = ?', [self::AJUSTE]) === $hoy) {
                    return false;
                }
                // Solo una visita se queda con la revisión del día.
                $st = Database::pdo()->prepare("INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, 'Último día en que se revisaron los recordatorios de cursos') ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
                $st->execute([self::AJUSTE, $hoy]);
                return $st->rowCount() > 0;
            });
            if ($toca) {
                Despues::agregar(static fn() => AccessControl::internal(static fn() => self::recordar()));
            }
        } catch (\Throwable $e) {
            error_log('Recordatorios de cursos: ' . $e->getMessage());
        }
    }

    /**
     * Recuerda a cada quien los cursos que eligió y están por iniciar: notificación en Traza FI y, a quien no tiene cuenta activa (no la vería), también correo.
     * Un solo aviso por persona aunque inicien varios. Lo que no alcance a salir queda para la siguiente visita; lo que falle, para el día siguiente.
     *
     * @return array{personas:int,correos:int,fallas:int}
     */
    public static function recordar(?string $hoy = null, ?callable $correo = null): array
    {
        $hoy ??= date('Y-m-d');
        $tope = date('Y-m-d', strtotime($hoy . ' +' . self::DIAS_ANTES . ' days'));
        $r = ['personas' => 0, 'correos' => 0, 'fallas' => 0];
        $limite = time() + 100;
        $vigentes = self::vigentes();
        $ya = [];
        foreach (self::historial(array_map(static fn(array $v): int => (int) $v[0]['id'], $vigentes), 'recordado') as $h) {
            $ya[$h['oficio_id'] . '|' . $h['nota']] = true;
        }
        foreach ($vigentes as [$o, $claves]) {
            $id = (int) $o['id'];
            $tocan = array_filter(array_intersect_key(self::de($o), array_flip($claves)),
                static fn(array $c): bool => $c['inicio'] >= $hoy && $c['inicio'] <= $tope && !isset($ya[$id . '|' . $c['clave']]));
            if (!$tocan) {
                continue;
            }
            if (time() > $limite || $r['fallas'] >= 5) {
                if ($r['fallas'] < 5) {
                    Database::ejecutar("UPDATE ajustes SET valor = '' WHERE clave = ?", [self::AJUSTE]);
                }
                break;
            }
            $d = self::destinatario($o);
            $cuenta = (string) Database::valor('SELECT email FROM usuarios WHERE activo = 1 AND (id = ? OR id = (SELECT usuario_id FROM profesores WHERE id = ?)) ORDER BY id = ? DESC LIMIT 1',
                [(int) ($d['usuario_id'] ?? 0), (int) ($d['profesor_id'] ?? 0), (int) ($d['usuario_id'] ?? 0)]);
            $a = $cuenta !== '' ? $cuenta : Destinatarios::correoDe($d);
            if ($cuenta === '' && $a !== '') {
                $cuenta = (string) Database::valor('SELECT email FROM usuarios WHERE activo = 1 AND email = ?', [$a]);
            }
            [$titulo, $texto] = self::mensaje($o, $tocan);
            $enlace = Confirmacion::enlace($id);
            $ok = $a !== '' && Notificaciones::crear($a, $titulo, $texto, $enlace, 'oficios') > 0;
            if ($ok && $cuenta === '') {
                try {
                    $ok = $correo ? $correo($a, $titulo, $texto) : (new HostingerMailer())->enviarCompleto([$a], $titulo, $texto . "\n\nVer o cambiar mis cursos: " . $enlace . "\n\nSubdirección Académica\nFacultad de Ingeniería, UAEMéx", '', []);
                } catch (\Throwable $e) {
                    error_log('Recordatorios de cursos (correo): ' . $e->getMessage());
                    $ok = false;
                }
                $r['correos'] += (int) $ok;
            }
            if (!$ok) {
                $r['fallas']++;
                continue;
            }
            foreach (array_keys($tocan) as $k) {
                OficiosSub::anotar($id, 'recordado', (string) $k);
            }
            $r['personas']++;
        }
        if ($r['personas'] || $r['fallas']) {
            Audit::record('oficios_sub', $r['fallas'] ? 'error' : 'correcto', 'Recordatorio de cursos: ' . $r['personas'] . ' persona(s), ' . $r['correos'] . ' por correo, ' . $r['fallas'] . ' falla(s)');
        }
        return $r;
    }

    /** @return array{0:string,1:string} */
    private static function mensaje(array $o, array $cursos): array
    {
        $l = array_map(static fn(array $c): string => '- ' . $c['titulo'] . ': inicia el ' . self::fecha((string) $c['inicio']) . '. ' . $c['modalidad'] . (($c['horario'] ?? '') !== '' ? ', ' . mb_strtolower(mb_substr((string) $c['horario'], 0, 1)) . mb_substr((string) $c['horario'], 1) : '') . '.', array_values($cursos));
        $n = count($cursos);
        return [$n === 1 ? 'Recordatorio: su curso inicia el ' . self::fecha((string) reset($cursos)['inicio']) : 'Recordatorio: ' . $n . ' de sus cursos están por iniciar',
            ($n === 1 ? 'Está por iniciar el curso que eligió' : 'Están por iniciar los cursos que eligió') . ' del oficio ' . $o['numero_texto'] . ":\n\n" . implode("\n", $l)
            . (self::inscripcion($o) !== '' ? "\n\nSi aún no se inscribe, hágalo cuanto antes, porque los lugares se asignan por orden de inscripción: " . self::inscripcion($o) : '')];
    }
}

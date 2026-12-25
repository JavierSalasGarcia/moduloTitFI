<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\CalendarioEscolar;
use App\Core\Cifrado;
use App\Core\Database;
use App\Modules\Notificaciones\Notificaciones;
use InvalidArgumentException;

/**
 * «Mis clases» (docs/MIS_CLASES.md): horario del grupo, temas del programa de estudios, planeación patrón por semanas,
 * su traslado al calendario escolar, exámenes con fecha y hora, tema visto en cada sesión y planeado contra ejecutado.
 */
final class Clases
{
    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado'];
    public const EXAMENES = ['parcial1' => 'Primer parcial', 'parcial2' => 'Segundo parcial', 'ordinario' => 'Examen ordinario',
        'extraordinario' => 'Examen extraordinario', 'titulo' => 'Examen a título de suficiencia'];
    /** Los que fija el profesor; los demás los carga la Subdirección Académica. */
    public const PARCIALES = ['parcial1', 'parcial2'];
    /** Cada grupo decide cuántos parciales aplica (gru_grupos.parciales); dos por omisión. */
    public const MAX_PARCIALES = 6;

    /** Tipos de parcial del grupo: parcial1 … parcialN. @return string[] */
    public static function parciales(array $g): array
    {
        return array_map(static fn(int $i): string => 'parcial' . $i, range(1, max(1, min(self::MAX_PARCIALES, (int) ($g['parciales'] ?? 2)))));
    }

    /** «Primer parcial», «Tercer parcial», «Examen ordinario»… */
    public static function nombreExamen(string $tipo): string
    {
        return preg_match('/^parcial([1-6])$/D', $tipo, $m) ? ['Primer', 'Segundo', 'Tercer', 'Cuarto', 'Quinto', 'Sexto'][(int) $m[1] - 1] . ' parcial' : (self::EXAMENES[$tipo] ?? 'Examen');
    }

    /**
     * Días que el calendario escolar marca para un parcial del grupo: el primer periodo oficial es del primer parcial y el último,
     * del último; los parciales intermedios no tienen periodo oficial. @return string[]
     */
    public static function periodoOficial(array $g, string $tipo): array
    {
        $tipos = self::parciales($g);
        $i = array_search($tipo, $tipos, true);
        $oficial = CalendarioEscolar::periodoDeClases((string) $g['periodo']) ?? [];
        return $i === 0 ? ($oficial['parcial1'] ?? []) : ($i === count($tipos) - 1 ? ($oficial['parcial2'] ?? []) : []);
    }
    public const ACTIVIDADES = ['clase' => 'Clase', 'examen' => 'Examen', 'revision' => 'Revisión de examen', 'sin_clase' => 'No hubo clase'];
    /** Semanas de tema que admite una planeación patrón; la de la Facultad usa 13 (15 semanas menos las dos de parcial). */
    public const SEMANAS = 18;
    public const SEMANAS_BASE = 13;
    private const CTX_CALIFICACION = 'cls_calificaciones.calificacion';

    // ------------------------------------------------------------------ catálogo de asignaturas y temas

    /** Planes de estudio vigentes con sus asignaturas, para elegir carrera → plan → asignatura. @return array<int,array{id:int,siglas:string,programa:string,anio:int,vigente:int,asignaturas:array}> */
    public static function planes(): array
    {
        $r = [];
        foreach (Database::todas('SELECT p.id, pr.siglas, pr.nombre AS programa, p.anio, p.vigente FROM plan_estudios p JOIN programas pr ON pr.id = p.programa_id WHERE p.vigente = 1 ORDER BY pr.nombre, p.anio DESC') as $p) {
            $r[(int) $p['id']] = ['id' => (int) $p['id'], 'siglas' => (string) $p['siglas'], 'programa' => (string) $p['programa'], 'anio' => (int) $p['anio'], 'vigente' => (int) $p['vigente'], 'asignaturas' => []];
        }
        foreach (Database::todas('SELECT a.id, a.plan_id, a.nombre, a.periodo, (SELECT COUNT(*) FROM cls_temas t WHERE t.asignatura_id = a.id) AS temas FROM plan_asignaturas a ORDER BY a.nombre') as $a) {
            if (isset($r[(int) $a['plan_id']])) {
                $r[(int) $a['plan_id']]['asignaturas'][] = ['id' => (int) $a['id'], 'nombre' => (string) $a['nombre'], 'periodo' => (int) $a['periodo'], 'temas' => (int) $a['temas']];
            }
        }
        return array_values($r);
    }

    public static function asignatura(int $id): ?array
    {
        return $id > 0 ? Database::una('SELECT a.id, a.nombre, a.periodo, p.anio, pr.siglas, pr.nombre AS programa FROM plan_asignaturas a JOIN plan_estudios p ON p.id = a.plan_id JOIN programas pr ON pr.id = p.programa_id WHERE a.id = ?', [$id]) : null;
    }

    /** Temas del programa en su orden. */
    public static function temas(int $asignaturaId): array
    {
        return $asignaturaId > 0 ? Database::todas('SELECT * FROM cls_temas WHERE asignatura_id = ? ORDER BY orden, id', [$asignaturaId]) : [];
    }

    /**
     * Un grupo que todavía no tiene asignatura se liga solo cuando su nombre y su carrera coinciden con una sola asignatura de los planes
     * vigentes: el profesor ya la eligió al abrir el grupo y no se le vuelve a preguntar. @return int id de la asignatura, o 0
     */
    public static function vincularPorNombre(array $g): int
    {
        $r = Database::todas('SELECT a.id FROM plan_asignaturas a JOIN plan_estudios p ON p.id = a.plan_id AND p.vigente = 1 JOIN programas pr ON pr.id = p.programa_id
            WHERE pr.siglas = ? AND a.nombre = ? ORDER BY p.anio DESC LIMIT 2', [(string) $g['programa'], (string) $g['materia']]);
        if (count($r) !== 1) {
            return 0;
        }
        Database::ejecutar('UPDATE gru_grupos SET asignatura_id = ? WHERE id = ? AND asignatura_id IS NULL', [(int) $r[0]['id'], (int) $g['id']]);
        return (int) $r[0]['id'];
    }

    /** Liga el grupo con la asignatura del plan de estudios: de ahí salen sus temas y su planeación. */
    public static function vincular(array $g, int $asignaturaId): void
    {
        if (!self::asignatura($asignaturaId)) {
            throw new InvalidArgumentException('Elige la carrera, el plan y la asignatura de la lista.');
        }
        Database::ejecutar('UPDATE gru_grupos SET asignatura_id = ? WHERE id = ?', [$asignaturaId, $g['id']]);
    }

    // ------------------------------------------------------------------ horario

    public static function horario(int $grupoId): array
    {
        return Database::todas('SELECT * FROM cls_horarios WHERE grupo_id = ? ORDER BY dia, inicio', [$grupoId]);
    }

    /** «Lunes y miércoles 9:00–11:00» para mostrar en una línea. */
    public static function horarioTexto(array $horario): string
    {
        $r = [];
        foreach ($horario as $h) {
            $r[] = self::DIAS[(int) $h['dia']] . ' ' . substr((string) $h['inicio'], 0, 5) . '–' . substr((string) $h['fin'], 0, 5) . ($h['salon'] !== '' ? ' (' . $h['salon'] . ')' : '');
        }
        return implode(' · ', $r);
    }

    /**
     * Reemplaza el horario del grupo. @param array<int,array{dia:mixed,inicio:mixed,fin:mixed,salon?:mixed}> $filas
     */
    public static function guardarHorario(array $g, array $filas): void
    {
        $limpias = [];
        foreach ($filas as $f) {
            $dia = (int) ($f['dia'] ?? 0);
            $ini = substr((string) ($f['inicio'] ?? ''), 0, 5);
            $fin = substr((string) ($f['fin'] ?? ''), 0, 5);
            if ($dia === 0 && $ini === '' && $fin === '') {
                continue;
            }
            $hora = '/^([01]\d|2[0-3]):[0-5]\d$/D';
            if (!isset(self::DIAS[$dia]) || !preg_match($hora, $ini) || !preg_match($hora, $fin) || $fin <= $ini) {
                throw new InvalidArgumentException('Revisa el horario: cada renglón lleva el día, la hora en que empieza y la hora en que termina la clase.');
            }
            $limpias[$dia . '|' . $ini] = [$dia, $ini . ':00', $fin . ':00', mb_substr(trim((string) ($f['salon'] ?? '')), 0, 40)];
        }
        if (count($limpias) > 12) {
            throw new InvalidArgumentException('Un grupo admite hasta 12 clases por semana.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::ejecutar('DELETE FROM cls_horarios WHERE grupo_id = ?', [$g['id']]);
            foreach ($limpias as [$dia, $ini, $fin, $salon]) {
                Database::ejecutar('INSERT INTO cls_horarios (grupo_id, dia, inicio, fin, salon) VALUES (?,?,?,?,?)', [$g['id'], $dia, $ini, $fin, $salon]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ------------------------------------------------------------------ planeación patrón

    /**
     * Planeación patrón de la asignatura para un profesor: la suya si ya la guardó; si no, la de la Facultad; si tampoco hay, un reparto parejo.
     * Las semanas son «semanas de tema» (1, 2, 3…): las de parcial las intercala el calendario escolar de cada semestre.
     * @return array{origen:string,actualizado:?string,temas:array<int,array{semana:int,hasta:int,nota:string}>}
     */
    public static function planeacion(int $asignaturaId, int $profesorId): array
    {
        foreach ([[$profesorId, 'propia'], [0, 'facultad']] as [$pid, $origen]) {
            if ($origen === 'propia' && $pid <= 0) {
                continue;
            }
            $p = Database::una('SELECT * FROM cls_planeaciones WHERE asignatura_id = ? AND profesor_id = ?', [$asignaturaId, $pid]);
            if ($p) {
                $temas = [];
                foreach (Database::todas('SELECT tema_id, semana, hasta, nota FROM cls_planeacion_temas WHERE planeacion_id = ?', [$p['id']]) as $t) {
                    $temas[(int) $t['tema_id']] = ['semana' => (int) $t['semana'], 'hasta' => (int) $t['hasta'], 'nota' => (string) $t['nota']];
                }
                return ['origen' => $origen, 'actualizado' => (string) $p['actualizado_en'], 'temas' => $temas];
            }
        }
        // Sin planeación cargada: los temas se reparten parejo en 13 semanas de tema.
        $ids = array_map('intval', array_column(self::temas($asignaturaId), 'id'));
        $temas = [];
        foreach ($ids as $i => $id) {
            $s = 1 + (int) floor($i * self::SEMANAS_BASE / max(1, count($ids)));
            $temas[$id] = ['semana' => $s, 'hasta' => $s, 'nota' => ''];
        }
        return ['origen' => 'reparto', 'actualizado' => null, 'temas' => $temas];
    }

    /**
     * Guarda la planeación del profesor (o la de la Facultad con $profesorId = 0) sin tocar la de nadie más.
     * $d: 'semana'[tema_id] y 'hasta'[tema_id]. Las observaciones que ya tenía la planeación se conservan; las nuevas se anotan al pasar lista.
     */
    public static function guardarPlaneacion(int $asignaturaId, int $profesorId, array $d): void
    {
        $temas = self::temas($asignaturaId);
        if (!$temas) {
            throw new InvalidArgumentException('Esta asignatura todavía no tiene temas cargados.');
        }
        $sem = static fn(mixed $v, int $defecto): int => ($n = (int) $v) >= 1 && $n <= self::SEMANAS ? $n : $defecto;
        $previas = self::planeacion($asignaturaId, $profesorId)['temas'];
        $filas = [];
        foreach ($temas as $t) {
            $id = (int) $t['id'];
            $s = $sem($d['semana'][$id] ?? 0, 0);
            if ($s === 0) {
                throw new InvalidArgumentException('Escribe la semana (de la 1 a la ' . self::SEMANAS . ') del tema ' . $t['clave'] . ' «' . $t['titulo'] . '».');
            }
            $filas[] = [$id, $s, max($s, $sem($d['hasta'][$id] ?? 0, $s)), (string) ($previas[$id]['nota'] ?? '')];
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pid = Database::valor('SELECT id FROM cls_planeaciones WHERE asignatura_id = ? AND profesor_id = ?', [$asignaturaId, $profesorId]);
            if ($pid) {
                Database::ejecutar('UPDATE cls_planeaciones SET actualizado_en = NOW() WHERE id = ?', [$pid]);
                Database::ejecutar('DELETE FROM cls_planeacion_temas WHERE planeacion_id = ?', [$pid]);
            } else {
                Database::ejecutar('INSERT INTO cls_planeaciones (asignatura_id, profesor_id) VALUES (?,?)', [$asignaturaId, $profesorId]);
                $pid = Database::valor('SELECT id FROM cls_planeaciones WHERE asignatura_id = ? AND profesor_id = ?', [$asignaturaId, $profesorId]);
            }
            foreach ($filas as [$id, $s, $h, $nota]) {
                Database::ejecutar('INSERT INTO cls_planeacion_temas (planeacion_id, tema_id, semana, hasta, nota) VALUES (?,?,?,?,?)', [$pid, $id, $s, $h, $nota]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** El profesor descarta su planeación y vuelve a la de la Facultad. */
    public static function restaurar(int $asignaturaId, int $profesorId): void
    {
        if ($profesorId > 0) {
            Database::ejecutar('DELETE FROM cls_planeaciones WHERE asignatura_id = ? AND profesor_id = ?', [$asignaturaId, $profesorId]);
        }
    }

    // ------------------------------------------------------------------ calendario del grupo

    /**
     * Semanas reales de clase del semestre del grupo, sin días festivos ni vacaciones. Con horario, cada semana trae sus clases.
     * @return array<int,array{n:int,lunes:string,fin:string,sesiones:array<int,array{fecha:string,inicio:string,fin:string,salon:string}>}>
     */
    public static function semanas(array $g): array
    {
        $p = CalendarioEscolar::periodoDeClases((string) $g['periodo']);
        if ($p === null) {
            return [];
        }
        $h = [];
        foreach (self::horario((int) $g['id']) as $f) {
            $h[(int) $f['dia']][] = $f;
        }
        $libres = CalendarioEscolar::sinLabores();
        $r = [];
        $n = 0;
        $fin = new \DateTimeImmutable($p['fin']);
        for ($lunes = (new \DateTimeImmutable($p['inicio']))->modify('monday this week'); $lunes <= $fin; $lunes = $lunes->modify('+7 days')) {
            $ses = [];
            $habiles = [];
            for ($d = 1; $d <= 6; $d++) {
                $f = $lunes->modify('+' . ($d - 1) . ' days')->format('Y-m-d');
                if ($f < $p['inicio'] || $f > $p['fin'] || isset($libres[$f])) {
                    continue;
                }
                if ($d <= 5) {
                    $habiles[] = $f;
                }
                foreach ($h[$d] ?? [] as $x) {
                    $ses[] = ['fecha' => $f, 'inicio' => substr((string) $x['inicio'], 0, 5), 'fin' => substr((string) $x['fin'], 0, 5), 'salon' => (string) $x['salon']];
                }
            }
            if ($h ? !$ses : !$habiles) {
                continue;   // semana sin clases: vacaciones o puros días inhábiles
            }
            $n++;
            $r[$n] = ['n' => $n, 'lunes' => $ses[0]['fecha'] ?? $habiles[0], 'fin' => $ses ? $ses[count($ses) - 1]['fecha'] : $habiles[count($habiles) - 1], 'sesiones' => $ses];
        }
        return $r;
    }

    /** Número de semana real de clases que contiene la fecha. */
    public static function semanaDe(array $semanas, string $fecha): ?int
    {
        $ultima = null;
        foreach ($semanas as $n => $s) {
            if ($fecha < $s['lunes']) {
                break;
            }
            $ultima = $n;
        }
        return $ultima;
    }

    /**
     * Cómo cae la planeación en el semestre del grupo: los parciales van en el periodo oficial del calendario escolar (en la fecha
     * que fijó el profesor o, mientras no la fije, en la primera clase del grupo dentro del periodo) y las semanas de tema ocupan,
     * en orden, las demás semanas de clase.
     * @return array{semanas:array,parciales:array<string,array{fecha:?string,hora:?string,salon:string,fijado:bool,semana:?int,periodo:string[]}>,tema:array<int,int>,real:array<int,int>}
     */
    public static function mapa(array $g): array
    {
        $sem = self::semanas($g);
        $fijados = array_column(Database::todas('SELECT * FROM cls_examenes WHERE grupo_id = ?', [$g['id']]), null, 'tipo');
        $par = [];
        $ocupadas = [];
        $tipos = self::parciales($g);
        foreach ($tipos as $i => $tipo) {
            $dias = self::periodoOficial($g, $tipo);
            $x = $fijados[$tipo] ?? null;
            $p = ['fecha' => null, 'hora' => null, 'salon' => '', 'fijado' => false, 'semana' => null, 'periodo' => $dias];
            if ($x) {
                $p = ['fecha' => (string) $x['fecha'], 'hora' => substr((string) $x['hora'], 0, 5), 'salon' => (string) $x['salon'], 'fijado' => true] + $p;
            } else {
                foreach ($sem as $s) {
                    foreach ($s['sesiones'] as $c) {
                        if (in_array($c['fecha'], $dias, true)) {
                            $p['fecha'] = $c['fecha'];
                            $p['hora'] = $c['inicio'];
                            break 2;
                        }
                    }
                }
                $p['fecha'] ??= $dias[0] ?? null;   // sin horario: al menos la semana en que empieza el periodo oficial
                if ($p['fecha'] === null && $sem) {   // sin periodo oficial: a intervalos iguales en el semestre
                    $s = $sem[max(1, min(count($sem), (int) round(($i + 1) * count($sem) / count($tipos))))];
                    $p['fecha'] = $s['sesiones'][0]['fecha'] ?? $s['lunes'];
                    $p['hora'] = $s['sesiones'][0]['inicio'] ?? null;
                }
            }
            $p['semana'] = $p['fecha'] !== null ? self::semanaDe($sem, $p['fecha']) : null;
            if ($p['semana'] !== null) {
                $ocupadas[$p['semana']] = true;
            }
            $par[$tipo] = $p;
        }
        $tema = $real = [];
        $k = 0;
        foreach (array_keys($sem) as $n) {
            if (!isset($ocupadas[$n])) {
                $tema[++$k] = $n;
                $real[$n] = $k;
            }
        }
        return ['semanas' => $sem, 'parciales' => $par, 'tema' => $tema, 'real' => $real];
    }

    /** «3 al 7 de febrero», «28 de febrero al 4 de marzo» o «3 de febrero». */
    public static function rango(string $desde, string $hasta): string
    {
        $a = new \DateTimeImmutable($desde);
        $b = new \DateTimeImmutable($hasta);
        $mes = static fn(\DateTimeImmutable $d): string => CalendarioEscolar::mes($d->format('Y-m'), false);
        if ($desde === $hasta) {
            return (int) $a->format('j') . ' de ' . $mes($a);
        }
        return $a->format('Y-m') === $b->format('Y-m')
            ? (int) $a->format('j') . ' al ' . (int) $b->format('j') . ' de ' . $mes($b)
            : (int) $a->format('j') . ' de ' . $mes($a) . ' al ' . (int) $b->format('j') . ' de ' . $mes($b);
    }

    /** «Mié 7 de abril, 09:00 h». */
    public static function momento(string $fecha, ?string $hora): string
    {
        $f = new \DateTimeImmutable($fecha);
        return mb_substr(self::DIAS[(int) $f->format('N')] ?? 'Domingo', 0, 3) . ' ' . (int) $f->format('j') . ' de ' . CalendarioEscolar::mes($f->format('Y-m'), false)
            . ($hora !== null && $hora !== '' ? ', ' . substr($hora, 0, 5) . ' h' : '');
    }

    /**
     * La planeación puesta sobre el calendario del semestre del grupo: una fila por semana de clase con sus fechas, sus temas y,
     * si toca, el parcial. Es lo que ven el profesor y sus alumnos. Las filas sin fechas son temas que ya no caben en el semestre.
     * @return array{filas:array<int,array{n:?int,fechas:string,temas:array,examen:?string}>,planeacion:array,mapa:array,examenes:array}
     */
    public static function programa(array $g): array
    {
        $aid = (int) ($g['asignatura_id'] ?? 0);
        $mapa = self::mapa($g);
        $sem = $mapa['semanas'];
        $plan = self::planeacion($aid, (int) $g['profesor_id']);
        $filas = [];
        foreach ($sem as $n => $s) {
            $filas[$n] = ['n' => $n, 'fechas' => self::rango($s['lunes'], $s['fin']), 'temas' => [], 'examen' => null];
        }
        foreach ($mapa['parciales'] as $tipo => $p) {
            if ($p['semana'] !== null) {
                $filas[$p['semana']]['examen'] = $tipo;
            }
        }
        foreach (self::temas($aid) as $t) {
            $p = $plan['temas'][(int) $t['id']] ?? null;
            if ($p === null) {
                continue;
            }
            for ($k = $p['semana']; $k <= $p['hasta']; $k++) {
                $n = $mapa['tema'][$k] ?? 1000 + $k;
                $filas[$n] ??= ['n' => null, 'fechas' => '', 'temas' => [], 'examen' => null];
                $filas[$n]['temas'][] = $t + ['nota' => $p['nota']];
            }
        }
        ksort($filas);
        return ['filas' => $filas, 'planeacion' => $plan, 'mapa' => $mapa, 'examenes' => self::examenes($g)];
    }

    // ------------------------------------------------------------------ exámenes

    /**
     * Exámenes del grupo con fecha y hora: los parciales que fijó el profesor y los que la Subdirección Académica cargó para la asignatura.
     * @return array<string,array{fecha:string,hora:string,salon:string}> tipo => examen
     */
    public static function examenes(array $g): array
    {
        $r = array_column(Database::todas('SELECT tipo, fecha, hora, salon FROM cls_examenes WHERE grupo_id = ?', [$g['id']]), null, 'tipo');
        if ((int) ($g['asignatura_id'] ?? 0) > 0) {
            $r += array_column(Database::todas('SELECT tipo, fecha, hora, salon FROM cls_examenes_asignatura WHERE periodo = ? AND asignatura_id = ?', [$g['periodo'], $g['asignatura_id']]), null, 'tipo');
        }
        return $r;
    }

    /**
     * Clases del grupo en las que se puede aplicar el parcial: las que caen en el periodo oficial del calendario escolar
     * (todas las del semestre si el calendario no lo trae). @return array<string,string> «AAAA-MM-DD|HH:MM» => texto
     */
    public static function clasesParaExamen(array $g, string $tipo): array
    {
        $dias = (CalendarioEscolar::periodoDeClases((string) $g['periodo']) ?? [])[$tipo] ?? [];
        $r = [];
        foreach (self::semanas($g) as $s) {
            foreach ($s['sesiones'] as $x) {
                if (!$dias || in_array($x['fecha'], $dias, true)) {
                    $r[$x['fecha'] . '|' . $x['inicio']] = self::momento($x['fecha'], $x['inicio']) . ' a ' . $x['fin'] . ' h';
                }
            }
        }
        return $r;
    }

    /**
     * El profesor fija o cambia un parcial y sus alumnos reciben el aviso dentro de Traza. Debe caer en una clase del grupo
     * dentro del periodo oficial. @return bool si hubo cambio (y por tanto aviso)
     */
    public static function fijarParcial(array $g, string $tipo, string $fecha, string $hora, string $salon = ''): bool
    {
        $hora = substr($hora, 0, 5);
        $sem = self::semanas($g);
        if (!in_array($tipo, self::parciales($g), true) || (self::clasesDelGrupo($g)[$fecha] ?? null) !== $hora || $fecha <= (string) (reset($sem)['fin'] ?? '')) {
            throw new InvalidArgumentException('El parcial se aplica en una clase del grupo, después de la primera semana de clases: elige el día. Si no aparece ninguno, revisa primero el horario.');
        }
        return self::ponerParcial($g, $tipo, $fecha, $hora, $salon);
    }

    /** Días de clase del grupo en el semestre con la hora en que empieza la clase. @return array<string,string> fecha => HH:MM */
    public static function clasesDelGrupo(array $g): array
    {
        $r = [];
        foreach (self::semanas($g) as $s) {
            foreach ($s['sesiones'] as $x) {
                $r[$x['fecha']] ??= $x['inicio'];
            }
        }
        return $r;
    }

    /**
     * Guarda cuántos parciales aplica el grupo y el día de cada uno (la hora es la de la clase de ese día). Solo cambia, y avisa a los
     * alumnos, los que se movieron. @param array<string,string> $fechas tipo => AAAA-MM-DD @return int parciales que cambiaron de fecha
     */
    public static function guardarParciales(array $g, int $n, array $fechas): int
    {
        $n = max(1, min(self::MAX_PARCIALES, $n));
        $otros = $n !== count(self::parciales($g));   // al cambiar el número, todos quedan con fecha propia
        Database::ejecutar('UPDATE gru_grupos SET parciales = ? WHERE id = ?', [$n, $g['id']]);
        $g['parciales'] = $n;
        $tipos = self::parciales($g);
        Database::ejecutar('DELETE FROM cls_examenes WHERE grupo_id = ? AND tipo NOT IN (' . implode(',', array_fill(0, count($tipos), '?')) . ')', array_merge([$g['id']], $tipos));
        $clases = self::clasesDelGrupo($g);
        $mapa = self::mapa($g);
        $cambios = 0;
        foreach ($tipos as $tipo) {
            $f = (string) ($fechas[$tipo] ?? '');
            $p = $mapa['parciales'][$tipo];
            if (!isset($clases[$f]) || $f <= (string) (reset($mapa['semanas'])['fin'] ?? '') || ($p['fecha'] === $f && ($p['fijado'] ? $p['hora'] === $clases[$f] : !$otros))) {
                continue;   // no es un día de clase, o quedó donde estaba
            }
            $cambios += self::ponerParcial($g, $tipo, $f, $clases[$f], (string) $p['salon']) ? 1 : 0;
        }
        return $cambios;
    }

    private static function ponerParcial(array $g, string $tipo, string $fecha, string $hora, string $salon): bool
    {
        $salon = mb_substr(trim($salon), 0, 60);
        $antes = Database::una('SELECT * FROM cls_examenes WHERE grupo_id = ? AND tipo = ?', [$g['id'], $tipo]);
        if ($antes && $antes['fecha'] === $fecha && substr((string) $antes['hora'], 0, 5) === $hora && $antes['salon'] === $salon) {
            return false;
        }
        Database::ejecutar('INSERT INTO cls_examenes (grupo_id, tipo, fecha, hora, salon, actualizado_por) VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE fecha = VALUES(fecha), hora = VALUES(hora), salon = VALUES(salon), actualizado_por = VALUES(actualizado_por), actualizado_en = NOW()',
            [$g['id'], $tipo, $fecha, $hora . ':00', $salon, Auth::id()]);
        self::avisarExamen([$g], $tipo, $fecha, $hora, $salon, $antes ?: null);
        return true;
    }

    /**
     * La Subdirección Académica carga el ordinario, el extraordinario o el título de una asignatura: la misma fecha y hora para todos
     * sus grupos del semestre, que reciben el aviso dentro de Traza. @return bool si hubo cambio
     */
    public static function fijarExamenAsignatura(string $periodo, int $asignaturaId, string $tipo, string $fecha, string $hora, string $salon = ''): bool
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        $hora = substr($hora, 0, 5);
        if (!isset(self::EXAMENES[$tipo]) || in_array($tipo, self::PARCIALES, true) || !self::asignatura($asignaturaId) || !preg_match('/^20\d{2}-[AB]$/D', $periodo)
            || !$f || $f->format('Y-m-d') !== $fecha || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $hora)) {
            throw new InvalidArgumentException('Indica la asignatura, el tipo de examen, la fecha y la hora.');
        }
        $salon = mb_substr(trim($salon), 0, 60);
        $antes = Database::una('SELECT * FROM cls_examenes_asignatura WHERE periodo = ? AND asignatura_id = ? AND tipo = ?', [$periodo, $asignaturaId, $tipo]);
        if ($antes && $antes['fecha'] === $fecha && substr((string) $antes['hora'], 0, 5) === $hora && $antes['salon'] === $salon) {
            return false;
        }
        Database::ejecutar('INSERT INTO cls_examenes_asignatura (periodo, asignatura_id, tipo, fecha, hora, salon, actualizado_por) VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE fecha = VALUES(fecha), hora = VALUES(hora), salon = VALUES(salon), actualizado_por = VALUES(actualizado_por), actualizado_en = NOW()',
            [$periodo, $asignaturaId, $tipo, $fecha, $hora . ':00', $salon, Auth::id()]);
        $grupos = Database::todas('SELECT g.*, u.nombre AS profesor, u.email AS profesor_email FROM gru_grupos g JOIN usuarios u ON u.id = g.profesor_id WHERE g.periodo = ? AND g.asignatura_id = ? AND g.activo = 1', [$periodo, $asignaturaId]);
        self::avisarExamen($grupos, $tipo, $fecha, $hora, $salon, $antes ?: null);
        return true;
    }

    /** Aviso dentro de Traza a los alumnos de los grupos (y al profesor cuando la fecha la puso alguien más). */
    private static function avisarExamen(array $grupos, string $tipo, string $fecha, string $hora, string $salon, ?array $antes): void
    {
        foreach ($grupos as $g) {
            $titulo = ($antes ? 'Cambió la fecha: ' : 'Fecha de examen: ') . mb_strtolower(self::nombreExamen($tipo)) . ' de ' . $g['materia'];
            $cuerpo = self::nombreExamen($tipo) . ' de ' . $g['materia'] . ', grupo ' . $g['grupo'] . ': ' . self::momento($fecha, $hora) . ($salon !== '' ? ', ' . $salon : '') . '.'
                . ($antes ? ' Antes estaba para ' . self::momento((string) $antes['fecha'], (string) $antes['hora']) . '.' : '');
            foreach (Grupos::alumnos((int) $g['id']) as $a) {
                Notificaciones::crear((string) $a['email'], $titulo, $cuerpo, 'acuerdos-evaluacion/materia/' . (int) $g['id'] . '#examenes', 'grupos');
            }
            if ((int) $g['profesor_id'] !== Auth::id()) {
                Notificaciones::crear((string) $g['profesor_email'], $titulo, $cuerpo, 'clases/' . (int) $g['id'] . '/planeacion#examenes', 'grupos');
            }
        }
    }

    /** Exámenes de las materias de un alumno o de los grupos de un profesor entre dos fechas, para «Mi Calendario». */
    public static function examenesDe(int $usuarioId, bool $alumno, string $desde, string $hasta): array
    {
        $mio = $alumno ? "EXISTS (SELECT 1 FROM gru_alumnos a WHERE a.grupo_id = g.id AND a.usuario_id = ? AND a.estado = 'aceptado')" : 'g.profesor_id = ?';
        return Database::todas("SELECT g.id AS grupo_id, x.tipo, x.fecha, x.hora, x.salon, g.materia, g.grupo FROM cls_examenes x JOIN gru_grupos g ON g.id = x.grupo_id AND g.activo = 1 WHERE x.fecha BETWEEN ? AND ? AND $mio
            UNION ALL
            SELECT g.id AS grupo_id, x.tipo, x.fecha, x.hora, x.salon, g.materia, g.grupo FROM cls_examenes_asignatura x JOIN gru_grupos g ON g.asignatura_id = x.asignatura_id AND g.periodo = x.periodo AND g.activo = 1 WHERE x.fecha BETWEEN ? AND ? AND $mio
            ORDER BY fecha, hora", [$desde, $hasta, $usuarioId, $desde, $hasta, $usuarioId]);
    }

    // ------------------------------------------------------------------ tema visto en cada sesión

    /** Temas que la planeación marca para la semana de esa fecha. @return int[] ids */
    public static function temasPlaneados(array $g, string $fecha): array
    {
        $mapa = self::mapa($g);
        $k = $mapa['real'][self::semanaDe($mapa['semanas'], $fecha) ?? 0] ?? null;
        $r = [];
        foreach (self::planeacion((int) ($g['asignatura_id'] ?? 0), (int) $g['profesor_id'])['temas'] as $id => $p) {
            if ($k !== null && $k >= $p['semana'] && $k <= $p['hasta']) {
                $r[] = $id;
            }
        }
        return $r;
    }

    /** Lo que el profesor confirmó de la sesión. @return array{actividad:?string,temas:int[]} */
    public static function vistoEn(array $s): array
    {
        return ['actividad' => $s['actividad'] ?? null, 'temas' => array_map('intval', array_column(Database::todas('SELECT tema_id FROM cls_sesion_temas WHERE sesion_id = ?', [$s['id']]), 'tema_id'))];
    }

    /** El profesor confirma qué se hizo en la sesión: los temas se eligen de la lista del programa, no se escriben. */
    public static function confirmarSesion(array $g, array $s, string $actividad, array $temaIds, string $nota = ''): void
    {
        if (!isset(self::ACTIVIDADES[$actividad])) {
            throw new InvalidArgumentException('Indica qué se hizo en la sesión.');
        }
        $temas = self::temas((int) ($g['asignatura_id'] ?? 0));
        $validos = array_map('intval', array_column($temas, 'id'));
        $ids = $actividad === 'clase' ? array_values(array_intersect(array_unique(array_map('intval', $temaIds)), $validos)) : [];
        if ($actividad === 'clase' && $validos && !$ids) {
            throw new InvalidArgumentException('Marca el tema que viste en la clase.');
        }
        $titulos = [];
        foreach ($temas as $t) {
            if (in_array((int) $t['id'], $ids, true)) {
                $titulos[] = $t['clave'] . ' ' . $t['titulo'];
            }
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::ejecutar('UPDATE gru_sesiones SET actividad = ?, tema = ?, nota = ? WHERE id = ?', [$actividad, mb_substr($actividad === 'clase' ? implode('; ', $titulos) : self::ACTIVIDADES[$actividad], 0, 160),
                mb_substr(trim(preg_replace('/\s+/u', ' ', $nota) ?? ''), 0, 300), $s['id']]);
            Database::ejecutar('DELETE FROM cls_sesion_temas WHERE sesion_id = ?', [$s['id']]);
            foreach ($ids as $id) {
                Database::ejecutar('INSERT INTO cls_sesion_temas (sesion_id, tema_id) VALUES (?, ?)', [$s['id'], $id]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Planeado contra ejecutado, tema por tema. Resultado: «a tiempo», «adelantado», «atrasado», «pendiente» (aún no toca) o «no visto».
     * @return array{temas:array<int,array>,sesiones:array{total:int,clase:int,examen:int,revision:int,sin_clase:int,sin_confirmar:int}}
     */
    public static function reporte(array $g): array
    {
        $aid = (int) ($g['asignatura_id'] ?? 0);
        $mapa = self::mapa($g);
        $sem = $mapa['semanas'];
        $plan = self::planeacion($aid, (int) $g['profesor_id']);
        $vistos = [];
        $notas = [];   // anotaciones que el profesor escribió al pasar lista, por tema
        foreach (Database::todas('SELECT st.tema_id, s.fecha, s.nota FROM cls_sesion_temas st JOIN gru_sesiones s ON s.id = st.sesion_id WHERE s.grupo_id = ? ORDER BY s.fecha', [$g['id']]) as $v) {
            $vistos[(int) $v['tema_id']][] = (string) $v['fecha'];
            if ((string) $v['nota'] !== '') {
                $notas[(int) $v['tema_id']][] = date('d/m', (int) strtotime((string) $v['fecha'])) . ': ' . $v['nota'];
            }
        }
        $hoy = self::semanaDe($sem, date('Y-m-d')) ?? 0;
        $temas = [];
        foreach (self::temas($aid) as $t) {
            $p = $plan['temas'][(int) $t['id']] ?? null;
            $f = $vistos[(int) $t['id']] ?? [];
            $desde = $p ? ($mapa['tema'][$p['semana']] ?? null) : null;   // semanas reales en que está planeado
            $hasta = $p ? ($mapa['tema'][$p['hasta']] ?? $desde) : null;
            $real = $f ? self::semanaDe($sem, $f[0]) : null;
            $estado = $p === null ? 'sin planear' : ($real === null ? ($desde === null || $hoy > $hasta ? 'no visto' : 'pendiente')
                : ($desde === null ? 'a tiempo' : ($real < $desde ? 'adelantado' : ($real > $hasta ? 'atrasado' : 'a tiempo'))));
            $temas[] = ['clave' => (string) $t['clave'], 'unidad' => (int) $t['unidad'], 'titulo' => (string) $t['titulo'],
                'semana' => $p['semana'] ?? null, 'hasta' => $p['hasta'] ?? null,
                'planeado' => $desde !== null ? self::rango($sem[$desde]['lunes'], $sem[$hasta]['fin']) : ($p ? 'Fuera del semestre' : ''),
                'visto' => $f ? self::rango($f[0], $f[count($f) - 1]) : '', 'sesiones' => count($f), 'estado' => $estado, 'nota' => implode(' · ', array_filter(array_merge([(string) ($p['nota'] ?? '')], $notas[(int) $t['id']] ?? [])))];
        }
        $ses = ['total' => 0, 'clase' => 0, 'examen' => 0, 'revision' => 0, 'sin_clase' => 0, 'sin_confirmar' => 0];
        foreach (Database::todas('SELECT actividad, COUNT(*) AS n FROM gru_sesiones WHERE grupo_id = ? GROUP BY actividad', [$g['id']]) as $x) {
            $ses[$x['actividad'] ?? 'sin_confirmar'] += (int) $x['n'];
            $ses['total'] += (int) $x['n'];
        }
        return ['temas' => $temas, 'sesiones' => $ses];
    }

    // ------------------------------------------------------------------ calificaciones de parciales (las registra el alumno)

    /** @return array<string,string> tipo => calificación */
    public static function calificaciones(int $grupoId, int $usuarioId): array
    {
        $r = [];
        foreach (Database::todas('SELECT tipo, calificacion FROM cls_calificaciones WHERE grupo_id = ? AND usuario_id = ?', [$grupoId, $usuarioId]) as $c) {
            $r[(string) $c['tipo']] = (string) Cifrado::descifrar((string) $c['calificacion'], self::CTX_CALIFICACION);
        }
        return $r;
    }

    /** El alumno anota lo que sacó en un parcial (0 a 10, un decimal); vacío la borra. */
    public static function registrarCalificacion(int $grupoId, int $usuarioId, string $tipo, string $valor): void
    {
        if (!preg_match('/^parcial[1-' . self::MAX_PARCIALES . ']$/D', $tipo)) {
            throw new InvalidArgumentException('Solo se registran las calificaciones de los parciales.');
        }
        $valor = str_replace(',', '.', trim($valor));
        if ($valor === '') {
            Database::ejecutar('DELETE FROM cls_calificaciones WHERE grupo_id = ? AND usuario_id = ? AND tipo = ?', [$grupoId, $usuarioId, $tipo]);
            return;
        }
        if (!preg_match('/^(10(\.0)?|\d(\.\d)?)$/D', $valor)) {
            throw new InvalidArgumentException('Escribe tu calificación entre 0 y 10, con un decimal como máximo (por ejemplo 7.5).');
        }
        Database::ejecutar('INSERT INTO cls_calificaciones (grupo_id, usuario_id, tipo, calificacion) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE calificacion = VALUES(calificacion), registrado_en = NOW()',
            [$grupoId, $usuarioId, $tipo, Cifrado::cifrar(number_format((float) $valor, 1, '.', ''), self::CTX_CALIFICACION)]);
    }
}

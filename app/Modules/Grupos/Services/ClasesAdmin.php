<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Profesores;

/**
 * Panel «Clases» de la Subdirección Académica (docs/MIS_CLASES.md): avance de lo general a lo particular,
 * exámenes por asignatura (captura y Excel), disponibilidad recibida y calificaciones que anotan los alumnos (tutoría).
 */
final class ClasesAdmin
{
    public const COLUMNAS_EXAMENES = ['programa', 'asignatura', 'tipo', 'fecha', 'hora', 'salon'];

    private static function plano(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Profesores::base($s)) ?? '');
    }

    /**
     * Enlaza con su asignatura del plan vigente los grupos que aún no la tienen, cuando el nombre coincide con una sola
     * asignatura de su carrera. Así el profesor encuentra sus temas sin tener que elegirla. @return int grupos enlazados
     */
    public static function vincularPorNombre(int $profesorId = 0): int
    {
        $grupos = Database::todas('SELECT id, programa, materia FROM gru_grupos WHERE asignatura_id IS NULL AND activo = 1' . ($profesorId ? ' AND profesor_id = ?' : ''), $profesorId ? [$profesorId] : []);
        if (!$grupos) {
            return 0;
        }
        $indice = [];
        foreach (Database::todas('SELECT a.id, a.nombre, pr.siglas FROM plan_asignaturas a JOIN plan_estudios p ON p.id = a.plan_id AND p.vigente = 1 JOIN programas pr ON pr.id = p.programa_id') as $a) {
            $indice[$a['siglas'] . '|' . self::plano((string) $a['nombre'])][] = (int) $a['id'];
        }
        $n = 0;
        foreach ($grupos as $g) {
            $ids = $indice[$g['programa'] . '|' . self::plano((string) $g['materia'])] ?? [];
            if (count($ids) === 1) {
                Database::ejecutar('UPDATE gru_grupos SET asignatura_id = ? WHERE id = ? AND asignatura_id IS NULL', [$ids[0], $g['id']]);
                $n++;
            }
        }
        return $n;
    }

    /** Semestres con grupos, más el vigente y el próximo. */
    public static function periodos(): array
    {
        $p = array_column(Database::todas('SELECT DISTINCT periodo FROM gru_grupos WHERE activo = 1'), 'periodo');
        $v = \App\Core\CalendarioEscolar::vigente();
        $p = array_unique(array_merge($p, [$v, Disponibilidad::siguiente($v), Disponibilidad::ventana()['periodo']]));
        rsort($p);
        return array_values(array_filter($p, static fn($x): bool => (bool) preg_match('/^20\d{2}-[AB]$/D', (string) $x)));
    }

    /** Un renglón por grupo del semestre con lo que ya tiene cargado. */
    public static function grupos(string $periodo): array
    {
        return Database::todas("SELECT g.id, g.programa, g.materia, g.grupo, g.profesor_id, u.nombre AS profesor, g.asignatura_id,
              (SELECT COUNT(*) FROM cls_horarios h WHERE h.grupo_id = g.id) > 0 AS horario,
              (SELECT COUNT(*) FROM gru_acuerdos a WHERE a.grupo_id = g.id AND a.vigente = 1) > 0 AS acuerdo,
              CASE WHEN g.asignatura_id IS NULL OR NOT EXISTS (SELECT 1 FROM cls_temas t WHERE t.asignatura_id = g.asignatura_id) THEN 0 WHEN EXISTS (SELECT 1 FROM cls_planeaciones p WHERE p.asignatura_id = g.asignatura_id AND p.profesor_id = g.profesor_id) THEN 2 ELSE 1 END AS planeacion,
              EXISTS (SELECT 1 FROM cls_evidencias e WHERE e.grupo_id = g.id AND (e.archivo <> '' OR e.enlace <> '' OR e.en_papel = 1)) AS evidencias,
              (SELECT COUNT(*) FROM gru_sesiones s WHERE s.grupo_id = g.id) AS sesiones,
              (SELECT COUNT(*) FROM gru_sesiones s WHERE s.grupo_id = g.id AND s.actividad IS NOT NULL) AS confirmadas
            FROM gru_grupos g JOIN usuarios u ON u.id = g.profesor_id WHERE g.periodo = ? AND g.activo = 1 ORDER BY g.programa, g.materia, u.nombre, g.grupo", [$periodo]);
    }

    /**
     * Resume los grupos por una llave (carrera, asignatura o profesor).
     * @return array<string,array{grupos:int,horario:int,planeacion:int,acuerdo:int,evidencias:int}>
     */
    public static function resumen(array $grupos, string $llave): array
    {
        $r = [];
        foreach ($grupos as $g) {
            $k = (string) $g[$llave];
            $r[$k] ??= ['grupos' => 0, 'horario' => 0, 'planeacion' => 0, 'acuerdo' => 0, 'evidencias' => 0];
            $r[$k]['grupos']++;
            foreach (['horario', 'acuerdo', 'evidencias'] as $c) {
                $r[$k][$c] += (int) $g[$c] ? 1 : 0;
            }
            $r[$k]['planeacion'] += (int) $g['planeacion'] > 0 ? 1 : 0;
        }
        ksort($r, SORT_NATURAL | SORT_FLAG_CASE);
        return $r;
    }

    // ------------------------------------------------------------------ exámenes por asignatura

    /** Asignaturas con grupo en el semestre (ya enlazadas), para capturar su examen. */
    public static function asignaturasConGrupo(string $periodo): array
    {
        return Database::todas('SELECT a.id, a.nombre, pr.siglas, COUNT(*) AS grupos FROM gru_grupos g JOIN plan_asignaturas a ON a.id = g.asignatura_id JOIN plan_estudios p ON p.id = a.plan_id
            JOIN programas pr ON pr.id = p.programa_id WHERE g.periodo = ? AND g.activo = 1 GROUP BY a.id, a.nombre, pr.siglas ORDER BY a.nombre, pr.siglas', [$periodo]);
    }

    public static function examenes(string $periodo): array
    {
        return Database::todas('SELECT x.*, a.nombre, pr.siglas FROM cls_examenes_asignatura x JOIN plan_asignaturas a ON a.id = x.asignatura_id JOIN plan_estudios p ON p.id = a.plan_id
            JOIN programas pr ON pr.id = p.programa_id WHERE x.periodo = ? ORDER BY x.fecha, x.hora, a.nombre', [$periodo]);
    }

    /** Fecha de una celda de Excel o de texto (2027-06-08, 08/06/2027 o número de serie). */
    private static function fecha(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^\d{5}(\.\d+)?$/D', $v)) {
            return gmdate('Y-m-d', ((int) $v - 25569) * 86400);
        }
        if (preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})~', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
        }
        if (preg_match('~^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$~D', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
        }
        return null;
    }

    /** Hora de una celda de Excel o de texto (9:00, 09:00, 9, 0.375). */
    private static function hora(string $v): ?string
    {
        $v = trim(mb_strtolower($v));
        if (preg_match('/^0?\.\d+$/D', $v)) {
            $min = (int) round((float) $v * 1440);
            return sprintf('%02d:%02d', intdiv($min, 60) % 24, $min % 60);
        }
        if (preg_match('/^(\d{1,2})(?::(\d{2}))?(?::\d{2})?\s*(h|hrs?|horas)?$/D', $v, $m) && (int) $m[1] < 24 && (int) ($m[2] ?? 0) < 60) {
            return sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
        }
        return null;
    }

    /**
     * Carga por Excel o CSV las fechas de ordinario, extraordinario y título: un renglón por asignatura y tipo de examen.
     * Si un renglón está mal no se guarda ninguno. @return array{cambios:int,iguales:int,errores:string[]}
     */
    public static function importarExamenes(string $periodo, array $filas): array
    {
        $alias = ['carrera' => 'programa', 'siglas' => 'programa', 'materia' => 'asignatura', 'unidad de aprendizaje' => 'asignatura', 'examen' => 'tipo', 'tipo de examen' => 'tipo', 'dia' => 'fecha', 'aula' => 'salon', 'lugar' => 'salon'];
        $enc = [];
        foreach (array_shift($filas) ?? [] as $i => $t) {
            $k = self::plano((string) $t);
            $enc[$alias[$k] ?? $k] = $i;
        }
        $faltan = array_diff(['programa', 'asignatura', 'tipo', 'fecha', 'hora'], array_keys($enc));
        if ($faltan) {
            return ['cambios' => 0, 'iguales' => 0, 'errores' => ['Faltan columnas en el primer renglón: ' . implode(', ', $faltan) . '. Descarga la plantilla y respeta sus encabezados.']];
        }
        if (count($filas) > 2000) {
            return ['cambios' => 0, 'iguales' => 0, 'errores' => ['Máximo 2000 renglones por archivo.']];
        }
        $indice = [];
        foreach (Database::todas('SELECT a.id, a.nombre, pr.siglas FROM plan_asignaturas a JOIN plan_estudios p ON p.id = a.plan_id AND p.vigente = 1 JOIN programas pr ON pr.id = p.programa_id') as $a) {
            $indice[mb_strtoupper((string) $a['siglas']) . '|' . self::plano((string) $a['nombre'])][] = (int) $a['id'];
        }
        $tipos = ['ordinario' => 'ordinario', 'ordinaria' => 'ordinario', 'extraordinario' => 'extraordinario', 'extraordinaria' => 'extraordinario', 'extra' => 'extraordinario',
            'titulo' => 'titulo', 'titulo de suficiencia' => 'titulo', 'a titulo' => 'titulo', 'a titulo de suficiencia' => 'titulo'];
        $listos = $errores = $vistos = [];
        foreach ($filas as $n => $f) {
            $d = [];
            foreach (self::COLUMNAS_EXAMENES as $c) {
                $d[$c] = isset($enc[$c]) ? trim((string) ($f[$enc[$c]] ?? '')) : '';
            }
            if (implode('', $d) === '') {
                continue;
            }
            $renglon = 'Renglón ' . ($n + 2) . ': ';
            $ids = $indice[mb_strtoupper($d['programa']) . '|' . self::plano($d['asignatura'])] ?? [];
            $tipo = $tipos[preg_replace('/^(examen|evaluacion) /', '', self::plano($d['tipo']))] ?? null;
            $fecha = self::fecha($d['fecha']);
            $hora = self::hora($d['hora']);
            if (count($ids) !== 1) {
                $errores[] = $renglon . 'no se encontró la asignatura «' . $d['asignatura'] . '» en el plan vigente de ' . $d['programa'] . '. Escríbela como aparece en el plan de estudios.';
            } elseif ($tipo === null) {
                $errores[] = $renglon . 'el tipo debe ser ordinario, extraordinario o título.';
            } elseif ($fecha === null || $hora === null) {
                $errores[] = $renglon . 'la fecha (día/mes/año) o la hora (por ejemplo 09:00) no son válidas.';
            } elseif (isset($vistos[$ids[0] . $tipo])) {
                $errores[] = $renglon . 'repite el examen del renglón ' . $vistos[$ids[0] . $tipo] . '.';
            } else {
                $vistos[$ids[0] . $tipo] = $n + 2;
                $listos[] = [$ids[0], $tipo, $fecha, $hora, $d['salon']];
            }
        }
        if ($errores || !$listos) {
            return ['cambios' => 0, 'iguales' => 0, 'errores' => $errores ?: ['El archivo no trae exámenes.']];
        }
        $cambios = $iguales = 0;
        foreach ($listos as [$id, $tipo, $fecha, $hora, $salon]) {
            Clases::fijarExamenAsignatura($periodo, $id, $tipo, $fecha, $hora, $salon) ? $cambios++ : $iguales++;
        }
        return ['cambios' => $cambios, 'iguales' => $iguales, 'errores' => []];
    }

    // ------------------------------------------------------------------ disponibilidad recibida

    public static function disponibilidades(string $periodo): array
    {
        $filas = Database::todas('SELECT d.id, d.profesor_id, u.nombre AS profesor, d.bloques, d.observaciones, d.enviado_en FROM cls_disponibilidad d JOIN usuarios u ON u.id = d.profesor_id WHERE d.periodo = ? ORDER BY u.nombre', [$periodo]);
        $asig = [];
        foreach (Database::todas('SELECT da.disponibilidad_id, a.nombre, pr.siglas, da.definitividad FROM cls_disponibilidad_asignaturas da JOIN cls_disponibilidad d ON d.id = da.disponibilidad_id AND d.periodo = ?
            JOIN plan_asignaturas a ON a.id = da.asignatura_id JOIN plan_estudios p ON p.id = a.plan_id JOIN programas pr ON pr.id = p.programa_id ORDER BY a.nombre', [$periodo]) as $a) {
            $asig[(int) $a['disponibilidad_id']][] = $a;
        }
        foreach ($filas as &$f) {
            $f['asignaturas'] = $asig[(int) $f['id']] ?? [];
            $f['horario'] = self::bloquesTexto(array_filter(explode(',', (string) $f['bloques'])));
        }
        return $filas;
    }

    /** «Lun 7–9, 9–11 · Mié 7–9» */
    public static function bloquesTexto(array $bloques): string
    {
        $porDia = [];
        foreach ($bloques as $b) {
            [$d, $h] = array_map('intval', explode('-', (string) $b) + [0, 0]);
            $porDia[$d][] = $h . '–' . ($h + 2);
        }
        ksort($porDia);
        $r = [];
        foreach ($porDia as $d => $hs) {
            $r[] = mb_substr(Clases::DIAS[$d] ?? '?', 0, 3) . ' ' . implode(', ', $hs);
        }
        return implode(' · ', $r);
    }

    // ------------------------------------------------------------------ tutoría: lo que anotaron los alumnos

    /** Calificaciones de parciales que los alumnos anotaron, para dar apoyo durante el semestre. */
    public static function calificaciones(string $periodo): array
    {
        $r = [];
        foreach (Database::todas('SELECT c.grupo_id, c.usuario_id, c.tipo, c.calificacion, u.nombre AS alumno, u.email, g.materia, g.grupo, g.programa, p.nombre AS profesor
            FROM cls_calificaciones c JOIN gru_grupos g ON g.id = c.grupo_id AND g.periodo = ? JOIN usuarios u ON u.id = c.usuario_id JOIN usuarios p ON p.id = g.profesor_id ORDER BY u.nombre, g.materia', [$periodo]) as $c) {
            $k = $c['grupo_id'] . '-' . $c['usuario_id'];
            $r[$k] ??= ['alumno' => $c['alumno'], 'email' => $c['email'], 'programa' => $c['programa'], 'materia' => $c['materia'], 'grupo' => $c['grupo'], 'profesor' => $c['profesor'], 'parcial1' => '', 'parcial2' => ''];
            try {
                $r[$k][$c['tipo']] = (string) Cifrado::descifrar((string) $c['calificacion'], 'cls_calificaciones.calificacion');
            } catch (\Throwable) {
                $r[$k][$c['tipo']] = '';
            }
        }
        $min = static fn(array $x): float => min(array_map('floatval', array_filter([$x['parcial1'], $x['parcial2']], static fn($v): bool => $v !== '')) ?: [10.0]);
        uasort($r, static fn(array $a, array $b): int => $min($a) <=> $min($b));
        return array_values($r);
    }

    // ------------------------------------------------------------------ catálogo de planeaciones de la Facultad

    /**
     * Carga los temas de cada programa de estudios y la planeación por defecto de la Facultad (profesor_id = 0) desde el catálogo
     * de tools/clases (un arreglo por asignatura con 'asignatura_id', 'unidades' y 'planeacion' de 15 semanas). Las semanas de
     * parcial se descartan: las acomoda el calendario escolar. No toca las planeaciones propias de los profesores.
     * @return array{asignaturas:int,temas:int,omitidas:int}
     */
    public static function cargarCatalogo(array $asignaturas): array
    {
        $n = $temas = $omitidas = 0;
        $pdo = Database::pdo();
        foreach ($asignaturas as $a) {
            $id = (int) ($a['asignatura_id'] ?? 0);
            if (!$id || empty($a['unidades']) || !Database::valor('SELECT 1 FROM plan_asignaturas WHERE id = ?', [$id])) {
                $omitidas++;
                continue;
            }
            // Semana de tema de cada clave: las semanas de clase, en orden, sin las de parcial.
            $semana = [];
            $k = 0;
            foreach ($a['planeacion'] ?? [] as $s) {
                if (($s['actividad'] ?? '') !== 'clase') {
                    continue;
                }
                $k++;
                foreach ($s['temas'] ?? [] as $clave) {
                    $semana[(string) $clave] ??= [$k, $k];
                    $semana[(string) $clave][1] = $k;
                }
            }
            $pdo->beginTransaction();
            try {
                $orden = 0;
                $claves = [];
                foreach ($a['unidades'] as $un) {
                    foreach ($un['temas'] ?? [] as $t) {
                        $clave = mb_substr(trim((string) $t['clave']), 0, 10);
                        $titulo = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $t['titulo']) ?? ''), 0, 220);
                        if ($clave === '' || $titulo === '' || isset($claves[$clave])) {
                            continue;
                        }
                        $claves[$clave] = true;
                        Database::ejecutar('INSERT INTO cls_temas (asignatura_id, unidad, unidad_titulo, clave, titulo, orden) VALUES (?,?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE unidad = VALUES(unidad), unidad_titulo = VALUES(unidad_titulo), titulo = VALUES(titulo), orden = VALUES(orden)',
                            [$id, min(255, (int) $un['numero']), mb_substr(trim((string) ($un['titulo'] ?? '')), 0, 220), $clave, $titulo, ++$orden]);
                        $temas++;
                    }
                }
                Database::ejecutar('INSERT INTO cls_planeaciones (asignatura_id, profesor_id) VALUES (?, 0) ON DUPLICATE KEY UPDATE actualizado_en = NOW()', [$id]);
                $plan = (int) Database::valor('SELECT id FROM cls_planeaciones WHERE asignatura_id = ? AND profesor_id = 0', [$id]);
                Database::ejecutar('DELETE FROM cls_planeacion_temas WHERE planeacion_id = ?', [$plan]);
                foreach (Database::todas('SELECT id, clave FROM cls_temas WHERE asignatura_id = ?', [$id]) as $t) {
                    if (isset($semana[$t['clave']], $claves[$t['clave']])) {
                        Database::ejecutar('INSERT INTO cls_planeacion_temas (planeacion_id, tema_id, semana, hasta) VALUES (?,?,?,?)', [$plan, $t['id'], $semana[$t['clave']][0], $semana[$t['clave']][1]]);
                    }
                }
                $pdo->commit();
                $n++;
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
        return ['asignaturas' => $n, 'temas' => $temas, 'omitidas' => $omitidas];
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Metas\Services;

use App\Core\Database;

/**
 * Tablero del Plan de Desarrollo (docs/METAS_PLAN_DESARROLLO.md, «Tablero»): avance de cada meta, de lo logrado contra lo
 * programado desde el inicio de la administración hasta hoy. Solo cuenta lo aceptado por quien valida la evidencia.
 *
 * - Metas que se suman (registro «ejecución»): lo logrado entre lo programado cuya fecha límite ya pasó. Una entrega aceptada sin
 *   cantidad cuenta por lo programado. Lo entregado antes de tiempo también suma, así que puede pasar de 100 %.
 * - Metas de porcentaje o de nivel: último valor aceptado entre el último programado; con varias áreas, el promedio. En las metas
 *   de reducir (menos es mejor) la razón se invierte.
 * - Un proyecto, un eje o un área valen el promedio de sus metas ya iniciadas, cada una con tope de 100 %, para que una meta
 *   rebasada no oculte a otra atrasada.
 */
final class Tablero
{
    /** Metas en las que bajar el valor es lo que se busca. */
    private const REDUCIR = ['PD02-20'];

    public const COLORES = [
        'verde' => ['nombre' => 'En meta', 'regla' => '90 % o más'],
        'amarillo' => ['nombre' => 'En riesgo', 'regla' => 'de 70 a 89 %'],
        'rojo' => ['nombre' => 'Atrasada', 'regla' => 'menos de 70 %'],
        'gris' => ['nombre' => 'Aún no inicia', 'regla' => 'sin entregas vencidas'],
    ];

    /** Semáforo de un porcentaje ya redondeado (el que se muestra), o gris si todavía no hay nada que medir. */
    public static function color(?int $pct): string
    {
        return $pct === null ? 'gris' : ($pct >= 90 ? 'verde' : ($pct >= 70 ? 'amarillo' : 'rojo'));
    }

    /** Cantidad legible, con % si la meta es de porcentaje. */
    public static function numero(?float $n, string $tipo = 'cantidad'): string
    {
        if ($n === null) {
            return '—';
        }
        return rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.') . ($tipo === 'porcentaje' ? ' %' : '');
    }

    /**
     * Avance de una asignación (una meta en un puesto) con sus entregas ordenadas por trimestre.
     * @return array{acumula:bool,programado:?float,logrado:?float,pct:?float,supuestas:int}
     */
    public static function asignacion(array $entregas, bool $reducir, string $hoy): array
    {
        $acumula = false;
        foreach ($entregas as $p) {
            $acumula = $acumula || str_starts_with((string) $p['registro'], 'ejecuci');
        }
        $prog = $log = null;
        $supuestas = 0;
        foreach ($entregas as $p) {
            $cant = $p['cantidad'] === null ? null : (float) $p['cantidad'];
            if ($p['fecha_limite'] < $hoy && $cant !== null) {
                $prog = $acumula ? ($prog ?? 0.0) + $cant : $cant;
            }
            if ($p['estado'] === 'aceptada') {
                $valor = $p['logrado'] === null ? $cant : (float) $p['logrado'];
                $supuestas += $p['logrado'] === null ? 1 : 0;
                if ($valor !== null) {
                    $log = $acumula ? ($log ?? 0.0) + $valor : $valor;
                }
            }
        }
        $pct = null;
        if ($prog !== null) {
            if ($log === null) {
                $pct = 0.0;
            } elseif ($reducir) {
                $pct = $log > 0 ? 100 * $prog / $log : 100.0;
            } else {
                $pct = $prog > 0 ? 100 * $log / $prog : 100.0;
            }
        }
        return ['acumula' => $acumula, 'programado' => $prog, 'logrado' => $log, 'pct' => $pct, 'supuestas' => $supuestas];
    }

    /**
     * Todas las metas con su avance a la fecha. Con `$puesto`, solo lo que le toca a ese puesto. Los puestos de apoyo
     * se listan, pero no suman: su trabajo ya está contado en quien es responsable.
     * @return array<string,array<string,mixed>> por clave de meta
     */
    public static function metas(?string $puesto = null, ?string $hoy = null): array
    {
        $hoy ??= date('Y-m-d');
        $r = [];
        foreach (Database::todas('SELECT * FROM pdm_metas ORDER BY proyecto, numero, id') as $m) {
            $r[$m['id']] = $m + ['asignaciones' => []];
        }
        foreach (Database::todas(
            'SELECT p.*, a.meta_id, a.puesto, a.rol FROM pdm_programacion p JOIN pdm_asignaciones a ON a.id = p.asignacion_id'
            . ($puesto !== null ? ' WHERE a.puesto = ?' : '') . ' ORDER BY a.puesto, a.id, p.anio, p.trimestre', $puesto !== null ? [$puesto] : []) as $p) {
            $a = &$r[$p['meta_id']]['asignaciones'][(int) $p['asignacion_id']];
            $a ??= ['puesto' => $p['puesto'], 'rol' => $p['rol'], 'entregas' => []];
            $a['entregas'][] = $p;
            unset($a);
        }
        foreach ($r as $id => &$m) {
            if (!$m['asignaciones']) {
                unset($r[$id]);
                continue;
            }
            $reducir = in_array($id, self::REDUCIR, true);
            $cuentan = array_filter($m['asignaciones'], static fn(array $a): bool => $a['rol'] !== 'apoyo') ?: $m['asignaciones'];
            $m += ['reducir' => $reducir, 'acumula' => false, 'programado' => null, 'logrado' => null, 'pct' => null, 'supuestas' => 0,
                'entregas' => ['total' => 0, 'aceptada' => 0, 'enviada' => 0, 'observaciones' => 0, 'pendiente' => 0, 'atrasadas' => 0], 'proxima' => null];
            $pcts = $progs = $logs = [];
            foreach ($m['asignaciones'] as $k => &$a) {
                $a += self::asignacion($a['entregas'], $reducir, $hoy);
                $a['pct'] = $a['pct'] === null ? null : (int) round($a['pct']);
                foreach ($a['entregas'] as $p) {
                    $m['entregas']['total']++;
                    $m['entregas'][$p['estado']]++;
                    $abierta = in_array($p['estado'], ['pendiente', 'observaciones'], true);
                    if ($p['fecha_limite'] < $hoy) {
                        $m['entregas']['atrasadas'] += $abierta ? 1 : 0;
                    } elseif ($abierta && ($m['proxima'] === null || $p['fecha_limite'] < $m['proxima'])) {
                        $m['proxima'] = $p['fecha_limite'];
                    }
                }
                if (!isset($cuentan[$k])) {
                    continue;
                }
                $m['acumula'] = $m['acumula'] || $a['acumula'];
                $m['supuestas'] += $a['supuestas'];
                if ($a['programado'] !== null) {
                    $progs[] = $a['programado'];
                    $pcts[] = $a['pct'];
                }
                if ($a['logrado'] !== null) {
                    $logs[] = $a['logrado'];
                }
            }
            unset($a);
            $junta = static fn(array $v): ?float => $v ? array_sum($v) / ($m['acumula'] ? 1 : count($v)) : null;
            $m['programado'] = $junta($progs);
            $m['logrado'] = $junta($logs);
            if ($progs) {
                $m['pct'] = $m['acumula']
                    ? (int) round($m['programado'] > 0 ? 100 * ($m['logrado'] ?? 0) / $m['programado'] : 100)
                    : (int) round(array_sum($pcts) / count($pcts));
            }
            $m['color'] = self::color($m['pct']);
        }
        unset($m);
        return $r;
    }

    /** Resumen de un conjunto de metas: promedio con tope de 100 por meta, conteo por color y entregas. */
    public static function resumen(array $metas): array
    {
        $r = ['n' => count($metas), 'pct' => null, 'colores' => ['verde' => 0, 'amarillo' => 0, 'rojo' => 0, 'gris' => 0],
            'entregas' => ['total' => 0, 'aceptada' => 0, 'enviada' => 0, 'observaciones' => 0, 'pendiente' => 0, 'atrasadas' => 0], 'proxima' => null];
        $v = [];
        foreach ($metas as $m) {
            $r['colores'][$m['color']]++;
            foreach ($m['entregas'] as $k => $n) {
                $r['entregas'][$k] += $n;
            }
            if ($m['pct'] !== null) {
                $v[] = min(100, $m['pct']);
            }
            if ($m['proxima'] !== null && ($r['proxima'] === null || $m['proxima'] < $r['proxima'])) {
                $r['proxima'] = $m['proxima'];
            }
        }
        $r['pct'] = $v ? (int) round(array_sum($v) / count($v)) : null;
        $r['color'] = self::color($r['pct']);
        return $r;
    }

    /** Metas agrupadas por eje y proyecto. @return list<array{eje:string,metas:array,proyectos:array}> */
    public static function ejes(array $metas): array
    {
        $r = [];
        foreach ($metas as $id => $m) {
            $r[$m['eje']] ??= ['eje' => $m['eje'], 'metas' => [], 'proyectos' => []];
            $r[$m['eje']]['metas'][$id] = $m;
            $p = &$r[$m['eje']]['proyectos'][(int) $m['proyecto']];
            $p ??= ['numero' => (int) $m['proyecto'], 'nombre' => self::proyecto($m), 'metas' => []];
            $p['metas'][$id] = $m;
            unset($p);
        }
        return array_values($r);
    }

    /** «Proyecto 2. Estudios…» → «Estudios…». */
    public static function proyecto(array $m): string
    {
        return trim((string) preg_replace('/^Proyecto\s+\d+\.\s*/u', '', (string) $m['objetivo']));
    }

    /**
     * Lo programado y lo logrado por trimestre, sumando (o promediando) las áreas responsables, para la gráfica de la meta.
     * @return list<array{etiqueta:string,programado:?float,logrado:?float,vencido:bool}>
     */
    public static function trimestres(array $m, ?string $hoy = null): array
    {
        $hoy ??= date('Y-m-d');
        $r = [];
        $hay = array_filter($m['asignaciones'], static fn(array $a): bool => $a['rol'] !== 'apoyo') ?: $m['asignaciones'];
        foreach ($hay as $a) {
            foreach ($a['entregas'] as $p) {
                $k = $p['anio'] . '-T' . $p['trimestre'];
                $r[$k] ??= ['etiqueta' => $k, 'p' => [], 'l' => [], 'vencido' => $p['fecha_limite'] < $hoy];
                if ($p['cantidad'] !== null) {
                    $r[$k]['p'][] = (float) $p['cantidad'];
                }
                if ($p['estado'] === 'aceptada' && ($p['logrado'] ?? $p['cantidad']) !== null) {
                    $r[$k]['l'][] = (float) ($p['logrado'] ?? $p['cantidad']);
                }
            }
        }
        ksort($r);
        $j = static fn(array $v): ?float => $v ? array_sum($v) / ($m['acumula'] ? 1 : count($v)) : null;
        return array_values(array_map(static fn(array $t): array => ['etiqueta' => $t['etiqueta'], 'programado' => $j($t['p']), 'logrado' => $j($t['l']), 'vencido' => $t['vencido']], $r));
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Reinscripciones\Services;

use App\Core\Cifrado;
use App\Core\Database;
use App\Core\PadronAlumnos;

/**
 * Asignaturas sugeridas en altas y bajas (docs/REINSCRIPCIONES.md, «Asignaturas sugeridas»): reprobadas, atrasadas y las que siguen en la
 * trayectoria, solo si la seriación lo permite y algún grupo cabe en la semana. Solo sugiere: no obliga ni bloquea. La ven el alumno al
 * capturar y quien revisa. Lo que no se sabe (seriación sin confirmar, grupos sin cargar) se dice, nunca se da por bueno.
 */
final class Recomendacion
{
    private const CTX = 'reins_historial.materias';

    // ------------------------------------------------------------------ historial

    /** @param array<string,array{ingreso:string,ua:array<string,array>}> $planes  sustituye completo el que tenía el alumno */
    public static function ponerHistorial(string $cuenta, array $planes, string $fecha): void
    {
        $i = PadronAlumnos::indice($cuenta);
        Database::ejecutar(
            'INSERT INTO reins_historial (cuenta_indice, materias, fecha_dato) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE materias = VALUES(materias), fecha_dato = VALUES(fecha_dato)',
            [$i, Cifrado::cifrar((string) json_encode($planes, JSON_UNESCAPED_UNICODE), self::CTX . '#' . $i), $fecha]
        );
    }

    /** Historial del alumno en su plan. Cada asignatura: [A|R|I|P, carácter, periodo ideal, nombre]; lo que falta está en el catálogo. */
    public static function historial(string $cuenta, string $planVersion): ?array
    {
        $i = PadronAlumnos::indice($cuenta);
        $f = Database::una('SELECT materias, fecha_dato FROM reins_historial WHERE cuenta_indice = ?', [$i]);
        $p = $f ? json_decode((string) Cifrado::descifrar((string) $f['materias'], self::CTX . '#' . $i), true) : null;
        $h = $p[Reinscripciones::planDeCatalogo($planVersion)] ?? null;
        return is_array($h) ? $h + ['fecha' => (string) $f['fecha_dato']] : null;
    }

    /** Lo cargado, para Configuración. */
    public static function resumen(): ?array
    {
        $r = Database::una('SELECT COUNT(*) AS registros, MAX(fecha_dato) AS fecha_dato, MAX(actualizado_en) AS cargado_en FROM reins_historial');
        return $r && $r['registros'] ? $r : null;
    }

    /** Semestre que cursaría: ingreso 2024B y periodo 2027A es el sexto. Null si no se conoce el ingreso. */
    public static function semestre(string $ingreso, string $periodo): ?int
    {
        $n = static fn(string $p): ?int => preg_match('/^(\d{4})([AB])$/', $p, $m) ? (int) $m[1] * 2 + ($m[2] === 'B' ? 1 : 0) : null;
        [$a, $b] = [$n($ingreso), $n($periodo)];
        return $a !== null && $b !== null && $b >= $a ? $b - $a + 1 : null;
    }

    // ------------------------------------------------------------------ sugerencia

    /**
     * @param array{id:int|string,clave:string} $periodo
     * @param array{tipo:string,altas:array,bajas:array} $propia  la solicitud que se captura o se revisa
     * @param array<int,array> $otras  las demás solicitudes del alumno en el periodo
     * @param ?array $semana  resultado de Traslapes::semana con esas mismas solicitudes
     * @return ?array null si no hay historial del alumno o pide baja temporal
     */
    public static function para(array $periodo, string $planVersion, string $cuenta, string $ambito, array $propia, array $otras, ?array $semana, bool $revision = false): ?array
    {
        $h = $propia['tipo'] === 'baja_temporal' ? null : self::historial($cuenta, $planVersion);
        if (!$h) {
            return null;
        }
        $pid = (int) $periodo['id'];
        $plan = Reinscripciones::catalogo($planVersion);
        $pedibles = Reinscripciones::catalogoDeAmbito(['plan_version' => $planVersion], $ambito);
        $conf = Database::una('SELECT seriacion_completa, optativas FROM reins_planes WHERE plan_version = ?', [Reinscripciones::planDeCatalogo($planVersion)]);
        $semestre = self::semestre((string) $h['ingreso'], (string) $periodo['clave']);

        // Una equivalencia puede venir con la clave de otro plan: entonces se reconoce por el nombre.
        $claveDe = $estadoPorNombre = [];
        foreach ($plan as $c => $u) {
            $claveDe[Traslapes::normalNombre($u['nombre'])] = (string) $c;
        }
        foreach ($h['ua'] as $x) {
            if (($x[3] ?? '') !== '') {
                $estadoPorNombre[Traslapes::normalNombre($x[3])] = $x[0];
            }
        }
        $estado = static fn(string $clave): string => $h['ua'][$clave][0] ?? $estadoPorNombre[Traslapes::normalNombre((string) ($plan[$clave]['nombre'] ?? ''))] ?? '';
        $dato = static fn(string $clave, string $campo, int $n): string => (string) $plan[$clave][$campo] !== '' ? (string) $plan[$clave][$campo] : (string) ($h['ua'][$clave][$n] ?? '');

        // Lo que ya pidió o ya tiene inscrito en el periodo no se vuelve a sugerir.
        $ya = [];
        foreach ([$propia + ['estado' => ''], ...$otras] as $k => $s) {
            if ($k > 0 && (in_array($s['estado'], ['cancelada', 'no_autorizada'], true) || ($revision && $s['estado'] === 'borrador'))) {
                continue;
            }
            foreach ($s['altas'] as $m) {
                if ($k === 0 || ($m['dictamen'] ?? '') !== 'no_procede') {
                    $ya[(string) $m['clave']] = true;
                }
            }
        }
        foreach (Traslapes::horario($pid, $cuenta)['clases'] ?? [] as $c) {
            $ya[isset($plan[$c['clave']]) ? $c['clave'] : ($claveDe[Traslapes::normalNombre($c['nombre'])] ?? '')] = true;
        }

        $r = ['fecha' => $h['fecha'], 'semestre' => $semestre, 'seriacion' => (bool) ($conf['seriacion_completa'] ?? false), 'grupos' => isset(Traslapes::cargas($pid)['grupos']), 'horario' => $semana !== null && $semana['fecha_horario'] !== null,
            'sugeridas' => [], 'despues' => [], 'en_curso' => [], 'sin_dato' => 0, 'optativas' => null];
        $candidatas = [];
        foreach ($pedibles as $clave => $u) {
            $clave = (string) $clave;
            $e = $estado($clave);
            $opt = $dato($clave, 'caracter', 1) === 'OPT';
            $ideal = (int) $dato($clave, 'periodo_ideal', 2);
            if ($e === 'I') {
                $r['en_curso'][] = $clave . ' ' . $u['nombre'];
            } elseif ($e === '' && !$opt) {
                $r['sin_dato']++;
            } elseif (($e === 'P' || $e === 'R') && !isset($ya[$clave])) {
                $candidatas[$clave] = ['clave' => $clave, 'nombre' => (string) $u['nombre'], 'ideal' => $ideal, 'optativa' => $opt, 'reprobada' => $e === 'R',
                    'orden' => $e === 'R' ? 1 : ($semestre !== null && $ideal > 0 && $ideal < $semestre ? 2 : 3)];
            }
        }
        $oferta = $r['grupos'] ? Traslapes::grupos($pid, array_keys($candidatas)) : [];
        foreach ($candidatas as $clave => &$c) {
            $c += self::revisar((string) $clave, (string) $plan[$clave]['seriacion'], $claveDe, $estado, $estadoPorNombre, $r['grupos'], $oferta[$clave] ?? [], $semana);
        }
        unset($c);

        $orden = static fn(array $a, array $b): int => [$a['orden'], $a['ideal'], $a['nombre']] <=> [$b['orden'], $b['ideal'], $b['nombre']];
        $obl = array_filter($candidatas, static fn($c) => !$c['optativa']);
        usort($obl, $orden);
        // De lo que sigue, solo el primer periodo con algo que ya pueda llevar.
        $sigue = array_column(array_filter($obl, static fn($c) => $c['orden'] === 3 && $c['impide'] === ''), 'ideal');
        $hasta = $sigue ? min($sigue) : ($semestre ?? 0);
        foreach ($obl as $c) {
            if ($c['orden'] < 3 || $c['ideal'] <= $hasta) {
                $r[$c['impide'] === '' ? 'sugeridas' : 'despues'][] = $c;
            }
        }

        // Las optativas no son atraso: se cuentan aparte y solo se listan desde el periodo en que el plan las ubica.
        $todas = array_filter(array_keys($pedibles), static fn($c) => $dato((string) $c, 'caracter', 1) === 'OPT');
        if ($todas) {
            $n = array_count_values(array_filter(array_map(static fn($c) => $estado((string) $c), $todas)));
            $piden = isset($conf['optativas']) ? (int) $conf['optativas'] : null;
            $faltan = $piden === null ? null : max(0, $piden - ($n['A'] ?? 0) - ($n['I'] ?? 0));
            $lista = array_filter($candidatas, static fn($c) => $c['optativa'] && $c['impide'] === '' && ($semestre === null || $c['ideal'] <= $semestre));
            usort($lista, $orden);
            $r['optativas'] = ['acreditadas' => $n['A'] ?? 0, 'en_curso' => $n['I'] ?? 0, 'faltan' => $faltan, 'lista' => $faltan === 0 ? [] : $lista];
        }
        return $r;
    }

    /** ¿La deja llevar la seriación y cabe en la semana? @return array{impide:string,grupos:array,nota:string} */
    private static function revisar(string $clave, string $seriacion, array $claveDe, callable $estado, array $porNombre, bool $hayOferta, array $grupos, ?array $semana): array
    {
        $faltan = $dudas = [];
        foreach (array_filter(array_map('trim', explode(',', $seriacion))) as $antes) {
            $n = Traslapes::normalNombre($antes);
            $e = isset($claveDe[$n]) ? $estado($claveDe[$n]) : ($porNombre[$n] ?? '');
            if ($e === '') {
                $dudas[] = $antes;
            } elseif ($e !== 'A') {
                $faltan[] = $antes . ($e === 'I' ? ' (en curso)' : '');
            }
        }
        $r = ['impide' => $faltan ? 'Primero hay que aprobar ' . implode(' y ', $faltan) : '', 'grupos' => [], 'nota' => $dudas ? 'Va después de ' . implode(' y ', $dudas) . '; no se pudo comprobar si ya está aprobada.' : ''];
        if ($r['impide'] !== '' || !$hayOferta) {
            return $r;
        }
        $maximo = (int) ($semana['maximo'] ?? 0);
        $sinHorario = [];
        foreach ($grupos as $g) {
            if (!$g['bloques']) {
                $sinHorario[] = $g['grupo'];
            } elseif (!Traslapes::excede($m = Traslapes::mayorCruce($g['bloques'], $semana), $maximo)) {
                $r['grupos'][] = 'Grupo ' . $g['grupo'] . ': ' . $g['texto'] . ($m ? ' (se cruza ' . Traslapes::duracion($m) . ', permitido)' : '');
            }
        }
        if (!$grupos) {
            $r['impide'] = 'No tiene grupo en la oferta cargada';
        } elseif (!$r['grupos'] && $sinHorario) {
            $r['nota'] = trim($r['nota'] . ' Grupo ' . implode(', ', $sinHorario) . ' sin horario cargado: no se pudo comprobar si cabe.');
        } elseif (!$r['grupos']) {
            $r['impide'] = 'Ninguno de sus grupos cabe en la semana';
        }
        return $r;
    }
}

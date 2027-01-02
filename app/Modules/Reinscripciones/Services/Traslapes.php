<?php
declare(strict_types=1);

namespace App\Modules\Reinscripciones\Services;

use App\Core\Cifrado;
use App\Core\Database;
use App\Core\PadronAlumnos;

/**
 * Traslapes de horario en altas y bajas (docs/REINSCRIPCIONES.md, «Traslapes»). Arma la semana que le quedaría al alumno (lo inscrito,
 * menos las bajas, más las altas, juntando sus solicitudes del periodo) y mide los cruces. La usan la captura, la revisión y el
 * servidor al enviar: la regla vive solo aquí. Si falta un horario se advierte que no se pudo comprobar; nunca se bloquea por eso.
 */
final class Traslapes
{
    public const OPCIONES = [0 => 'No se permiten', 30 => 'Hasta 30 minutos', 60 => 'Hasta 1 hora', 90 => 'Hasta 1.5 horas'];
    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado'];
    private const CTX = 'reins_horarios.clases';

    // ------------------------------------------------------------------ la regla

    /** El máximo se aplica a cada par de asignaturas en un mismo día, no a la suma de la semana. */
    public static function excede(int $minutos, int $maximo): bool
    {
        return $minutos > $maximo;
    }

    /** Minutos en que coinciden dos asignaturas, por día. @return array<int,int> */
    private static function coinciden(array $a, array $b): array
    {
        $r = [];
        foreach ($a as [$d, $i, $f]) {
            foreach ($b as [$d2, $i2, $f2]) {
                if ($d === $d2 && ($m = min($f, $f2) - max($i, $i2)) > 0) {
                    $r[$d] = ($r[$d] ?? 0) + $m;
                }
            }
        }
        return $r;
    }

    // ------------------------------------------------------------------ configuración

    /** Siglas de la carrera de un Plan-Versión (PMEICI-F3 → ICI): la regla es la de la carrera del alumno, también en Inglés y Propedéuticas. */
    public static function siglas(string $planVersion): string
    {
        return (string) preg_replace(['/^PME(?=[A-Z])/', '/-.*$/'], '', strtoupper($planVersion));
    }

    /** @return array<string,int> minutos por siglas; quien no aparece no permite traslapes */
    public static function maximos(int $periodoId): array
    {
        return array_map('intval', array_column(Database::todas('SELECT siglas, maximo FROM reins_traslapes WHERE periodo_id = ?', [$periodoId]), 'maximo', 'siglas'));
    }

    public static function maximo(int $periodoId, string $planVersion): int
    {
        return (int) (Database::valor('SELECT maximo FROM reins_traslapes WHERE periodo_id = ? AND siglas = ?', [$periodoId, self::siglas($planVersion)]) ?: 0);
    }

    /** @param array<string,mixed> $entrada siglas => minutos; solo cuentan las licenciaturas y las opciones de la lista */
    public static function guardarMaximos(int $periodoId, array $entrada, int $porId): void
    {
        foreach (Database::todas("SELECT siglas FROM programas WHERE nivel = 'licenciatura'") as $p) {
            $v = $entrada[$p['siglas']] ?? null;
            if (!is_string($v) || !ctype_digit($v) || !isset(self::OPCIONES[(int) $v])) {
                continue;
            }
            Database::ejecutar(
                'INSERT INTO reins_traslapes (periodo_id, siglas, maximo, cambiado_por) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE maximo = VALUES(maximo), cambiado_por = VALUES(cambiado_por)',
                [$periodoId, (string) $p['siglas'], (int) $v, $porId]
            );
        }
    }

    // ------------------------------------------------------------------ datos cargados

    /** Última carga de grupos y de horarios del periodo. @return array<string,array> */
    public static function cargas(int $periodoId): array
    {
        return array_column(Database::todas('SELECT tipo, fecha_dato, registros, cargado_en FROM reins_cargas WHERE periodo_id = ?', [$periodoId]), null, 'tipo');
    }

    /** «01», «1» y « 1» son el mismo grupo. */
    public static function normalGrupo(string $g): string
    {
        $g = mb_strtoupper(preg_replace('/\s+/u', '', $g) ?? '');
        return ltrim($g, '0') ?: $g;
    }

    public static function normalNombre(string $n): string
    {
        $n = strtr(mb_strtoupper($n), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        return trim(preg_replace('/[^A-Z0-9]+/', ' ', $n) ?? '');
    }

    /**
     * Grupos ofertados de esas claves. @param string[] $claves
     * @return array<string,array<string,array{grupo:string,bloques:array,texto:string}>> por clave y grupo normalizado
     */
    public static function grupos(int $periodoId, array $claves): array
    {
        $r = [];
        $claves = array_values(array_unique(array_map('strval', $claves)));
        if (!$claves) {
            return $r;
        }
        foreach (Database::todas('SELECT clave, grupo, dia, inicio, fin FROM reins_grupos WHERE periodo_id = ? AND clave IN (' . implode(',', array_fill(0, count($claves), '?')) . ') ORDER BY clave, LENGTH(grupo), grupo, dia, inicio',
            array_merge([$periodoId], $claves)) as $f) {
            $g = self::normalGrupo((string) $f['grupo']);
            $r[(string) $f['clave']][$g] ??= ['grupo' => (string) $f['grupo'], 'bloques' => []];
            if ((int) $f['dia'] > 0) {
                $r[(string) $f['clave']][$g]['bloques'][] = [(int) $f['dia'], (int) $f['inicio'], (int) $f['fin']];
            }
        }
        foreach ($r as $c => $gs) {
            foreach ($gs as $g => $x) {
                $r[$c][$g]['texto'] = self::texto($x['bloques']);
            }
        }
        return $r;
    }

    public static function hora(int $min): string
    {
        return sprintf('%d:%02d', intdiv($min, 60), $min % 60);
    }

    public static function duracion(int $min): string
    {
        return $min < 60 ? $min . ' min' : intdiv($min, 60) . ' h' . ($min % 60 ? ' ' . $min % 60 . ' min' : '');
    }

    /** «Lun y Mié 9:00–11:00, Vie 7:00–9:00» */
    private static function texto(array $bloques): string
    {
        $porHora = [];
        foreach ($bloques as [$d, $i, $f]) {
            $porHora[self::hora($i) . '–' . self::hora($f)][] = mb_substr(self::DIAS[$d], 0, 3);
        }
        return implode(', ', array_map(static fn($h, $d) => implode(' y ', array_filter([implode(', ', array_slice($d, 0, -1)), end($d)])) . ' ' . $h, array_keys($porHora), $porHora));
    }

    /** Horario inscrito del alumno. @return ?array{fecha:string,clases:array<int,array{clave:string,nombre:string,grupo:string,bloques:array}>} */
    public static function horario(int $periodoId, string $cuenta): ?array
    {
        $i = PadronAlumnos::indice($cuenta);
        $f = Database::una('SELECT clases, fecha_dato FROM reins_horarios WHERE periodo_id = ? AND cuenta_indice = ?', [$periodoId, $i]);
        $c = $f ? json_decode((string) Cifrado::descifrar((string) $f['clases'], self::CTX . '#' . $i), true) : null;
        return is_array($c) ? ['fecha' => (string) $f['fecha_dato'], 'clases' => $c] : null;
    }

    /** Guarda el horario de un alumno: sustituye completo el que tenía en el periodo. */
    public static function ponerHorario(int $periodoId, string $cuenta, array $clases, string $fecha): void
    {
        $i = PadronAlumnos::indice($cuenta);
        Database::ejecutar(
            'INSERT INTO reins_horarios (periodo_id, cuenta_indice, clases, fecha_dato) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE clases = VALUES(clases), fecha_dato = VALUES(fecha_dato)',
            [$periodoId, $i, Cifrado::cifrar((string) json_encode($clases, JSON_UNESCAPED_UNICODE), self::CTX . '#' . $i), $fecha]
        );
    }

    // ------------------------------------------------------------------ la semana resultante

    /**
     * @param array{tipo:string,altas:array,bajas:array} $propia  la solicitud que se captura o se revisa
     * @param array<int,array> $otras  las demás solicitudes del alumno en el periodo
     * @param bool $revision  quien revisa no ve los borradores del alumno
     * @return ?array null si el periodo aún no tiene grupos ni horarios cargados
     */
    public static function semana(int $periodoId, string $planVersion, string $cuenta, array $propia, array $otras, bool $revision = false): ?array
    {
        $cargas = self::cargas($periodoId);
        if (!$cargas) {
            return null;
        }
        $horario = self::horario($periodoId, $cuenta);
        $r = ['maximo' => self::maximo($periodoId, $planVersion), 'dias' => array_fill_keys(array_keys(self::DIAS), []), 'cruces' => [], 'avisos' => [], 'quitadas' => [], 'sin_horario' => [],
            'bloquea' => false, 'fecha_grupos' => $cargas['grupos']['fecha_dato'] ?? null, 'fecha_horario' => $horario['fecha'] ?? null];
        if (!$horario) {
            $r['avisos'][] = 'El horario inscrito aún no está cargado: solo se comparan las altas entre sí.';
        }

        // Movimientos que cuentan: los de esta solicitud y los de las demás que sigan en pie.
        $sigue = static fn(array $m): bool => ($m['dictamen'] ?? 'pendiente') !== 'no_procede';
        $altas = $bajas = [];
        $temporal = $propia['tipo'] === 'baja_temporal';
        foreach ([['s' => $propia, 'propia' => true, 'borrador' => false], ...array_map(static fn($s) => ['s' => $s, 'propia' => false, 'borrador' => $s['estado'] === 'borrador'], $otras)] as $x) {
            if (!$x['propia'] && (in_array($x['s']['estado'], ['cancelada', 'no_autorizada'], true) || ($revision && $x['borrador']))) {
                continue;
            }
            $temporal = $temporal || (!$x['borrador'] && $x['s']['tipo'] === 'baja_temporal');
            foreach (array_filter($x['s']['altas'], $sigue) as $m) {
                $altas[(string) $m['clave']] ??= $m + $x;
            }
            foreach (array_filter($x['s']['bajas'], $sigue) as $m) {
                $bajas[(string) $m['clave']] ??= $m;
            }
        }

        // Lo inscrito, menos las bajas. Una equivalencia puede estar inscrita con la clave de otro plan: entonces se reconoce por el nombre.
        $cursos = [];
        foreach ($horario['clases'] ?? [] as $c) {
            $cursos[] = $c + ['origen' => 'inscrita', 'propia' => false, 'borrador' => false];
        }
        $quitar = static function (array $m) use (&$cursos): ?array {
            foreach ([static fn($c) => $c['clave'] === $m['clave'], static fn($c) => self::normalNombre($c['nombre']) === self::normalNombre((string) $m['nombre'])] as $igual) {
                foreach ($cursos as $k => $c) {
                    if ($c['origen'] === 'inscrita' && $igual($c)) {
                        unset($cursos[$k]);
                        return $c;
                    }
                }
            }
            return null;
        };
        if ($temporal) {
            $r['quitadas'] = array_values($cursos);
            $cursos = $altas = [];
            $r['avisos'] = ['La baja temporal deja la semana sin clases.'];
        } else {
            foreach ($bajas as $m) {
                $c = $quitar($m);
                if ($c) {
                    $r['quitadas'][] = $c;
                } elseif ($horario) {
                    $r['avisos'][] = 'La baja de ' . $m['clave'] . ' ' . $m['nombre'] . ' no aparece en el horario inscrito.';
                }
            }
        }

        $oferta = self::grupos($periodoId, array_keys($altas));
        foreach ($altas as $clave => $m) {
            $clave = (string) $clave;
            $nombre = $clave . ' ' . $m['nombre'];
            $antes = $quitar($m);
            if ($antes) {
                $r['quitadas'][] = $antes;
                $r['avisos'][] = $nombre . ' ya está inscrita en el grupo ' . $antes['grupo'] . ': se toma como cambio de grupo.';
            }
            $g = $oferta[$clave][self::normalGrupo((string) $m['grupo'])] ?? null;
            if (trim((string) $m['grupo']) === '') {
                $r['avisos'][] = $nombre . ': falta el grupo, así que no se pudo comprobar su horario.';
            } elseif (!$g || !$g['bloques']) {
                $r['avisos'][] = $nombre . ', grupo ' . $m['grupo'] . ': no hay horario cargado de ese grupo; no se pudo comprobar si se traslapa.';
            }
            $cursos[] = ['clave' => $clave, 'nombre' => (string) $m['nombre'], 'grupo' => (string) ($g['grupo'] ?? $m['grupo']), 'bloques' => $g['bloques'] ?? [], 'origen' => 'alta', 'propia' => $m['propia'], 'borrador' => $m['borrador']];
        }

        $cursos = array_values($cursos);
        $marcas = [];
        foreach ($cursos as $i => $a) {
            for ($j = $i + 1; $j < count($cursos); $j++) {
                $b = $cursos[$j];
                foreach (self::coinciden($a['bloques'], $b['bloques']) as $dia => $min) {
                    $excede = self::excede($min, $r['maximo']);
                    // Solo detiene lo que esta solicitud agrega: un cruce que ya existía, o con un borrador que tal vez no se envíe, solo se advierte.
                    $detiene = $excede && ($a['propia'] || $b['propia']) && !$a['borrador'] && !$b['borrador'];
                    $r['bloquea'] = $r['bloquea'] || $detiene;
                    $r['cruces'][] = ['dia' => $dia, 'minutos' => $min, 'a' => $a, 'b' => $b, 'excede' => $excede, 'detiene' => $detiene, 'previo' => $a['origen'] === 'inscrita' && $b['origen'] === 'inscrita'];
                    foreach ([$i, $j] as $k) {
                        $marcas[$k][$dia] = max($marcas[$k][$dia] ?? 0, $excede ? 2 : 1);
                    }
                }
            }
        }
        foreach ($cursos as $i => $c) {
            foreach ($c['bloques'] as [$d, $ini, $fin]) {
                $r['dias'][$d][] = ['inicio' => $ini, 'fin' => $fin, 'cruce' => $marcas[$i][$d] ?? 0] + $c;
            }
            if (!$c['bloques']) {
                $r['sin_horario'][] = $c;
            }
        }
        foreach ($r['dias'] as &$bloques) {
            usort($bloques, static fn($x, $y) => [$x['inicio'], $x['fin']] <=> [$y['inicio'], $y['fin']]);
        }
        unset($bloques);
        return $r;
    }

    /** Mayor cruce en minutos, en un mismo día, de un grupo con alguna clase de la semana. */
    public static function mayorCruce(array $bloques, ?array $semana): int
    {
        $clases = [];
        foreach ($semana['dias'] ?? [] as $d => $cs) {
            foreach ($cs as $c) {
                $clases[$c['clave'] . '|' . $c['grupo'] . '|' . $c['origen']][] = [(int) $d, $c['inicio'], $c['fin']];
            }
        }
        return max([0, ...array_merge(...array_map(static fn(array $b): array => array_values(self::coinciden($bloques, $b)), array_values($clases)))]);
    }

    /** Solicitudes del alumno en el periodo, menos la que se está viendo. */
    public static function otras(int $periodoId, int $usuarioId, string $ambito): array
    {
        $t = Reinscripciones::delAlumno($periodoId, $usuarioId);
        unset($t[$ambito]);
        return array_values($t);
    }

    /** Frase de un cruce: «Lunes: LINC02 y LINC12 coinciden 1 h». */
    public static function frase(array $c): string
    {
        return self::DIAS[$c['dia']] . ': ' . $c['a']['clave'] . ' (grupo ' . $c['a']['grupo'] . ') y ' . $c['b']['clave'] . ' (grupo ' . $c['b']['grupo'] . ') coinciden ' . self::duracion($c['minutos']);
    }

    /** Por qué no se puede enviar, o '' si sí se puede. */
    public static function impedimento(?array $semana): string
    {
        if (!$semana || !$semana['bloquea']) {
            return '';
        }
        $f = array_map([self::class, 'frase'], array_filter($semana['cruces'], static fn($c) => $c['detiene']));
        return ($semana['maximo'] ? 'Hay traslapes mayores a lo permitido en tu carrera (' . self::duracion($semana['maximo']) . '): ' : 'Tu carrera no permite traslapes: ')
            . implode('; ', $f) . '. Cambia de grupo o quita una de las dos. Tu solicitud quedó guardada sin enviarse.';
    }
}

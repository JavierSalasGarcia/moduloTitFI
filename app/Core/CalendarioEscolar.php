<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Calendario escolar oficial de la Facultad, por semestre: única fuente para la página «Calendario Escolar» (recursos/1) y para los días
 * sin labores que no cuentan como hábiles en Titulación y Posgrado. Ver docs/CALENDARIO_ESCOLAR.md para agregar un semestre.
 */
final class CalendarioEscolar
{
    public const CATEGORIAS = ['clases' => 'Clases', 'evaluacion' => 'Evaluaciones', 'tramites' => 'Trámites y entregas', 'suspension' => 'Suspensión de labores', 'vacaciones' => 'Vacaciones'];
    public const SIN_LABORES = ['suspension', 'vacaciones'];

    /**
     * Por semestre: primer y último mes, PDF oficial en storage/ y eventos [categoría, texto, [AAAA-MM => días]].
     * @var array<string,array{inicio:string,fin:string,pdf:string,eventos:array<int,array{0:string,1:string,2:array<string,int[]>}>}>
     */
    private const SEMESTRES = [
        '2026-B' => ['inicio' => '2026-08', 'fin' => '2027-01', 'pdf' => 'recursos/calendario_escolar_2026-ce2c2efb.pdf', 'eventos' => [
            ['clases', 'Inicio de clases', ['2026-08' => [4]]],
            ['tramites', 'Límite para solicitar examen especial', ['2026-08' => [21]]],
            ['tramites', 'Límite para renunciar a inscripción de estudios avanzados (bajas)', ['2026-08' => [28]]],
            ['tramites', 'Límite para solicitar examen por competencias', ['2026-09' => [1]]],
            ['evaluacion', 'Primer periodo de evaluaciones parciales', ['2026-09' => [22, 23, 24, 25, 26, 28, 29, 30]]],
            ['tramites', 'Límite para renunciar a inscripción de estudios de licenciatura', ['2026-09' => [28]]],
            ['tramites', 'Límite para entrega de calificaciones de primera evaluación', ['2026-10' => [1]]],
            ['evaluacion', 'Último periodo de evaluaciones parciales', ['2026-11' => [19, 20, 21, 23, 24, 25, 26, 27]]],
            ['clases', 'Fin de clases', ['2026-11' => [30]]],
            ['tramites', 'Límite para entrega de calificaciones de última evaluación', ['2026-12' => [2]]],
            ['evaluacion', 'Evaluación ordinaria y exámenes especiales', ['2026-12' => [3, 4, 5, 7, 8, 9, 10, 11]]],
            ['tramites', 'Límite para entrega de calificaciones de examen ordinario', ['2026-12' => [16]]],
            ['evaluacion', 'Evaluación extraordinaria', ['2026-12' => [17, 18], '2027-01' => [6, 7, 8]]],
            ['tramites', 'Límite de entrega de calificaciones de extraordinario', ['2027-01' => [13]]],
            ['evaluacion', 'Evaluación a título de suficiencia', ['2027-01' => [14, 15, 16, 18, 19]]],
            ['tramites', 'Límite para entrega de calificaciones de título y actas de evaluación de licenciatura', ['2027-01' => [25]]],
            ['suspension', 'Suspensión de labores', ['2026-09' => [14, 15, 16], '2026-10' => [12], '2026-11' => [1, 2, 16], '2026-12' => [12, 25], '2027-01' => [1]]],
            ['vacaciones', 'Vacaciones', ['2026-12' => [21, 22, 23, 24, 28, 29, 30, 31], '2027-01' => [4, 5]]],
        ]],
        '2027-A' => ['inicio' => '2027-02', 'fin' => '2027-07', 'pdf' => 'recursos/calendario_escolar_2027-A.pdf', 'eventos' => [
            ['clases', 'Inicio de clases', ['2027-02' => [2]]],
            ['tramites', 'Límite para solicitar examen especial', ['2027-02' => [19]]],
            ['tramites', 'Límite para renunciar a inscripción de estudios avanzados (bajas)', ['2027-02' => [26]]],
            ['tramites', 'Límite para solicitar examen por competencias', ['2027-03' => [4]]],
            ['tramites', 'Inicio del periodo de apreciación estudiantil', ['2027-03' => [27]]],
            ['tramites', 'Límite para renunciar a inscripción de estudios de licenciatura', ['2027-03' => [29]]],
            ['evaluacion', 'Primer periodo de evaluaciones parciales', ['2027-03' => [31], '2027-04' => [1, 2, 3, 5, 6, 7, 8]]],
            ['tramites', 'Límite para entrega de calificaciones de primera evaluación', ['2027-04' => [9]]],
            ['evaluacion', 'Último periodo de evaluaciones parciales', ['2027-05' => [27, 28, 29, 31], '2027-06' => [1, 2, 3, 4]]],
            ['tramites', 'Fin del periodo de apreciación estudiantil', ['2027-05' => [30]]],
            ['clases', 'Fin de clases', ['2027-06' => [7]]],
            ['tramites', 'Límite para entrega de calificaciones de última evaluación parcial', ['2027-06' => [7]]],
            ['evaluacion', 'Evaluación ordinaria y exámenes especiales', ['2027-06' => [8, 9, 10, 11, 12, 14, 15, 16]]],
            ['tramites', 'Límite para entrega de calificaciones de examen ordinario', ['2027-06' => [22]]],
            ['evaluacion', 'Evaluación extraordinaria', ['2027-06' => [23, 24, 25, 26, 28]]],
            ['tramites', 'Límite de entrega de calificaciones de extraordinario', ['2027-07' => [5]]],
            ['evaluacion', 'Evaluación a título de suficiencia', ['2027-07' => [6, 7, 8]]],
            ['tramites', 'Límite para entrega de calificaciones de título y actas de evaluación de licenciatura', ['2027-07' => [13]]],
            ['suspension', 'Suspensión de labores', ['2027-02' => [1], '2027-03' => [1, 2, 3, 15, 22, 23, 24, 25, 26], '2027-05' => [1, 2, 5, 10, 15], '2027-06' => [21], '2027-07' => [18]]],
            ['vacaciones', 'Vacaciones', ['2027-07' => [19, 20, 21, 22, 23, 26, 27, 28, 29, 30]]],
        ]],
    ];
    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** @return string[] del más antiguo al más reciente */
    public static function semestres(): array
    {
        return array_keys(self::SEMESTRES);
    }

    /** @return array{inicio:string,fin:string,pdf:string}|null */
    public static function semestre(string $clave): ?array
    {
        return self::SEMESTRES[$clave] ?? null;
    }

    /** El semestre en curso; antes del primero, el primero; después del último, el último. */
    public static function vigente(?string $hoy = null): string
    {
        $mes = substr($hoy ?? date('Y-m-d'), 0, 7);
        foreach (self::SEMESTRES as $clave => $s) {
            if ($mes <= $s['fin']) {
                return $clave;
            }
        }
        return (string) array_key_last(self::SEMESTRES);
    }

    /** «en curso», «próximo» o «concluido». */
    public static function estado(string $clave, ?string $hoy = null): string
    {
        $mes = substr($hoy ?? date('Y-m-d'), 0, 7);
        $s = self::SEMESTRES[$clave];
        return $mes < $s['inicio'] ? 'próximo' : ($mes > $s['fin'] ? 'concluido' : 'en curso');
    }

    /** Eventos agrupados por mes y en orden de fecha. @return array<string,array<int,array{tipo:string,texto:string,dias:int[]}>> AAAA-MM => eventos */
    public static function porMes(string $clave): array
    {
        $s = self::SEMESTRES[$clave];
        $salida = [];
        for ($m = new \DateTimeImmutable($s['inicio'] . '-01'); $m->format('Y-m') <= $s['fin']; $m = $m->modify('+1 month')) {
            $salida[$m->format('Y-m')] = [];
        }
        foreach ($s['eventos'] as [$tipo, $texto, $fechas]) {
            foreach ($fechas as $mes => $dias) {
                $salida[$mes][] = ['tipo' => $tipo, 'texto' => $texto, 'dias' => $dias];
            }
        }
        foreach ($salida as &$lista) {
            usort($lista, static fn(array $a, array $b): int => $a['dias'][0] <=> $b['dias'][0]);
        }
        return $salida;
    }

    /** Lo que sigue desde hoy, de cualquier semestre. @return array<int,array{tipo:string,texto:string,desde:string,faltan:int}> */
    public static function proximos(int $n = 4, ?string $hoy = null): array
    {
        $hoy ??= date('Y-m-d');
        $salida = [];
        foreach (self::SEMESTRES as $s) {
            foreach ($s['eventos'] as [$tipo, $texto, $fechas]) {
                $todas = self::fechas($fechas);
                // La suspensión de labores son días sueltos: interesa el siguiente; un periodo en curso cuenta desde hoy.
                foreach ($todas as $f) {
                    if ($f >= $hoy) {
                        $empezo = $tipo !== 'suspension' && $todas[0] < $hoy;
                        $salida[] = ['tipo' => $tipo, 'texto' => $texto . ($empezo ? ' (continúa)' : ''), 'desde' => $f,
                            'faltan' => (int) (new \DateTimeImmutable($hoy))->diff(new \DateTimeImmutable($f))->days];
                        break;
                    }
                }
            }
        }
        usort($salida, static fn(array $a, array $b): int => $a['desde'] <=> $b['desde']);
        return array_slice($salida, 0, $n);
    }

    /** ¿Hoy cae en un periodo vacacional? Cuenta de su primer a su último día, con los fines de semana y festivos que queden dentro. */
    public static function enVacaciones(?string $hoy = null): bool
    {
        return self::finVacaciones($hoy ?? date('Y-m-d')) !== null;
    }

    /** Desde cuándo corre un plazo que se avisa por correo: hoy o, en vacaciones, el último día del periodo (nadie está obligado a responder antes). */
    public static function inicioPlazo(?string $hoy = null): string
    {
        $hoy ??= date('Y-m-d');
        return self::finVacaciones($hoy) ?? $hoy;
    }

    private static function finVacaciones(string $hoy): ?string
    {
        foreach (self::SEMESTRES as $s) {
            foreach ($s['eventos'] as [$tipo, , $fechas]) {
                $dias = $tipo === 'vacaciones' ? self::fechas($fechas) : [];
                if ($dias && $hoy >= min($dias) && $hoy <= max($dias)) {
                    return max($dias);
                }
            }
        }
        return null;
    }

    /** Días de suspensión de labores y vacaciones de todos los semestres. @return array<string,string> AAAA-MM-DD => motivo */
    public static function sinLabores(): array
    {
        $salida = [];
        foreach (self::SEMESTRES as $s) {
            foreach ($s['eventos'] as [$tipo, $texto, $fechas]) {
                if (in_array($tipo, self::SIN_LABORES, true)) {
                    $salida += array_fill_keys(self::fechas($fechas), $texto);
                }
            }
        }
        return $salida;
    }

    /**
     * Fechas de un semestre que usa «Mis clases»: primer y último día de clases y los periodos oficiales de evaluación.
     * @return array{inicio:string,fin:string,parcial1:string[],parcial2:string[],ordinario:string[],extraordinario:string[],titulo:string[]}|null
     */
    public static function periodoDeClases(string $clave): ?array
    {
        $s = self::SEMESTRES[$clave] ?? null;
        if ($s === null) {
            return null;
        }
        $r = ['inicio' => '', 'fin' => '', 'parcial1' => [], 'parcial2' => [], 'ordinario' => [], 'extraordinario' => [], 'titulo' => []];
        $claves = ['Inicio de clases' => 'inicio', 'Fin de clases' => 'fin', 'Primer periodo de evaluaciones parciales' => 'parcial1', 'Último periodo de evaluaciones parciales' => 'parcial2',
            'Evaluación ordinaria' => 'ordinario', 'Evaluación extraordinaria' => 'extraordinario', 'Evaluación a título' => 'titulo'];
        foreach ($s['eventos'] as [, $texto, $fechas]) {
            foreach ($claves as $inicio => $k) {
                if (str_starts_with($texto, $inicio)) {
                    $f = self::fechas($fechas);
                    $r[$k] = in_array($k, ['inicio', 'fin'], true) ? ($f[0] ?? '') : $f;
                }
            }
        }
        return $r['inicio'] !== '' && $r['fin'] !== '' ? $r : null;
    }

    /** @param array<string,int[]> $fechas @return string[] */
    private static function fechas(array $fechas): array
    {
        $salida = [];
        foreach ($fechas as $mes => $dias) {
            foreach ($dias as $d) {
                $salida[] = $mes . '-' . sprintf('%02d', $d);
            }
        }
        sort($salida);
        return $salida;
    }

    /** «3 al 5, 7 al 11» a partir de los días de un mes. @param int[] $dias */
    public static function rangos(array $dias): string
    {
        $partes = [];
        for ($i = 0, $n = count($dias); $i < $n; $i = $j + 1) {
            for ($j = $i; $j + 1 < $n && $dias[$j + 1] === $dias[$j] + 1; $j++);
            $partes[] = $j === $i ? (string) $dias[$i] : ($j === $i + 1 ? $dias[$i] . ' y ' . $dias[$j] : $dias[$i] . ' al ' . $dias[$j]);
        }
        return implode(', ', $partes);
    }

    /** «febrero de 2027» */
    public static function mes(string $mes, bool $anio = true): string
    {
        return self::MESES[(int) substr($mes, 5, 2)] . ($anio ? ' de ' . substr($mes, 0, 4) : '');
    }
}

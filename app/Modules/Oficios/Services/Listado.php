<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

/**
 * Acomodo de los oficios en pantalla (docs/OFICIOS.md, «Lista de oficios»): los de un mismo lote forman un solo renglón que se abre al pulsarlo.
 * No consulta la base: agrupa, ordena y pagina las filas que ya entregó OficiosSub según los permisos de la sesión.
 */
final class Listado
{
    public const POR_PAGINA = 50;

    /** Orden => [texto, dato que compara, descendente]. */
    public const ORDENES = [
        'creacion_desc' => ['Creación: más recientes primero', 'creado_en', true],
        'creacion_asc'  => ['Creación: más antiguos primero', 'creado_en', false],
        'fecha_desc'    => ['Fecha del oficio: más recientes primero', 'fecha', true],
        'fecha_asc'     => ['Fecha del oficio: más antiguos primero', 'fecha', false],
        'numero_desc'   => ['Número: mayor a menor', 'numero', true],
        'numero_asc'    => ['Número: menor a mayor', 'numero', false],
    ];

    public static function orden(string $orden): string
    {
        return isset(self::ORDENES[$orden]) ? $orden : 'creacion_desc';
    }

    /** Clave del grupo («serie/lote»), o '' si el oficio va suelto. */
    public static function grupo(array $f): string
    {
        $lote = (string) ($f['lote'] ?? '');
        return $lote === '' ? '' : $f['serie'] . '/' . $lote;
    }

    /** Dato por el que se ordena una fila; '' si no lo tiene (va al final). */
    private static function valor(array $f, string $campo): string
    {
        if ($campo === 'numero') {
            return empty($f['numero']) ? '' : sprintf('%04d-%08d', (int) $f['anio'], (int) $f['numero']);
        }
        return (string) ($f[$campo] ?? '');
    }

    private static function comparar(string $a, string $b, bool $desc): int
    {
        if ($a === '' || $b === '') {
            return ($a === '') <=> ($b === '');
        }
        return $desc ? strcmp($b, $a) : strcmp($a, $b);
    }

    /**
     * Agrupa y ordena. Un grupo se ubica por su oficio más reciente (o el más antiguo, en orden ascendente).
     *
     * @return array<int,array{clave:string,lote:string,filas:array<int,array>}> clave '' = oficio suelto (una sola fila)
     */
    public static function entradas(array $filas, string $orden = 'creacion_desc'): array
    {
        [, $campo, $desc] = self::ORDENES[self::orden($orden)];
        usort($filas, static fn(array $a, array $b): int => self::comparar(self::valor($a, $campo), self::valor($b, $campo), $desc)
            ?: ($desc ? $b['id'] <=> $a['id'] : $a['id'] <=> $b['id']));
        // Ya ordenadas, cada grupo queda en el lugar de su primera fila.
        $r = [];
        $lugar = [];
        foreach ($filas as $f) {
            $g = self::grupo($f);
            if ($g !== '' && isset($lugar[$g])) {
                $r[$lugar[$g]]['filas'][] = $f;
                continue;
            }
            if ($g !== '') {
                $lugar[$g] = count($r);
            }
            $r[] = ['clave' => $g, 'lote' => (string) ($f['lote'] ?? ''), 'filas' => [$f]];
        }
        return $r;
    }

    /** Lo que dice el renglón cerrado de un grupo: asunto, números, estados y fechas de los oficios que contiene. */
    public static function resumen(array $filas): array
    {
        $asuntos = array_unique(array_column($filas, 'asunto'));
        $con = array_values(array_filter($filas, static fn(array $f): bool => !empty($f['numero'])));
        usort($con, static fn(array $a, array $b): int => strcmp(self::valor($a, 'numero'), self::valor($b, 'numero')));
        $rango = static function (string $campo) use ($filas): array {
            $v = array_filter(array_map(static fn(array $f): string => substr((string) ($f[$campo] ?? ''), 0, 10), $filas));
            return $v ? array_values(array_unique([min($v), max($v)])) : [];
        };
        $estados = array_count_values(array_column($filas, 'estado'));
        return [
            'asunto' => count($asuntos) === 1 ? (string) reset($asuntos) : 'Varios asuntos',
            'numeros' => $con ? array_values(array_unique([(string) $con[0]['numero_texto'], (string) $con[count($con) - 1]['numero_texto']])) : [],
            'estados' => array_filter(array_map(static fn(string $k): int => $estados[$k] ?? 0, array_combine(array_keys(OficiosSub::ESTADOS), array_keys(OficiosSub::ESTADOS)))),
            'creado' => $rango('creado_en'),
            'fecha' => $rango('fecha'),
        ];
    }
}

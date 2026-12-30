<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Portada de la página (franja verde de arriba). El diseño siempre pone ahí el camino y el título; una vista puede agregar el
 * dato que la persona necesita primero y la ruta de su proceso. La vista se captura antes que el diseño, así que basta llamar
 * a `Portada::poner()` en cualquier punto de ella. Ver docs/DISENO_VISUAL.md.
 *
 *   Portada::poner([
 *     'sobre' => 'Te toca a ti · Titulación por tesis',     // renglón corto arriba del dato
 *     'dato'  => 'Sube tu reporte de similitud',             // lo que necesita saber o hacer
 *     'texto' => 'Es lo único que falta para…',
 *     'boton' => ['texto' => 'Subir el PDF', 'href' => url('…')],
 *     'cifras' => [['3 de 8', 'etapas listas']],
 *     'pasos' => [['titulo' => 'Protocolo', 'quien' => 'Comité', 'estado' => 'hecho|actual|futuro|alto', 'url' => null]],
 *   ]);
 *
 * Los textos van sin escapar: los escapa la plantilla. `extra` es HTML ya escapado por la vista.
 */
final class Portada
{
    private static array $datos = [];

    public static function poner(array $datos): void
    {
        self::$datos = array_merge(self::$datos, $datos);
    }

    /** Carga la portada de una vista desde su parcial, sin mezclar sus variables: `Portada::desde(__DIR__ . '/_portada.php', get_defined_vars())`. */
    public static function desde(string $archivo, array $variables): void
    {
        (static function () use ($archivo, $variables): void {
            extract($variables, EXTR_SKIP);
            require $archivo;
        })();
    }

    public static function leer(): array
    {
        return self::$datos;
    }

    /**
     * Arma los pasos de un proceso en orden a partir de cuántos ya se cumplieron. `$alto` marca el paso donde se detuvo
     * (rechazado, cancelado o vencido): ese y los siguientes ya no avanzan.
     *
     * @param array<int,array{0:string,1?:string,2?:?string}> $pasos  [título, quién, dirección]
     */
    public static function enOrden(array $pasos, int $hechos, bool $alto = false): array
    {
        $r = [];
        foreach (array_values($pasos) as $i => $p) {
            $estado = $i < $hechos ? 'hecho' : ($i > $hechos ? 'futuro' : ($alto ? 'alto' : 'actual'));
            $r[] = ['titulo' => $p[0], 'quien' => $p[1] ?? '', 'estado' => $estado, 'url' => $p[2] ?? null];
        }
        return $r;
    }

    /** Coordenadas de la ruta: [x en %, y en px] de cada paso, en una onda que sube de izquierda a derecha. */
    public static function puntos(int $n): array
    {
        $r = [];
        for ($i = 0; $i < $n; $i++) {
            $x = $n === 1 ? 50.0 : 8 + $i * 84 / ($n - 1);
            $y = 104 - ($n === 1 ? 0 : $i * 48 / ($n - 1)) + ($i % 2 ? -24 : 8);
            $r[] = [round($x, 2), (int) round($y)];
        }
        return $r;
    }

    /** Trazo suave entre los puntos $a y $b, en el lienzo de 1000 × 200. */
    public static function trazo(array $puntos, int $a, int $b): string
    {
        $d = 'M' . $puntos[$a][0] * 10 . ' ' . $puntos[$a][1];
        for ($i = $a; $i < $b; $i++) {
            $m = ($puntos[$i][0] + $puntos[$i + 1][0]) * 5;
            $d .= " C{$m} {$puntos[$i][1]} {$m} {$puntos[$i + 1][1]} " . $puntos[$i + 1][0] * 10 . ' ' . $puntos[$i + 1][1];
        }
        return $d;
    }
}

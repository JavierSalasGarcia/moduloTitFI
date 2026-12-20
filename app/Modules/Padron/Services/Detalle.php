<?php
declare(strict_types=1);

namespace App\Modules\Padron\Services;

use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\PadronAlumnos;

/**
 * Lo que necesita ver quien decide sobre un número de cuenta en revisión: qué pasó, qué conviene hacer, los datos de la cuenta, los
 * del padrón, la otra cuenta que ya tiene ese número y los registros parecidos del padrón. Solo lectura (docs/PADRON_ALUMNOS.md).
 */
final class Detalle
{
    /** @param array<string,mixed> $f fila de PadronAlumnos::pendientesDeRevision() @return array<string,mixed> la fila con `propia`, `otra`, `sugerencias`, `problema`, `consejo` y `recomendada` */
    public static function completar(array $f): array
    {
        $f['propia'] = self::cuenta((int) $f['usuario_id']);
        $otra = Database::valor("SELECT usuario_id FROM alumno_cuentas WHERE cuenta_indice = ? AND estado = 'validada' AND usuario_id <> ?",
            [PadronAlumnos::indice((string) $f['cuenta']), (int) $f['usuario_id']]);
        $f['otra'] = $otra ? self::cuenta((int) $otra) : null;
        $f['coincide'] = false;
        foreach ($f['padron'] as $p) {
            $f['coincide'] = $f['coincide'] || PadronAlumnos::huellaNombre((string) $p['nombre']) === PadronAlumnos::huellaNombre((string) $f['nombre']);
        }
        $f['sugerencias'] = $f['coincide'] ? [] : self::parecidos((string) $f['nombre'], (string) $f['cuenta']);
        return array_merge($f, self::diagnostico($f));
    }

    /** Datos de una cuenta de Traza FI para compararla. */
    private static function cuenta(int $id): array
    {
        $u = Database::una('SELECT u.id, u.nombre, u.email, u.creado_en, u.programa_id, p.siglas, p.nombre AS programa FROM usuarios u LEFT JOIN programas p ON p.id = u.programa_id WHERE u.id = ?', [$id]) ?? [];
        $u['verificado'] = Identidad::verificado($id);
        try {
            $u['actividad'] = Database::valor('SELECT MAX(creado_en) FROM auditoria_acciones WHERE usuario_id = ?', [$id]) ?: null;
        } catch (\Throwable) {
            $u['actividad'] = null;
        }
        $c = Database::una('SELECT cambios, cuenta_anterior, creado_en FROM alumno_cuentas WHERE usuario_id = ?', [$id]) ?? [];
        $u['registro_numero'] = $c['creado_en'] ?? null;
        $u['anterior'] = !empty($c['cuenta_anterior']) ? (string) Cifrado::descifrar($c['cuenta_anterior'], 'alumno_cuentas.cuenta_anterior#' . $id) : '';
        return $u;
    }

    /** @return array{problema:string,consejo:string,recomendada:string,mismo?:bool} recomendada: 'unificar', 'unificar_otra', 'validar', 'sugerencia' o ''; `mismo` si las dos cuentas son de la misma persona */
    private static function diagnostico(array $f): array
    {
        if ($f['otra']) {
            $o = $f['otra'];
            $mismo = PadronAlumnos::huellaNombre((string) $o['nombre']) === PadronAlumnos::huellaNombre((string) $f['nombre']);
            if (!$mismo) {
                return ['problema' => 'Otra cuenta de Traza FI, con un nombre distinto, ya tiene validado este número.',
                    'consejo' => $f['coincide'] ? 'El padrón dice que el número es de quien lo pide aquí. Antes de pasarlo, confirma con la persona de la otra cuenta.'
                        : 'El nombre de esta cuenta tampoco coincide con el padrón. Pide la credencial o el historial académico antes de decidir.',
                    'recomendada' => ''];
            }
            $parecido = levenshtein(substr(strtolower((string) $o['email']), 0, 200), substr(strtolower((string) $f['email']), 0, 200)) <= 3;
            $problema = 'La misma persona tiene dos cuentas en Traza FI y el número quedó validado en la otra.';
            if ($f['propia']['verificado'] && !$o['verificado']) {
                return ['problema' => $problema,
                    'consejo' => 'La otra cuenta nunca verificó su correo' . ($parecido ? ' y la dirección es casi igual a esta: parece un registro repetido con el correo mal escrito' : '')
                        . '. Esta sí está verificada, así que lo recomendable es conservar esta y deshabilitar la otra.', 'mismo' => true, 'recomendada' => $f['coincide'] ? 'unificar' : ''];
            }
            return ['problema' => $problema,
                'consejo' => !$f['propia']['verificado'] && $o['verificado'] ? 'La otra cuenta sí verificó su correo y esta no: lo recomendable es conservar la otra y deshabilitar esta.'
                    : 'Pregunta a la persona con cuál de los dos correos quiere seguir. Conserva esa cuenta y deshabilita la otra.',
                'mismo' => true, 'recomendada' => !$f['propia']['verificado'] && $o['verificado'] ? 'unificar_otra' : ''];
        }
        if ($f['coincide']) {
            return ['problema' => 'El número y el nombre ya coinciden con el padrón.', 'consejo' => 'Puedes validarlo.', 'recomendada' => 'validar'];
        }
        if ($f['motivo'] === 'sin_padron') {
            return ['problema' => 'Cuando registró su número no había padrón cargado.', 'consejo' => 'Carga el padrón para que se compare solo.', 'recomendada' => ''];
        }
        if (!$f['padron']) {
            return ['problema' => 'El número que capturó no existe en el padrón.', 'consejo' => $f['sugerencias']
                ? 'Abajo hay registros del padrón parecidos. Si uno es de esta persona, usa ese número.'
                : 'Tampoco hay nadie con un nombre parecido. Puede ser de otra facultad, de nuevo ingreso o de un padrón anterior al cargado: pide su credencial o historial académico.',
                'recomendada' => $f['sugerencias'] ? 'sugerencia' : ''];
        }
        return ['problema' => 'El número existe en el padrón, pero a nombre de alguien distinto.', 'consejo' => $f['sugerencias']
            ? 'Compara las palabras marcadas. Si solo cambia la forma de escribir el nombre, valida o corrige el nombre; si es otra persona, revisa los registros parecidos de abajo.'
            : 'Compara las palabras marcadas. Si solo cambia la forma de escribir el nombre, valida; si es otra persona, rechaza y pide que revise su número.', 'recomendada' => ''];
    }

    /** Registros del padrón parecidos por nombre, o con un número casi igual y algo del nombre en común. @return array<int,array<string,mixed>> */
    private static function parecidos(string $nombre, string $cuenta, int $max = 4): array
    {
        $mias = array_filter(explode(' ', PadronAlumnos::huellaNombre($nombre)));
        $cuenta = PadronAlumnos::normalizarCuenta($cuenta);
        if (!$mias) {
            return [];
        }
        $salida = [];
        foreach (Database::todas('SELECT * FROM alumnos_padron ORDER BY periodo_inicio DESC') as $p) {
            $i = (string) $p['cuenta_indice'];
            if (isset($salida[$i])) {
                continue;
            }
            $p['nombre'] = (string) Cifrado::descifrar($p['nombre'], 'alumnos_padron.nombre#' . $i);
            $suyas = array_filter(explode(' ', PadronAlumnos::huellaNombre($p['nombre'])));
            $comunes = 0;
            foreach ($mias as $a) {
                foreach ($suyas as $k => $b) {
                    if ($a === $b || (strlen($a) > 3 && strlen($b) > 3 && levenshtein($a, $b) <= 1)) {
                        $comunes++;
                        unset($suyas[$k]);
                        break;
                    }
                }
            }
            if ($comunes === 0) {
                continue;
            }
            $total = max(count($mias), $comunes + count($suyas));
            $p['cuenta'] = (string) Cifrado::descifrar($p['cuenta'], 'alumnos_padron.cuenta#' . $i);
            if ($p['cuenta'] === $cuenta) {
                continue;   // ya se muestra como registro del número capturado
            }
            // Dos dígitos intercambiados cuentan como 2 en levenshtein.
            $numero = levenshtein($p['cuenta'], $cuenta) <= 2;
            $parte = $comunes / $total;
            if (($comunes >= 2 && $parte >= 0.7) || ($numero && $comunes >= 2)) {
                $salida[$i] = $p + ['numero_parecido' => $numero, 'puntos' => $parte + ($numero ? 0.5 : 0)];
            }
        }
        usort($salida, static fn(array $a, array $b): int => $b['puntos'] <=> $a['puntos']);
        return array_slice($salida, 0, $max);
    }

    /** El nombre en HTML con las palabras que no están en el otro marcadas. */
    public static function marcar(string $nombre, string $otro): string
    {
        $tiene = explode(' ', PadronAlumnos::huellaNombre($otro));
        return implode(' ', array_map(static function (string $t) use ($tiene): string {
            $h = PadronAlumnos::huellaNombre($t);
            return $h === '' || in_array($h, $tiene, true) ? e($t) : '<mark>' . e($t) . '</mark>';
        }, preg_split('/\s+/u', trim($nombre)) ?: []));
    }
}

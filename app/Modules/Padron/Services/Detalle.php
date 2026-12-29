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
        if ($f['otra']) {
            $carreras = array_filter(array_map('intval', array_column($f['padron'], 'programa_id')));
            foreach (['propia', 'otra'] as $k) {
                $f[$k]['registros'] = PadronAlumnos::registrosPropios((int) $f[$k]['id']);
                $f[$k]['nombre_sicde'] = in_array(PadronAlumnos::huellaNombre((string) $f[$k]['nombre']), array_map(static fn(array $p): string => PadronAlumnos::huellaNombre((string) $p['nombre']), $f['padron']), true);
                $f[$k]['carrera_sicde'] = $carreras ? in_array((int) $f[$k]['programa_id'], $carreras, true) : null;
            }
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

    /** @return array{problema:string,consejo:string,recomendada:string,mismo?:bool,conservar?:?string} recomendada: 'unificar', 'unificar_otra', 'validar', 'sugerencia' o ''; `mismo` si las dos cuentas son de la misma persona; `conservar`: 'propia' u 'otra', la del único correo verificado */
    private static function diagnostico(array $f): array
    {
        if ($f['otra']) {
            $o = $f['otra'];
            $mismo = PadronAlumnos::huellaNombre((string) $o['nombre']) === PadronAlumnos::huellaNombre((string) $f['nombre']);
            if (!$mismo) {
                return ['problema' => 'Dos cuentas de Traza FI, con nombres distintos, tienen el mismo número.', 'conservar' => null,
                    'consejo' => $f['coincide'] ? 'SICDE dice que el número es de ' . $f['nombre'] . ' (' . $f['propia']['email'] . '). Antes de pasarlo, confirma con ' . $o['nombre'] . ' (' . $o['email'] . ').'
                        : 'El nombre de ' . $f['propia']['email'] . ' no coincide con SICDE. Pide la credencial o el historial académico antes de decidir.',
                    'recomendada' => ''];
            }
            // Reglas del Subdirector Académico: una cuenta por estudiante, manda el correo verificado y valen los datos de SICDE.
            $problema = 'La misma persona tiene dos cuentas en Traza FI y solo puede haber una por estudiante.';
            $yo = $f['propia'];
            $sicde = $f['coincide'] ? '' : ' Antes revisa el número: el nombre de estas cuentas no coincide con el de SICDE.';
            if ($yo['verificado'] === $o['verificado']) {
                return ['problema' => $problema, 'conservar' => null, 'mismo' => true, 'recomendada' => '',
                    'consejo' => ($yo['verificado'] ? 'Los dos correos están verificados' : 'Ninguno de los dos correos está verificado')
                        . ': pregunta a la persona con cuál quiere seguir y conserva esa cuenta.' . $sicde];
            }
            [$queda, $baja] = $yo['verificado'] ? [$yo, $o] : [$o, $yo];
            $parecido = levenshtein(substr(strtolower((string) $o['email']), 0, 200), substr(strtolower((string) $yo['email']), 0, 200)) <= 3;
            return ['problema' => $problema, 'conservar' => $yo['verificado'] ? 'propia' : 'otra', 'mismo' => true,
                'consejo' => 'Por qué: ' . $queda['email'] . ' es el correo verificado; ' . $baja['email'] . ' nunca se verificó'
                    . ($parecido ? ' y es casi igual, así que parece un error al escribirlo.' : '.') . $sicde,
                'recomendada' => !$f['coincide'] ? '' : ($yo['verificado'] ? 'unificar' : 'unificar_otra')];
        }
        if ($f['coincide']) {
            return ['problema' => 'El número y el nombre ya coinciden con el padrón.', 'consejo' => 'Puedes validarlo.', 'recomendada' => 'validar'];
        }
        if ($f['motivo'] === 'correo_distinto' && ($suyo = PadronAlumnos::cuentaPorCorreo((string) $f['email'])) !== '') {
            return ['problema' => 'El número que escribió no es el que corresponde a su correo.', 'consejo' => 'Según la relación de correos, el suyo es ' . $suyo . '. '
                . (in_array($suyo, array_map(static fn(array $s): string => (string) $s['cuenta'], $f['sugerencias']), true) ? 'Si es la misma persona, usa ese número en los registros parecidos de abajo.' : 'Pide su credencial antes de corregirlo.'),
                'recomendada' => $f['sugerencias'] ? 'sugerencia' : ''];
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

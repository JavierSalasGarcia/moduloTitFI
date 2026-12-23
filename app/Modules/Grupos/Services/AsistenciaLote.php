<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\Database;
use InvalidArgumentException;

/**
 * Asistencia en bloque de una sesión, pensada para el asistente por MCP (docs/ACUERDOS_DE_EVALUACION.md, «Asistencia en bloque»).
 * preparar() resuelve a quién se marcaría y no guarda nada; aplicar() guarda exactamente lo que se mostró.
 * Las personas se buscan solo entre los alumnos aceptados del grupo. Un nombre que coincide con dos no se adivina: se pregunta.
 */
final class AsistenciaLote
{
    public const MODOS = [
        'todos_excepto' => 'Asisten todos, excepto los indicados',
        'solo' => 'Asisten solo los indicados',
        'agregar' => 'Se agrega la asistencia de los indicados',
        'quitar' => 'Se quita la asistencia de los indicados',
        'teams' => 'Según el tiempo conectado en Teams',
    ];
    private const MAX = 500;

    /** @return array<string,mixed> plan de la sesión; con `dudas` no se puede guardar */
    public static function preparar(array $g, array $d): array
    {
        $modo = is_string($d['modo'] ?? null) ? $d['modo'] : '';
        if (!isset(self::MODOS[$modo])) {
            throw new InvalidArgumentException('Indica el modo: ' . implode(', ', array_keys(self::MODOS)) . '.');
        }
        $alumnos = [];
        foreach (Grupos::alumnos((int) $g['id']) as $a) {
            $alumnos[(int) $a['usuario_id']] = ['usuario_id' => (int) $a['usuario_id'], 'nombre' => (string) $a['nombre'], 'correo' => strtolower((string) $a['email'])];
        }
        if (!$alumnos) {
            throw new InvalidArgumentException('El grupo todavía no tiene alumnos aceptados.');
        }
        $texto = static fn(string $k): string => is_string($d[$k] ?? null) ? trim($d[$k]) : '';
        $sesion = null;
        if ($texto('sesion') !== '') {
            $sesion = Asistencias::sesion((int) $texto('sesion'));
            if (!$sesion || (int) $sesion['grupo_id'] !== (int) $g['id']) {
                throw new InvalidArgumentException('Esa sesión no es de este grupo.');
            }
            [$fecha, $hora] = [(string) $sesion['fecha'], (string) $sesion['hora']];
        } elseif (in_array($modo, ['agregar', 'quitar'], true)) {
            throw new InvalidArgumentException('Para corregir una sesión indica su número en «sesion».');
        } else {
            [$fecha, $hora] = Asistencias::validarMomento($texto('fecha'), $texto('hora'));
        }
        $antes = $sesion ? array_map('intval', array_column(Database::todas('SELECT usuario_id FROM gru_asistencias WHERE sesion_id = ?', [$sesion['id']]), 'usuario_id')) : [];
        $plan = ['grupo' => (int) $g['id'], 'modo' => $modo, 'sesion' => $sesion ? (int) $sesion['id'] : null, 'fecha' => $fecha, 'hora' => $hora, 'tema' => mb_substr($texto('tema'), 0, 160),
            'dudas' => [], 'ajenos' => [], 'minutos' => [], 'promedio' => null, 'minimo' => null, 'huella' => null, 'alumnos' => array_keys($alumnos), 'antes' => $antes];

        if ($modo === 'teams') {
            $presentes = self::deTeams($g, $d, $plan);
        } else {
            $indicados = [];
            foreach (self::lineas($d['personas'] ?? '') as $dicho) {
                $c = self::buscar($dicho, $alumnos);
                count($c) === 1 ? $indicados[] = $c[0]['usuario_id'] : $plan['dudas'][] = ['dicho' => $dicho, 'opciones' => $c];
            }
            if (!$indicados && !$plan['dudas'] && $modo !== 'todos_excepto') {
                throw new InvalidArgumentException('Indica al menos a una persona en «personas».');
            }
            $presentes = match ($modo) {
                'todos_excepto' => array_diff(array_keys($alumnos), $indicados),
                'solo' => $indicados,
                'agregar' => array_merge($antes, $indicados),
                'quitar' => array_diff($antes, $indicados),
            };
        }
        $justificados = Asistencias::justificadosEl((int) $g['id'], $fecha);
        $plan['presentes'] = $plan['ausentes'] = [];
        foreach ($alumnos as $id => $a) {
            $a += ['justificado' => isset($justificados[$id]), 'minutos' => $plan['minutos'][$id] ?? null];
            $plan[in_array($id, $presentes, true) ? 'presentes' : 'ausentes'][] = $a;
        }
        $plan['otras'] = $sesion ? [] : Database::todas('SELECT s.id, s.hora, s.tema, (SELECT COUNT(*) FROM gru_asistencias a WHERE a.sesion_id = s.id) AS presentes FROM gru_sesiones s WHERE s.grupo_id = ? AND s.fecha = ? ORDER BY s.hora', [$g['id'], $fecha]);
        self::sinRepetir($plan);
        return $plan;
    }

    /** Guarda el plan que se mostró. @return int sesión */
    public static function aplicar(array $g, array $plan): int
    {
        if ($plan['dudas']) {
            throw new InvalidArgumentException('Falta aclarar a quién te refieres; no se guardó nada.');
        }
        $ahora = array_map('intval', array_column(Grupos::alumnos((int) $g['id']), 'usuario_id'));
        if (array_diff($ahora, $plan['alumnos']) || array_diff($plan['alumnos'], $ahora)) {
            throw new InvalidArgumentException('Los alumnos del grupo cambiaron desde la vista previa. Prepárala de nuevo.');
        }
        self::sinRepetir($plan);
        $metodo = $plan['modo'] === 'teams' ? 'teams' : 'manual';
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = $plan['sesion'];
            if ($id === null) {
                $id = Database::ejecutar('INSERT INTO gru_sesiones (grupo_id, fecha, hora, modalidad, tema, huella, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$g['id'], $plan['fecha'], $plan['hora'], $metodo === 'teams' ? 'teams' : 'presencial', $plan['tema'], $plan['huella'], Auth::id()]);
            } else {
                // Se bloquea la sesión y se comprueba que nadie la haya cambiado (por ejemplo, con el escáner) desde la vista previa.
                $s = Database::una('SELECT id FROM gru_sesiones WHERE id = ? AND grupo_id = ? FOR UPDATE', [$id, $g['id']]);
                $antes = array_map('intval', array_column(Database::todas('SELECT usuario_id FROM gru_asistencias WHERE sesion_id = ?', [$id]), 'usuario_id'));
                if (!$s || array_diff($antes, $plan['antes']) || array_diff($plan['antes'], $antes)) {
                    throw new InvalidArgumentException('La sesión cambió desde la vista previa. Prepárala de nuevo.');
                }
            }
            foreach ($plan['presentes'] as $a) {
                Asistencias::marcar($id, $a['usuario_id'], $metodo, true, $a['minutos']);
            }
            foreach ($plan['ausentes'] as $a) {
                Asistencias::marcar($id, $a['usuario_id'], $metodo, false);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return (int) $id;
    }

    /** Una clase no se registra dos veces: ni a la misma hora ni con el mismo reporte. */
    private static function sinRepetir(array $plan): void
    {
        if ($plan['sesion'] !== null) {
            return;
        }
        $id = Database::valor('SELECT id FROM gru_sesiones WHERE grupo_id = ? AND fecha = ? AND hora = ?', [$plan['grupo'], $plan['fecha'], $plan['hora']]);
        if ($id) {
            throw new InvalidArgumentException('Ya hay una sesión de ese día a esa hora: la número ' . (int) $id . '. Para corregirla indica ese número en «sesion».');
        }
        if ($plan['huella'] !== null && Database::valor('SELECT 1 FROM gru_sesiones WHERE grupo_id = ? AND huella = ?', [$plan['grupo'], $plan['huella']])) {
            throw new InvalidArgumentException('Ese reporte ya se había importado en este grupo.');
        }
    }

    /** @return int[] presentes según el reporte leído por el asistente */
    private static function deTeams(array $g, array $d, array &$plan): array
    {
        $personas = [];
        foreach (array_slice((array) ($d['participantes'] ?? []), 0, self::MAX + 1) as $p) {
            $c = static fn(string $k): string => is_array($p) && is_string($p[$k] ?? null) ? trim($p[$k]) : '';
            $correo = strtolower($c('correo'));
            $t = $c('tiempo');
            if ($t === '' || ctype_digit($t) || !preg_match('/\d/', $t)) {
                throw new InvalidArgumentException('Escribe el tiempo de cada participante con su unidad, como aparece en el reporte: «1 h 20 min 33 s». Revisa a «' . mb_substr($c('nombre') ?: $correo, 0, 80) . '».');
            }
            $k = $correo !== '' ? $correo : 'n:' . self::plano($c('nombre'));
            $personas[$k] ??= ['nombre' => mb_substr($c('nombre') ?: $correo, 0, 160), 'correos' => filter_var($correo, FILTER_VALIDATE_EMAIL) ? [$correo] : [], 'segundos' => 0, 'organiza' => false];
            $personas[$k]['segundos'] += ReporteTeams::segundos($t);
            $personas[$k]['organiza'] = $personas[$k]['organiza'] || in_array(self::plano($c('rol')), ['organizer', 'organizador', 'organizadora'], true);
        }
        if (!$personas || count($personas) > self::MAX) {
            throw new InvalidArgumentException('En «participantes» van todas las personas del reporte (hasta ' . self::MAX . '), cada una con nombre, correo y tiempo.');
        }
        $promedio = is_string($d['promedio'] ?? null) ? trim($d['promedio']) : '';
        if ($promedio !== '' && ctype_digit($promedio)) {
            throw new InvalidArgumentException('Escribe el tiempo promedio con su unidad, como aparece en el reporte: «1 h 5 min».');
        }
        $segundos = ReporteTeams::segundos($promedio);
        $plan['promedio'] = $segundos > 0 ? $segundos : (int) round(array_sum(array_column($personas, 'segundos')) / count($personas));
        $plan['calculado'] = $segundos <= 0;
        $plan['minimo'] = (int) ceil($plan['promedio'] * ReporteTeams::MINIMO);
        ksort($personas);
        $plan['huella'] = hash('sha256', 'mcp|' . $plan['fecha'] . '|' . json_encode(array_map(static fn(array $p): int => $p['segundos'], $personas)));
        $cruce = Asistencias::cruzarTeams($g, ['personas' => array_values($personas), 'minimo' => $plan['minimo']]);
        $plan['ajenos'] = $cruce['ajenos'];
        foreach (array_merge($cruce['presentes'], $cruce['insuficientes']) as $p) {
            $plan['minutos'][$p['usuario_id']] = min(65535, intdiv($p['segundos'], 60));
        }
        return array_column($cruce['presentes'], 'usuario_id');
    }

    /** Lista de textos o texto con un nombre por renglón. @return string[] */
    private static function lineas(mixed $v): array
    {
        $v = is_array($v) ? array_filter($v, 'is_string') : (preg_split('/[\r\n;]+/', is_string($v) ? $v : '') ?: []);
        return array_slice(array_values(array_unique(array_filter(array_map(static fn(string $s): string => mb_substr(trim($s), 0, 160), $v), static fn(string $s): bool => $s !== ''))), 0, self::MAX);
    }

    /** Alumnos del grupo que corresponden a un correo, un nombre completo o parte de él, sin acentos. @return array<int,array> */
    private static function buscar(string $dicho, array $alumnos): array
    {
        if (str_contains($dicho, '@')) {
            $correos = Asistencias::equivalentes($dicho);
            return array_values(array_filter($alumnos, static fn(array $a): bool => (bool) array_intersect(Asistencias::equivalentes($a['correo']), $correos)));
        }
        $buscado = self::palabras($dicho);
        if (!$buscado) {
            return [];
        }
        $exactos = $parciales = [];
        foreach ($alumnos as $a) {
            $suyas = self::palabras($a['nombre']);
            if (!array_diff($buscado, $suyas)) {
                // Mismo nombre completo, en cualquier orden («Apellidos Nombre»).
                count($buscado) === count($suyas) ? $exactos[] = $a : $parciales[] = $a;
            }
        }
        return $exactos ?: $parciales;
    }

    /** @return string[] */
    private static function palabras(string $s): array
    {
        return array_values(array_unique(array_filter(explode(' ', self::plano($s)), static fn(string $p): bool => $p !== '')));
    }

    private static function plano(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s) ?? '');
    }
}

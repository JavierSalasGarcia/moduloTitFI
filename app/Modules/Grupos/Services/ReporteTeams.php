<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use InvalidArgumentException;

/**
 * Lector del reporte de asistencia de Microsoft Teams (CSV separado por tabuladores o comas, UTF-16 o UTF-8, en inglés o español; también
 * Excel). El reporte trae secciones numeradas: 1 resumen (clave y valor), 2 participantes (encabezado y una fila por persona), 3 entradas y
 * salidas, 4 participación. Solo se usan la 1 y la 2; si falta la 2, se suman las entradas de la 3.
 * Cuenta como asistencia estar conectado al menos el 50 % del tiempo promedio de conexión de la sesión.
 */
final class ReporteTeams
{
    public const MINIMO = 0.5;

    private const RESUMEN = [
        'titulo' => ['meeting title', 'titulo de la reunion', 'titulo de reunion'],
        'inicio' => ['start time', 'meeting start time', 'hora de inicio', 'hora de inicio de la reunion'],
        'promedio' => ['average attendance time', 'tiempo medio de asistencia', 'tiempo promedio de asistencia', 'tiempo de asistencia promedio', 'promedio de tiempo de asistencia'],
    ];
    private const COLUMNAS = [
        'nombre' => ['name', 'full name', 'nombre', 'nombre completo'],
        'entrada' => ['first join', 'join time', 'primera union', 'primera entrada', 'primer acceso', 'hora de union', 'hora de entrada', 'primera incorporacion'],
        'duracion' => ['in meeting duration', 'duration', 'duracion en la reunion', 'duracion', 'duracion de la reunion'],
        'correo' => ['email', 'e mail', 'correo', 'correo electronico'],
        'upn' => ['participant id upn', 'participant id', 'id del participante upn', 'id de participante upn', 'identificador del participante upn', 'id del participante', 'id de participante'],
        'rol' => ['role', 'rol', 'funcion'],
    ];

    /**
     * @return array{titulo:string,fecha:?string,hora:?string,promedio:int,calculado:bool,minimo:int,
     *               personas:array<int,array{nombre:string,correos:string[],segundos:int,organiza:bool}>}
     */
    public static function leer(string $bytes, bool $xlsx = false): array
    {
        $filas = $xlsx ? self::filasXlsx($bytes) : self::filasCsv($bytes);
        $seccion = 0;
        $resumen = [];
        $partes = [2 => [], 3 => []];
        $enc = [];
        foreach ($filas as $f) {
            $f = array_map(static fn($v): string => trim((string) $v), $f);
            if (implode('', $f) === '') {
                continue;
            }
            if (preg_match('/^([1-9])\.\s+\S/u', $f[0]) && implode('', array_slice($f, 1)) === '') {
                $seccion = (int) $f[0][0];
                continue;
            }
            $columnas = self::encabezado($f);
            if (isset($columnas['nombre'], $columnas['duracion'])) {
                if ($seccion < 2) {
                    $seccion = 2;        // reporte sin secciones numeradas
                }
                $enc[$seccion] = $columnas;
                continue;
            }
            if (isset($partes[$seccion], $enc[$seccion])) {
                $partes[$seccion][] = array_map(static fn(int $i): string => $f[$i] ?? '', $enc[$seccion]);
            } elseif ($seccion < 2) {
                foreach (self::RESUMEN as $k => $nombres) {
                    if (in_array(self::plano($f[0]), $nombres, true)) {
                        $resumen[$k] = $f[1] ?? '';
                    }
                }
            }
        }
        $personas = [];
        foreach ($partes[2] ?: $partes[3] as $p) {
            $correos = array_values(array_unique(array_filter([strtolower($p['correo'] ?? ''), strtolower($p['upn'] ?? '')], static fn(string $c): bool => (bool) filter_var($c, FILTER_VALIDATE_EMAIL))));
            $k = $correos[0] ?? 'n:' . self::plano($p['nombre']);
            $personas[$k] ??= ['nombre' => preg_replace('/\s+/u', ' ', $p['nombre']) ?? '', 'correos' => $correos, 'segundos' => 0, 'organiza' => false];
            $personas[$k]['segundos'] += self::segundos($p['duracion']);
            $personas[$k]['organiza'] = $personas[$k]['organiza'] || in_array(self::plano($p['rol'] ?? ''), ['organizer', 'organizador', 'organizadora'], true);
        }
        if (!$personas) {
            throw new InvalidArgumentException('El archivo no parece un reporte de asistencia de Teams: no encontré la lista de participantes con su duración.');
        }
        $promedio = self::segundos($resumen['promedio'] ?? '');
        $calculado = $promedio <= 0;
        if ($calculado) {
            $promedio = (int) round(array_sum(array_column($personas, 'segundos')) / count($personas));
        }
        [$fecha, $hora] = self::momento($resumen['inicio'] ?? '');
        if ($fecha === null) {
            foreach ($partes[2] ?: $partes[3] as $p) {
                [$fecha, $hora] = self::momento($p['entrada'] ?? '');
                if ($fecha !== null) {
                    break;
                }
            }
        }
        return ['titulo' => mb_substr($resumen['titulo'] ?? '', 0, 160), 'fecha' => $fecha, 'hora' => $hora, 'promedio' => $promedio, 'calculado' => $calculado,
            'minimo' => (int) ceil($promedio * self::MINIMO), 'personas' => array_values($personas)];
    }

    /** «1h 20m 33s», «45 min 3 s», «1 h», «01:20:33» o segundos. */
    public static function segundos(string $t): int
    {
        $t = mb_strtolower(trim($t));
        if (preg_match('/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/D', $t, $m)) {
            return isset($m[3]) ? (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3] : (int) $m[1] * 60 + (int) $m[2];
        }
        if (ctype_digit($t)) {
            return (int) $t;
        }
        $s = 0;
        preg_match_all('/(\d+)\s*(d|h|m|s)[a-z]*\.?/u', $t, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $s += (int) $x[1] * ['d' => 86400, 'h' => 3600, 'm' => 60, 's' => 1][$x[2]];
        }
        return $s;
    }

    /** Fecha y hora: «12/14/26, 12:57:14 PM» (mes/día), «14/12/26 12:57:14» y «2026-12-14 12:57». @return array{0:?string,1:?string} */
    public static function momento(string $t): array
    {
        $t = trim(str_replace(["\u{202F}", "\u{00A0}"], ' ', $t));
        if (!preg_match('~^(\d{1,4})[/.-](\d{1,2})[/.-](\d{1,4}),?\s+(\d{1,2}):(\d{2})(?::\d{2})?\s*([ap])?~iu', $t, $m)) {
            return [null, null];
        }
        [$a, $b, $c] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $ampm = strtolower($m[6] ?? '');
        if (strlen($m[1]) === 4) {
            [$y, $mes, $dia] = [$a, $b, $c];
        } else {
            $y = $c < 100 ? 2000 + $c : $c;
            // El reporte en inglés escribe mes/día y hora de 12 horas; el de español, día/mes. «a. m.» con punto es español.
            $ingles = $ampm !== '' && !preg_match('/[ap]\.\s*m/iu', $t);
            [$mes, $dia] = $a > 12 ? [$b, $a] : ($b > 12 || $ingles ? [$a, $b] : [$b, $a]);
        }
        if (!checkdate($mes, $dia, $y)) {
            return [null, null];
        }
        $h = (int) $m[4];
        if ($ampm !== '') {
            $h = $h % 12 + ($ampm === 'p' ? 12 : 0);
        }
        return [sprintf('%04d-%02d-%02d', $y, $mes, $dia), sprintf('%02d:%02d:00', min(23, $h), (int) $m[5])];
    }

    private static function plano(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s) ?? '');
    }

    /** @return array<string,int> columna conocida => posición */
    private static function encabezado(array $f): array
    {
        $r = [];
        foreach ($f as $i => $t) {
            $p = self::plano($t);
            foreach (self::COLUMNAS as $k => $nombres) {
                if (!isset($r[$k]) && in_array($p, $nombres, true)) {
                    $r[$k] = $i;
                }
            }
        }
        return $r;
    }

    private static function filasCsv(string $b): array
    {
        if (str_starts_with($b, "\xFF\xFE")) {
            $b = mb_convert_encoding(substr($b, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($b, "\xFE\xFF")) {
            $b = mb_convert_encoding(substr($b, 2), 'UTF-8', 'UTF-16BE');
        } elseif (substr_count(substr($b, 0, 400), "\0") > 50) {
            $b = mb_convert_encoding($b, 'UTF-8', ($b[1] ?? '') === "\0" ? 'UTF-16LE' : 'UTF-16BE');
        } elseif (!mb_check_encoding($b, 'UTF-8')) {
            $b = mb_convert_encoding($b, 'UTF-8', 'Windows-1252');
        }
        $b = preg_replace('/^\x{FEFF}/u', '', $b) ?? $b;
        $n = ["\t" => substr_count($b, "\t"), ';' => substr_count($b, ';'), ',' => substr_count($b, ',')];
        // Las fechas llevan coma: el tabulador manda si aparece.
        $sep = $n["\t"] > 5 ? "\t" : ($n[';'] > $n[','] ? ';' : ',');
        $flujo = fopen('php://temp', 'r+');
        fwrite($flujo, $b);
        rewind($flujo);
        $filas = [];
        while (($f = fgetcsv($flujo, 0, $sep, '"', '')) !== false && count($filas) < 5000) {
            $filas[] = $f === [null] ? [''] : $f;
        }
        fclose($flujo);
        return $filas;
    }

    private static function filasXlsx(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rtx') ?: throw new InvalidArgumentException('Sin carpeta temporal.');
        file_put_contents($tmp, $bytes);
        try {
            return \App\Modules\Profesores\Services\CargaRrhh::leer($tmp, 'reporte.xlsx');
        } finally {
            @unlink($tmp);
        }
    }
}

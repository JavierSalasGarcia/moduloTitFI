<?php
declare(strict_types=1);

namespace App\Modules\Reinscripciones\Services;

use App\Core\Database;
use App\Core\PadronAlumnos;
use InvalidArgumentException;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * Carga de los grupos ofertados (Excel con las columnas de CursosHorarios: una hoja por día), de los horarios inscritos y del historial de SICDE (CSV).
 * Se pueden repetir: los grupos sustituyen a todos los del periodo; los horarios y el historial, solo a los de los alumnos que vienen en el archivo.
 * No avisa a nadie ni toca las solicitudes.
 */
final class CargaHorarios
{
    private const MAX_FILAS = 60000;
    private const COLS_GRUPOS = ['claveasignatura' => 'clave', 'nombreasignatura' => 'nombre', 'grupo' => 'grupo', 'dia' => 'dia', 'horadeinicio' => 'inicio', 'horadetermino' => 'fin'];
    private const COLS_HORARIOS = ['cuenta' => 'cuenta', 'asignatura' => 'asignatura', 'grupo' => 'grupo', 'dia' => 'dia', 'hora_inicio' => 'inicio', 'hora_termino' => 'fin'];

    /** Solo estas: la calificación y el tipo de evaluación del archivo no se leen. */
    private const COLS_HISTORIAL = ['cuenta' => 'cuenta', 'plan_version' => 'plan', 'periodo_inicio' => 'ingreso', 'estado' => 'estado', 'clave' => 'clave', 'nombre' => 'nombre', 'caracter' => 'caracter', 'periodo_ideal' => 'periodo'];

    /** @return array{grupos:int,sin_horario:int,errores:string[]} */
    public static function grupos(string $ruta, string $nombre, string $fecha, array $periodo, int $porId): array
    {
        self::revisarArchivo($nombre, $fecha, 'xlsx', (string) $periodo['clave']);
        $filas = $errores = $grupos = [];
        foreach (self::libro($ruta) as [$donde, $f]) {
            $clave = strtoupper(trim($f['clave'] ?? ''));
            $grupo = mb_strtoupper(trim($f['grupo'] ?? ''));
            if ($clave === '' && $grupo === '') {
                continue;
            }
            if (!preg_match('/^[A-Z0-9]{2,12}$/', $clave) || !preg_match('/^[\p{L}\p{N} \-\/]{1,12}$/u', $grupo)) {
                $errores[] = $donde . ': clave o grupo no válido';
                continue;
            }
            $b = self::bloque($f);
            if ($b === false) {
                $errores[] = $donde . ': día u hora no válidos (' . $clave . ' grupo ' . $grupo . ')';
            }
            $k = $clave . '|' . Traslapes::normalGrupo($grupo);
            $grupos[$k] ??= [$clave, $grupo, mb_substr(trim($f['nombre'] ?? ''), 0, 160)];
            if ($b) {
                $x = $b[0] . '|' . $b[1];
                $filas[$k][$x] = [$b[0], $b[1], max($b[2], $filas[$k][$x][2] ?? 0)];
            }
        }
        if (!$filas) {
            throw new InvalidArgumentException('El archivo no tiene ningún grupo con horario; no se cambió nada.');
        }
        $pid = (int) $periodo['id'];
        self::transaccion(static function () use ($pid, $grupos, $filas): void {
            Database::ejecutar('DELETE FROM reins_grupos WHERE periodo_id = ?', [$pid]);
            $ins = Database::pdo()->prepare('INSERT INTO reins_grupos (periodo_id, clave, grupo, dia, inicio, fin, nombre) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($grupos as $k => [$clave, $grupo, $nombre]) {
                foreach ($filas[$k] ?? [[0, 0, 0]] as [$d, $i, $f]) {
                    $ins->execute([$pid, $clave, $grupo, $d, $i, $f, $nombre]);
                }
            }
        }, $pid, 'grupos', $fecha, count($grupos), $porId);
        return ['grupos' => count($grupos), 'sin_horario' => count(array_diff_key($grupos, $filas)), 'errores' => $errores];
    }

    /** @return array{alumnos:int,fuera_padron:int,errores:string[]} */
    public static function horarios(string $ruta, string $nombre, string $fecha, array $periodo, int $porId): array
    {
        self::revisarArchivo($nombre, $fecha, 'csv', (string) $periodo['clave']);
        $alumnos = $errores = $malos = [];
        foreach (self::csv($ruta, self::COLS_HORARIOS) as $n => $f) {
            $b = self::bloque($f);
            [$clave, $asig] = array_pad(explode(' ', $f['asignatura'], 2), 2, '');
            if (!PadronAlumnos::cuentaValida($f['cuenta']) || !$b || $clave === '') {
                // Un horario a medias diría que no hay cruces donde sí los hay: ese alumno conserva el que tenía.
                $malos[PadronAlumnos::normalizarCuenta($f['cuenta'])] = true;
                $errores[] = 'línea ' . $n . ': ' . ($b && $clave !== '' ? 'número de cuenta no válido' : 'asignatura, día u hora no válidos');
                continue;
            }
            $c = &$alumnos['c' . PadronAlumnos::normalizarCuenta($f['cuenta'])][$clave . '|' . $f['grupo']];
            $c ??= ['clave' => strtoupper($clave), 'nombre' => trim($asig), 'grupo' => $f['grupo'], 'bloques' => []];
            if (!in_array($b, $c['bloques'], true)) {
                $c['bloques'][] = $b;
            }
            unset($c);
        }
        foreach (array_keys($malos) as $m) {
            unset($alumnos['c' . $m]);
        }
        if (!$alumnos) {
            throw new InvalidArgumentException('El archivo no tiene ningún horario completo; no se cambió nada.');
        }
        $padron = array_flip(array_column(Database::todas('SELECT DISTINCT cuenta_indice FROM alumnos_padron'), 'cuenta_indice'));
        $fuera = 0;
        $pid = (int) $periodo['id'];
        self::transaccion(static function () use ($pid, $alumnos, $fecha, $padron, &$fuera): void {
            foreach ($alumnos as $cuenta => $clases) {
                $cuenta = substr((string) $cuenta, 1);
                $fuera += isset($padron[PadronAlumnos::indice($cuenta)]) ? 0 : 1;
                Traslapes::ponerHorario($pid, $cuenta, array_values($clases), $fecha);
            }
        }, $pid, 'horarios', $fecha, count($alumnos), $porId);
        return ['alumnos' => count($alumnos), 'fuera_padron' => $fuera, 'errores' => $errores];
    }

    /**
     * Historial académico: la situación de cada asignatura, sin calificaciones. No depende del periodo de captura.
     * @return array{alumnos:int,fuera_padron:int,errores:string[]}
     */
    public static function historial(string $ruta, string $nombre, string $fecha): array
    {
        self::revisarArchivo($nombre, $fecha, 'csv');
        $catalogo = [];
        foreach (Database::todas('SELECT plan_version, clave, caracter, periodo_ideal FROM reins_ua') as $u) {
            $catalogo[$u['plan_version']][$u['clave']] = [(string) $u['caracter'], (string) $u['periodo_ideal']];
        }
        $alumnos = $errores = $malos = [];
        foreach (self::csv($ruta, self::COLS_HISTORIAL) as $n => $f) {
            $cuenta = 'c' . PadronAlumnos::normalizarCuenta($f['cuenta']);
            $plan = Reinscripciones::planDeCatalogo(strtoupper($f['plan']));
            $clave = strtoupper($f['clave']);
            $e = ['aprobada' => 'A', 'reprobada' => 'R', 'inscrita' => 'I', 'pendiente' => 'P'][mb_strtolower($f['estado'])] ?? '';
            if (!PadronAlumnos::cuentaValida($f['cuenta']) || $e === '' || !preg_match('/^[A-Z0-9]{2,12}$/', $clave) || !preg_match('/^[A-Z]{2,8}-[A-Z0-9]{1,6}$/', $plan) || !preg_match('/^(\d{4}[AB])?$/i', $f['ingreso'])) {
                // Un historial a medias sugeriría lo que ya aprobó: ese alumno conserva el que tenía.
                $malos[$cuenta] = true;
                $errores[] = 'línea ' . $n . ': cuenta, plan, clave, periodo de inicio o estado no válidos';
                continue;
            }
            $x = &$alumnos[$cuenta][$plan];
            $x ??= ['ingreso' => strtoupper($f['ingreso']), 'ua' => []];
            // Si viene repetida vale la situación más avanzada. Lo que el catálogo ya dice no se vuelve a guardar.
            if (strpos('PRIA', $e) >= strpos('PRIA', $x['ua'][$clave][0] ?? 'P')) {
                $c = $catalogo[$plan][$clave] ?? null;
                $x['ua'][$clave] = $c === [strtoupper($f['caracter']), $f['periodo']] ? [$e] : [$e, mb_substr(strtoupper($f['caracter']), 0, 10), mb_substr($f['periodo'], 0, 4), $c ? '' : mb_substr($f['nombre'], 0, 160)];
            }
            unset($x);
        }
        $alumnos = array_diff_key($alumnos, $malos);
        if (!$alumnos) {
            throw new InvalidArgumentException('El archivo no tiene ningún historial completo; no se cambió nada.');
        }
        $padron = array_flip(array_column(Database::todas('SELECT DISTINCT cuenta_indice FROM alumnos_padron'), 'cuenta_indice'));
        $fuera = 0;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($alumnos as $cuenta => $planes) {
                $fuera += isset($padron[PadronAlumnos::indice(substr((string) $cuenta, 1))]) ? 0 : 1;
                Recomendacion::ponerHistorial(substr((string) $cuenta, 1), $planes, $fecha);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return ['alumnos' => count($alumnos), 'fuera_padron' => $fuera, 'errores' => $errores];
    }

    // ------------------------------------------------------------------ utilidades

    /** Renglones con datos de un CSV, solo con las columnas del mapa. @return \Generator<int,array<string,string>> por número de línea */
    private static function csv(string $ruta, array $mapa): \Generator
    {
        $a = fopen($ruta, 'rb') ?: throw new InvalidArgumentException('No se pudo leer el archivo.');
        $linea = preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($a)) ?? '';
        $sep = substr_count($linea, ';') > substr_count($linea, ',') ? ';' : ',';
        $pos = self::columnas(str_getcsv(rtrim($linea, "\r\n"), $sep, '"', ''), $mapa);
        if (count($pos) < count($mapa)) {
            throw new InvalidArgumentException('La primera línea debe tener las columnas ' . implode(', ', array_keys($mapa)) . '.');
        }
        for ($n = 2; ($v = fgetcsv($a, null, $sep, '"', '')) !== false; $n++) {
            if ($n > self::MAX_FILAS * 10) {
                throw new InvalidArgumentException('El archivo tiene demasiados renglones; no se cambió nada.');
            }
            $f = array_map(static fn($p) => trim((string) ($v[$p] ?? '')), $pos);
            if (implode('', $f) !== '') {
                yield $n => $f;
            }
        }
        fclose($a);
    }

    private static function revisarArchivo(string $nombre, string $fecha, string $ext, string $periodo = ''): void
    {
        if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== $ext) {
            throw new InvalidArgumentException('Sube un archivo .' . $ext . '.');
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha || $fecha > date('Y-m-d')) {
            throw new InvalidArgumentException('Indica de qué día son los datos; no puede ser una fecha futura.');
        }
        // El nombre suele traer el periodo: evita cargar por error el de otro semestre.
        if ($periodo !== '' && preg_match('/(?<!\d)(20\d{2}[AB])(?![A-Z0-9])/i', $nombre, $m) && strtoupper($m[1]) !== $periodo) {
            throw new InvalidArgumentException('El archivo dice ' . strtoupper($m[1]) . ' y el periodo vigente es ' . $periodo . '. No se cambió nada.');
        }
    }

    private static function transaccion(callable $guardar, int $pid, string $tipo, string $fecha, int $n, int $porId): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $guardar();
            Database::ejecutar(
                'INSERT INTO reins_cargas (periodo_id, tipo, fecha_dato, registros, cargado_por, cargado_en) VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE fecha_dato = VALUES(fecha_dato), registros = VALUES(registros), cargado_por = VALUES(cargado_por), cargado_en = NOW()',
                [$pid, $tipo, $fecha, $n, $porId]
            );
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** @return array<string,int> campo => posición */
    private static function columnas(array $celdas, array $mapa): array
    {
        $r = [];
        foreach ($celdas as $i => $c) {
            $c = strtr(mb_strtolower(trim((string) $c)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
            if (isset($mapa[$c])) {
                $r[$mapa[$c]] ??= $i;
            }
        }
        return $r;
    }

    /** [día, inicio, fin] en minutos; null si no trae horario; false si no es válido. */
    private static function bloque(array $f): array|null|false
    {
        $d = mb_strtolower(trim((string) ($f['dia'] ?? '')));
        $i = trim((string) ($f['inicio'] ?? ''));
        $t = trim((string) ($f['fin'] ?? ''));
        if ($d === '' && $i === '' && $t === '') {
            return null;
        }
        $dia = ctype_digit($d) ? (int) $d : (int) array_search(mb_substr(strtr($d, ['é' => 'e', 'á' => 'a']), 0, 3), ['', 'lun', 'mar', 'mie', 'jue', 'vie', 'sab'], true);
        $min = static function (string $h): ?int {
            if (preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $h, $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
                return (int) $m[1] * 60 + (int) $m[2];
            }
            return is_numeric($h) && (float) $h > 0 && (float) $h < 1 ? (int) round((float) $h * 1440) : null;   // Excel guarda la hora como fracción del día
        };
        [$i, $t] = [$min($i), $min($t)];
        return isset(Traslapes::DIAS[$dia]) && $i !== null && $t !== null && $t > $i ? [$dia, $i, $t] : false;
    }

    /** Renglones de todas las hojas que tienen las columnas de grupos. @return \Generator<int,array{0:string,1:array<string,string>}> */
    private static function libro(string $ruta): \Generator
    {
        $zip = new ZipArchive();
        if ($zip->open($ruta, ZipArchive::RDONLY) !== true || $zip->locateName('xl/workbook.xml') === false) {
            throw new InvalidArgumentException('El archivo no es un libro de Excel válido (.xlsx).');
        }
        $hojas = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/(sheet\d+)\.xml$#', $n, $m)) {
                $hojas[$m[1]] = $n;
            }
        }
        ksort($hojas, SORT_NATURAL);
        $textos = self::textos($zip, $ruta);
        $zip->close();
        $total = 0;
        $alguna = false;
        foreach ($hojas as $hoja => $interno) {
            $pos = null;
            $vacias = $n = 0;
            foreach (self::filas($ruta, $interno, $textos) as $celdas) {
                $n++;
                if (!array_filter($celdas, static fn($c) => $c !== '')) {
                    // Estos libros traen formato hasta el último renglón posible: tras muchos vacíos seguidos ya no hay datos.
                    if (++$vacias > 2000) {
                        break;
                    }
                    continue;
                }
                $vacias = 0;
                if ($pos === null) {
                    $p = self::columnas($celdas, self::COLS_GRUPOS);
                    if (count($p) === count(self::COLS_GRUPOS)) {
                        $pos = $p;
                        $alguna = true;
                    } elseif ($n > 20) {
                        break;
                    }
                    continue;
                }
                if (++$total > self::MAX_FILAS) {
                    throw new InvalidArgumentException('El archivo tiene demasiados renglones; no se cambió nada.');
                }
                yield [$hoja . ' renglón ' . $n, array_map(static fn($p) => (string) ($celdas[$p] ?? ''), $pos)];
            }
        }
        if (!$alguna) {
            throw new InvalidArgumentException('Ninguna hoja tiene las columnas claveAsignatura, nombreAsignatura, grupo, dia, horaDeInicio y horaDeTermino.');
        }
    }

    /** @return string[] textos compartidos del libro */
    private static function textos(ZipArchive $zip, string $ruta): array
    {
        $e = $zip->statName('xl/sharedStrings.xml');
        if ($e === false) {
            return [];
        }
        if ($e['size'] > 30 * 1024 * 1024) {
            throw new InvalidArgumentException('El archivo tiene demasiado texto para leerlo.');
        }
        $r = [];
        $x = self::abrir($ruta, 'xl/sharedStrings.xml');
        while ($x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'si') {
                $r[] = $x->readString();
            }
        }
        $x->close();
        return $r;
    }

    private static function abrir(string $ruta, string $interno): XMLReader
    {
        $x = new XMLReader();
        if (!@$x->open('zip://' . $ruta . '#' . $interno, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new InvalidArgumentException('No se pudo leer el libro de Excel.');
        }
        return $x;
    }

    /** Celdas de cada renglón por número de columna, sin cargar la hoja completa. */
    private static function filas(string $ruta, string $interno, array $textos): \Generator
    {
        $x = self::abrir($ruta, $interno);
        $f = null;
        while (@$x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'row') {
                if ($x->isEmptyElement) {
                    yield [];
                } else {
                    $f = [];
                }
            } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'row') {
                yield $f ?? [];
            } elseif ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'c' && !$x->isEmptyElement) {
                $col = 0;
                foreach (str_split(preg_replace('/\d+$/', '', (string) $x->getAttribute('r')) ?? '') as $l) {
                    $col = $col * 26 + ord($l) - 64;
                }
                $tipo = $x->getAttribute('t');
                $v = '';
                while ($x->read() && !($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'c')) {
                    if ($x->nodeType === XMLReader::ELEMENT && in_array($x->localName, ['v', 't'], true)) {
                        $v .= $x->readString();
                    }
                }
                $f[$col] = trim($tipo === 's' ? ($textos[(int) $v] ?? '') : $v);
            }
        }
        $x->close();
    }
}

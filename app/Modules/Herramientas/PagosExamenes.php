<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\Auth;
use App\Core\Database;
use RuntimeException;
use XMLReader;

/**
 * Pagos de exámenes extraordinarios (docs/PAGOS_EXAMENES.md). Lee el libro que exporta el reporte de referencias de Control
 * Escolar, lo suma por carrera, profesor y materia, y con eso arma los cuadernos de firma, el concentrado y las etiquetas.
 * Del archivo solo se conservan esas sumas: nombres y números de cuenta de alumnos se descartan al leerlo.
 */
final class PagosExamenes
{
    /** Carrera => [nombre, como se escribe en «Programa educativo» del formato]. El orden es el de los cuadernos. */
    public const CARRERAS = [
        'ICI' => ['Ingeniería Civil', 'ING. CIVIL'],
        'ICO' => ['Ingeniería en Computación', 'ING. EN COMPUTACIÓN'],
        'IEL' => ['Ingeniería en Electrónica', 'ING. EN ELECTRÓNICA'],
        'IME' => ['Ingeniería Mecánica', 'ING. MECÁNICA'],
        'ISES' => ['Ingeniería en Sistemas Energéticos Sustentables', 'ING. EN SISTEMAS ENERGÉTICOS SUSTENTABLES'],
        'IIA' => ['Ingeniería en Inteligencia Artificial', 'ING. EN INTELIGENCIA ARTIFICIAL'],
        'OTR' => ['Otros planes', 'OTROS PLANES'],
    ];
    /** Renglones por página del cuaderno en PDF: de aquí sale la página que se anota en el concentrado y en las etiquetas. */
    public const POR_PAGINA = 14;
    /** Renglones que admite la última hoja de un corte para que quepa además el cierre (subtotal y firmas); si trae más, el cierre va en la hoja siguiente. */
    public const CIERRE_MAX = 10;
    /** Renglones de desglose que caben en una etiqueta; si un profesor tiene más, sigue en otra etiqueta. */
    public const POR_ETIQUETA = 8;
    public const MAX_BYTES = 10 * 1024 * 1024;
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const DEPENDENCIAS = ['subdireccion_academica', 'titular_de_la_subdireccion_academica', 'subdireccion_administrativa', 'titular_de_la_subdireccion_administrativa'];

    /** Entra la administración del sitio y las Subdirecciones Académica y Administrativa. */
    public static function puedeEntrar(): bool
    {
        return Auth::tieneRol('admin') || (bool) array_intersect(Auth::deptoClaves(), self::DEPENDENCIAS);
    }

    public static function periodoValido(string $p): bool
    {
        return (bool) preg_match('/^20\d\d[A-Z]$/D', $p);
    }

    public static function huella(string $periodo, string $referencia): string
    {
        return substr(hash('sha256', $periodo . '|' . $referencia), 0, 16);
    }

    /** @return array<int,array<string,mixed>> los periodos cargados, del más reciente al más antiguo, cada uno con sus cortes */
    public static function periodos(): array
    {
        $r = [];
        foreach (Database::todas('SELECT * FROM pex_periodos ORDER BY periodo DESC') as $p) {
            $p['cortes'] = Database::todas(
                'SELECT c.*, (SELECT COUNT(DISTINCT r.profesor) FROM pex_renglones r WHERE r.corte_id = c.id) AS profesores
                   FROM pex_cortes c WHERE c.periodo = ? ORDER BY c.numero DESC', [$p['periodo']]);
            $r[] = $p;
        }
        return $r;
    }

    public static function periodo(string $p): ?array
    {
        return self::periodoValido($p) ? Database::una('SELECT * FROM pex_periodos WHERE periodo = ?', [$p]) : null;
    }

    /** Un corte con los datos de su periodo (costo, centro de costo, proyecto y firmantes). */
    public static function corte(int $id): ?array
    {
        return Database::una(
            'SELECT c.*, p.costo_unitario, p.centro_costo, p.proyecto, p.elaboro, p.autorizo, p.cotejo,
                    (SELECT MAX(u.numero) FROM pex_cortes u WHERE u.periodo = c.periodo) AS ultimo
               FROM pex_cortes c JOIN pex_periodos p ON p.periodo = c.periodo WHERE c.id = ?', [$id]);
    }

    public static function carrera(string $clavePlan, string $plan): string
    {
        if (preg_match('/ISES|ICI|ICO|IEL|IME|IIA/', strtoupper($clavePlan), $m)) {
            return $m[0];
        }
        $plan = strtoupper($plan);
        foreach (['ENERGETICOS' => 'ISES', 'INTELIGENCIA' => 'IIA', 'COMPUTACION' => 'ICO', 'ELECTRONICA' => 'IEL', 'MECANIC' => 'IME', 'CIVIL' => 'ICI'] as $palabra => $clave) {
            if (str_contains($plan, $palabra)) {
                return $clave;
            }
        }
        return 'OTR';
    }

    /**
     * Lee el libro «datos.xlsx» del reporte. Solo cuenta los pagos de examen extraordinario que ya tienen profesor.
     * @return array<string,array{pagos:array<string,string>,otros:int,sin_profesor:int}> por periodo; en `pagos`, la huella de
     *         cada pago y su renglón "carrera|profesor|materia"
     */
    public static function leerExcel(string $ruta, string $nombre): array
    {
        if (!class_exists(\ZipArchive::class) || !class_exists(XMLReader::class)) {
            throw new RuntimeException('Este servidor no puede leer archivos de Excel.');
        }
        if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new RuntimeException('El archivo debe ser el libro de Excel (.xlsx) que descarga el reporte de Control Escolar.');
        }
        $tam = @filesize($ruta);
        if (!$tam || $tam > self::MAX_BYTES) {
            throw new RuntimeException('El archivo está vacío o pesa más de ' . (int) (self::MAX_BYTES / 1048576) . ' MB.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($ruta, \ZipArchive::RDONLY) !== true || $zip->locateName('[Content_Types].xml') === false) {
            throw new RuntimeException('El archivo no es un libro de Excel válido (.xlsx).');
        }
        $hoja = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n) && ($hoja === null || strnatcmp($n, $hoja) < 0)) {
                $hoja = $n;
            }
        }
        $zip->close();
        if ($hoja === null) {
            throw new RuntimeException('El libro no tiene hojas.');
        }
        $compartidas = self::compartidas($ruta);
        $x = new XMLReader();
        if (!@$x->open('zip://' . $ruta . '#' . $hoja, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('No se pudo leer la hoja de cálculo.');
        }
        $col = [];
        $res = [];
        $fila = [];
        $letra = '';
        $tipo = '';
        $leidas = 0;
        while (@$x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'c') {
                $letra = preg_replace('/\d+/', '', (string) $x->getAttribute('r')) ?? '';
                $tipo = (string) $x->getAttribute('t');
            } elseif ($x->nodeType === XMLReader::ELEMENT && ($x->localName === 'v' || $x->localName === 't') && $letra !== '') {
                $v = $x->readString();
                $fila[$letra] = ($fila[$letra] ?? '') . ($tipo === 's' ? ($compartidas[(int) $v] ?? '') : $v);
            } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'row') {
                if (!$col) {
                    foreach ($fila as $l => $titulo) {
                        $col[strtoupper(trim($titulo))] = $l;
                    }
                    foreach (['PERIODO', 'CONCEPTO', 'MATERIA', 'PROFESOR'] as $necesaria) {
                        if (!isset($col[$necesaria])) {
                            $x->close();
                            throw new RuntimeException('El archivo no es el del reporte: falta la columna ' . $necesaria . '. Descárgalo con el botón de descarga del reporte, sin cambiarle nada.');
                        }
                    }
                } else {
                    $leidas++;
                    $d = static fn(string $k): string => trim(preg_replace('/\s+/u', ' ', (string) ($fila[$col[$k] ?? ''] ?? '')) ?? '');
                    $periodo = strtoupper($d('PERIODO'));
                    if (self::periodoValido($periodo)) {
                        $res[$periodo] ??= ['pagos' => [], 'otros' => 0, 'sin_profesor' => 0];
                        $profesor = mb_strtoupper($d('PROFESOR'));
                        if (!str_contains(strtoupper($d('CONCEPTO')), 'EXTRAORDINARIO')) {
                            $res[$periodo]['otros']++;
                        } elseif ($profesor === '' || $profesor === 'N/A') {
                            $res[$periodo]['sin_profesor']++;
                        } else {
                            $llave = self::carrera($d('CLAVE_PLAN'), $d('PLAN_DE_ESTUDIOS')) . '|' . mb_substr($profesor, 0, 160) . '|' . mb_substr(mb_strtoupper($d('MATERIA')), 0, 200);
                            $ref = $d('REFERENCIA') !== '' ? $d('REFERENCIA') : $d('NUMERO_DE_CUENTA') . '/' . $d('CLAVE_MATERIA') . '/' . $d('MATERIA') . '/' . $d('FECHA_DE_PAGO');
                            $res[$periodo]['pagos'][self::huella($periodo, $ref)] = $llave;
                        }
                    }
                }
                $fila = [];
                $letra = '';
            }
        }
        $x->close();
        if (!$res) {
            throw new RuntimeException($leidas ? 'El archivo no trae periodos reconocibles (2026B, 2027A…).' : 'El archivo no trae pagos.');
        }
        return $res;
    }

    /** @return array<int,string> */
    private static function compartidas(string $ruta): array
    {
        $x = new XMLReader();
        if (!@$x->open('zip://' . $ruta . '#xl/sharedStrings.xml', null, LIBXML_NONET | LIBXML_COMPACT)) {
            return [];
        }
        $r = [];
        $actual = null;
        while (@$x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'si') {
                $actual = '';
                if ($x->isEmptyElement) {
                    $r[] = '';
                    $actual = null;
                }
            } elseif ($x->nodeType === XMLReader::ELEMENT && $x->localName === 't' && $actual !== null) {
                $actual .= $x->readString();
            } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'si') {
                $r[] = (string) $actual;
                $actual = null;
            }
        }
        $x->close();
        return $r;
    }

    /**
     * Abre un corte con los pagos del archivo que no estaban en cortes anteriores del periodo. Un periodo nuevo hereda costo,
     * centro de costo, proyecto y firmantes del más reciente.
     * @param array{pagos:array<string,string>,otros:int,sin_profesor:int} $datos
     * @return array{corte:int,numero:int,nuevos:int,repetidos:int} `corte` es 0 cuando no había pagos nuevos
     */
    public static function guardar(string $periodo, array $datos, ?int $usuarioId): array
    {
        if (!self::periodoValido($periodo)) {
            throw new RuntimeException('Periodo no válido.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $ya = array_flip(array_column(Database::todas('SELECT huella FROM pex_pagos WHERE periodo = ?', [$periodo]), 'huella'));
            $nuevos = array_diff_key($datos['pagos'], $ya);
            $repetidos = count($datos['pagos']) - count($nuevos);
            if (!$nuevos) {
                $pdo->rollBack();
                return ['corte' => 0, 'numero' => 0, 'nuevos' => 0, 'repetidos' => $repetidos];
            }
            if (!Database::una('SELECT periodo FROM pex_periodos WHERE periodo = ?', [$periodo])) {
                $previo = Database::una('SELECT * FROM pex_periodos ORDER BY periodo DESC LIMIT 1') ?? [];
                Database::ejecutar(
                    'INSERT INTO pex_periodos (periodo, costo_unitario, centro_costo, proyecto, elaboro, autorizo, cotejo) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$periodo, $previo['costo_unitario'] ?? 69.5, $previo['centro_costo'] ?? '20501', $previo['proyecto'] ?? 'EXEEP1', $previo['elaboro'] ?? '', $previo['autorizo'] ?? '', $previo['cotejo'] ?? '']
                );
            }
            $numero = 1 + (int) Database::valor('SELECT COALESCE(MAX(numero), 0) FROM pex_cortes WHERE periodo = ? FOR UPDATE', [$periodo]);
            Database::ejecutar('INSERT INTO pex_cortes (periodo, numero, examenes, repetidos, otros_conceptos, sin_profesor, cargado_por) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$periodo, $numero, count($nuevos), $repetidos, (int) $datos['otros'], (int) $datos['sin_profesor'], $usuarioId]);
            $corte = (int) $pdo->lastInsertId();
            $st = $pdo->prepare('INSERT INTO pex_renglones (corte_id, carrera, profesor, materia, cantidad) VALUES (?, ?, ?, ?, ?)');
            foreach (self::renglones($nuevos) as [$carrera, $profesor, $materia, $cantidad]) {
                $st->execute([$corte, isset(self::CARRERAS[$carrera]) ? $carrera : 'OTR', $profesor, $materia, min(65535, $cantidad)]);
            }
            foreach (array_chunk(array_keys($nuevos), 400) as $lote) {
                $pdo->prepare('INSERT INTO pex_pagos (periodo, huella, corte_id) VALUES ' . implode(',', array_fill(0, count($lote), '(?,?,?)')))
                    ->execute(array_merge(...array_map(static fn($h): array => [$periodo, (string) $h, $corte], $lote)));
            }
            $pdo->commit();
            return ['corte' => $corte, 'numero' => $numero, 'nuevos' => count($nuevos), 'repetidos' => $repetidos];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** «GEOTECNIA 2» y «GEOTECNIA II» son la misma materia en dos planes: para compararlas, los números van en romanos. */
    public static function materiaCanonica(string $m): string
    {
        return preg_replace_callback('/\b(10|[1-9])\b/', static fn(array $x): string => ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'][(int) $x[1]], $m) ?? $m;
    }

    /**
     * Suma los pagos por carrera, profesor y materia. Las variantes de nombre de una misma materia van en un solo renglón, con
     * el nombre que más se repite (así lo lleva el formato de la Subdirección Administrativa).
     * @param array<string,string> $pagos huella => "carrera|profesor|materia"
     * @return array<int,array{0:string,1:string,2:string,3:int}>
     */
    public static function renglones(array $pagos): array
    {
        $g = [];
        foreach ($pagos as $llave) {
            [$carrera, $profesor, $materia] = explode('|', (string) $llave, 3) + ['', '', ''];
            $k = $carrera . '|' . $profesor . '|' . self::materiaCanonica($materia);
            $g[$k][$materia] = ($g[$k][$materia] ?? 0) + 1;
        }
        $r = [];
        foreach ($g as $k => $variantes) {
            [$carrera, $profesor, $canonica] = explode('|', (string) $k, 3);
            $max = max($variantes);
            $nombre = isset($variantes[$canonica]) && $variantes[$canonica] === $max ? $canonica : (string) array_search($max, $variantes, true);
            $r[] = [$carrera, $profesor, $nombre, (int) array_sum($variantes)];
        }
        return $r;
    }

    /** Datos del formato que captura la persona: los del periodo valen para todos sus cortes; fecha y folio son del corte. */
    public static function ajustar(array $corte, array $c): void
    {
        $costo = round((float) str_replace(',', '.', (string) ($c['costo_unitario'] ?? '')), 2);
        if ($costo <= 0 || $costo > 99999) {
            throw new RuntimeException('Escribe el costo unitario, por ejemplo 69.50.');
        }
        $fecha = trim((string) ($c['fecha'] ?? ''));
        if ($fecha !== '' && !preg_match('/^\d{4}-\d\d-\d\d$/D', $fecha)) {
            throw new RuntimeException('La fecha no es válida.');
        }
        $t = static fn(string $k, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($c[$k] ?? '')) ?? ''), 0, $max);
        Database::ejecutar('UPDATE pex_periodos SET costo_unitario = ?, centro_costo = ?, proyecto = ?, elaboro = ?, autorizo = ?, cotejo = ? WHERE periodo = ?',
            [$costo, $t('centro_costo', 30), $t('proyecto', 30), $t('elaboro', 160), $t('autorizo', 160), $t('cotejo', 160), $corte['periodo']]);
        Database::ejecutar('UPDATE pex_cortes SET fecha = ?, folio = ? WHERE id = ?', [$fecha !== '' ? $fecha : null, $t('folio', 40), $corte['id']]);
    }

    /** Solo se puede retirar el último corte de un periodo (una carga equivocada): sus pagos vuelven a estar pendientes. */
    public static function eliminar(array $corte): void
    {
        if ((int) $corte['numero'] !== (int) $corte['ultimo']) {
            throw new RuntimeException('Solo se puede retirar el último corte del periodo.');
        }
        Database::ejecutar('DELETE FROM pex_cortes WHERE id = ?', [$corte['id']]);
    }

    /**
     * Los cuadernos del periodo: por corte y carrera, sus renglones en el orden del formato (profesor y materia). El número de
     * renglón y la página siguen de un corte al siguiente, así que cada carrera lleva un solo cuaderno por periodo.
     * @return array<int,array<string,array<int,array{n:int,pagina:int,profesor:string,materia:string,cantidad:int,importe:float}>>> por número de corte
     */
    public static function cuadernos(string $periodo, float $costo): array
    {
        $r = [];
        $n = [];
        $pag = [];
        $inicio = [];
        $previo = [];
        foreach (Database::todas(
            'SELECT c.numero, r.carrera, r.profesor, r.materia, r.cantidad FROM pex_renglones r JOIN pex_cortes c ON c.id = r.corte_id
              WHERE c.periodo = ? ORDER BY c.numero, r.profesor, r.materia, r.id', [$periodo]) as $f) {
            $c = (string) $f['carrera'];
            $k = (int) $f['numero'];
            if (!isset($inicio[$k][$c])) {                       // cada corte empieza página nueva en su cuaderno
                if (isset($previo[$c])) {                        // el cierre del corte anterior ocupó una hoja más si no cupo
                    $enUltima = ($n[$c] - $previo[$c]['n'] - 1) % self::POR_PAGINA + 1;
                    $pag[$c] += $enUltima > self::CIERRE_MAX ? 1 : 0;
                }
                $inicio[$k][$c] = ['n' => $n[$c] ?? 0, 'pagina' => $pag[$c] ?? 0];
                $previo[$c] = $inicio[$k][$c];
            }
            $n[$c] = ($n[$c] ?? 0) + 1;
            $pag[$c] = $inicio[$k][$c]['pagina'] + intdiv($n[$c] - $inicio[$k][$c]['n'] - 1, self::POR_PAGINA) + 1;
            $r[$k][$c][] = ['n' => $n[$c], 'pagina' => $pag[$c], 'profesor' => (string) $f['profesor'], 'materia' => (string) $f['materia'],
                'cantidad' => (int) $f['cantidad'], 'importe' => round((int) $f['cantidad'] * $costo, 2)];
        }
        foreach ($r as $k => $porCarrera) {
            $r[$k] = array_filter(array_replace(array_fill_keys(array_keys(self::CARRERAS), null), $porCarrera));
        }
        return $r;
    }

    /**
     * Total por profesor con su desglose: en qué cuaderno (carrera), renglón y página firma cada monto.
     * @param array<int,array<string,array<int,array<string,mixed>>>> $cortes los cuadernos de uno o de varios cortes
     * @return array<int,array{profesor:string,examenes:int,importe:float,lineas:array<int,array<string,mixed>>}>
     */
    public static function concentrado(array $cortes): array
    {
        $p = [];
        foreach ($cortes as $numero => $cuadernos) {
            foreach ($cuadernos as $carrera => $renglones) {
                foreach ($renglones as $x) {
                    $k = $x['profesor'];
                    $p[$k] ??= ['profesor' => $k, 'examenes' => 0, 'importe' => 0.0, 'lineas' => []];
                    $p[$k]['examenes'] += $x['cantidad'];
                    $p[$k]['importe'] = round($p[$k]['importe'] + $x['importe'], 2);
                    $p[$k]['lineas'][] = ['corte' => (int) $numero, 'carrera' => (string) $carrera] + $x;
                }
            }
        }
        $col = class_exists(\Collator::class) ? new \Collator('es_MX') : null;
        uksort($p, static fn(string $a, string $b): int => $col ? (int) $col->compare($a, $b) : strcmp($a, $b));
        return array_values($p);
    }

    public static function dinero(float $v): string
    {
        return '$' . number_format($v, 2);
    }
}

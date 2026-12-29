<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Modules\Titulacion\Services\Autoridades;
use RuntimeException;
use XMLReader;

/**
 * Pagos de exámenes extraordinarios (docs/PAGOS_EXAMENES.md). Lee el libro que exporta el reporte de referencias de Control
 * Escolar, lo suma por carrera, profesor y materia, y con eso arma los cuadernos de firma, el concentrado y las etiquetas.
 * De cada pago se conserva el nombre del alumno, cifrado, para que el profesor vea quién pagó (PagosProfesor); el número de cuenta,
 * la referencia y lo demás se descartan al leerlo.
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
    /** Tipos de examen que se pagan: nombre, columna de pex_periodos con su costo y sufijo del archivo. Cada tipo lleva su cuaderno por carrera. */
    public const TIPOS = [
        'E' => ['Extraordinario', 'costo_unitario', ''],
        'T' => ['Título de suficiencia', 'costo_titulo', '_titulo'],
        'S' => ['Título de suficiencia (segundo curso)', 'costo_segundo', '_segundo_curso'],
    ];
    /** Renglones por página del cuaderno en PDF: de aquí sale la página que se anota en el concentrado y en las etiquetas. */
    public const POR_PAGINA = 14;
    /** Renglones que admite la última hoja de un cuaderno para que quepa además el cierre (subtotal y firmas); si trae más, el cierre va en la hoja siguiente. */
    public const CIERRE_MAX = 10;
    /** Renglones de desglose que caben en una etiqueta; si un profesor tiene más, sigue en otra etiqueta. */
    public const POR_ETIQUETA = 8;
    public const MAX_BYTES = 10 * 1024 * 1024;
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const CONTABILIDAD = 'departamento_de_contabilidad';

    /** Entran el Director, los dos Subdirectores y el Departamento de Contabilidad (titular y asistentes). Ni el resto del personal ni el rol admin. */
    public static function puedeEntrar(): bool
    {
        return in_array(self::CONTABILIDAD, Auth::deptoClaves(), true) || self::puedeAutorizar();
    }

    /** Quien decide si el profesorado ve sus pagos: el Director, el Subdirector Académico y el titular de la Subdirección Administrativa. */
    public static function puedeAutorizar(): bool
    {
        $id = (int) Auth::id();
        return $id > 0 && in_array($id, [
            (int) (Autoridades::director()['id'] ?? 0),
            (int) (Autoridades::subdirector()['id'] ?? 0),
            (int) (Autoridades::titularDe(['subdireccion_administrativa', 'titular_de_la_subdireccion_administrativa'])['id'] ?? 0),
        ], true);
    }

    public static function periodoValido(string $p): bool
    {
        return (bool) preg_match('/^20\d\d[A-Z]$/D', $p);
    }

    public static function huella(string $periodo, string $referencia): string
    {
        return substr(hash('sha256', $periodo . '|' . $referencia), 0, 16);
    }

    /** @return array<int,array<string,mixed>> los periodos, del más reciente al más antiguo, cada uno con sus cargas (reportes subidos) */
    public static function periodos(): array
    {
        $r = [];
        foreach (Database::todas('SELECT * FROM pex_periodos ORDER BY periodo DESC') as $p) {
            $p['cargas'] = Database::todas('SELECT * FROM pex_cortes WHERE periodo = ? ORDER BY numero DESC', [$p['periodo']]);
            $r[] = $p;
        }
        return $r;
    }

    public static function periodo(string $p): ?array
    {
        return self::periodoValido($p) ? Database::una('SELECT * FROM pex_periodos WHERE periodo = ?', [$p]) : null;
    }

    /** @return array{desde:?string,hasta:?string,sin_fecha:int} primera y última fecha de pago cargadas en el periodo */
    public static function fechas(string $periodo): array
    {
        $f = Database::una('SELECT MIN(fecha_pago) AS desde, MAX(fecha_pago) AS hasta, SUM(fecha_pago IS NULL) AS sin_fecha FROM pex_pagos WHERE periodo = ?', [$periodo]) ?? [];
        return ['desde' => $f['desde'] ?? null, 'hasta' => $f['hasta'] ?? null, 'sin_fecha' => (int) ($f['sin_fecha'] ?? 0)];
    }

    /** Fecha AAAA-MM-DD existente en el calendario. */
    public static function fechaValida(string $f): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $f, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** Fecha del reporte (16/12/26, 16/12/2026 o el número de serie de Excel) en AAAA-MM-DD; null si no se reconoce. */
    public static function fechaReporte(string $v): ?string
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$#D', trim($v), $m)) {
            $f = sprintf('%04d-%02d-%02d', strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3], (int) $m[2], (int) $m[1]);
        } elseif (preg_match('/^\d{5}(\.\d+)?$/D', trim($v))) {
            $f = gmdate('Y-m-d', ((int) $v - 25569) * 86400);
        } else {
            $f = substr(trim($v), 0, 10);
        }
        return self::fechaValida($f) ? $f : null;
    }

    /** «del 08/12/2026 al 12/12/2026», «desde el …», «hasta el …»; vacío si es todo el periodo. */
    public static function intervalo(?string $desde, ?string $hasta): string
    {
        $d = static fn(string $f): string => date('d/m/Y', (int) strtotime($f));
        return match (true) {
            $desde !== null && $hasta !== null => $desde === $hasta ? 'del ' . $d($desde) : 'del ' . $d($desde) . ' al ' . $d($hasta),
            $desde !== null => 'desde el ' . $d($desde),
            $hasta !== null => 'hasta el ' . $d($hasta),
            default => '',
        };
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
     * @return array<string,array{pagos:array<string,array{0:string,1:string,2:string,3:string,4:?string,5:string}>,otros:int,sin_profesor:int}> por
     *         periodo; en `pagos`, por la huella de cada pago: tipo, carrera, profesor, materia, fecha de pago y nombre del alumno
     */
    public static function leerExcel(string $ruta, string $nombre): array
    {
        if (!class_exists(\ZipArchive::class) || !class_exists(XMLReader::class)) {
            throw new RuntimeException('Este servidor no puede leer archivos de Excel.');
        }
        if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new RuntimeException('El archivo debe ser el libro de Excel (.xlsx) que descarga el reporte de Servicios Escolares.');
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
                    foreach (['PERIODO', 'CONCEPTO', 'MATERIA', 'PROFESOR', 'FECHA_DE_PAGO'] as $necesaria) {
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
                        $tipo = self::tipo($d('CONCEPTO'));
                        if ($tipo === '') {
                            $res[$periodo]['otros']++;
                        } elseif ($profesor === '' || $profesor === 'N/A') {
                            $res[$periodo]['sin_profesor']++;
                        } else {
                            $pago = [$tipo, self::carrera($d('CLAVE_PLAN'), $d('PLAN_DE_ESTUDIOS')), mb_substr($profesor, 0, 160), mb_substr(mb_strtoupper($d('MATERIA')), 0, 200), self::fechaReporte($d('FECHA_DE_PAGO')), mb_substr($d('NOMBRE'), 0, 160)];
                            $ref = $d('REFERENCIA') !== '' ? $d('REFERENCIA') : $d('NUMERO_DE_CUENTA') . '/' . $d('CLAVE_MATERIA') . '/' . $d('MATERIA') . '/' . $d('FECHA_DE_PAGO');
                            $res[$periodo]['pagos'][self::huella($periodo, $ref)] = $pago;
                        }
                    }
                }
                $fila = [];
                $letra = '';
            }
        }
        $x->close();
        if (!$res) {
            throw new RuntimeException($leidas ? 'El archivo no trae periodos reconocibles (año y letra).' : 'El archivo no trae pagos.');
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
     * Agrega los pagos del archivo que no estaban en el periodo. Un periodo nuevo hereda costo, centro de costo, proyecto y
     * firmantes del más reciente. A los que ya estaban sin el nombre del alumno se les completa.
     * @param array{pagos:array<string,array<int,?string>>,otros:int,sin_profesor:int} $datos
     * @return array{nuevos:int,repetidos:int,completados:int,atrasados:int,hasta:?string,estrena:bool} `atrasados`: nuevos con fecha de pago igual o
     *         anterior a `hasta`, la última que ya estaba cargada; `estrena`: periodo nuevo, con los costos del anterior
     */
    public static function guardar(string $periodo, array $datos, ?int $usuarioId): array
    {
        if (!self::periodoValido($periodo)) {
            throw new RuntimeException('Periodo no válido.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $ya = array_column(Database::todas('SELECT huella, alumno IS NULL AS sin_alumno FROM pex_pagos WHERE periodo = ?', [$periodo]), 'sin_alumno', 'huella');
            $completados = 0;
            $completar = $pdo->prepare('UPDATE pex_pagos SET alumno = ? WHERE periodo = ? AND huella = ?');
            foreach (array_intersect_key($datos['pagos'], array_filter($ya)) as $h => $p) {
                if (($p[5] ?? '') !== '') {
                    $completar->execute([Cifrado::cifrar($p[5], PagosProfesor::CONTEXTO), $periodo, (string) $h]);
                    $completados++;
                }
            }
            $nuevos = array_diff_key($datos['pagos'], $ya);
            $repetidos = count($datos['pagos']) - count($nuevos);
            if (!$nuevos) {
                $pdo->commit();
                return ['nuevos' => 0, 'repetidos' => $repetidos, 'completados' => $completados, 'atrasados' => 0, 'hasta' => null, 'estrena' => false];
            }
            $estrena = !Database::una('SELECT periodo FROM pex_periodos WHERE periodo = ?', [$periodo]);
            if ($estrena) {
                self::estrenar($periodo);
            }
            $hasta = self::fechas($periodo)['hasta'];
            $atrasados = count(array_filter($nuevos, static fn(array $p): bool => $hasta !== null && $p[4] !== null && $p[4] <= $hasta));
            $numero = 1 + (int) Database::valor('SELECT COALESCE(MAX(numero), 0) FROM pex_cortes WHERE periodo = ? FOR UPDATE', [$periodo]);
            Database::ejecutar('INSERT INTO pex_cortes (periodo, numero, examenes, repetidos, otros_conceptos, sin_profesor, cargado_por) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$periodo, $numero, count($nuevos), $repetidos, (int) $datos['otros'], (int) $datos['sin_profesor'], $usuarioId]);
            $carga = (int) $pdo->lastInsertId();
            foreach (array_chunk($nuevos, 200, true) as $lote) {
                $v = [];
                foreach ($lote as $h => $p) {
                    [$tipo, $carrera, $profesor, $materia, $fecha] = $p;
                    array_push($v, $periodo, (string) $h, $carga, $tipo, isset(self::CARRERAS[$carrera]) ? $carrera : 'OTR', $profesor, $materia, $fecha, ($p[5] ?? '') !== '' ? Cifrado::cifrar($p[5], PagosProfesor::CONTEXTO) : null);
                }
                $pdo->prepare('INSERT INTO pex_pagos (periodo, huella, corte_id, tipo, carrera, profesor, materia, fecha_pago, alumno) VALUES ' . implode(',', array_fill(0, count($lote), '(?,?,?,?,?,?,?,?,?)')))->execute($v);
            }
            $pdo->commit();
            return ['nuevos' => count($nuevos), 'repetidos' => $repetidos, 'completados' => $completados, 'atrasados' => $atrasados, 'hasta' => $hasta, 'estrena' => $estrena];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Tipo de examen según el concepto del reporte; '' si no es de los que se pagan al profesor. */
    public static function tipo(string $concepto): string
    {
        $c = strtr(mb_strtoupper($concepto), ['Í' => 'I', 'Á' => 'A']);
        return str_contains($c, 'SEGUNDO CURSO') ? 'S' : (str_contains($c, 'TITULO DE SUFICIENCIA') ? 'T' : (str_contains($c, 'EXTRAORDINARIO') ? 'E' : ''));
    }

    /** Clave del cuaderno: la carrera para extraordinarios («ICI») y con el tipo para los títulos («ICI-T», «ICI-S»). */
    public static function cuaderno(string $carrera, string $tipo): string
    {
        return $carrera . ($tipo === 'E' ? '' : '-' . $tipo);
    }

    /** @return array{0:string,1:string} carrera y tipo de la clave de un cuaderno */
    public static function partes(string $cuaderno): array
    {
        $x = explode('-', $cuaderno, 2);
        return [$x[0], isset($x[1], self::TIPOS[$x[1]]) ? $x[1] : 'E'];
    }

    /** Costos del periodo en una línea, para los concentrados. */
    public static function costosTexto(array $p): string
    {
        $r = [];
        foreach (self::TIPOS as [$nombre, $columna]) {
            if ((float) ($p[$columna] ?? 0) > 0) {
                $r[] = $nombre . ' ' . self::dinero((float) $p[$columna]);
            }
        }
        return 'Costo por examen: ' . implode(', ', $r);
    }

    /** «GEOTECNIA 2» y «GEOTECNIA II» son la misma materia en dos planes: para compararlas, los números van en romanos. */
    public static function materiaCanonica(string $m): string
    {
        return preg_replace_callback('/\b(10|[1-9])\b/', static fn(array $x): string => ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'][(int) $x[1]], $m) ?? $m;
    }

    /**
     * Junta las variantes de nombre de una misma materia en un solo renglón, con el nombre que más se repite (así lo lleva el
     * formato de la Subdirección Administrativa), en el orden del formato: profesor y materia.
     * @param array<int,array<string,mixed>> $sumas tipo, carrera, profesor, materia y cantidad
     * @return array<int,array{tipo:string,carrera:string,profesor:string,materia:string,cantidad:int}>
     */
    public static function renglones(array $sumas): array
    {
        $g = [];
        foreach ($sumas as $f) {
            $k = $f['tipo'] . '|' . $f['carrera'] . '|' . $f['profesor'] . '|' . self::materiaCanonica((string) $f['materia']);
            $g[$k][(string) $f['materia']] = ($g[$k][(string) $f['materia']] ?? 0) + (int) $f['cantidad'];
        }
        $r = [];
        foreach ($g as $k => $variantes) {
            [$tipo, $carrera, $profesor, $canonica] = explode('|', (string) $k, 4);
            $max = max($variantes);
            $nombre = isset($variantes[$canonica]) && $variantes[$canonica] === $max ? $canonica : (string) array_search($max, $variantes, true);
            $r[] = ['tipo' => $tipo, 'carrera' => $carrera, 'profesor' => $profesor, 'materia' => $nombre, 'cantidad' => (int) array_sum($variantes)];
        }
        $comparar = self::comparador();
        usort($r, static fn(array $a, array $b): int => $comparar($a['profesor'], $b['profesor']) ?: $comparar($a['materia'], $b['materia']));
        return $r;
    }

    /** Orden alfabético en español. @return callable(string,string):int */
    public static function comparador(): callable
    {
        $col = class_exists(\Collator::class) ? new \Collator('es_MX') : null;
        return static fn(string $a, string $b): int => $col ? (int) $col->compare($a, $b) : strcmp($a, $b);
    }

    /** Alta de un periodo con los costos y firmantes del último capturado. */
    private static function estrenar(string $periodo): void
    {
        $previo = Database::una('SELECT * FROM pex_periodos ORDER BY periodo DESC LIMIT 1') ?? [];
        Database::ejecutar(
            'INSERT INTO pex_periodos (periodo, costo_unitario, costo_titulo, costo_segundo, centro_costo, proyecto, elaboro, autorizo, cotejo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$periodo, $previo['costo_unitario'] ?? 69.5, $previo['costo_titulo'] ?? 0, $previo['costo_segundo'] ?? 0, $previo['centro_costo'] ?? '20501', $previo['proyecto'] ?? 'EXEEP1', $previo['elaboro'] ?? '', $previo['autorizo'] ?? '', $previo['cotejo'] ?? '']
        );
    }

    /** Añade desde «Configuración» un periodo que todavía no tiene reporte cargado. */
    public static function agregarPeriodo(string $periodo): string
    {
        $periodo = strtoupper(trim($periodo));
        if (!preg_match('/^20\d\d[AB]$/D', $periodo)) {
            throw new RuntimeException('Escribe el periodo con el año y la letra A o B, por ejemplo ' . self::periodoSiguiente() . '.');
        }
        if (self::periodo($periodo)) {
            throw new RuntimeException('El periodo ' . $periodo . ' ya está en la lista.');
        }
        self::estrenar($periodo);
        return $periodo;
    }

    /** Quita un periodo añadido por error; solo si no tiene reportes cargados. */
    public static function quitarPeriodo(string $periodo): void
    {
        if ((int) Database::valor('SELECT COUNT(*) FROM pex_cortes WHERE periodo = ?', [$periodo]) > 0) {
            throw new RuntimeException('El periodo ' . $periodo . ' ya tiene exámenes cargados y no se puede quitar.');
        }
        Database::ejecutar('DELETE FROM pex_periodos WHERE periodo = ?', [$periodo]);
    }

    /** El que sigue del último capturado: 2026A, 2026B, 2027A… */
    public static function periodoSiguiente(): string
    {
        $u = (string) (Database::valor('SELECT MAX(periodo) FROM pex_periodos') ?: '');
        if (!self::periodoValido($u)) {
            return date('Y') . ((int) date('n') <= 6 ? 'A' : 'B');
        }
        return $u[4] === 'A' ? substr($u, 0, 4) . 'B' : ((int) substr($u, 0, 4) + 1) . 'A';
    }

    /** Costos, centro de costo, proyecto y firmantes de un periodo: valen para todas sus descargas. @param array<string,mixed> $c lo capturado */
    public static function ajustarPeriodo(string $periodo, array $c): void
    {
        $monto = static function (string $k, string $nombre) use ($c): float {
            $v = str_replace([' ', '$'], '', trim((string) ($c[$k] ?? '')));
            $v = $v === '' ? '0' : (str_contains($v, '.') ? str_replace(',', '', $v) : str_replace(',', '.', $v));
            if (!is_numeric($v) || (float) $v < 0 || (float) $v > 99999) {
                throw new RuntimeException('Revisa el costo de «' . $nombre . '»: escribe solo el monto, por ejemplo 69.50.');
            }
            return round((float) $v, 2);
        };
        $costos = [];
        foreach (self::TIPOS as [$nombre, $columna]) {
            $costos[] = $monto($columna, $nombre);
        }
        if ($costos[0] <= 0) {
            throw new RuntimeException('Escribe el costo por examen extraordinario, por ejemplo 69.50.');
        }
        $t = static fn(string $k, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($c[$k] ?? '')) ?? ''), 0, $max);
        Database::ejecutar('UPDATE pex_periodos SET costo_unitario = ?, costo_titulo = ?, costo_segundo = ?, centro_costo = ?, proyecto = ?, elaboro = ?, autorizo = ?, cotejo = ? WHERE periodo = ?',
            [...$costos, $t('centro_costo', 30), $t('proyecto', 30), $t('elaboro', 160), $t('autorizo', 160), $t('cotejo', 160), $periodo]);
    }

    /** Una carga (reporte subido); `ultima`: es la más reciente de su periodo. */
    public static function carga(int $id): ?array
    {
        return Database::una('SELECT c.*, c.numero = (SELECT MAX(u.numero) FROM pex_cortes u WHERE u.periodo = c.periodo) AS ultima FROM pex_cortes c WHERE c.id = ?', [$id]);
    }

    /** Deshace la última carga de un periodo (un archivo equivocado): sus pagos salen y vuelven a entrar si se suben otra vez. */
    public static function deshacer(array $carga): void
    {
        if (!(int) $carga['ultima']) {
            throw new RuntimeException('Solo se puede deshacer la última carga del periodo.');
        }
        Database::ejecutar('DELETE FROM pex_cortes WHERE id = ?', [$carga['id']]);
    }

    /**
     * Los cuadernos de lo pagado en el periodo o en un intervalo de fechas de pago (inclusive): por carrera y tipo, sus renglones
     * en el orden del formato. Cada selección se numera desde el renglón 1 y la página 1.
     * @return array<string,array<int,array{n:int,pagina:int,tipo:string,profesor:string,materia:string,cantidad:int,costo:float,importe:float}>>
     */
    public static function cuadernos(string $periodo, ?string $desde = null, ?string $hasta = null): array
    {
        $per = self::periodo($periodo) ?? [];
        $r = [];
        foreach (array_keys(self::TIPOS) as $t) {                 // el orden de los cuadernos
            foreach (array_keys(self::CARRERAS) as $carrera) {
                $r[self::cuaderno($carrera, $t)] = [];
            }
        }
        $sumas = Database::todas(
            'SELECT tipo, carrera, profesor, materia, COUNT(*) AS cantidad FROM pex_pagos WHERE periodo = ?'
            . ($desde !== null ? ' AND fecha_pago >= ?' : '') . ($hasta !== null ? ' AND fecha_pago <= ?' : '') . ' GROUP BY tipo, carrera, profesor, materia ORDER BY profesor, materia',
            array_values(array_filter([$periodo, $desde, $hasta], static fn(?string $x): bool => $x !== null)));
        foreach (self::renglones($sumas) as $f) {
            $c = self::cuaderno($f['carrera'], $f['tipo']);
            $n = count($r[$c]) + 1;
            $costo = (float) ($per[self::TIPOS[$f['tipo']][1]] ?? 0);
            $r[$c][] = ['n' => $n, 'pagina' => intdiv($n - 1, self::POR_PAGINA) + 1, 'tipo' => $f['tipo'], 'profesor' => $f['profesor'], 'materia' => $f['materia'],
                'cantidad' => $f['cantidad'], 'costo' => $costo, 'importe' => round($f['cantidad'] * $costo, 2)];
        }
        return array_filter($r);
    }

    /**
     * Total por profesor con su desglose: en qué cuaderno (carrera), renglón y página firma cada monto.
     * @param array<string,array<int,array<string,mixed>>> $cuadernos
     * @return array<int,array{profesor:string,examenes:int,importe:float,lineas:array<int,array<string,mixed>>}>
     */
    public static function concentrado(array $cuadernos): array
    {
        $p = [];
        foreach ($cuadernos as $cuaderno => $renglones) {
            foreach ($renglones as $x) {
                $k = $x['profesor'];
                $p[$k] ??= ['profesor' => $k, 'examenes' => 0, 'importe' => 0.0, 'lineas' => []];
                $p[$k]['examenes'] += $x['cantidad'];
                $p[$k]['importe'] = round($p[$k]['importe'] + $x['importe'], 2);
                $p[$k]['lineas'][] = ['carrera' => (string) $cuaderno] + $x;
            }
        }
        uksort($p, self::comparador());
        return array_values($p);
    }

    public static function dinero(float $v): string
    {
        return '$' . number_format($v, 2);
    }
}

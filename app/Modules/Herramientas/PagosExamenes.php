<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\Auth;
use App\Core\Database;
use App\Modules\Titulacion\Services\Autoridades;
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
    /** Tipos de examen que se pagan: nombre, columna de pex_periodos con su costo y sufijo del archivo. Cada tipo lleva su cuaderno por carrera. */
    public const TIPOS = [
        'E' => ['Extraordinario', 'costo_unitario', ''],
        'T' => ['Título de suficiencia', 'costo_titulo', '_titulo'],
        'S' => ['Título de suficiencia (segundo curso)', 'costo_segundo', '_segundo_curso'],
    ];
    /** Renglones por página del cuaderno en PDF: de aquí sale la página que se anota en el concentrado y en las etiquetas. */
    public const POR_PAGINA = 14;
    /** Renglones que admite la última hoja de un corte para que quepa además el cierre (subtotal y firmas); si trae más, el cierre va en la hoja siguiente. */
    public const CIERRE_MAX = 10;
    /** Renglones de desglose que caben en una etiqueta; si un profesor tiene más, sigue en otra etiqueta. */
    public const POR_ETIQUETA = 8;
    public const MAX_BYTES = 10 * 1024 * 1024;
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const DEPENDENCIAS = ['subdireccion_academica', 'titular_de_la_subdireccion_academica', 'subdireccion_administrativa', 'titular_de_la_subdireccion_administrativa', 'departamento_de_contabilidad'];

    /** Entra la administración del sitio, quien ocupa la Dirección, las Subdirecciones Académica y Administrativa y el Departamento de Contabilidad. */
    public static function puedeEntrar(): bool
    {
        if (Auth::tieneRol('admin') || array_intersect(Auth::deptoClaves(), self::DEPENDENCIAS)) {
            return true;
        }
        $id = (int) Auth::id();
        return $id > 0 && $id === (int) (Autoridades::director()['id'] ?? 0);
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
            'SELECT c.*, p.costo_unitario, p.costo_titulo, p.costo_segundo, p.centro_costo, p.proyecto, p.elaboro, p.autorizo, p.cotejo,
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
                        $tipo = self::tipo($d('CONCEPTO'));
                        if ($tipo === '') {
                            $res[$periodo]['otros']++;
                        } elseif ($profesor === '' || $profesor === 'N/A') {
                            $res[$periodo]['sin_profesor']++;
                        } else {
                            $llave = $tipo . '|' . self::carrera($d('CLAVE_PLAN'), $d('PLAN_DE_ESTUDIOS')) . '|' . mb_substr($profesor, 0, 160) . '|' . mb_substr(mb_strtoupper($d('MATERIA')), 0, 200);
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
     * @return array{corte:int,numero:int,nuevos:int,repetidos:int,estrena?:bool} `estrena`: periodo nuevo, con los costos del anterior; `corte` es 0 cuando no había pagos nuevos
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
            $estrena = !Database::una('SELECT periodo FROM pex_periodos WHERE periodo = ?', [$periodo]);
            if ($estrena) {
                self::estrenar($periodo);
            }
            $numero = 1 + (int) Database::valor('SELECT COALESCE(MAX(numero), 0) FROM pex_cortes WHERE periodo = ? FOR UPDATE', [$periodo]);
            Database::ejecutar('INSERT INTO pex_cortes (periodo, numero, examenes, repetidos, otros_conceptos, sin_profesor, cargado_por) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$periodo, $numero, count($nuevos), $repetidos, (int) $datos['otros'], (int) $datos['sin_profesor'], $usuarioId]);
            $corte = (int) $pdo->lastInsertId();
            $st = $pdo->prepare('INSERT INTO pex_renglones (corte_id, tipo, carrera, profesor, materia, cantidad) VALUES (?, ?, ?, ?, ?, ?)');
            foreach (self::renglones($nuevos) as [$tipo, $carrera, $profesor, $materia, $cantidad]) {
                $st->execute([$corte, $tipo, isset(self::CARRERAS[$carrera]) ? $carrera : 'OTR', $profesor, $materia, min(65535, $cantidad)]);
            }
            foreach (array_chunk(array_keys($nuevos), 400) as $lote) {
                $pdo->prepare('INSERT INTO pex_pagos (periodo, huella, corte_id) VALUES ' . implode(',', array_fill(0, count($lote), '(?,?,?)')))
                    ->execute(array_merge(...array_map(static fn($h): array => [$periodo, (string) $h, $corte], $lote)));
            }
            $pdo->commit();
            return ['corte' => $corte, 'numero' => $numero, 'nuevos' => count($nuevos), 'repetidos' => $repetidos, 'estrena' => $estrena];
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
     * Suma los pagos por carrera, profesor y materia. Las variantes de nombre de una misma materia van en un solo renglón, con
     * el nombre que más se repite (así lo lleva el formato de la Subdirección Administrativa).
     * @param array<string,string> $pagos huella => "tipo|carrera|profesor|materia"
     * @return array<int,array{0:string,1:string,2:string,3:string,4:int}>
     */
    public static function renglones(array $pagos): array
    {
        $g = [];
        foreach ($pagos as $llave) {
            $x = explode('|', (string) $llave);
            if (!isset(self::TIPOS[$x[0]])) {                    // cargas anteriores: sin tipo, eran extraordinarios
                array_unshift($x, 'E');
            }
            [$tipo, $carrera, $profesor] = $x + ['', '', ''];
            $materia = implode('|', array_slice($x, 3));
            $k = $tipo . '|' . $carrera . '|' . $profesor . '|' . self::materiaCanonica($materia);
            $g[$k][$materia] = ($g[$k][$materia] ?? 0) + 1;
        }
        $r = [];
        foreach ($g as $k => $variantes) {
            [$tipo, $carrera, $profesor, $canonica] = explode('|', (string) $k, 4);
            $max = max($variantes);
            $nombre = isset($variantes[$canonica]) && $variantes[$canonica] === $max ? $canonica : (string) array_search($max, $variantes, true);
            $r[] = [$tipo, $carrera, $profesor, $nombre, (int) array_sum($variantes)];
        }
        return $r;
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
            throw new RuntimeException('Escribe el periodo con el año y la letra, por ejemplo 2027A.');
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

    /** Costos, centro de costo, proyecto y firmantes de un periodo: valen para todos sus cortes. @param array<string,mixed> $c lo capturado */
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

    /** Fecha y folio, que son de cada corte. @param array<string,mixed> $c lo capturado */
    public static function ajustarCorte(array $corte, array $c): void
    {
        $fecha = trim((string) ($c['fecha'] ?? ''));
        if ($fecha !== '' && !preg_match('/^\d{4}-\d\d-\d\d$/D', $fecha)) {
            throw new RuntimeException('La fecha no es válida.');
        }
        $folio = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($c['folio'] ?? '')) ?? ''), 0, 40);
        Database::ejecutar('UPDATE pex_cortes SET fecha = ?, folio = ? WHERE id = ?', [$fecha !== '' ? $fecha : null, $folio, $corte['id']]);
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
    public static function cuadernos(string $periodo, mixed $sinUso = null): array
    {
        $per = self::periodo($periodo) ?? [];
        $costos = [];
        foreach (self::TIPOS as $t => [, $columna]) {
            $costos[$t] = (float) ($per[$columna] ?? 0);
        }
        $r = [];
        $n = [];
        $pag = [];
        $inicio = [];
        $previo = [];
        foreach (Database::todas(
            'SELECT c.numero, r.tipo, r.carrera, r.profesor, r.materia, r.cantidad FROM pex_renglones r JOIN pex_cortes c ON c.id = r.corte_id
              WHERE c.periodo = ? ORDER BY c.numero, r.profesor, r.materia, r.id', [$periodo]) as $f) {
            $tipo = isset(self::TIPOS[$f['tipo']]) ? (string) $f['tipo'] : 'E';
            $c = self::cuaderno((string) $f['carrera'], $tipo);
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
            $r[$k][$c][] = ['n' => $n[$c], 'pagina' => $pag[$c], 'tipo' => $tipo, 'profesor' => (string) $f['profesor'], 'materia' => (string) $f['materia'],
                'cantidad' => (int) $f['cantidad'], 'costo' => $costos[$tipo], 'importe' => round((int) $f['cantidad'] * $costos[$tipo], 2)];
        }
        $orden = [];
        foreach (array_keys(self::TIPOS) as $t) {
            foreach (array_keys(self::CARRERAS) as $carrera) {
                $orden[self::cuaderno($carrera, $t)] = null;
            }
        }
        foreach ($r as $k => $porCuaderno) {
            $r[$k] = array_filter(array_replace($orden, $porCuaderno));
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

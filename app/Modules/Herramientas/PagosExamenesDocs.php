<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use RuntimeException;

/**
 * Documentos de «Pagos de exámenes» (docs/PAGOS_EXAMENES.md): el formato EXEXTIT001 por carrera en Excel y en PDF, el
 * concentrado por profesor y las etiquetas para los sobres. El Excel sale de plantillas/formato_extras.xlsx, que se arma
 * con tools/pagos_examenes/armar_plantilla.py a partir del formato de la Subdirección Administrativa.
 */
final class PagosExamenesDocs
{
    /** Estilos de la plantilla para un renglón: número, texto, costo, cantidad, importe y firma (columnas B a H). */
    private const ESTILOS = ['B' => 25, 'C' => 26, 'D' => 26, 'E' => 27, 'F' => 28, 'G' => 29, 'H' => 30];
    /** Anchos del cuaderno en PDF (mm): número, profesor, materia, costo unitario, cantidad, importe y firma. */
    /** Medidas del formato original impreso por Excel en hoja carta horizontal (mm): columnas B a H, renglón de 31.5 puntos. */
    private const ANCHOS = [6.7, 50.6, 42.0, 40.9, 31.2, 28.8, 34.9];
    private const ALTO = 9.06;
    private const X0 = 23.3;
    private const Y0 = 41.6;
    private const LETRA = 8.95;

    private static function x(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function texto(string $s): string
    {
        return ' t="inlineStr"><is><t xml:space="preserve">' . self::x($s) . '</t></is>';
    }

    private static function plantillas(): string
    {
        return __DIR__ . '/plantillas/';
    }

    public static function fecha(array $corte): string
    {
        return !empty($corte['fecha']) ? (string) $corte['fecha'] : date('Y-m-d');
    }

    private static function fechaCorta(array $corte): string
    {
        return date('d/m/Y', (int) strtotime(self::fecha($corte)));
    }

    /**
     * El formato de una carrera, llenado sobre la plantilla. Los números de renglón son los mismos del cuaderno en PDF.
     * @param array<int,array{n:int,profesor:string,materia:string,cantidad:int,importe:float}> $renglones
     */
    public static function excelFormato(array $corte, string $carrera, array $renglones): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pex');
        if ($tmp === false || !copy(self::plantillas() . 'formato_extras.xlsx', $tmp)) {
            throw new RuntimeException('No se encontró la plantilla del formato.');
        }
        $z = new \ZipArchive();
        if ($z->open($tmp) !== true || ($hoja = $z->getFromName('xl/worksheets/sheet1.xml')) === false) {
            @unlink($tmp);
            throw new RuntimeException('La plantilla del formato está dañada.');
        }
        $filas = '';
        $f = 8;
        foreach ($renglones as $r) {
            $f++;
            $e = self::ESTILOS;
            $filas .= '<row r="' . $f . '" spans="2:8" ht="31.5" customHeight="1">'
                . '<c r="B' . $f . '" s="' . $e['B'] . '"><v>' . (int) $r['n'] . '</v></c>'
                . '<c r="C' . $f . '" s="' . $e['C'] . '"' . self::texto($r['profesor']) . '</c>'
                . '<c r="D' . $f . '" s="' . $e['D'] . '"' . self::texto($r['materia']) . '</c>'
                . '<c r="E' . $f . '" s="' . $e['E'] . '"><v>' . (float) $r['costo'] . '</v></c>'
                . '<c r="F' . $f . '" s="' . $e['F'] . '"><v>' . (int) $r['cantidad'] . '</v></c>'
                . '<c r="G' . $f . '" s="' . $e['G'] . '"><f>F' . $f . '*E' . $f . '</f><v>' . $r['importe'] . '</v></c>'
                . '<c r="H' . $f . '" s="' . $e['H'] . '"/></row>';
        }
        $saltos = [];                                            // mismas páginas que el cuaderno en PDF
        for ($r = 8 + PagosExamenes::POR_PAGINA; $r < $f; $r += PagosExamenes::POR_PAGINA) {
            $saltos[] = $r;
        }
        if ($renglones && (count($renglones) - 1) % PagosExamenes::POR_PAGINA + 1 > PagosExamenes::CIERRE_MAX) {
            $saltos[] = $f;                                      // el cierre no cabe después del último renglón
        }
        $dato = static fn(string $v): string => $v === '' ? '>' : (ctype_digit($v) && strlen($v) < 12 ? '><v>' . $v . '</v>' : self::texto($v));
        $serie = static fn(string $ymd): int => (int) round((strtotime($ymd . ' 00:00:00 UTC') - strtotime('1899-12-30 00:00:00 UTC')) / 86400);
        $cambios = [
            '{{RENGLONES}}' => $filas,
            '{{PRIMERA}}' => $renglones ? ' firstPageNumber="' . (int) $renglones[0]['pagina'] . '" useFirstPageNumber="1"' : '',
            '{{SALTOS}}' => $saltos ? '<rowBreaks count="' . count($saltos) . '" manualBreakCount="' . count($saltos) . '">' . implode('', array_map(static fn(int $r): string => '<brk id="' . $r . '" max="16383" man="1"/>', $saltos)) . '</rowBreaks>' : '',
            '{{PROGRAMA}}' => self::x(PagosExamenes::CARRERAS[PagosExamenes::partes($carrera)[0]][1] ?? $carrera),
            '{{CENTRO}}' => $dato((string) $corte['centro_costo']),
            '{{PROYECTO}}' => $dato((string) $corte['proyecto']),
            '{{FOLIO}}' => $dato((string) $corte['folio']),
            '{{FECHA}}' => !empty($corte['fecha']) ? '><v>' . $serie((string) $corte['fecha']) . '</v>' : '><f>TODAY()</f><v>' . $serie(date('Y-m-d')) . '</v>',
            '{{ELABORO}}' => self::x((string) $corte['elaboro']),
            '{{AUTORIZO}}' => self::x((string) $corte['autorizo']),
            '{{COTEJO}}' => self::x((string) $corte['cotejo']),
        ];
        for ($k = 0; $k <= 7; $k++) {
            $cambios['{{P' . $k . '}}'] = (string) ($f + 1 + $k);
        }
        $z->addFromString('xl/worksheets/sheet1.xml', strtr($hoja, $cambios));
        $z->close();
        $bin = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bin;
    }

    /**
     * Concentrado en Excel: una hoja con el total por profesor y otra con el desglose.
     * @param array<int,array{profesor:string,examenes:int,importe:float,lineas:array<int,array<string,mixed>>}> $conc
     */
    public static function excelConcentrado(string $titulo, float $costo, array $conc): string
    {
        $totales = [[$titulo], ['Profesor', 'Exámenes', 'Importe', 'Dónde firma']];
        $desglose = [[$titulo], ['Profesor', 'Corte', 'Cuaderno', 'Renglón', 'Página', 'Materia', 'Cantidad', 'C. unitario', 'Importe']];
        $ex = 0;
        $imp = 0.0;
        foreach ($conc as $p) {
            $totales[] = [$p['profesor'], $p['examenes'], (float) $p['importe'], implode('; ', array_map(static fn(array $l): string => $l['carrera'] . ' renglón ' . $l['n'] . ' (pág. ' . $l['pagina'] . ')', $p['lineas']))];
            $ex += $p['examenes'];
            $imp += $p['importe'];
            foreach ($p['lineas'] as $l) {
                $desglose[] = [$p['profesor'], (int) $l['corte'], (string) $l['carrera'], (int) $l['n'], (int) $l['pagina'], (string) $l['materia'], (int) $l['cantidad'], (float) $l['costo'], (float) $l['importe']];
            }
        }
        $totales[] = ['Total', $ex, round($imp, 2), ''];
        return self::libro([
            ['nombre' => 'Por profesor', 'anchos' => [44, 11, 14, 90], 'filas' => $totales, 'negritas' => [0, 1, count($totales) - 1]],
            ['nombre' => 'Desglose', 'anchos' => [44, 8, 11, 10, 9, 48, 10, 12, 14], 'filas' => $desglose, 'negritas' => [0, 1]],
        ]);
    }

    /** Libro sencillo: texto, enteros e importes (los decimales van con formato de moneda). */
    private static function libro(array $hojas): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pex');
        $z = new \ZipArchive();
        $z->open((string) $tmp, \ZipArchive::OVERWRITE);
        $tipos = $libro = $rels = '';
        foreach ($hojas as $i => $h) {
            $k = $i + 1;
            $tipos .= '<Override PartName="/xl/worksheets/sheet' . $k . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $libro .= '<sheet name="' . self::x($h['nombre']) . '" sheetId="' . $k . '" r:id="rId' . $k . '"/>';
            $rels .= '<Relationship Id="rId' . $k . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $k . '.xml"/>';
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
            foreach ($h['anchos'] as $c => $ancho) {
                $xml .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $ancho . '" customWidth="1"/>';
            }
            $xml .= '</cols><sheetData>';
            foreach (array_values($h['filas']) as $f => $fila) {
                $negrita = in_array($f, $h['negritas'], true);
                $xml .= '<row r="' . ($f + 1) . '">';
                foreach (array_values($fila) as $c => $v) {
                    $ref = chr(65 + $c) . ($f + 1);
                    if (is_float($v)) {
                        $xml .= '<c r="' . $ref . '" s="' . ($negrita ? 3 : 2) . '"><v>' . $v . '</v></c>';
                    } elseif (is_int($v)) {
                        $xml .= '<c r="' . $ref . '"' . ($negrita ? ' s="1"' : '') . '><v>' . $v . '</v></c>';
                    } else {
                        $xml .= '<c r="' . $ref . '"' . ($negrita ? ' s="1"' : '') . self::texto((string) $v) . '</c>';
                    }
                }
                $xml .= '</row>';
            }
            $z->addFromString('xl/worksheets/sheet' . $k . '.xml', $xml . '</sheetData><pageSetup orientation="landscape" fitToHeight="0"/></worksheet>');
        }
        $n = count($hojas);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $tipos . '</Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $libro . '</sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;$&quot;#,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/></cellXfs></styleSheet>');
        $z->close();
        $bin = (string) file_get_contents((string) $tmp);
        @unlink((string) $tmp);
        return $bin;
    }

    /** Texto en una celda, en un renglón o en dos; se achica lo necesario para que no se salga. */
    private static function encaja(\FPDF $pdf, float $x, float $y, float $w, float $h, string $t, float $tam, string $estilo = '', string $alinea = 'L'): void
    {
        $pdf->SetFont('Helvetica', $estilo, $tam);
        $util = $w - 2.4;
        $lineas = [$t];
        if ($pdf->GetStringWidth($t) > $util && str_contains($t, ' ')) {
            $pal = explode(' ', $t);
            $mejor = null;
            for ($i = 1, $n = count($pal); $i < $n; $i++) {
                $a = implode(' ', array_slice($pal, 0, $i));
                $b = implode(' ', array_slice($pal, $i));
                $peor = max($pdf->GetStringWidth($a), $pdf->GetStringWidth($b));
                if ($mejor === null || $peor < $mejor[0]) {
                    $mejor = [$peor, $a, $b];
                }
            }
            $lineas = [$mejor[1], $mejor[2]];
        }
        $ancho = max(array_map(static fn(string $l): float => (float) $pdf->GetStringWidth($l), $lineas));
        if ($ancho > $util) {
            $tam = max(4.5, $tam * $util / $ancho);
            $pdf->SetFont('Helvetica', $estilo, $tam);
        }
        $alto = min($h / count($lineas), $tam * 0.42);
        $y0 = $y + ($h - $alto * count($lineas)) / 2;
        foreach ($lineas as $i => $l) {
            $pdf->SetXY($x, $y0 + $i * $alto);
            $pdf->Cell($w, $alto, $l, 0, 0, $alinea);
        }
    }

    private static function nuevo(string $orientacion, string $titulo): \FPDF
    {
        require_once dirname(APP_RAIZ) . '/lib/fpdf/fpdf.php';
        $pdf = new \FPDF($orientacion, 'mm', 'Letter');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(12, 10, 12);
        $pdf->SetTitle($titulo, true);
        $pdf->SetCreator('Traza FI · Facultad de Ingeniería', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.2);
        return $pdf;
    }

    /** Tipografía del formato oficial: Carlito, la equivalente libre de la Calibri del original (mismas medidas); si falta, la del sitio. */
    private static function fuenteFormato(\FPDF $pdf): string
    {
        $dir = dirname(APP_RAIZ) . '/lib/fpdf/font/unifont/';
        if (is_file($dir . 'Carlito-Regular.ttf') && is_file($dir . 'Carlito-Bold.ttf')) {
            $pdf->AddFont('Carlito', '', 'Carlito-Regular.ttf', true);
            $pdf->AddFont('Carlito', 'B', 'Carlito-Bold.ttf', true);
            return 'Carlito';
        }
        return 'Helvetica';
    }

    /**
     * Celda del formato tal como la dibuja Excel: borde, fondo gris opcional y texto que se parte por palabras.
     * $h: L, C o R · $v: T (arriba), M (en medio) o B (abajo). Si no cabe, la letra se achica.
     */
    private static function celda(\FPDF $pdf, string $fuente, float $x, float $y, float $w, float $alto, string $t, float $tam, string $estilo = '', string $h = 'L', string $v = 'B', bool $gris = false): void
    {
        if ($gris) {
            $pdf->SetFillColor(201, 201, 201);
        }
        $pdf->Rect($x, $y, $w, $alto, $gris ? 'DF' : 'D');
        if ($t === '') {
            return;
        }
        $util = $w - 1.4;
        do {
            $pdf->SetFont($fuente, $estilo, $tam);
            $lineas = [];
            $actual = '';
            foreach (explode(' ', $t) as $palabra) {
                $prueba = $actual === '' ? $palabra : $actual . ' ' . $palabra;
                if ($actual !== '' && $pdf->GetStringWidth($prueba) > $util) {
                    $lineas[] = $actual;
                    $actual = $palabra;
                } else {
                    $actual = $prueba;
                }
            }
            $lineas[] = $actual;
            $paso = $tam * 0.475;                                 // interlineado de Excel, en mm
            $ancho = max(array_map(static fn(string $l): float => (float) $pdf->GetStringWidth($l), $lineas));
            $cabe = $ancho <= $util && count($lineas) * $paso <= $alto + 0.3;
            $tam -= 0.25;
        } while (!$cabe && $tam > 4.5);
        $bloque = count($lineas) * $paso;
        $y0 = $v === 'T' ? $y + 0.2 : ($v === 'M' ? $y + ($alto - $bloque) / 2 : $y + $alto - $bloque - 0.1);
        foreach ($lineas as $k => $l) {
            $pdf->SetXY($x + 0.7, $y0 + $k * $paso);
            $pdf->Cell($util, $paso, $l, 0, 0, $h);
        }
    }

    /** Importe con formato de contabilidad, como en el original: el signo a la izquierda y la cifra a la derecha. */
    private static function contable(\FPDF $pdf, string $fuente, float $x, float $y, float $w, float $alto, float $valor, string $estilo = ''): void
    {
        $pdf->Rect($x, $y, $w, $alto);
        $pdf->SetFont($fuente, $estilo, self::LETRA);
        $paso = self::LETRA * 0.475;
        $pdf->SetXY($x + 1.6, $y + ($alto - $paso) / 2);
        $pdf->Cell($w - 3.2, $paso, '$', 0, 0, 'L');
        $pdf->SetXY($x + 1.6, $y + ($alto - $paso) / 2);
        $pdf->Cell($w - 3.2, $paso, number_format($valor, 2), 0, 0, 'R');
    }

    /**
     * Cuadernos de firma en PDF: copia del formato EXEXTIT001 tal como lo imprime Excel (medidas, tipografía, fondos y
     * alineaciones del original), con el encabezado en cada hoja y 14 renglones por página. El cierre (subtotal,
     * observaciones y firmas) va después del último renglón o, si no cabe, en la hoja siguiente (PagosExamenes::CIERRE_MAX).
     * @param array<string,array<int,array<string,mixed>>> $cuadernos por carrera
     */
    public static function pdfCuadernos(array $corte, array $cuadernos): string
    {
        $pdf = self::nuevo('L', 'Pago de exámenes extraordinarios ' . $corte['periodo'] . ', corte ' . $corte['numero']);
        $f = self::fuenteFormato($pdf);
        $a = self::ANCHOS;
        $x0 = self::X0;
        $total = array_sum($a);
        $t = self::LETRA;
        $enc = 4.31;                                              // renglón de 15 puntos del original
        $x = static fn(int $col): float => $x0 + array_sum(array_slice($a, 0, $col));
        $w = static fn(int $de, int $a2): float => array_sum(array_slice($a, $de, $a2 - $de + 1));

        $encabezado = static function (string $carrera, int $pagina) use ($pdf, $f, $corte, $x0, $total, $t, $enc, $x, $w): void {
            $pdf->AddPage();
            $escudo = self::plantillas() . 'escudo_uaem.png';
            if (is_file($escudo)) {
                $pdf->Image($escudo, 32.5, 24.3, 0, 16.3);
            }
            $pdf->SetFont($f, '', 10.6);
            $pdf->SetXY(57.2, 28.1);
            $pdf->Cell(110, 5, 'Universidad Autónoma del Estado de México');
            $pdf->SetXY(57.2, 33.0);
            $pdf->Cell(110, 5, 'Secretaría de Administración');
            $pdf->SetXY($x0 + $total - 110.5, 28.1);
            $pdf->Cell(110, 5, 'Relación pago examen extraordinario', 0, 0, 'R');
            $pdf->SetFont($f, '', 9.8);
            $pdf->SetXY($x0 + $total - 110.5, 33.0);
            $pdf->Cell(110, 5, 'Formato: EXEXTIT001', 0, 0, 'R');

            $y = self::Y0;
            foreach ([[0, 1, '1/ Nombre espacio académico', 'L'], [2, 2, '2/ Programa educativo', 'L'], [3, 3, '3/ C. de costo', 'L'], [4, 4, '4/ Proyecto', 'C'], [5, 5, '5/ Fecha', 'L'], [6, 6, '6/ Núm. folio interno', 'R']] as [$de, $a2, $txt, $al]) {
                self::celda($pdf, $f, $x($de), $y, $w($de, $a2), $enc, $txt, $t, 'B', $al, 'B', true);
            }
            $y += $enc;
            foreach ([[0, 1, 'FACULTAD DE INGENIERÍA', 'L'], [2, 2, PagosExamenes::CARRERAS[PagosExamenes::partes($carrera)[0]][1] ?? $carrera, 'L'], [3, 3, (string) $corte['centro_costo'], 'C'], [4, 4, (string) $corte['proyecto'], 'C'], [5, 5, self::fechaCorta($corte), 'C'], [6, 6, (string) $corte['folio'], 'C']] as [$de, $a2, $txt, $al]) {
                self::celda($pdf, $f, $x($de), $y, $w($de, $a2), $enc, $txt, 8.2, '', $al, 'M');
            }
            $y += $enc;
            foreach ([[0, 1, '7/ Profesor', 'L'], [2, 2, '8/ Materia', 'L'], [3, 3, '9/ C. unitario', 'C'], [4, 4, '10/ Cantidad', 'C'], [5, 5, '11/ Importe', 'C'], [6, 6, '12/ Firma', 'C']] as [$de, $a2, $txt, $al]) {
                self::celda($pdf, $f, $x($de), $y, $w($de, $a2), $enc, $txt, $t, 'B', $al, 'B', true);
            }
            $pdf->SetTextColor(120, 120, 120);                   // número de página, discreto
            $pdf->SetFont($f, '', 7);
            $pdf->SetXY($x0, 207.5);
            $pdf->Cell($total, 3, (string) $pagina, 0, 0, 'R');
            $pdf->SetTextColor(0, 0, 0);
        };

        foreach ($cuadernos as $carrera => $renglones) {
            $paginas = array_chunk($renglones, PagosExamenes::POR_PAGINA);
            $y = 0.0;
            $numero = 0;
            foreach ($paginas as $pagina) {
                $numero = (int) $pagina[0]['pagina'];
                $encabezado((string) $carrera, $numero);
                $y = self::Y0 + 3 * $enc;
                foreach ($pagina as $r) {
                    self::celda($pdf, $f, $x(0), $y, $a[0], self::ALTO, (string) $r['n'], 8.2, '', 'R', 'B');
                    self::celda($pdf, $f, $x(1), $y, $a[1], self::ALTO, (string) $r['profesor'], $t, '', 'L', 'B');
                    self::celda($pdf, $f, $x(2), $y, $a[2], self::ALTO, (string) $r['materia'], $t, '', 'L', 'B');
                    self::contable($pdf, $f, $x(3), $y, $a[3], self::ALTO, (float) $r['costo']);
                    self::celda($pdf, $f, $x(4), $y, $a[4], self::ALTO, (string) $r['cantidad'], $t, '', 'C', 'M');
                    self::contable($pdf, $f, $x(5), $y, $a[5], self::ALTO, (float) $r['importe']);
                    $pdf->Rect($x(6), $y, $a[6], self::ALTO);
                    $y += self::ALTO;
                }
            }
            if (count($paginas[count($paginas) - 1]) > PagosExamenes::CIERRE_MAX) {   // el cierre no cabe: hoja siguiente
                $encabezado((string) $carrera, $numero + 1);
                $y = self::Y0 + 3 * $enc;
            }
            // Cierre, como en el original: renglón en blanco, subtotal, observaciones y firmas
            $pdf->Rect($x(0), $y, $a[0], self::ALTO);
            $pdf->Rect($x(1), $y, $w(1, 3), self::ALTO);
            $pdf->Rect($x(4), $y, $a[4], self::ALTO);
            $pdf->Rect($x(5), $y, $a[5], self::ALTO);
            $pdf->Rect($x(6), $y, $a[6], self::ALTO);
            $y += self::ALTO;
            $pdf->Rect($x(0), $y, $a[0], $enc);
            self::celda($pdf, $f, $x(1), $y, $w(1, 3), $enc, 'Subtotal', $t, 'B', 'R', 'B');
            self::celda($pdf, $f, $x(4), $y, $a[4], $enc, (string) array_sum(array_column($renglones, 'cantidad')), $t, 'B', 'C', 'B');
            self::contable($pdf, $f, $x(5), $y, $a[5], $enc, (float) array_sum(array_column($renglones, 'importe')), 'B');
            $pdf->Rect($x(6), $y, $a[6], $enc);
            $y += $enc;
            self::celda($pdf, $f, $x(0), $y, $w(0, 1), $enc, '13/ Observaciones', $t, 'B', 'L', 'B', true);
            $pdf->Rect($x(2), $y, $w(2, 6), $enc);
            $y += $enc;
            $firmas = [[0, 2, '14/ Elaboró', 'L', (string) $corte['elaboro']], [3, 5, '15/ Autorizó (Director de la Facultad de Ingeniería)', 'C', (string) $corte['autorizo']], [6, 6, '16/ Firma cotejo control escolar', 'C', (string) $corte['cotejo']]];
            foreach ($firmas as [$de, $a2, $rotulo, $al, $nombre]) {
                self::celda($pdf, $f, $x($de), $y, $w($de, $a2), 8.62, $rotulo, $t, 'B', $al, 'T', true);
                self::celda($pdf, $f, $x($de), $y + 8.62, $w($de, $a2), 32.55, $nombre, $t, 'B', 'C', 'T');
            }
        }
        return (string) $pdf->Output('S');
    }

    /**
     * Concentrado por profesor en PDF: su total y, debajo, en qué cuaderno, renglón y página firma cada monto.
     * @param array<int,array{profesor:string,examenes:int,importe:float,lineas:array<int,array<string,mixed>>}> $conc
     */
    public static function pdfConcentrado(string $titulo, string $subtitulo, array $conc, bool $conCorte): string
    {
        $pdf = self::nuevo('P', $titulo);
        $x0 = 14.0;
        $w = 215.9 - 2 * $x0;
        $col = $conCorte ? [14.0, 20.0, 17.0, 14.0, $w - 14 - 20 - 17 - 14 - 16 - 26, 16.0, 26.0] : [0.0, 22.0, 18.0, 15.0, $w - 22 - 18 - 15 - 16 - 26, 16.0, 26.0];
        $pag = 0;
        $y = 0.0;
        $cabeza = static function () use ($pdf, $x0, $w, $titulo, $subtitulo, &$pag, &$y): void {
            $pdf->AddPage();
            $pag++;
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->SetXY($x0, 11);
            $pdf->Cell($w, 6, $titulo);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetXY($x0, 17);
            $pdf->Cell($w, 5, $subtitulo);
            $pdf->SetXY($x0, 17);
            $pdf->Cell($w, 5, 'Página ' . $pag, 0, 0, 'R');
            $pdf->Line($x0, 23.5, $x0 + $w, 23.5);
            $y = 26.0;
        };
        $cabeza();
        $ex = 0;
        $imp = 0.0;
        foreach ($conc as $p) {
            $alto = 6.5 + 4.2 + 4.4 * count($p['lineas']) + 2.5;
            if ($y + min($alto, 60) > 266) {
                $cabeza();
            }
            $pdf->SetFillColor(236, 240, 232);
            $pdf->Rect($x0, $y, $w, 6.5, 'F');
            self::encaja($pdf, $x0, $y, $w - 62, 6.5, $p['profesor'], 10, 'B');
            self::encaja($pdf, $x0 + $w - 62, $y, 34, 6.5, $p['examenes'] . ($p['examenes'] === 1 ? ' examen' : ' exámenes'), 9, '', 'R');
            self::encaja($pdf, $x0 + $w - 28, $y, 28, 6.5, PagosExamenes::dinero((float) $p['importe']), 10.5, 'B', 'R');
            $y += 6.5;
            $pdf->SetTextColor(90, 90, 90);
            $x = $x0;
            foreach (['Corte', 'Cuaderno', 'Renglón', 'Página', 'Materia', 'Cantidad', 'Importe'] as $k => $rotulo) {
                if ($col[$k] > 0) {
                    self::encaja($pdf, $x, $y, $col[$k], 4.2, $rotulo, 7, '', $k === 4 ? 'L' : 'C');
                }
                $x += $col[$k];
            }
            $pdf->SetTextColor(0, 0, 0);
            $y += 4.2;
            foreach ($p['lineas'] as $l) {
                if ($y + 4.4 > 268) {
                    $cabeza();
                    self::encaja($pdf, $x0, $y, $w, 5, $p['profesor'] . ' (continúa)', 8.5, 'B');
                    $y += 5;
                }
                $x = $x0;
                foreach ([(string) $l['corte'], (string) $l['carrera'], (string) $l['n'], (string) $l['pagina'], (string) $l['materia'], (string) $l['cantidad'], PagosExamenes::dinero((float) $l['importe'])] as $k => $t) {
                    if ($col[$k] > 0) {
                        self::encaja($pdf, $x, $y, $col[$k], 4.4, $t, 8.5, '', $k === 4 ? 'L' : 'C');
                    }
                    $x += $col[$k];
                }
                $y += 4.4;
            }
            $y += 2.5;
            $ex += $p['examenes'];
            $imp += $p['importe'];
        }
        if ($y + 10 > 268) {
            $cabeza();
        }
        $pdf->Line($x0, $y, $x0 + $w, $y);
        self::encaja($pdf, $x0, $y + 1, $w - 62, 7, 'Total: ' . count($conc) . ' profesores', 10, 'B');
        self::encaja($pdf, $x0 + $w - 62, $y + 1, 34, 7, $ex . ' exámenes', 9, '', 'R');
        self::encaja($pdf, $x0 + $w - 28, $y + 1, 28, 7, PagosExamenes::dinero(round($imp, 2)), 10.5, 'B', 'R');
        return (string) $pdf->Output('S');
    }

    /**
     * Etiquetas para los sobres: diez por hoja carta (dos columnas de cinco, de 101.6 × 50.8 mm). Cada una lleva el total del
     * profesor y su desglose con cuaderno, renglón y página; quien tiene más de ocho renglones sigue en otra etiqueta.
     * @param array<int,array{profesor:string,examenes:int,importe:float,lineas:array<int,array<string,mixed>>}> $conc
     */
    public static function pdfEtiquetas(array $corte, array $conc, bool $todo = false): string
    {
        $pdf = self::nuevo('P', 'Etiquetas de pago de exámenes ' . $corte['periodo'] . ($todo ? '' : ', corte ' . $corte['numero']));
        $w = 101.6;
        $h = 50.8;
        $izq = 3.97;
        $sup = 12.7;
        $sep = 4.76;
        $col = [13.0, 11.0, 8.0, $w - 8 - 13 - 11 - 8 - 8 - 14, 8.0, 14.0];
        $etiquetas = [];
        foreach ($conc as $p) {
            $partes = array_chunk($p['lineas'], PagosExamenes::POR_ETIQUETA);
            foreach ($partes as $i => $lineas) {
                $etiquetas[] = [$p, $lineas, $i + 1, count($partes)];
            }
        }
        foreach ($etiquetas as $n => [$p, $lineas, $parte, $partes]) {
            if ($n % 10 === 0) {
                $pdf->AddPage();
            }
            $x = $izq + ($n % 2) * ($w + $sep);
            $y = $sup + intdiv($n % 10, 2) * $h;
            $pdf->SetDrawColor(190, 190, 190);
            $pdf->SetLineWidth(0.1);
            $pdf->Rect($x, $y, $w, $h);
            $pdf->SetDrawColor(0, 0, 0);
            $xi = $x + 4;
            $ancho = $w - 8;
            self::encaja($pdf, $xi - 1.2, $y + 3, $ancho + 2.4, 5.2, $p['profesor'], 10.5, 'B');
            $pdf->SetTextColor(70, 70, 70);
            self::encaja($pdf, $xi - 1.2, $y + 8.2, $ancho + 2.4, 3.6, 'Pago de exámenes · Periodo ' . $corte['periodo'] . ($todo ? '' : ' · Corte ' . $corte['numero']) . ($partes > 1 ? ' · Etiqueta ' . $parte . ' de ' . $partes : ''), 7.5);
            $pdf->SetTextColor(0, 0, 0);
            self::encaja($pdf, $xi - 1.2, $y + 11.8, $ancho + 2.4, 5.2, 'Total: ' . PagosExamenes::dinero((float) $p['importe']) . '   (' . $p['examenes'] . ($p['examenes'] === 1 ? ' examen)' : ' exámenes)'), 10.5, 'B');
            $yy = $y + 17.4;
            $pdf->SetTextColor(90, 90, 90);
            $xx = $xi;
            foreach (['Cuaderno', 'Renglón', 'Pág.', 'Materia', 'Cant.', 'Importe'] as $k => $rotulo) {
                self::encaja($pdf, $xx - ($k === 3 ? 1.2 : 0), $yy, $col[$k] + ($k === 3 ? 1.2 : 0), 3.2, $rotulo, 6.5, '', $k === 3 ? 'L' : 'C');
                $xx += $col[$k];
            }
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Line($xi, $yy + 3.2, $xi + $ancho, $yy + 3.2);
            $yy += 3.5;
            foreach ($lineas as $l) {
                $xx = $xi;
                $materia = (string) $l['materia'];
                $pdf->SetFont('Helvetica', '', 7);
                while (mb_strlen($materia) > 8 && $pdf->GetStringWidth($materia) > $col[3] - 1.4) {
                    $materia = rtrim(mb_substr($materia, 0, -2), ' …') . '…';
                }
                foreach ([(string) $l['carrera'], (string) $l['n'], (string) $l['pagina'], $materia, (string) $l['cantidad'], PagosExamenes::dinero((float) $l['importe'])] as $k => $t) {
                    self::encaja($pdf, $xx - ($k === 3 ? 1.2 : 0), $yy, $col[$k] + ($k === 3 ? 1.2 : 0), 3.4, $t, 7, '', $k === 3 ? 'L' : 'C');
                    $xx += $col[$k];
                }
                $yy += 3.4;
            }
        }
        return (string) $pdf->Output('S');
    }
}

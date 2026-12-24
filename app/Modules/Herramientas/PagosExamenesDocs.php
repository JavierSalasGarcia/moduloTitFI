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
    private const ANCHOS = [8.0, 62.0, 62.0, 24.0, 23.0, 26.0, 50.4];
    private const ALTO = 9.0;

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
        $costo = (float) $corte['costo_unitario'];
        $filas = '';
        $f = 8;
        foreach ($renglones as $r) {
            $f++;
            $e = self::ESTILOS;
            $filas .= '<row r="' . $f . '" spans="2:8" ht="31.5" customHeight="1">'
                . '<c r="B' . $f . '" s="' . $e['B'] . '"><v>' . (int) $r['n'] . '</v></c>'
                . '<c r="C' . $f . '" s="' . $e['C'] . '"' . self::texto($r['profesor']) . '</c>'
                . '<c r="D' . $f . '" s="' . $e['D'] . '"' . self::texto($r['materia']) . '</c>'
                . '<c r="E' . $f . '" s="' . $e['E'] . '"><v>' . $costo . '</v></c>'
                . '<c r="F' . $f . '" s="' . $e['F'] . '"><v>' . (int) $r['cantidad'] . '</v></c>'
                . '<c r="G' . $f . '" s="' . $e['G'] . '"><f>F' . $f . '*E' . $f . '</f><v>' . $r['importe'] . '</v></c>'
                . '<c r="H' . $f . '" s="' . $e['H'] . '"/></row>';
        }
        $saltos = [];                                            // mismas páginas que el cuaderno en PDF
        for ($r = 8 + PagosExamenes::POR_PAGINA; $r < $f; $r += PagosExamenes::POR_PAGINA) {
            $saltos[] = $r;
        }
        $dato = static fn(string $v): string => $v === '' ? '>' : (ctype_digit($v) && strlen($v) < 12 ? '><v>' . $v . '</v>' : self::texto($v));
        $serie = static fn(string $ymd): int => (int) round((strtotime($ymd . ' 00:00:00 UTC') - strtotime('1899-12-30 00:00:00 UTC')) / 86400);
        $hoja = str_replace('<c r="D{{P2}}" s="44"/>', '<c r="D{{P2}}" s="44"' . self::texto('Periodo ' . $corte['periodo'] . ', corte ' . $corte['numero']) . '</c>', $hoja);
        $cambios = [
            '{{RENGLONES}}' => $filas,
            '{{PRIMERA}}' => $renglones ? ' firstPageNumber="' . (int) $renglones[0]['pagina'] . '" useFirstPageNumber="1"' : '',
            '{{SALTOS}}' => $saltos ? '<rowBreaks count="' . count($saltos) . '" manualBreakCount="' . count($saltos) . '">' . implode('', array_map(static fn(int $r): string => '<brk id="' . $r . '" max="16383" man="1"/>', $saltos)) . '</rowBreaks>' : '',
            '{{PROGRAMA}}' => self::x(PagosExamenes::CARRERAS[$carrera][1] ?? $carrera),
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
                $desglose[] = [$p['profesor'], (int) $l['corte'], (string) $l['carrera'], (int) $l['n'], (int) $l['pagina'], (string) $l['materia'], (int) $l['cantidad'], $costo, (float) $l['importe']];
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

    /**
     * Cuadernos de firma en PDF: el formato EXEXTIT001 de cada carrera, con 14 renglones por página. La página y el renglón
     * impresos son los que citan el concentrado y las etiquetas.
     * @param array<string,array<int,array<string,mixed>>> $cuadernos por carrera
     */
    public static function pdfCuadernos(array $corte, array $cuadernos): string
    {
        $pdf = self::nuevo('L', 'Pago de exámenes extraordinarios ' . $corte['periodo'] . ', corte ' . $corte['numero']);
        $a = self::ANCHOS;
        $x0 = 12.0;
        $total = array_sum($a);
        $costo = (float) $corte['costo_unitario'];
        foreach ($cuadernos as $carrera => $renglones) {
            $paginas = array_chunk($renglones, PagosExamenes::POR_PAGINA);
            foreach ($paginas as $i => $pagina) {
                $pdf->AddPage();
                $escudo = self::plantillas() . 'escudo_uaem.png';
                if (is_file($escudo)) {
                    $pdf->Image($escudo, $x0 + 9, 9, 0, 17);
                }
                $pdf->SetFont('Helvetica', '', 12);
                $pdf->SetXY($x0 + 34, 11);
                $pdf->Cell(120, 6, 'Universidad Autónoma del Estado de México');
                $pdf->SetXY($x0 + 34, 17);
                $pdf->Cell(120, 6, 'Secretaría de Administración');
                $pdf->SetXY($x0 + $total - 110, 11);
                $pdf->Cell(110, 6, 'Relación pago examen extraordinario', 0, 0, 'R');
                $pdf->SetFont('Helvetica', '', 11);
                $pdf->SetXY($x0 + $total - 110, 17);
                $pdf->Cell(110, 6, 'Formato: EXEXTIT001', 0, 0, 'R');

                // Datos del formato (1 a 6) y encabezado de la tabla (7 a 12)
                $cols = [$a[0] + $a[1], $a[2], $a[3], $a[4], $a[5], $a[6]];
                $caja = static function (float $y, float $h, array $textos, float $tam, string $estilo) use ($pdf, $cols, $x0): void {
                    $x = $x0;
                    foreach ($cols as $k => $w) {
                        $pdf->Rect($x, $y, $w, $h);
                        self::encaja($pdf, $x, $y, $w, $h, (string) $textos[$k], $tam, $estilo, $k === 0 ? 'L' : 'C');
                        $x += $w;
                    }
                };
                $caja(30, 6, ['1/ Nombre espacio académico', '2/ Programa educativo', '3/ C. de costo', '4/ Proyecto', '5/ Fecha', '6/ Núm. folio interno'], 8.5, 'B');
                $caja(36, 6, ['FACULTAD DE INGENIERÍA', PagosExamenes::CARRERAS[$carrera][1] ?? $carrera, (string) $corte['centro_costo'], (string) $corte['proyecto'], self::fechaCorta($corte), (string) $corte['folio']], 8.5, '');
                $caja(42, 6, ['7/ Profesor', '8/ Materia', '9/ C. unitario', '10/ Cantidad', '11/ Importe', '12/ Firma'], 8.5, 'B');

                $y = 48.0;
                foreach ($pagina as $r) {
                    $x = $x0;
                    foreach ($a as $w) {
                        $pdf->Rect($x, $y, $w, self::ALTO);
                        $x += $w;
                    }
                    self::encaja($pdf, $x0, $y, $a[0], self::ALTO, (string) $r['n'], 8, '', 'C');
                    self::encaja($pdf, $x0 + $a[0], $y, $a[1], self::ALTO, (string) $r['profesor'], 9);
                    self::encaja($pdf, $x0 + $a[0] + $a[1], $y, $a[2], self::ALTO, (string) $r['materia'], 9);
                    self::encaja($pdf, $x0 + $a[0] + $a[1] + $a[2], $y, $a[3], self::ALTO, PagosExamenes::dinero($costo), 9, '', 'C');
                    self::encaja($pdf, $x0 + $a[0] + $a[1] + $a[2] + $a[3], $y, $a[4], self::ALTO, (string) $r['cantidad'], 9, '', 'C');
                    self::encaja($pdf, $x0 + $a[0] + $a[1] + $a[2] + $a[3] + $a[4], $y, $a[5], self::ALTO, PagosExamenes::dinero((float) $r['importe']), 9, '', 'C');
                    $y += self::ALTO;
                }

                if ($i === count($paginas) - 1) {                 // cierre del cuaderno de este corte: subtotal, observaciones y firmas
                    $y = 48.0 + PagosExamenes::POR_PAGINA * self::ALTO;
                    $izq = $a[0] + $a[1] + $a[2] + $a[3];
                    $pdf->Rect($x0, $y, $izq, 6);
                    self::encaja($pdf, $x0, $y, $izq, 6, 'Subtotal', 9, 'B', 'R');
                    $pdf->Rect($x0 + $izq, $y, $a[4], 6);
                    self::encaja($pdf, $x0 + $izq, $y, $a[4], 6, (string) array_sum(array_column($renglones, 'cantidad')), 9, 'B', 'C');
                    $pdf->Rect($x0 + $izq + $a[4], $y, $a[5], 6);
                    self::encaja($pdf, $x0 + $izq + $a[4], $y, $a[5], 6, PagosExamenes::dinero((float) array_sum(array_column($renglones, 'importe'))), 9, 'B', 'C');
                    $pdf->Rect($x0 + $izq + $a[4] + $a[5], $y, $a[6], 6);
                    $y += 6;
                    $pdf->Rect($x0, $y, $a[0] + $a[1], 5);
                    self::encaja($pdf, $x0, $y, $a[0] + $a[1], 5, '13/ Observaciones', 8.5, 'B');
                    $pdf->Rect($x0 + $a[0] + $a[1], $y, $total - $a[0] - $a[1], 5);
                    self::encaja($pdf, $x0 + $a[0] + $a[1], $y, $total - $a[0] - $a[1], 5, 'Periodo ' . $corte['periodo'] . ', corte ' . $corte['numero'] . '. Renglones ' . $renglones[0]['n'] . ' a ' . $renglones[count($renglones) - 1]['n'] . '.', 8.5);
                    $y += 5;
                    $firmas = [[$a[0] + $a[1] + $a[2], '14/ Elaboró', (string) $corte['elaboro']], [$a[3] + $a[4] + $a[5], '15/ Autorizó (Director de la Facultad de Ingeniería)', (string) $corte['autorizo']], [$a[6], '16/ Firma cotejo control escolar', (string) $corte['cotejo']]];
                    $x = $x0;
                    foreach ($firmas as [$w, $rotulo, $nombre]) {
                        $pdf->Rect($x, $y, $w, 5);
                        self::encaja($pdf, $x, $y, $w, 5, $rotulo, 8, 'B', 'C');
                        $pdf->Rect($x, $y + 5, $w, 15);
                        self::encaja($pdf, $x, $y + 15, $w, 5, $nombre, 8, 'B', 'C');
                        $x += $w;
                    }
                }
                $pdf->SetTextColor(90, 90, 90);
                $pdf->SetFont('Helvetica', '', 7.5);
                $pdf->SetXY($x0, 207.5);
                $pdf->Cell($total, 4, 'Cuaderno de ' . (PagosExamenes::CARRERAS[$carrera][0] ?? $carrera) . ' (' . $carrera . ') · Periodo ' . $corte['periodo'] . ' · Corte ' . $corte['numero'] . ' · Página ' . $pagina[0]['pagina'], 0, 0, 'C');
                $pdf->SetTextColor(0, 0, 0);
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
    public static function pdfEtiquetas(array $corte, array $conc): string
    {
        $pdf = self::nuevo('P', 'Etiquetas de pago de exámenes ' . $corte['periodo'] . ', corte ' . $corte['numero']);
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
            self::encaja($pdf, $xi - 1.2, $y + 8.2, $ancho + 2.4, 3.6, 'Exámenes extraordinarios · Periodo ' . $corte['periodo'] . ' · Corte ' . $corte['numero'] . ($partes > 1 ? ' · Etiqueta ' . $parte . ' de ' . $partes : ''), 7.5);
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

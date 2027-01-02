<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\LemaAnual;
use App\Modules\Titulacion\Services\Qr;
use DOMDocument;
use DOMElement;
use DOMNode;

if (!class_exists('FPDF', false)) {
    if (!defined('FPDF_FONTPATH')) {
        define('FPDF_FONTPATH', dirname(APP_RAIZ) . '/lib/fpdf/font/');
    }
    require_once dirname(APP_RAIZ) . '/lib/fpdf/fpdf.php';
}
require_once dirname(APP_RAIZ) . '/lib/fpdi/autoload.php';

/**
 * Oficio de la Subdirección Académica en hoja membretada, con DM Sans: fecha y número, asunto, destinatarios, cuerpo (párrafos con negritas
 * y cursivas y tablas pegadas), «Atentamente», lema y leyenda del año, espacio para el sello de la e.firma, nombre y cargo del titular
 * (en mayúsculas, «DE LA FACULTAD DE INGENIERÍA») y el QR de verificación en el pie. Interlineado sencillo y 0.8 pt después de cada párrafo.
 */
final class OficioPdf extends \setasign\Fpdi\Fpdi
{
    public const PT = 0.352778;            // mm por punto
    public const INTERLINEADO = 1.302;     // «sencillo» de DM Sans: (ascender 992 + descender 310) / 1000
    public const DESPUES_PT = 0.8;         // espacio después de cada párrafo, en puntos
    public const CUERPO_PT = 11.0;

    private $fondo;
    private string $url = '';
    private string $pie = '';
    private bool $borrador = false;
    private bool $compacto = false;         // una sola página: letra de 10 pt, tablas de 8 pt y menos aire (oficios por lote)
    private float $cuerpoPt = self::CUERPO_PT;
    private float $tablaPt = 10.0;
    /** @var float[] proporción de las columnas de la tabla; vacío = según el texto */
    private array $pesosTabla = [];
    /** @var array<int,array{pagina:int,x:float,y:float,w:float,h:float,url:string}> zonas que se pulsan (mm) */
    private array $enlaces = [];

    /**
     * @param array{numero_texto:?string,fecha:string,asunto:string,destinatarios:array,cuerpo_html:string,codigo:string,url:string,borrador:bool,
     *              firmante:array{nombre:string,cargo:string[]},firmante2?:?array{nombre:string,cargo:string[]},sello:?string[],compacto?:bool,tabla_pesos?:float[],codigos?:array<int,array{url:string,texto?:string,firma?:bool}>} $o
     */
    public static function generar(array $o, ?array &$marcas = null): string
    {
        $pdf = new self('P', 'mm', 'Letter');
        $pdf->setSourceFile(dirname(__DIR__, 2) . '/Titulacion/plantillas/pdf/Membretada.pdf');
        $pdf->fondo = $pdf->importPage(1);
        $pdf->url = (string) $o['url'];
        $pdf->borrador = (bool) $o['borrador'];
        $pdf->pie = 'Oficio ' . ($o['numero_texto'] ?: 'sin número');
        $c = $pdf->compacto = !empty($o['compacto']);
        if ($c) {
            $pdf->cuerpoPt = 10.0;
            $pdf->tablaPt = 8.0;
            $pdf->pesosTabla = array_map('floatval', array_values((array) ($o['tabla_pesos'] ?? [])));
        }
        $margen = $c ? 20.0 : 25.0;
        $pdf->SetMargins($margen, 36, $margen);
        $pdf->SetAutoPageBreak(true, 26);
        $pdf->AddPage();
        $pdf->SetTextColor(25, 25, 25);
        $pdf->SetTitle('Oficio ' . ($o['numero_texto'] ?: ''), true);
        $pdf->SetAuthor((string) $o['firmante']['nombre'], true);
        $pdf->SetCreator('Traza FI · Facultad de Ingeniería', true);

        $pdf->SetY($c ? 34 : 40);
        $pdf->linea('Toluca, Estado de México, a ' . self::fechaLarga((string) $o['fecha']), '', 11, 'R');
        $pdf->linea('Oficio No. ' . ($o['numero_texto'] ?: ($o['numero_borrador'] ?? 'ACAD/FI/___/' . substr((string) $o['fecha'], 0, 4))), 'B', 11, 'R');
        $pdf->parrafo([['Asunto: ', 'B'], [(string) $o['asunto'], 'B']], 11, 'L', self::DESPUES_PT, 85.0);
        $pdf->Ln($c ? 2 : 4);

        foreach ($o['destinatarios'] as $d) {
            $pdf->linea(mb_strtoupper((string) $d['nombre']), 'B');
            foreach (preg_split('/\R/u', (string) ($d['cargo'] ?? '')) ?: [] as $l) {
                if (trim($l) !== '') {
                    $pdf->linea(trim($l));
                }
            }
            if (trim((string) ($d['dependencia'] ?? '')) !== '') {
                $pdf->linea((string) $d['dependencia']);
            }
            $pdf->Ln(2);
        }
        $pdf->linea(count($o['destinatarios']) > 1 ? 'P R E S E N T E S' : 'P R E S E N T E', 'B');
        $pdf->Ln($c ? 1.5 : 3);

        $pdf->cuerpo((string) $o['cuerpo_html']);
        $alPie = array_values(array_filter((array) ($o['codigos'] ?? []), static fn(array $x): bool => !empty($x['firma'])));
        $enCuerpo = array_values(array_filter((array) ($o['codigos'] ?? []), static fn(array $x): bool => empty($x['firma'])));
        if ($enCuerpo) {
            $pdf->codigos($enCuerpo);
        }

        // Cierre: no se parte entre páginas.
        $pdf->Ln($c ? 3 : 5);
        if ($pdf->GetY() > ($c ? 204 : 175)) {
            $pdf->AddPage();
            $pdf->SetY(40);
        }
        $pdf->linea('A T E N T A M E N T E', 'B', 11, 'C');
        $pdf->linea('PATRIA, CIENCIA Y TRABAJO', 'B', 11, 'C');
        $anio = (int) substr((string) $o['fecha'], 0, 4) ?: null;
        $lema = LemaAnual::lineas($anio);
        if ($lema) {
            $lema[0] = '“' . ltrim($lema[0], '"“«');
            $lema[count($lema) - 1] = rtrim($lema[count($lema) - 1], '"”»') . '”';
            [$estilo, $puntos] = LemaAnual::estilo($anio);
            foreach ($lema as $l) {
                $pdf->linea($l, $estilo, $puntos, 'C');
            }
        }
        $pdf->Ln($c ? 2 : 8);
        $y = $pdf->GetY();
        if ($alPie) {
            $pdf->codigoFirma($alPie[0], $y);
        }
        // Dónde quedó el bloque de firma (mm): lo usa la firma autógrafa para estampar el garabato y el sello.
        $marcas = ['pagina' => $pdf->PageNo(), 'y_nombre' => $y + 17, 'ancho' => $pdf->w, 'margen' => $margen, 'dos' => !empty($o['firmante2']), 'compacto' => $c, 'enlaces' => $pdf->enlaces];
        if (!empty($o['sello'])) {
            $pdf->SetFont('DMSans', '', 7);
            $pdf->SetTextColor(70, 70, 70);
            foreach ($o['sello'] as $k => $linea) {
                $pdf->SetXY(25, $y + 1 + $k * 3.6);
                $pdf->Cell(165.9, 3.4, $linea, 0, 0, 'C');
            }
            $pdf->SetTextColor(25, 25, 25);
        }
        $pdf->SetY($y + 17);
        if (!empty($o['firmante2'])) {
            $pdf->dosFirmantes([$o['firmante'], $o['firmante2']]);
        } else {
            $pdf->linea((string) $o['firmante']['nombre'], 'B', 11, 'C');
            foreach ($o['firmante']['cargo'] as $c) {
                foreach ($pdf->partir((string) $c, $pdf->w - 2 * $margen, 'B', 10) as $l) {
                    $pdf->linea($l, 'B', 10, 'C');
                }
            }
        }
        $ccp = Destinatarios::copias((string) ($o['ccp'] ?? ''));
        if ($ccp) {
            $pdf->Ln(4);
            foreach ($ccp as $c) {
                $txt = trim((string) $c['nombre']) . (trim((string) ($c['cargo'] ?? '')) !== '' ? (str_ends_with(trim((string) $c['nombre']), '.') ? '- ' : '.- ') . trim((string) $c['cargo']) : '');
                $pdf->parrafo([['c.c.p. ', 'B'], [$txt, '']], 8.5, 'L', 0.0);
            }
        }
        $marcas += ['paginas' => $pdf->PageNo(), 'alto' => $pdf->h];
        return $pdf->Output('S');
    }

    /** Nombre y cargo de dos personas en columnas; el cargo se parte en los renglones que necesite. @param array<int,array{nombre:string,cargo:string[]}> $f */
    private function dosFirmantes(array $f): void
    {
        $hueco = 6.0;
        $ancho = ($this->w - $this->lMargin - $this->rMargin - $hueco) / 2;
        $y = $this->GetY();
        $fin = $y;
        foreach (array_values($f) as $i => $p) {
            $yy = $y;
            foreach ([[(string) $p['nombre'], 10.0], [implode(' ', (array) $p['cargo']), 9.0]] as [$texto, $pt]) {
                foreach ($this->partir($texto, $ancho, 'B', $pt) as $l) {
                    $this->SetXY($this->lMargin + $i * ($ancho + $hueco), $yy);
                    $this->Cell($ancho, $this->alto($pt), $l, 0, 0, 'C');
                    $yy += $this->alto($pt);
                }
            }
            $fin = max($fin, $yy);
        }
        $this->SetY($fin);
    }

    private static function fechaLarga(string $iso): string
    {
        $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso) ?: new \DateTimeImmutable('today');
        return $f->format('j') . ' de ' . $meses[(int) $f->format('n')] . ' de ' . $f->format('Y');
    }

    // ------------------------------------------------------------------ hoja

    public function Header(): void
    {
        if ($this->fondo !== null) {
            $this->useTemplate($this->fondo);
        }
    }

    public function Footer(): void
    {
        $lado = 17.0;
        Qr::dibujar($this, $this->url, $this->w - 8 - $lado, $this->h - 5 - $lado, $lado);
        $this->SetFont('DMSans', '', 7);
        $this->SetTextColor(90, 90, 90);
        $x = $this->w - 8 - $lado - 1 - 90;
        $this->SetXY($x, -13);
        $this->Cell(90, 4, 'Verifique este documento con el código QR', 0, 0, 'R');
        $this->SetXY($x, -9);
        $this->Cell(90, 4, $this->pie . ' · Página ' . $this->PageNo(), 0, 0, 'R');
        if ($this->borrador) {
            $this->SetTextColor(180, 30, 30);
            $this->SetFont('DMSans', 'B', 7);
            $this->SetXY($x, -17);
            $this->Cell(90, 4, 'VISTA PREVIA · sin validez hasta que se firme', 0, 0, 'R');
        }
        $this->SetTextColor(25, 25, 25);
    }

    // ------------------------------------------------------------------ texto

    private function alto(float $pt): float
    {
        return $pt * self::INTERLINEADO * self::PT;
    }

    /** Una línea (sin ajuste) con 0.8 pt después. */
    public function linea(string $texto, string $est = '', ?float $pt = null, string $alinea = 'L'): void
    {
        $pt ??= $this->cuerpoPt;
        $this->SetFont('DMSans', $est, $pt);
        $lh = $this->alto($pt);
        if ($this->GetY() + $lh > $this->PageBreakTrigger) {
            $this->AddPage();
        }
        $this->Cell(0, $lh, $texto, 0, 1, $alinea);
        $this->SetY($this->GetY() + self::DESPUES_PT * self::PT);
    }

    /**
     * Párrafo con negritas y cursivas, justificado, interlineado sencillo y 0.8 pt después.
     * @param array<int,array{0:string,1:string}> $runs [texto, estilo '', 'B', 'I', 'BI']
     */
    public function parrafo(array $runs, float $pt = self::CUERPO_PT, string $alinea = 'J', float $despuesPt = self::DESPUES_PT, float $sangria = 0.0): void
    {
        $lh = $this->alto($pt);
        $x0 = $this->lMargin + $sangria;
        $ancho = $this->w - $x0 - $this->rMargin;
        // Palabras: cada una es una lista de piezas [texto, estilo]; los runs pegados forman una sola palabra.
        $palabras = [];
        $abierta = false;
        foreach ($runs as [$texto, $est]) {
            foreach (preg_split('/(\s+)/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $z) {
                if (trim($z) === '') {
                    $abierta = false;
                    continue;
                }
                if ($abierta) {
                    $palabras[count($palabras) - 1][] = [$z, $est];
                } else {
                    $palabras[] = [[$z, $est]];
                    $abierta = true;
                }
            }
        }
        $ancha = function (array $pzs) use ($pt): float {
            $w = 0.0;
            foreach ($pzs as [$z, $e]) {
                $this->SetFont('DMSans', $e, $pt);
                $w += $this->GetStringWidth($z);
            }
            return $w;
        };
        $this->SetFont('DMSans', '', $pt);
        $espN = $this->GetStringWidth(' ');
        $lineas = [];
        $actual = [];
        $usado = 0.0;
        foreach ($palabras as $pzs) {
            $w = $ancha($pzs);
            $necesita = $usado + ($actual ? $espN : 0) + $w;
            if ($actual && $necesita > $ancho) {
                $lineas[] = $actual;
                $actual = [];
                $necesita = $w;
            }
            $actual[] = [$pzs, $w];
            $usado = $necesita;
        }
        if ($actual) {
            $lineas[] = $actual;
        }
        foreach ($lineas as $i => $linea) {
            if ($this->GetY() + $lh > $this->PageBreakTrigger) {
                $this->AddPage();
            }
            $suma = array_sum(array_column($linea, 1));
            $huecos = max(1, count($linea) - 1);
            $ultima = $i === count($lineas) - 1;
            $esp = $espN;
            if ($alinea === 'J' && !$ultima && count($linea) > 1) {
                $esp = ($ancho - $suma) / $huecos;
                $x = $x0;
            } else {
                $largo = $suma + $espN * (count($linea) - 1);
                $x = $alinea === 'C' ? $x0 + ($ancho - $largo) / 2 : ($alinea === 'R' ? $x0 + $ancho - $largo : $x0);
            }
            $y = $this->GetY();
            foreach ($linea as [$pzs, $w]) {
                $xx = $x;
                foreach ($pzs as [$z, $e]) {
                    $this->SetFont('DMSans', $e, $pt);
                    $zw = $this->GetStringWidth($z);
                    $this->SetXY($xx, $y);
                    $this->Cell($zw, $lh, $z, 0, 0, 'L');
                    $xx += $zw;
                }
                $x += $w + $esp;
            }
            $this->SetY($y + $lh);
        }
        $this->SetY($this->GetY() + $despuesPt * self::PT);
    }

    private function partir(string $texto, float $ancho, string $est, float $pt): array
    {
        $this->SetFont('DMSans', $est, $pt);
        $r = [];
        foreach (preg_split('/\R/u', $texto) ?: [''] as $par) {
            $l = '';
            foreach (preg_split('/\s+/u', trim($par)) ?: [] as $p) {
                $prueba = $l === '' ? $p : $l . ' ' . $p;
                if ($l !== '' && $this->GetStringWidth($prueba) > $ancho) {
                    $r[] = $l;
                    $l = $p;
                } else {
                    $l = $prueba;
                }
            }
            $r[] = $l;
        }
        return $r;
    }

    /** Tabla pegada: la primera fila va en negritas y con fondo suave. @param array<int,array<int,string>> $filas */
    public function tabla(array $filas, ?float $pt = null): void
    {
        $pt ??= $this->tablaPt;
        $filas = array_values(array_filter($filas, static fn($f) => $f !== []));
        if (!$filas) {
            return;
        }
        $lh = $this->alto($pt);
        $ancho = $this->w - $this->lMargin - $this->rMargin;
        $cols = max(array_map('count', $filas));
        $pesos = array_fill(0, $cols, 1.0);
        foreach ($filas as $f) {
            foreach (array_values($f) as $c => $t) {
                $pesos[$c] = max($pesos[$c], min(3.0, mb_strlen((string) $t) / 12));
            }
        }
        if (count($this->pesosTabla) === $cols && min($this->pesosTabla) > 0) {
            $pesos = $this->pesosTabla;
        }
        $suma = array_sum($pesos);
        $anchos = array_map(static fn($p) => $ancho * $p / $suma, $pesos);
        $pad = 1.6;
        $padV = $pad * ($this->compacto ? 0.35 : 0.6);
        $this->SetDrawColor(120, 120, 120);
        $this->SetLineWidth(0.2);
        foreach ($filas as $n => $fila) {
            $fila = array_pad(array_values($fila), $cols, '');
            $est = $n === 0 ? 'B' : '';
            $partidas = [];
            $maxl = 1;
            foreach ($fila as $c => $t) {
                $partidas[$c] = $this->partir((string) $t, $anchos[$c] - 2 * $pad, $est, $pt);
                $maxl = max($maxl, count($partidas[$c]));
            }
            $alto = $maxl * $lh + 2 * $padV;
            if ($this->GetY() + $alto > $this->PageBreakTrigger) {
                $this->AddPage();
            }
            $x = $this->lMargin;
            $y = $this->GetY();
            foreach ($fila as $c => $t) {
                if ($n === 0) {
                    $this->SetFillColor(238, 243, 238);
                    $this->Rect($x, $y, $anchos[$c], $alto, 'DF');
                } else {
                    $this->Rect($x, $y, $anchos[$c], $alto);
                }
                $this->SetFont('DMSans', $est, $pt);
                foreach ($partidas[$c] as $k => $l) {
                    $this->SetXY($x + $pad, $y + $padV + $k * $lh);
                    $this->Cell($anchos[$c] - 2 * $pad, $lh, $l, 0, 0, 'L');
                }
                $x += $anchos[$c];
            }
            $this->SetY($y + $alto);
        }
        $this->SetY($this->GetY() + self::DESPUES_PT * self::PT);
    }

    /**
     * Códigos QR con su leyenda al lado (oficios por lote): uno a todo el ancho o dos en columnas. No se parten entre páginas.
     * El código y su leyenda se pueden pulsar en el PDF.
     * @param array<int,array{url:string,texto?:string}> $codigos
     */
    private function codigos(array $codigos): void
    {
        $n = count($codigos);
        $lado = $n > 1 ? 26.0 : 30.0;
        $hueco = 6.0;
        $ancho = ($this->w - $this->lMargin - $this->rMargin - ($n - 1) * $hueco) / $n;
        $pt = $n > 1 ? min(9.0, $this->cuerpoPt) : $this->cuerpoPt;
        $lh = $this->alto($pt);
        $this->Ln(2);
        $textos = array_map(fn(array $c): array => $this->partir((string) ($c['texto'] ?? ''), $ancho - $lado - 4, 'B', $pt), $codigos);
        $alto = max($lado, max(array_map('count', $textos)) * $lh);
        if ($this->GetY() + $alto > $this->PageBreakTrigger) {
            $this->AddPage();
        }
        $y = $this->GetY();
        foreach ($codigos as $i => $c) {
            $x = $this->lMargin + $i * ($ancho + $hueco);
            Qr::dibujar($this, (string) $c['url'], $x, $y, $lado);
            $this->SetFont('DMSans', 'B', $pt);
            $yy = $y + max(0.0, ($lado - count($textos[$i]) * $lh) / 2);
            foreach ($textos[$i] as $l) {
                $this->SetXY($x + $lado + 4, $yy);
                $this->Cell($ancho - $lado - 4, $lh, $l, 0, 0, 'L');
                $yy += $lh;
            }
            $this->Link($x, $y, $ancho, $alto, (string) $c['url']);
            $this->enlaces[] = ['pagina' => $this->PageNo(), 'x' => $x, 'y' => $y, 'w' => $ancho, 'h' => $alto, 'url' => (string) $c['url']];
        }
        $this->SetY($y + $alto + self::DESPUES_PT * self::PT);
    }

    /**
     * Código QR con su leyenda a la izquierda del espacio de firma, sin ocupar renglones: para oficios de una página sin lugar en el cuerpo.
     * No llega al recuadro del garabato, que va centrado (66 mm). @param array{url:string,texto?:string} $c
     */
    private function codigoFirma(array $c, float $y): void
    {
        $lado = 25.0;
        $x = $this->lMargin;
        $y += 1.0;
        $ancho = $this->w / 2 - 34 - $x;
        $pt = 8.0;
        $lh = $this->alto($pt);
        Qr::dibujar($this, (string) $c['url'], $x, $y, $lado);
        $renglones = $this->partir((string) ($c['texto'] ?? ''), $ancho - $lado - 2, 'B', $pt);
        $this->SetFont('DMSans', 'B', $pt);
        $yy = $y + max(0.0, ($lado - count($renglones) * $lh) / 2);
        foreach ($renglones as $l) {
            $this->SetXY($x + $lado + 2, $yy);
            $this->Cell($ancho - $lado - 2, $lh, $l, 0, 0, 'L');
            $yy += $lh;
        }
        $alto = max($lado, count($renglones) * $lh);
        $this->Link($x, $y, $ancho, $alto, (string) $c['url']);
        $this->enlaces[] = ['pagina' => $this->PageNo(), 'x' => $x, 'y' => $y, 'w' => $ancho, 'h' => $alto, 'url' => (string) $c['url']];
        $this->SetY($y);
    }

    // ------------------------------------------------------------------ HTML del lienzo → PDF

    /** Convierte el HTML limpio del lienzo (p, b, i, br, tablas; las listas pasan a párrafos) en contenido del PDF. */
    public function cuerpo(string $html): void
    {
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return;
        }
        foreach ($body->childNodes as $n) {
            if (!$n instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($n->tagName);
            if ($tag === 'table') {
                $this->Ln(1.5);
                $this->tabla(self::filas($n));
                $this->Ln(1.5);
            } elseif ($tag === 'ul' || $tag === 'ol') {
                foreach ($n->childNodes as $li) {
                    if ($li instanceof DOMElement && strtolower($li->tagName) === 'li') {
                        $this->parrafoHtml($li, '•  ');
                    }
                }
            } else {
                $this->parrafoHtml($n);
            }
        }
    }

    private function parrafoHtml(DOMNode $n, string $prefijo = ''): void
    {
        // Un <br> parte el párrafo en renglones sueltos (sin el espacio posterior entre ellos).
        $tramos = [[]];
        $this->corridas($n, false, false, $tramos);
        $ultimo = count($tramos) - 1;
        foreach ($tramos as $i => $runs) {
            if ($i === 0 && $prefijo !== '') {
                array_unshift($runs, [$prefijo, '']);
            }
            if (trim(implode('', array_column($runs, 0))) === '') {
                continue;
            }
            $this->parrafo($runs, $this->cuerpoPt, 'J', $i === $ultimo ? self::DESPUES_PT : 0.0);
        }
    }

    /** @param array<int,array<int,array{0:string,1:string}>> $tramos */
    private function corridas(DOMNode $n, bool $b, bool $i, array &$tramos): void
    {
        foreach ($n->childNodes as $h) {
            if ($h instanceof \DOMText) {
                $t = (string) $h->nodeValue;
                if ($t !== '') {
                    $tramos[count($tramos) - 1][] = [$t, ($b ? 'B' : '') . ($i ? 'I' : '')];
                }
            } elseif ($h instanceof DOMElement) {
                $tag = strtolower($h->tagName);
                if ($tag === 'br') {
                    $tramos[] = [];
                } elseif ($tag === 'table' || $tag === 'ul' || $tag === 'ol') {
                    $tramos[] = [[mb_substr(self::texto($h), 0, 4000), '']];
                    $tramos[] = [];
                } else {
                    $this->corridas($h, $b || in_array($tag, ['b', 'strong'], true), $i || in_array($tag, ['i', 'em'], true), $tramos);
                }
            }
        }
    }

    /** @return array<int,array<int,string>> */
    private static function filas(DOMElement $t): array
    {
        $r = [];
        foreach ($t->getElementsByTagName('tr') as $tr) {
            $fila = [];
            foreach ($tr->childNodes as $c) {
                if ($c instanceof DOMElement && in_array(strtolower($c->tagName), ['td', 'th'], true)) {
                    $fila[] = trim(preg_replace('/[ \t]+/u', ' ', self::texto($c)) ?? '');
                }
            }
            if ($fila) {
                $r[] = $fila;
            }
        }
        return $r;
    }

    private static function texto(DOMNode $n): string
    {
        $s = '';
        foreach ($n->childNodes as $h) {
            if ($h instanceof \DOMText) {
                $s .= $h->nodeValue;
            } elseif ($h instanceof DOMElement) {
                $tag = strtolower($h->tagName);
                $s .= $tag === 'br' ? "\n" : self::texto($h) . (in_array($tag, ['p', 'li', 'div'], true) ? "\n" : '');
            }
        }
        return trim($s);
    }
}

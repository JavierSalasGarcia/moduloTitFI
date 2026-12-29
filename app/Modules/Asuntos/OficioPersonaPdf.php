<?php
declare(strict_types=1);

namespace App\Modules\Asuntos;

if (!class_exists('FPDF', false)) {
    if (!defined('FPDF_FONTPATH')) {
        define('FPDF_FONTPATH', dirname(APP_RAIZ) . '/lib/fpdf/font/');
    }
    require_once dirname(APP_RAIZ) . '/lib/fpdf/fpdf.php';
}

/** Oficio de la persona del caso, en hoja blanca: lo firma ella, así que no lleva la hoja membretada de la Facultad. */
final class OficioPersonaPdf extends \FPDF
{
    private bool $previa = false;

    /** @return array{0:string,1:array{p:int,x:float,y:float,w:float,h:float}} PDF y recuadro de la firma en puntos */
    public static function generar(array $d): array
    {
        $p = new self('P', 'mm', 'Letter');
        $p->previa = (bool) $d['previa'];
        $p->AliasNbPages();
        $p->SetMargins(25, 22, 25);
        $p->SetAutoPageBreak(true, 22);
        $p->SetTitle('Oficio: ' . $d['asunto'], true);
        $p->SetAuthor((string) $d['firmante']['nombre'], true);
        $p->AddPage();
        $p->texto('Toluca, Estado de México, a ' . self::fecha((string) $d['fecha']), '', 'R');
        $p->texto('Asunto: ' . $d['asunto'], 'B', 'R');
        $p->Ln(5);
        $p->texto((string) $d['destinatario'], 'B', 'L');
        $p->texto((string) $d['cargo'], '', 'L');
        $p->texto('Presente', 'B', 'L');
        $p->Ln(4);
        $f = $d['firmante'];
        $p->texto('Quien suscribe, ' . $f['nombre'] . ($f['detalle'] !== '' ? ', ' . mb_strtolower(mb_substr($f['detalle'], 0, 1)) . mb_substr($f['detalle'], 1) : '')
            . ' de la Facultad de Ingeniería, expone lo siguiente' . ($d['materia'] !== '' ? ', en relación con ' . $d['materia'] : '') . ':');
        $p->Ln(2);
        $p->texto((string) $d['hechos']);
        if ($d['gestiones'] !== '') {
            $p->Ln(2);
            $p->texto('Lo que he hecho para resolverlo', 'B', 'L');
            $p->texto((string) $d['gestiones']);
        }
        $p->Ln(2);
        $p->texto('Lo que solicito', 'B', 'L');
        $p->texto((string) $d['peticion']);
        if ($p->GetY() > 205) {   // el cierre y la firma no se separan
            $p->AddPage();
        }
        $p->Ln(6);
        $p->texto('Atentamente', 'B', 'C');
        $y = $p->GetY() + 1;
        $ancho = 84.0;
        $x = ($p->GetPageWidth() - $ancho) / 2;
        $alto = 26.0;
        $p->SetDrawColor(90, 90, 90);
        $p->Line($x, $y + $alto, $x + $ancho, $y + $alto);
        $p->SetY($y + $alto + 1);
        $p->texto((string) $f['nombre'], 'B', 'C');
        if ($f['detalle'] !== '') {
            $p->texto((string) $f['detalle'], '', 'C', 9.5);
        }
        $p->texto((string) $f['email'], '', 'C', 9.5);
        $pt = 72 / 25.4;
        return [$p->Output('S'), ['p' => $p->PageNo() - 1, 'x' => $x * $pt, 'y' => $y * $pt, 'w' => $ancho * $pt, 'h' => ($alto - 0.5) * $pt]];
    }

    private function texto(string $t, string $estilo = '', string $alinea = 'J', float $pt = 11): void
    {
        $this->SetFont('Helvetica', $estilo, $pt);
        $this->SetTextColor(25, 25, 25);
        $this->MultiCell(0, $pt * 0.47, $t, 0, $alinea);
        $this->Ln(0.8);
    }

    public function Footer(): void
    {
        $this->SetY(-14);
        $this->SetFont('Helvetica', $this->previa ? 'B' : '', 7.5);
        $this->SetTextColor(100, 100, 100);
        $this->Cell(0, 4, ($this->previa ? 'VISTA PREVIA · sin firma ni validez' : 'Enviado por Traza FI') . ' · Página ' . $this->PageNo() . ' de {nb}', 0, 0, 'C');
    }

    private static function fecha(string $iso): string
    {
        $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return (int) substr($iso, 8, 2) . ' de ' . $m[(int) substr($iso, 5, 2) - 1] . ' de ' . substr($iso, 0, 4);
    }
}

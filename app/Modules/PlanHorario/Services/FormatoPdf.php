<?php
declare(strict_types=1);

namespace App\Modules\PlanHorario\Services;

use App\Modules\Titulacion\Services\Autoridades;

/**
 * Formato «Distribución horaria de actividades académicas» de la Secretaría de Docencia, en una sola hoja carta horizontal,
 * para imprimirse y firmarse en papel (profesor, coordinación elegida y Subdirección Académica). DM Sans (lib/fpdf).
 */
final class FormatoPdf
{
    private const X = 10.0;
    private const ANCHO = 259.4;

    /** Tonos de gris por categoría: se distinguen al imprimir en blanco y negro. */
    private const TONO = ['DOC' => 214, 'GAC' => 232, 'TUT' => 196, 'GA' => 240, 'FDP' => 222, 'OA' => 248];

    public static function generar(array $profesor, array $plan): string
    {
        require_once dirname(APP_RAIZ) . '/lib/fpdf/fpdf.php';
        $pdf = new \FPDF('L', 'mm', 'Letter');
        $pdf->SetMargins(self::X, 8, self::X);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle('Distribución horaria ' . Horario::PERIODO . ' · ' . $profesor['nombre'], true);
        $pdf->SetCreator('Traza FI · Facultad de Ingeniería', true);
        $pdf->AddPage();
        $pdf->SetDrawColor(110, 110, 110);
        $pdf->SetLineWidth(0.2);

        // Encabezado
        $pdf->SetFillColor(100, 100, 100);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->SetXY(self::X + 60, 9);
        foreach (['UNIVERSIDAD AUTÓNOMA DEL ESTADO DE MÉXICO', 'SECRETARÍA DE DOCENCIA', 'DISTRIBUCIÓN HORARIA DE ACTIVIDADES ACADÉMICAS'] as $t) {
            $pdf->Cell(self::ANCHO - 120, 5.4, $t, 1, 2, 'C', true);
        }
        $pdf->SetTextColor(0, 0, 0);

        // Datos del profesor
        $y = 28.0;
        $campos = [
            ['PROFESOR:', Horario::nombreConGrado($profesor), 150],
            ['SEMESTRE:', Horario::PERIODO . (isset(\App\Core\Profesores::SIGLAS_PLAZA[$profesor['plaza'] ?? '']) ? '        PLAZA: ' . \App\Core\Profesores::SIGLAS_PLAZA[$profesor['plaza']] : ''), 0],
            ['EDIFICIO:', $plan['edificio'] !== '' ? $plan['edificio'] : '', 150],
            ['NO. CUBÍCULO:', $plan['cubiculo'], 0],
        ];
        $x = self::X;
        foreach ($campos as $i => [$etq, $valor, $w]) {
            $w = $w ?: self::ANCHO - 150;
            $pdf->SetXY($x, $y);
            $pdf->SetFont('Helvetica', 'B', 8);
            $pdf->Cell(25, 5.5, $etq, 'LTB');
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->Cell($w - 25, 5.5, $valor, 'TRB');
            if ($i % 2 === 0) {
                $x += $w;
            } else {
                $x = self::X;
                $y += 5.5;
            }
        }

        // Rejilla de horas
        $tot = Horario::totales($plan['celdas']);
        $gx = 110.0;
        $wh = 26.0;
        $wd = (self::X + self::ANCHO - $gx - $wh) / count(Horario::DIAS);
        $y0 = 42.0;
        $h = 4.15;
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->SetXY($gx, $y0);
        $pdf->Cell($wh, 5, 'HORARIO', 1, 0, 'C');
        foreach (['L', 'M', 'M', 'J', 'V', 'S'] as $d) {
            $pdf->Cell($wd, 5, $d, 1, 0, 'C');
        }
        $y = $y0 + 5;
        for ($s = 0; $s < Horario::franjas(); $s++) {
            $pdf->SetXY($gx, $y);
            $pdf->SetFont('Helvetica', 'B', 7);
            $pdf->Cell($wh, $h, Horario::hora($s) . ' A ' . Horario::hora($s + 1), 1, 0, 'C');
            $pdf->SetFont('Helvetica', 'B', 7);
            for ($d = 0; $d < count(Horario::DIAS); $d++) {
                $c = $plan['celdas'][$d . '-' . $s] ?? '';
                if ($c !== '') {
                    $pdf->SetFillColor(self::TONO[$c], self::TONO[$c], self::TONO[$c]);
                }
                $pdf->Cell($wd, $h, $c, 1, 0, 'C', $c !== '');
            }
            $y += $h;
        }
        $pdf->SetXY($gx, $y);
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->Cell($wh, 5, 'TOTAL', 1, 0, 'C');
        foreach ($tot['dias'] as $hd) {
            $pdf->Cell($wd, 5, $hd > 0 ? Horario::horas($hd) : '', 1, 0, 'C');
        }
        $y += 5;
        $pdf->SetXY($gx + $wh + 4 * $wd, $y);
        $pdf->Cell($wd, 5.5, 'TOTAL HORAS', 1, 0, 'C');
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell($wd, 5.5, Horario::horas($tot['total']), 1, 0, 'C');
        $finRejilla = $y + 5.5;

        // Categorías con sus horas
        $pdf->SetXY(self::X, $y0);
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->Cell(81, 5, 'HORARIO DE ACTIVIDADES', 1, 0, 'L');
        $pdf->Cell(13, 5, 'HORAS', 1, 2, 'C');
        foreach (Horario::CATEGORIAS as $clave => $nombre) {
            $pdf->SetX(self::X);
            $pdf->SetFillColor(self::TONO[$clave], self::TONO[$clave], self::TONO[$clave]);
            $pdf->Cell(4, 6.2, '', 1, 0, 'C', true);
            $pdf->SetFont('Helvetica', 'B', 7);
            $pdf->Cell(77, 6.2, mb_strtoupper($nombre) . ' (' . $clave . ')', 1, 0, 'L');
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->Cell(13, 6.2, Horario::horas($tot['categorias'][$clave]), 1, 2, 'C');
        }
        $pdf->SetX(self::X);
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->Cell(81, 6, 'TOTAL', 1, 0, 'R');
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(13, 6, Horario::horas($tot['total']), 1, 2, 'C');

        // Nota (breve)
        $yn = $pdf->GetY() + 3;
        $pdf->SetXY(self::X, $yn);
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->Cell(94, 4.5, 'NOTA:', 'LTR', 2);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->MultiCell(94, 3.5, mb_strimwidth($plan['nota'], 0, 300, '…'), 0, 'L');
        $pdf->Rect(self::X, $yn + 4.5, 94, 13.5);

        // Sello de aprobación de los HH. Consejos: espacio en blanco de 6 × 6 cm (el sello mide unos 5 × 5 cm).
        $ys = $yn + 21;
        $pdf->SetXY(self::X, $ys);
        $pdf->SetFont('Helvetica', 'B', 7);
        $pdf->MultiCell(94, 3.4, 'FECHA DE APROBACIÓN DE LOS HH. CONSEJOS ACADÉMICO Y DE GOBIERNO (SELLO)', 'LTR', 'C');
        $altoSello = max(60.0, $finRejilla - $pdf->GetY());
        $pdf->Rect(self::X, $pdf->GetY(), 94, $altoSello);

        // Firmas
        $firmantes = Horario::firmantes();
        $jefe = $firmantes[$plan['firmante']] ?? null;
        $sub = Autoridades::subdirector();
        $cols = [
            ['FIRMA DEL PROFESOR', Horario::nombreConGrado($profesor), ''],
            ['FIRMA DEL JEFE DEL ÁREA ACADÉMICA', '', $jefe['cargo'] ?? ''],   // solo el cargo, igual en todas las coordinaciones
            ['SUBDIRECCIÓN ACADÉMICA', Horario::nombreConGrado($sub), 'Subdirección Académica'],
        ];
        $wf = self::ANCHO / 3;
        $yf = 199.0;
        foreach ($cols as $i => [$titulo, $nombre, $cargo]) {
            $x = self::X + $i * $wf;
            $pdf->Line($x + 10, $yf, $x + $wf - 10, $yf);
            $pdf->SetXY($x, $yf + 0.8);
            $pdf->SetFont('Helvetica', 'B', 8);
            $pdf->Cell($wf, 4, $titulo, 0, 2, 'C');
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->Cell($wf, 3.8, $nombre, 0, 2, 'C');
            if ($cargo !== '' && $i === 1) {
                $pdf->SetFont('Helvetica', '', 7);
                $pdf->Cell($wf, 3.4, $cargo, 0, 2, 'C');
            }
        }
        return (string) $pdf->Output('S');
    }
}

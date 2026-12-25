<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Modules\Titulacion\Services\Hoja;
use InvalidArgumentException;

/**
 * Planeación didáctica del grupo en PDF (docs/MIS_CLASES.md): una fila por semana del semestre con sus fechas, los temas que le
 * tocan y, en su semana, cada examen parcial; al final, los exámenes que publica la Subdirección Académica.
 */
final class PlaneacionPdf
{
    public static function generar(array $g): string
    {
        $asignatura = Clases::asignatura((int) ($g['asignatura_id'] ?? 0));
        if (!$asignatura) {
            throw new InvalidArgumentException('La planeación se descarga cuando el grupo ya tiene su asignatura y sus temas.');
        }
        $programa = Clases::programa($g);
        $mapa = $programa['mapa'];
        $horario = Clases::horario((int) $g['id']);
        $pdf = Hoja::nueva('', true);
        $pdf->setPrintFooter(false);
        $pdf->titulo('PLANEACIÓN DIDÁCTICA');
        $pdf->datos([
            ['Asignatura', $asignatura['nombre'] . ' (' . $asignatura['siglas'] . ', plan ' . (int) $asignatura['anio'] . ')'],
            ['Grupo', (string) $g['grupo']],
            ['Programa', Grupos::programas()[$g['programa']]['nombre'] ?? (string) $g['programa']],
            ['Semestre', (string) $g['periodo']],
            ['Profesor', (string) $g['profesor']],
            ['Horario', $horario ? Clases::horarioTexto($horario) : 'Sin capturar'],
            ['Fecha de emisión', Hoja::fecha()],
        ]);
        $pdf->Ln(3);
        $x0 = $pdf->GetX();
        $w = [16.0, 48.0, 102.0];
        $enc = static function () use ($pdf, $w): void {
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Helvetica', 'B', 8);
            foreach (['Semana', 'Fechas', 'Temas'] as $i => $t) {
                $pdf->Cell($w[$i], 7, Hoja::l1($t), 1, $i === 2 ? 1 : 0, $i === 2 ? 'L' : 'C', true);
            }
            $pdf->SetTextColor(25, 25, 25);
        };
        $enc();
        $k = 0;
        foreach ($programa['filas'] as $f) {
            $lineas = [];
            if ($f['examen']) {
                $x = $mapa['parciales'][$f['examen']];
                $lineas[] = mb_strtoupper(Clases::nombreExamen((string) $f['examen'])) . ($x['fecha'] !== null ? ': ' . Clases::momento((string) $x['fecha'], $x['hora']) : '') . ' y su revisión';
            }
            foreach ($f['temas'] as $t) {
                $lineas[] = $t['clave'] . ' ' . $t['titulo'];
            }
            if (!$lineas) {
                $lineas[] = 'Sin tema planeado';
            }
            $pdf->SetFont('Helvetica', '', 8.5);
            $renglones = 0;
            foreach ($lineas as $l) {
                $renglones += max(1, (int) ceil($pdf->GetStringWidth(Hoja::l1($l)) / ($w[2] - 3)));
            }
            if ($pdf->GetY() + 4.6 * $renglones + 2 > 250) {
                $pdf->AddPage();
                $enc();
                $pdf->SetFont('Helvetica', '', 8.5);
            }
            $y0 = $pdf->GetY();
            $pdf->SetXY($x0 + $w[0] + $w[1], $y0);
            $pdf->MultiCell($w[2], 4.6, Hoja::l1(implode("\n", $lineas)), 1, 'L');
            $alto = $pdf->GetY() - $y0;
            $pdf->SetXY($x0, $y0);
            $pdf->Cell($w[0], $alto, $f['examen'] ? 'Parcial' : ($f['fechas'] !== '' ? (string) (++$k) : Hoja::l1('—')), 1, 0, 'C');
            $pdf->Cell($w[1], $alto, Hoja::l1($f['fechas'] !== '' ? (string) $f['fechas'] : 'Ya no cabe en el semestre'), 1, 0, 'C');
            $pdf->SetXY($x0, $y0 + $alto);
        }
        $pdf->Ln(3);
        $finales = [];
        foreach (array_diff(array_keys(Clases::EXAMENES), Clases::PARCIALES) as $tipo) {
            $x = $programa['examenes'][$tipo] ?? null;
            $finales[] = Clases::EXAMENES[$tipo] . ': ' . ($x ? Clases::momento((string) $x['fecha'], (string) $x['hora']) : 'por publicarse');
        }
        $pdf->texto(implode('. ', $finales) . '. Las fechas descuentan días festivos y vacaciones del calendario escolar.', '', 8.5, 'L', 4.2);
        return $pdf->Output('S');
    }

    /** Planeado contra ejecutado en PDF: por tema, cuándo estaba planeado, cuándo se vio, el resultado y las anotaciones del profesor. */
    public static function ejecutado(array $g): string
    {
        $asignatura = Clases::asignatura((int) ($g['asignatura_id'] ?? 0));
        if (!$asignatura) {
            throw new InvalidArgumentException('El reporte se descarga cuando el grupo ya tiene su asignatura y sus temas.');
        }
        $r = Clases::reporte($g);
        $s = $r['sesiones'];
        $pdf = Hoja::nueva('', true);
        $pdf->setPrintFooter(false);
        $pdf->titulo('PLANEADO CONTRA EJECUTADO');
        $pdf->datos([
            ['Asignatura', $asignatura['nombre'] . ' (' . $asignatura['siglas'] . ', plan ' . (int) $asignatura['anio'] . ')'],
            ['Grupo', (string) $g['grupo']],
            ['Semestre', (string) $g['periodo']],
            ['Profesor', (string) $g['profesor']],
            ['Sesiones registradas', $s['total'] . ' (clases ' . $s['clase'] . ', exámenes ' . $s['examen'] . ', revisiones ' . $s['revision'] . ', sin clase ' . $s['sin_clase'] . ', sin confirmar tema ' . $s['sin_confirmar'] . ')'],
            ['Fecha de emisión', Hoja::fecha()],
        ]);
        $pdf->Ln(3);
        $x0 = $pdf->GetX();
        $w = [58.0, 30.0, 30.0, 18.0, 30.0];
        $enc = static function () use ($pdf, $w): void {
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Helvetica', 'B', 8);
            foreach (['Tema', 'Planeado', 'Se vio', 'Resultado', 'Observaciones'] as $i => $t) {
                $pdf->Cell($w[$i], 7, Hoja::l1($t), 1, $i === 4 ? 1 : 0, $i === 0 || $i === 4 ? 'L' : 'C', true);
            }
            $pdf->SetTextColor(25, 25, 25);
        };
        $enc();
        foreach ($r['temas'] as $t) {
            $celdas = [$t['clave'] . ' ' . $t['titulo'], $t['planeado'] !== '' ? $t['planeado'] : '—', $t['visto'] !== '' ? $t['visto'] : '—', ucfirst((string) $t['estado']), (string) $t['nota']];
            $pdf->SetFont('Helvetica', '', 8);
            $renglones = 1;
            foreach ($celdas as $i => $c) {
                $renglones = max($renglones, (int) ceil($pdf->GetStringWidth(Hoja::l1($c)) / ($w[$i] - 3)) + substr_count($c, "\n"));
            }
            if ($pdf->GetY() + 4.2 * $renglones + 2 > 250) {
                $pdf->AddPage();
                $enc();
                $pdf->SetFont('Helvetica', '', 8);
            }
            $y0 = $pdf->GetY();
            $alto = 0.0;
            $x = $x0;
            foreach ($celdas as $i => $c) {   // primero se mide el alto con el texto; luego se trazan los marcos parejos
                $pdf->SetXY($x, $y0);
                $pdf->MultiCell($w[$i], 4.2, Hoja::l1($c), 0, $i === 0 || $i === 4 ? 'L' : 'C');
                $alto = max($alto, $pdf->GetY() - $y0);
                $x += $w[$i];
            }
            $x = $x0;
            foreach ($w as $ancho) {
                $pdf->Rect($x, $y0, $ancho, $alto);
                $x += $ancho;
            }
            $pdf->SetXY($x0, $y0 + $alto);
        }
        $pdf->Ln(3);
        $pdf->texto('«Se vio» son las fechas en que el profesor confirmó el tema al pasar lista. Resultado: a tiempo, adelantado o atrasado respecto de las semanas planeadas; pendiente si aún no toca y no visto si ya pasó su semana.', '', 8.5, 'L', 4.2);
        return $pdf->Output('S');
    }
}

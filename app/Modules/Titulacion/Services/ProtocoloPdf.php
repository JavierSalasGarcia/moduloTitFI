<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Modules\Titulacion\Catalogo;

/** Protocolo del pasante en PDF (hoja membretada), generado con lo que escribió en la plataforma. */
final class ProtocoloPdf
{
    private static function l1(string $s): string
    {
        return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s) ?: $s;
    }

    /**
     * @param bool $anonimo copia para los revisores (doble ciego): sin nombre, cuenta, asesoría, datos de contacto ni firmas
     * @return array{0:string,1:array} [PDF, cajas de firma por rol: {p,x,y,w} en puntos]
     */
    public static function generar(array $t, bool $anonimo = false): array
    {
        $modalidad = Catalogo::modalidad((string) $t['modalidad']);
        $proto = Catalogo::protocolo((string) $t['modalidad']);
        if ($modalidad === null || $proto === null) {
            throw new \RuntimeException('Esta modalidad no tiene protocolo.');
        }
        $p = $t['datos']['datos'] ?? [];
        $r = $t['datos']['protocolo'] ?? [];
        $nombre = (string) ($p['nombre'] ?? '');
        $carrera = Catalogo::carreras()[$p['carrera'] ?? '']['nombre'] ?? '';
        $hoy = Formatos::fechaHoy();
        $tema = '';
        foreach ($proto['campos'] as $c) {
            if (!empty($c['tema'])) {
                $tema = (string) ($r[$c['k']] ?? '');
            }
        }

        // Hoja membretada de la Facultad, la misma de los oficios (Hoja::nueva con su fondo y márgenes).
        $pdf = Hoja::nueva((string) ($t['folio'] ?? ''), true);
        $pdf->SetTextColor(25, 25, 25);

        $pdf->SetFont('Helvetica', 'B', 11);
        if ($anonimo) {
            // Doble ciego: la persona que revisa no conoce al pasante ni a su asesoría.
            $pdf->MultiCell(0, 5.5, self::l1('PROTOCOLO PARA REVISIÓN (DOBLE CIEGO)'), 0, 'C');
            $pdf->Ln(2);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell(0, 5, self::l1('Modalidad de evaluación profesional: ' . $modalidad['nombre'] . '. Este documento omite a propósito los datos del pasante y de la asesoría; el sistema los restituye cuando concluye la revisión.'), 0, 'J');
            $pdf->Ln(2);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Cell(0, 5, self::l1('Tema propuesto:'), 0, 1);
            $pdf->MultiCell(0, 5, self::l1($tema !== '' ? $tema : '—'), 0, 'C');
            $pdf->Ln(4);
        } else {
            $pdf->MultiCell(0, 5.5, self::l1('SOLICITUD DE APROBACIÓN DE TEMA DE TITULACIÓN MEDIANTE ' . mb_strtoupper($modalidad['nombre'])), 0, 'C');
            $pdf->Ln(2);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->Cell(0, 5, self::l1('Toluca, México; ' . $hoy['dia'] . ' de ' . $hoy['mes'] . ' de ' . $hoy['anio']), 0, 1, 'R');
            $pdf->Ln(2);
            $pdf->SetFont('Helvetica', 'B', 10);
            foreach ([mb_strtoupper(Formatos::subdirector()), 'SUBDIRECTOR ACADÉMICO', 'DE LA FACULTAD DE INGENIERÍA', 'DE LA UNIVERSIDAD AUTÓNOMA DEL ESTADO DE MÉXICO', 'PRESENTE'] as $l) {
                $pdf->Cell(0, 5, self::l1($l), 0, 1);
            }
            $pdf->Ln(3);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell(0, 5, self::l1("Quien suscribe, $nombre, con número de cuenta " . ($p['cuenta'] ?? '') . ", pasante de $carrera, somete a su consideración el tema:"), 0, 'J');
            $pdf->Ln(1);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->MultiCell(0, 5, self::l1($tema !== '' ? $tema : '—'), 0, 'C');
            $pdf->Ln(1);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell(0, 5, self::l1('El cual será desarrollado para la evaluación profesional en la modalidad de ' . $modalidad['nombre'] . '. Adjunto el protocolo con la propuesta del tema para que sea revisado y, en su caso, aprobado. Sin otro particular, quedo a sus órdenes.'), 0, 'J');
            $pdf->Ln(4);
        }

        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->Cell(0, 6, self::l1('INFORMACIÓN DEL PROTOCOLO'), 0, 1, 'C');
        $pdf->Ln(1);
        $cron = null;
        foreach ($proto['campos'] as $c) {
            if ($anonimo && (!empty($c['reservado']) || isset($c['prof']) || isset($c['prof_correo']) || isset($c['prof_grado']) || isset($c['prof_genero']))) {
                continue;
            }
            $v = $r[$c['k']] ?? '';
            if (($c['tipo'] ?? '') === 'cronograma') {
                $cron = [$c, is_array($v) ? $v : []];
                continue;
            }
            if (is_string($v) && trim($v) === '' && !empty($c['vacio'])) {
                $v = $c['vacio'];
            }
            if (!isset($c['h']) && !in_array($c['tipo'] ?? '', ['fecha'], true)) {
                continue;
            }
            $etiqueta = $c['h'] ?? $c['label'];
            if (($c['tipo'] ?? '') === 'fecha') {
                $pdf->SetFont('Helvetica', 'B', 10);
                $pdf->Cell(0, 5.5, self::l1($etiqueta . ': ' . ($v !== '' ? Hoja::fecha((string) $v) : '—')), 0, 1);
                continue;
            }
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->MultiCell(0, 5, self::l1($etiqueta), 0, 'L');
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell(0, 5, self::l1(trim((string) $v) !== '' ? (string) $v : '—'), 0, 'J');
            $pdf->Ln(2);
        }
        if ($cron !== null) {
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Cell(0, 6, self::l1($cron[0]['h'] ?? 'Cronograma de actividades'), 0, 1);
            $pdf->SetFont('Helvetica', 'B', 7);
            $pdf->Cell(66, 5, 'Actividad', 1, 0, 'C');
            for ($b = 1; $b <= 12; $b++) {
                $pdf->Cell(8.8, 5, (string) $b, 1, 0, 'C');
            }
            $pdf->Ln();
            $pdf->SetFont('Helvetica', '', 7.5);
            foreach ($cron[1] as $f) {
                if (trim((string) ($f['a'] ?? '')) === '') {
                    continue;
                }
                $pdf->Cell(66, 5, self::l1(mb_strimwidth((string) $f['a'], 0, 48, '…')), 1);
                for ($b = 1; $b <= 12; $b++) {
                    $pdf->Cell(8.8, 5, in_array($b, (array) ($f['b'] ?? []), true) ? 'X' : '', 1, 0, 'C');
                }
                $pdf->Ln();
            }
            $pdf->Ln(3);
        }
        if ($anonimo) {
            return [$pdf->Output('S'), []];
        }
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->MultiCell(0, 4.5, self::l1('NOTA: El tema tendrá una vigencia de dos años, a partir de la fecha de aceptación (Art. 86, Fracc. VIII, del Reglamento de Evaluación Profesional).'), 0, 'J');
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 5, self::l1('DATOS DEL PASANTE'), 0, 1);
        $pdf->SetFont('Helvetica', '', 9.5);
        // Como el protocolo oficial: fecha de nacimiento, correo y celular.
        $nac = (string) ($p['fecha_nacimiento'] ?? '');
        $pdf->Cell(0, 5, self::l1('Fecha de nacimiento: ' . (preg_match('/^\d{4}-\d{2}-\d{2}$/', $nac) ? Hoja::fecha($nac) : '—')), 0, 1);
        $pdf->Cell(0, 5, self::l1('Correo: ' . ($p['correo_pers'] ?? '—') . '   Teléfono: ' . ($p['telefono'] ?? '—')), 0, 1);

        $coasesor = $anonimo ? '' : trim((string) ($r['coasesor'] ?? ''));
        // Bloque de firmas (se mantiene junto en una sola página).
        if ($pdf->GetY() > ($coasesor !== '' ? 180 : 215)) {
            $pdf->AddPage();
        }
        $pdf->Ln(6);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Vo. Bo.', 0, 1, 'C');
        $y = $pdf->GetY() + 26;
        $pdf->SetDrawColor(70, 70, 70);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(24, $y, 98, $y);
        $pdf->Line(118, $y, 192, $y);
        $pdf->SetXY(24, $y + 1);
        $pdf->Cell(74, 5, 'Nombre y firma del pasante', 0, 0, 'C');
        $pdf->SetXY(118, $y + 1);
        $pdf->Cell(74, 5, 'Nombre y firma del asesor', 0, 0, 'C');
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetXY(24, $y + 6);
        $pdf->Cell(74, 5, self::l1(mb_strimwidth($nombre, 0, 44, '…')), 0, 0, 'C');
        $pdf->SetXY(118, $y + 6);
        $pdf->Cell(74, 5, self::l1(mb_strimwidth(\App\Core\Persona::tratamiento(['nombre' => (string) ($r['asesor'] ?? ''), 'grado' => $r['asesor_grado'] ?? null]), 0, 44, '…')), 0, 0, 'C');
        $pagina = $pdf->PageNo() - 1;
        $mm = 72 / 25.4;
        $cajas = [
            'pasante' => ['p' => $pagina, 'x' => 24 * $mm, 'y' => $y * $mm, 'w' => 74 * $mm],
            'asesor' => ['p' => $pagina, 'x' => 118 * $mm, 'y' => $y * $mm, 'w' => 74 * $mm],
        ];
        if ($coasesor !== '') {
            // El coasesor firma en su propia línea, centrada debajo.
            $y2 = $y + 34;
            $pdf->Line(71, $y2, 145, $y2);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->SetXY(71, $y2 + 1);
            $pdf->Cell(74, 5, 'Nombre y firma del coasesor', 0, 0, 'C');
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetXY(71, $y2 + 6);
            $pdf->Cell(74, 5, self::l1(mb_strimwidth(\App\Core\Persona::tratamiento(['nombre' => $coasesor, 'grado' => $r['coasesor_grado'] ?? null]), 0, 44, '…')), 0, 0, 'C');
            $cajas['coasesor'] = ['p' => $pagina, 'x' => 71 * $mm, 'y' => $y2 * $mm, 'w' => 74 * $mm];
        }
        return [$pdf->Output('S'), $cajas];
    }
}

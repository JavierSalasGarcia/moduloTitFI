<?php
declare(strict_types=1);

namespace App\Modules\Reinscripciones\Services;

use App\Modules\Oficios\Services\FirmaAutografa;
use App\Modules\Oficios\Services\Rasterizador;
use App\Modules\Titulacion\Services\Qr;
use RuntimeException;

/**
 * Formato de movimientos de reinscripción en PDF (carta, dos mitades iguales: copia para Servicios Escolares arriba y copia para el
 * alumno abajo, con línea de corte). Cada mitad lleva el garabato del revisor y el QR de verificación; después la hoja se
 * rasteriza con la trama antialteración de los oficios (Oficios\Services\FirmaAutografa), así que firma y texto quedan
 * fundidos en una sola imagen.
 */
final class Formato
{
    private const W = 215.9;
    private const MITAD = 139.7;
    private const M = 11.0;

    public static function firmado(array $s, string $firmaPng): string
    {
        if (Rasterizador::ejecutable() === null) {
            throw new RuntimeException('Este servidor no tiene Ghostscript, necesario para quemar la firma en el formato.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'reinsfirma');
        if ($tmp === false) {
            throw new RuntimeException('No se pudo preparar la firma.');
        }
        $png = $tmp . '.png';
        @unlink($tmp);
        file_put_contents($png, FirmaAutografa::limpiarTrazo($firmaPng));
        try {
            $base = self::pdf($s, $png);
        } finally {
            @unlink($png);
        }
        return FirmaAutografa::estampar($base, [
            'semilla' => 'reinscripcion|' . $s['codigo'] . '|' . $s['consecutivo'],
            'pagina_firma' => 1,
            'firma_caja' => self::cajaFirma(0.0),
            'titulo' => self::titulo($s) . ' · ' . self::folio($s),
            'autor' => (string) ($s['revisor']['nombre'] ?? ''),
        ]);
    }

    public static function folio(array $s): string
    {
        return $s['ambito'] . '-' . $s['periodo'] . '-' . str_pad((string) (int) $s['consecutivo'], 3, '0', STR_PAD_LEFT);
    }

    public static function titulo(array $s): string
    {
        return ($s['tipo'] === 'baja_temporal' ? 'Formato de baja temporal ' : 'Formato de movimientos de reinscripción ') . $s['periodo'];
    }

    /** @return array{x:float,y:float,w:float,h:float} caja del garabato en la mitad que empieza en $y0 */
    private static function cajaFirma(float $y0): array
    {
        return ['x' => self::M + 4, 'y' => $y0 + 99.0, 'w' => 60.0, 'h' => 16.0];
    }

    private static function pdf(array $s, string $firma): string
    {
        $pdf = new \FPDF('P', 'mm', 'Letter');
        $pdf->SetMargins(self::M, 8, self::M);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle(self::titulo($s), true);
        $pdf->SetCreator('Traza FI · Facultad de Ingeniería', true);
        $pdf->AddPage();
        self::mitad($pdf, $s, $firma, 0.0, 'Copia para Servicios Escolares');
        $pdf->SetDrawColor(150, 150, 150);
        for ($x = 4.0; $x < self::W - 4; $x += 4) {
            $pdf->Line($x, self::MITAD, $x + 2, self::MITAD);
        }
        self::mitad($pdf, $s, $firma, self::MITAD, 'Copia para el alumno');
        return (string) $pdf->Output('S');
    }

    private static function mitad(\FPDF $pdf, array $s, string $firma, float $y0, string $copia): void
    {
        $ancho = self::W - 2 * self::M;
        $x0 = self::M;
        $img = dirname(APP_RAIZ) . '/public/assets/img/identidad/';
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);
        if (is_file($img . 'escudo-uaemex.png')) {
            $pdf->Image($img . 'escudo-uaemex.png', $x0, $y0 + 6, 0, 15);
        }
        if (is_file($img . 'escudo-fi.png') && ($t = @getimagesize($img . 'escudo-fi.png'))) {
            $h = min(15.0, 30.0 * $t[1] / max(1, $t[0]));
            $w = $h * $t[0] / max(1, $t[1]);
            $pdf->Image($img . 'escudo-fi.png', self::W - self::M - $w, $y0 + 6 + (15 - $h) / 2, $w, $h);
        }
        $pdf->SetXY($x0 + 32, $y0 + 6);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell($ancho - 64, 4.2, 'Universidad Autónoma del Estado de México · Facultad de Ingeniería', 0, 2, 'C');
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->Cell($ancho - 64, 5.2, self::titulo($s), 0, 2, 'C');
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->Cell($ancho - 64, 4.2, $s['ambito_nombre'], 0, 2, 'C');

        // Datos del alumno
        $y = $y0 + 24;
        $celda = static function (float $x, float $y, float $w, string $etiqueta, string $valor) use ($pdf): void {
            $pdf->SetXY($x, $y);
            $pdf->SetFont('Helvetica', 'B', 7.5);
            $pdf->Cell($w, 3.6, $etiqueta, 'LTR', 2);
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->Cell($w, 4.8, $valor, 'LBR', 0);
        };
        $celda($x0, $y, 34, 'No. de cuenta', (string) $s['cuenta']);
        $celda($x0 + 34, $y, 30, 'Plan-Versión', (string) $s['plan_version']);
        $celda($x0 + 64, $y, $ancho - 64 - 38, 'Alumno', mb_strimwidth((string) $s['alumno'], 0, 70, '…'));
        $celda($x0 + $ancho - 38, $y, 38, 'Consecutivo', self::folio($s));

        // Altas y bajas
        $y = $y0 + 35;
        $mitadW = ($ancho - 4) / 2;
        $tablas = $s['tipo'] === 'baja_temporal'
            ? [['Baja temporal: unidades de aprendizaje', $s['bajas'], $x0 + $mitadW + 4]]
            : [['Alta de unidades de aprendizaje', $s['altas'], $x0], ['Baja de unidades de aprendizaje', $s['bajas'], $x0 + $mitadW + 4]];
        if ($s['tipo'] === 'baja_temporal') {
            $pdf->SetXY($x0, $y);
            $pdf->SetFont('Helvetica', 'B', 8);
            $pdf->Cell($mitadW, 5, 'Motivo de la baja temporal', 1, 2, 'C');
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->MultiCell($mitadW, 3.8, mb_strimwidth((string) $s['motivo'], 0, 600, '…'), 0, 'L');
            $pdf->Rect($x0, $y + 5, $mitadW, 4.6 + 7 * 4.2);
        }
        foreach ($tablas as [$titulo, $filas, $x]) {
            $pdf->SetXY($x, $y);
            $pdf->SetFont('Helvetica', 'B', 8);
            $pdf->Cell($mitadW, 5, $titulo, 1, 2, 'C');
            $pdf->SetFont('Helvetica', 'B', 7);
            $wC = 16.0;
            $wG = 17.0;
            $wN = $mitadW - $wC - $wG;
            $pdf->Cell($wC, 4.6, 'Clave', 1, 0, 'C');
            $pdf->Cell($wN, 4.6, 'Unidad de aprendizaje', 1, 0, 'C');
            $pdf->Cell($wG, 4.6, 'Grupo', 1, 1, 'C');
            $total = 0;
            for ($i = 0; $i < Reinscripciones::MAX; $i++) {
                $m = $filas[$i] ?? null;
                $yy = $y + 9.6 + $i * 4.2;
                $pdf->SetXY($x, $yy);
                $no = $m && $m['dictamen'] === 'no_procede';
                if ($m && !$no) {
                    $total++;
                }
                $pdf->SetFont('Helvetica', '', 7.2);
                $pdf->Cell($wC, 4.2, $m ? (string) $m['clave'] : '', 1, 0, 'C');
                $texto = $m ? (string) $m['nombre'] : '';
                for ($t = 7.2; $t > 5.4 && $pdf->GetStringWidth($texto) > $wN - 2; $t -= 0.3) {
                    $pdf->SetFont('Helvetica', '', $t);
                }
                while ($texto !== '' && $pdf->GetStringWidth($texto) > $wN - 2) {
                    $texto = mb_substr($texto, 0, -2) . '…';
                }
                $pdf->Cell($wN, 4.2, $texto, 1, 0, 'L');
                if ($no) {
                    $pdf->SetTextColor(185, 28, 28);
                    $pdf->SetFont('Helvetica', 'B', 6.5);
                    $pdf->Cell($wG, 4.2, 'NO PROCEDE', 1, 0, 'C');
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetDrawColor(185, 28, 28);
                    $pdf->Line($x + 1, $yy + 2.1, $x + $wC + $wN - 1, $yy + 2.1);
                    $pdf->SetDrawColor(0, 0, 0);
                } else {
                    $pdf->Cell($wG, 4.2, $m ? (string) $m['grupo'] : '', 1, 0, 'C');
                }
            }
            $pdf->SetXY($x, $y + 9.6 + Reinscripciones::MAX * 4.2);
            $pdf->SetFont('Helvetica', 'B', 7.5);
            $pdf->Cell($mitadW - $wG, 4.6, $s['tipo'] === 'baja_temporal' ? 'Total de bajas autorizadas' : ($x === $x0 ? 'Total de altas autorizadas' : 'Total de bajas autorizadas'), 1, 0, 'R');
            $pdf->Cell($wG, 4.6, (string) $total, 1, 0, 'C');
        }

        // Observaciones
        $y = $y0 + 80;
        $pdf->SetXY($x0, $y);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $pdf->Cell($ancho, 3.8, 'Observaciones', 'LTR', 2);
        $pdf->SetFont('Helvetica', '', 7.5);
        $obs = trim((string) $s['observaciones']);
        foreach (array_merge($s['altas'], $s['bajas']) as $m) {
            if (trim((string) $m['nota']) !== '') {
                $obs .= ($obs !== '' ? ' · ' : '') . $m['clave'] . ': ' . trim((string) $m['nota']);
            }
        }
        $pdf->Rect($x0, $y + 3.8, $ancho, 11.5);
        $pdf->SetXY($x0 + 1, $y + 4.3);
        $pdf->MultiCell($ancho - 2, 3.4, mb_strimwidth($obs, 0, 420, '…'), 0, 'L');

        // Autorizó (firma), fecha y QR
        $caja = self::cajaFirma($y0);
        $t = @getimagesize($firma);
        $w = $caja['w'];
        $h = $caja['h'];
        if ($t && $t[0] > 0 && $t[1] > 0) {
            $w = min($caja['w'], $caja['h'] * $t[0] / $t[1]);
            $h = $w * $t[1] / $t[0];
        }
        $pdf->Image($firma, $caja['x'] + ($caja['w'] - $w) / 2, $caja['y'] + ($caja['h'] - $h), $w, $h);
        $yl = $y0 + 116.0;
        $pdf->Line($x0 + 2, $yl, $x0 + 78, $yl);
        $pdf->SetXY($x0, $yl + 0.6);
        $pdf->SetFont('Helvetica', 'B', 8);
        $r = $s['revisor'] ?? [];
        $nombre = \App\Core\Persona::conGrado((string) ($r['grado'] ?? ''), (string) ($r['nombre'] ?? ''));
        $nombre = \App\Core\FirmaAusencia::nombre(mb_strimwidth($nombre, 0, 60, '…'), (int) ($r['id'] ?? 0));
        $pdf->Cell(80, 3.8, $nombre, 0, 2, 'C');
        $pdf->SetFont('Helvetica', '', 7);
        $cargo = isset(Reinscripciones::ESPECIALES[$s['ambito']]) ? 'Autorizó · ' . $s['ambito_nombre'] : 'Autorizó · Coordinación de ' . $s['ambito_nombre'];
        $pdf->Cell(80, 3.4, $cargo, 0, 0, 'C');

        $pdf->SetXY($x0 + 88, $y0 + 97);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $pdf->Cell(60, 3.8, 'Fecha de autorización', 0, 2);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->Cell(60, 4.6, date('d/m/Y', strtotime((string) $s['resuelta_en']) ?: time()), 0, 2);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $pdf->Cell(60, 3.8, 'Código de verificación', 0, 2);
        $pdf->SetFont('Courier', '', 9);
        $pdf->Cell(60, 4.6, (string) $s['codigo'], 0, 2);
        $pdf->SetFont('Helvetica', '', 6.5);
        $pdf->MultiCell(62, 2.8, 'Servicios Escolares: escanea el QR o verifica el código en fingenieria.mx/reinscripciones/verificar', 0, 'L');
        $lado = 25.0;
        Qr::dibujar($pdf, Reinscripciones::urlVerificacion((string) $s['codigo']), self::W - self::M - $lado, $y0 + 96, $lado);

        // Notas y pie de la mitad
        $pdf->SetXY($x0, $y0 + 123.5);
        $pdf->SetFont('Helvetica', '', 6.2);
        $pdf->MultiCell($ancho, 2.7, 'NOTA 1: La autorización de esta solicitud por parte de la Coordinación no garantiza la realización del movimiento si se tienen UUAA seriadas que no se han acreditado o el Sistema de Servicios Escolares cuenta con restricciones precargadas.', 0, 'J');
        $pdf->SetX($x0);
        $pdf->MultiCell($ancho, 2.7, 'NOTA 2: El alumno deberá estar atento al resultado de su solicitud y revisar su portal de alumno durante la primera semana de clases del periodo ' . $s['periodo'] . ' para verificarlo.', 0, 'J');
        $pdf->SetXY($x0, $y0 + 134.2);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $pdf->Cell($ancho, 3.4, '* ' . $copia, 0, 0, 'R');
    }
}

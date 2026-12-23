<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Modules\Titulacion\Services\Hoja;
use InvalidArgumentException;

/**
 * PDF del acuerdo de evaluación que va a firma: el que se arma con los rubros o el que sube el profesor, y al final las hojas de firmas,
 * con el recuadro del profesor y uno numerado por alumno. El garabato de cada quien cae en su recuadro (firma_firmantes.area).
 */
final class AcuerdoPdf
{
    private const COLUMNAS = 3;
    private const FILAS = 8;
    private const X = 20.0;
    private const Y = 44.0;
    private const ANCHO = 58.0;
    private const ALTO = 25.0;
    /** Recuadros libres para quienes se acepten mientras el plazo de firma sigue abierto. */
    private const LIBRES = 6;

    /**
     * @param array $rubros [rubro, descripcion, valor]
     * @param string[] $alumnos nombres en el orden de los recuadros
     * @param ?string $propio ruta del PDF del profesor; null = se arma con los rubros
     * @return array{bytes:string,areas:string[]} áreas en JSON (puntos PDF), una por recuadro; la primera es del profesor
     */
    public static function generar(array $g, array $rubros, string $notas, array $alumnos, string $limite, ?string $propio = null): array
    {
        if ($propio === null) {
            $pdf = Hoja::nueva('', true);
            $pdf->setPrintFooter(false);
            self::cuerpo($pdf, $g, $rubros, $notas);
        } else {
            $pdf = self::conPaginas($propio);   // las hojas de firmas van en blanco, sin membrete, después de las páginas del profesor
        }
        $paginas = $pdf->PageNo();
        $total = 1 + count($alumnos) + self::LIBRES;
        $porHoja = self::COLUMNAS * self::FILAS;
        $total = (int) ceil($total / $porHoja) * $porHoja;
        $areas = [];
        $pdf->SetAutoPageBreak(false);
        for ($i = 0; $i < $total; $i++) {
            $n = $i % $porHoja;
            if ($n === 0) {
                $pdf->AddPage('P', 'Letter');
                $paginas++;
                $pdf->SetXY(self::X, 33);
                $pdf->SetFont('Helvetica', 'B', 11);
                $pdf->Cell(174, 5, Hoja::l1('Firmas · ' . self::corto($g['materia'], 60) . ' · grupo ' . $g['grupo']), 0, 2);
                $pdf->SetFont('Helvetica', '', 8);
                $pdf->Cell(174, 4, Hoja::l1('Plazo para firmar: antes del ' . $limite . '. Un recuadro vacío indica que esa persona no firmó.'), 0, 0);
            }
            $x = self::X + ($n % self::COLUMNAS) * self::ANCHO;
            $y = self::Y + intdiv($n, self::COLUMNAS) * self::ALTO;
            $pdf->SetDrawColor(190, 198, 192);
            $pdf->SetLineWidth(0.2);
            $pdf->Rect($x, $y, self::ANCHO, self::ALTO);
            $pdf->SetXY($x + 1, $y + 0.8);
            $pdf->SetFont('Helvetica', '', 6.5);
            $pdf->Cell(self::ANCHO - 2, 3, Hoja::l1($i === 0 ? 'Profesor: ' . self::corto((string) $g['profesor'], 40) : $i . '. ' . self::corto((string) ($alumnos[$i - 1] ?? ''), 46)), 0, 0);
            $areas[] = self::area($paginas - 1, $n);
        }
        $pdf->SetTitle('Acuerdo de evaluación · ' . $g['materia'] . ' · ' . $g['grupo'], true);
        return ['bytes' => $pdf->Output('S'), 'areas' => $areas];
    }

    /** Lugar del garabato en el recuadro $n de la página $p (desde 0), en puntos PDF. */
    private static function area(int $p, int $n): string
    {
        $k = 72 / 25.4;
        return (string) json_encode(['p' => $p, 'x' => round((self::X + ($n % self::COLUMNAS) * self::ANCHO + 1.5) * $k, 1), 'y' => round((self::Y + intdiv($n, self::COLUMNAS) * self::ALTO + 4) * $k, 1),
            'w' => round((self::ANCHO - 3) * $k, 1), 'h' => round((self::ALTO - 4.5) * $k, 1)]);
    }

    /** Siguiente recuadro libre después de los ya asignados; null si la hoja se llenó. @param array<int,?string> $asignadas */
    public static function siguiente(array $asignadas, int $recuadros): ?string
    {
        $porHoja = self::COLUMNAS * self::FILAS;
        $usados = count($asignadas);
        $primera = json_decode((string) ($asignadas[0] ?? ''), true);
        if (!is_array($primera) || $usados >= $recuadros) {
            return null;
        }
        return self::area((int) $primera['p'] + intdiv($usados, $porHoja), $usados % $porHoja);
    }

    private static function corto(string $t, int $max): string
    {
        return mb_strimwidth($t, 0, $max, '…');
    }

    private static function cuerpo(Hoja $pdf, array $g, array $rubros, string $notas): void
    {
        $prog = Grupos::programas()[$g['programa']]['nombre'] ?? $g['programa'];
        $pdf->titulo('ACUERDO DE EVALUACIÓN');
        $pdf->datos([
            ['Asignatura', $g['materia'] . ($g['clave'] !== '' ? ' (' . $g['clave'] . ')' : '')],
            ['Grupo', $g['grupo']],
            ['Programa', $prog],
            ['Semestre', $g['periodo']],
            ['Profesor', $g['profesor']],
            ['Fecha', Hoja::fecha()],
        ]);
        $pdf->Ln(4);
        $w = [48.0, 97.0, 20.9];
        $enc = static function () use ($pdf, $w): void {
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Helvetica', 'B', 9);
            foreach (['Rubro', 'Descripción', 'Valor'] as $i => $t) {
                $pdf->Cell($w[$i], 7, Hoja::l1($t), 1, $i === 2 ? 1 : 0, $i === 2 ? 'C' : 'L', true);
            }
            $pdf->SetTextColor(25, 25, 25);
        };
        $enc();
        foreach ($rubros as $r) {
            $pdf->SetFont('Helvetica', 'B', 9);
            $n = $pdf->renglones($w[0] - 2, $r['rubro']);
            $pdf->SetFont('Helvetica', '', 9);
            $alto = max($n, $pdf->renglones($w[1] - 2, $r['descripcion'])) * 4.4 + 2.4;
            if ($pdf->GetY() + $alto > 250) {
                $pdf->AddPage();
                $enc();
            }
            [$x, $y] = [$pdf->GetX(), $pdf->GetY()];
            $pdf->SetDrawColor(120, 120, 120);
            $pdf->Rect($x, $y, $w[0], $alto);
            $pdf->Rect($x + $w[0], $y, $w[1], $alto);
            $pdf->Rect($x + $w[0] + $w[1], $y, $w[2], $alto);
            $pdf->SetXY($x, $y + 1.2);
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->MultiCell($w[0], 4.4, Hoja::l1($r['rubro']), 0, 'L');
            $pdf->SetXY($x + $w[0], $y + 1.2);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->MultiCell($w[1], 4.4, Hoja::l1($r['descripcion']), 0, 'L');
            $pdf->SetXY($x + $w[0] + $w[1], $y + 1.2);
            $pdf->Cell($w[2], 4.4, Acuerdos::valor((float) $r['valor']) . ' %', 0, 0, 'C');
            $pdf->SetXY($x, $y + $alto);
        }
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell($w[0] + $w[1], 7, 'Total', 1, 0, 'R');
        $pdf->Cell($w[2], 7, '100 %', 1, 1, 'C');
        $pdf->Ln(4);
        if ($notas !== '') {
            $pdf->texto('Observaciones', 'B', 10, 'L');
            $pdf->texto($notas, '', 10, 'L');
            $pdf->Ln(3);
        }
        $pdf->texto('Quienes firman en las hojas siguientes conocen y aceptan los rubros y valores con los que se evaluará la asignatura.');
    }

    private static function conPaginas(string $archivo): Hoja
    {
        try {
            return self::importar($archivo);
        } catch (\Throwable) {
            // PDF con referencias comprimidas: se reescribe con Ghostscript y se reintenta.
            $tmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'ae_' . bin2hex(random_bytes(8)) . '.pdf';
            try {
                if (\App\Modules\Firmas\FirmaAutografaPdf::normalizar($archivo, $tmp) !== null) {
                    return self::importar($tmp);
                }
            } catch (\Throwable) {
            } finally {
                @unlink($tmp);
            }
        }
        throw new InvalidArgumentException('No se pudo leer ese PDF. Vuelve a guardarlo como PDF (sin contraseña) y súbelo otra vez.');
    }

    private static function importar(string $archivo): Hoja
    {
        $pdf = new Hoja('P', 'mm', 'Letter');
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);
        $n = $pdf->setSourceFile($archivo);
        if ($n > 40) {
            throw new InvalidArgumentException('El PDF tiene más de 40 páginas.');
        }
        for ($i = 1; $i <= $n; $i++) {
            $tpl = $pdf->importPage($i);
            $t = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($t['orientation'], [$t['width'], $t['height']]);
            $pdf->useTemplate($tpl);
        }
        return $pdf;
    }
}

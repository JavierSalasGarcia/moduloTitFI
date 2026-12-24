<?php
declare(strict_types=1);

namespace App\Modules\Firmas;

use App\Modules\Oficios\Services\FirmaAutografa;
use App\Modules\Oficios\Services\Rasterizador;
use RuntimeException;

/**
 * Firma autógrafa (garabato) sobre un PDF cualquiera, sin QR ni trama: el garabato se superpone como imagen en la página elegida y el
 * texto del documento se conserva. El registro de la firma viaja en los metadatos del PDF (Info: TrazaFI_*) y, con la huella SHA-256
 * del archivo final, queda en `firma_autografas`; la página pública /verificar-pdf compara un archivo con ese registro.
 * Con FPDF/FPDI (lib/): si FPDI no puede leer el PDF (referencias comprimidas), se normaliza antes con Ghostscript.
 */
final class FirmaAutografaPdf
{
    public const URL_VERIFICAR = 'verificar-pdf';
    private const ANCHO = 62;   // mm del bloque de firma
    private const ALTO = 27;    // mm por nivel de apilado

    private static function cargar(): void
    {
        static $ok = false;
        if ($ok) {
            return;
        }
        $lib = dirname(APP_RAIZ) . '/lib';
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', $lib . '/fpdf/font/');
        }
        require_once $lib . '/fpdf/fpdf.php';
        require_once $lib . '/fpdi/autoload.php';
        $ok = true;
    }

    /**
     * @param array{nombre:string,codigo:string,folio:string,fecha:string,pagina:string,posicion:string,nivel:int,titulo:string,
     *              previas:array<int,array{codigo:string,nombre:string,fecha:string,sha:string}>,sha_antes:string,area?:?array,areas?:array<int,array>} $d areas: la misma firma en varios recuadros
     */
    public static function estampar(string $origen, string $salida, string $trazoPng, array $d): void
    {
        self::cargar();
        $png = FirmaAutografa::limpiarTrazo($trazoPng);
        $tmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fa_' . bin2hex(random_bytes(8));
        $archivoPng = $tmp . '.png';
        $normalizado = null;
        file_put_contents($archivoPng, $png);
        try {
            try {
                self::generar($origen, $salida, $archivoPng, $d);
            } catch (\Throwable $e) {
                // FPDI gratuito no lee PDF con referencias comprimidas: se reescribe con Ghostscript y se reintenta.
                $normalizado = self::normalizar($origen, $tmp . '_n.pdf');
                if ($normalizado === null) {
                    throw new RuntimeException('No se pudo preparar este PDF para firmarlo (' . $e->getMessage() . ').');
                }
                self::generar($normalizado, $salida, $archivoPng, $d);
            }
        } finally {
            @unlink($archivoPng);
            if ($normalizado !== null) {
                @unlink($normalizado);
            }
        }
    }

    private static function generar(string $origen, string $salida, string $archivoPng, array $d): void
    {
        $pdf = new class extends \setasign\Fpdi\Fpdi {
            public function meta(string $clave, string $valor): void
            {
                $this->metadata[$clave] = $valor;
            }
        };
        $pdf->SetAutoPageBreak(false);
        $total = $pdf->setSourceFile($origen);
        if ($total < 1) {
            throw new RuntimeException('El PDF no tiene páginas.');
        }
        $areas = ($d['areas'] ?? []) ?: (($d['area'] ?? null) ? [$d['area']] : []);
        $objetivo = $d['pagina'] === 'primera' ? 1 : $total;
        for ($i = 1; $i <= $total; $i++) {
            $tpl = $pdf->importPage($i);
            $dim = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($dim['orientation'], [$dim['width'], $dim['height']]);
            $pdf->useTemplate($tpl);
            if (!$areas && $i === $objetivo) {
                self::dibujar($pdf, (float) $dim['width'], (float) $dim['height'], $archivoPng, $d);
            }
            foreach ($areas as $a) {
                if ($i === min(max(0, (int) $a['p']) + 1, $total)) {
                    self::dibujarArea($pdf, (float) $dim['width'], (float) $dim['height'], $archivoPng, ['area' => $a] + $d);
                }
            }
        }
        // Registro de la firma en los metadatos del PDF (se conservan las firmas previas en orden).
        $pdf->SetTitle($d['titulo'], true);
        $pdf->SetAuthor('Traza FI · Facultad de Ingeniería, UAEMéx', true);
        $pdf->SetCreator('Traza FI', true);
        $pdf->SetSubject('Documento con firma autógrafa digitalizada. Verificación en /' . self::URL_VERIFICAR, true);
        $n = 0;
        foreach (array_merge($d['previas'], [['codigo' => $d['codigo'], 'nombre' => $d['nombre'], 'fecha' => $d['fecha_iso'], 'sha' => $d['sha_antes']]]) as $f) {
            $n++;
            $pdf->meta('TrazaFI_Firma_' . $n, $f['codigo'] . ' | ' . $f['fecha'] . ' | ' . $f['nombre'] . ' | huella previa ' . $f['sha']);
        }
        $pdf->meta('TrazaFI_Registro', $d['folio']);
        $pdf->meta('TrazaFI_Codigo', $d['codigo']);
        $pdf->meta('TrazaFI_Verificacion', rtrim((string) \App\Core\App::config('app.url_publica', 'https://fingenieria.mx'), '/') . '/' . self::URL_VERIFICAR);
        $pdf->Output('F', $salida);
    }

    /** Firma dentro del recuadro elegido (puntos PDF): garabato arriba y, debajo, nombre, fecha y código, a la escala del recuadro. */
    private static function dibujarArea(object $pdf, float $ancho, float $alto, string $archivoPng, array $d): void
    {
        $mm = 25.4 / 72;
        $w = min((float) $d['area']['w'] * $mm, $ancho - 4);
        $h = min((float) $d['area']['h'] * $mm, $alto - 4);
        $x = max(2.0, min($ancho - $w - 2, (float) $d['area']['x'] * $mm));
        $y = max(2.0, min($alto - $h - 2, (float) $d['area']['y'] * $mm));
        $k = max(0.5, min(1.4, $h / self::ALTO, $w / self::ANCHO));
        $firma = max(3.0, $h - 11.0 * $k);
        $info = getimagesize($archivoPng);
        $relacion = $info && $info[1] > 0 ? $info[0] / $info[1] : 3.0;
        $ww = min($w - 2, $firma * $relacion);
        $hh = $ww / $relacion;
        $pdf->Image($archivoPng, $x + ($w - $ww) / 2, $y + ($firma - $hh), $ww, $hh);
        $pdf->SetDrawColor(70, 70, 70);
        $pdf->SetLineWidth(0.2);
        $pdf->Line($x + 2, $y + $firma + 0.5 * $k, $x + $w - 2, $y + $firma + 0.5 * $k);
        $pdf->SetTextColor(25, 25, 25);
        $pdf->SetXY($x, $y + $firma + 1.0 * $k);
        foreach ([[$d['nombre'], 'B', 8.0, 3.6], ['Firma autógrafa · ' . $d['fecha'], '', 6.5, 3.2], ['Código ' . $d['codigo'] . ' · ' . $d['folio'], '', 6.5, 3.2]] as [$texto, $estilo, $pt, $renglon]) {
            $texto = self::latin1((string) $texto);
            $pdf->SetFont('Helvetica', $estilo, $pt * $k);
            $largo = $pdf->GetStringWidth($texto);
            if ($largo > $w - 1) {
                $pdf->SetFont('Helvetica', $estilo, $pt * $k * ($w - 1) / $largo);
            }
            $pdf->Cell($w, $renglon * $k, $texto, 0, 2, 'C');
        }
    }

    private static function dibujar(object $pdf, float $ancho, float $alto, string $archivoPng, array $d): void
    {
        $w = self::ANCHO;
        $x = match ($d['posicion']) {
            'abajo_izquierda' => 12.0,
            'abajo_centro' => ($ancho - $w) / 2,
            default => $ancho - $w - 12.0,
        };
        $y = max(10.0, $alto - 58.0 - ((int) $d['nivel']) * self::ALTO);
        $info = getimagesize($archivoPng);
        $relacion = $info && $info[1] > 0 ? $info[0] / $info[1] : 3.0;
        $hh = 15.0;
        $ww = min($w - 6, $hh * $relacion);
        $hh = $ww / $relacion;
        $pdf->Image($archivoPng, $x + ($w - $ww) / 2, $y + (15.0 - $hh), $ww, $hh);
        $pdf->SetDrawColor(70, 70, 70);
        $pdf->SetLineWidth(0.2);
        $pdf->Line($x + 4, $y + 16, $x + $w - 4, $y + 16);
        $pdf->SetTextColor(25, 25, 25);
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->SetXY($x, $y + 17);
        $pdf->Cell($w, 3.6, self::latin1($d['nombre']), 0, 2, 'C');
        $pdf->SetFont('Helvetica', '', 6.5);
        $pdf->Cell($w, 3.2, self::latin1('Firma autógrafa · ' . $d['fecha']), 0, 2, 'C');
        $pdf->Cell($w, 3.2, self::latin1('Código ' . $d['codigo'] . ' · ' . $d['folio']), 0, 0, 'C');
    }

    private static function latin1(string $t): string
    {
        return (string) iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $t);
    }

    /** Reescribe el PDF con Ghostscript (xref clásico, PDF 1.4). Devuelve la ruta o null si no hay Ghostscript o falla. */
    public static function normalizar(string $origen, string $destino): ?string
    {
        $gs = Rasterizador::ejecutable();
        if ($gs === null) {
            return null;
        }
        $p = @proc_open([$gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.4', '-sOutputFile=' . $destino, $origen],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $t);
        if (!is_resource($p)) {
            return null;
        }
        stream_get_contents($t[1]);
        stream_get_contents($t[2]);
        fclose($t[1]);
        fclose($t[2]);
        $ok = proc_close($p) === 0 && is_file($destino) && filesize($destino) > 100;
        return $ok ? $destino : null;
    }

    /** Código de verificación de una firma (16 caracteres, sin ambigüedades). */
    public static function codigoNuevo(): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $c = '';
        for ($i = 0; $i < 16; $i++) {
            $c .= $abc[random_int(0, strlen($abc) - 1)];
        }
        return $c;
    }
}

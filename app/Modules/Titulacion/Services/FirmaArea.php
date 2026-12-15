<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Database;
use App\Modules\Firmas\FirmaAutografaPdf;
use App\Modules\Oficios\Services\FirmaAutografa;
use RuntimeException;

/**
 * Firma con área delimitada en los formatos con varias firmas (docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md): a diferencia de los
 * oficios, donde la firma va siempre en el mismo lugar, en un formato con varios firmantes cada quien marca en el PDF el
 * recuadro donde va su firma. El garabato se ajusta dentro de ese recuadro (con su nombre, fecha y código debajo) sin QR ni
 * trama, el PDF conserva su texto y la huella SHA-256 de cada versión queda en `firma_autografas` (contexto «titulacion») para
 * que /verificar-pdf la compruebe.
 */
final class FirmaArea
{
    /** Límites del recuadro, en puntos PDF (1/72 de pulgada). */
    private const MIN_W = 60.0;
    private const MIN_H = 22.0;
    private const MAX_W = 420.0;
    private const MAX_H = 220.0;

    /**
     * Valida el recuadro que envía la pantalla de firma: página (0 = primera) y x, y, w, h en puntos desde la esquina superior
     * izquierda. @return array{p:int,x:float,y:float,w:float,h:float}
     */
    public static function area(mixed $p, mixed $x, mixed $y, mixed $w, mixed $h): array
    {
        foreach ([$p, $x, $y, $w, $h] as $v) {
            if (!is_numeric($v)) {
                throw new RuntimeException('Marca en el documento el área donde va tu firma.');
            }
        }
        $a = ['p' => (int) $p, 'x' => round((float) $x, 1), 'y' => round((float) $y, 1), 'w' => round((float) $w, 1), 'h' => round((float) $h, 1)];
        if ($a['p'] < 0 || $a['p'] > 300 || $a['x'] < 0 || $a['y'] < 0 || $a['x'] > 1500 || $a['y'] > 1500) {
            throw new RuntimeException('El área de firma está fuera del documento.');
        }
        if ($a['w'] < self::MIN_W || $a['h'] < self::MIN_H) {
            throw new RuntimeException('El área de firma es muy pequeña: arrastra un recuadro más grande sobre la línea de firma.');
        }
        $a['w'] = min($a['w'], self::MAX_W);
        $a['h'] = min($a['h'], self::MAX_H);
        return $a;
    }

    /** Área sugerida a partir de la caja de firma del formato (sobre la línea de firma, en puntos). */
    public static function sugerida(?array $caja): ?array
    {
        if (!is_array($caja) || !isset($caja['x'], $caja['y'], $caja['w'])) {
            return null;
        }
        $h = 46.0;
        return ['p' => (int) ($caja['p'] ?? 0), 'x' => (float) $caja['x'], 'y' => max(0.0, (float) $caja['y'] - $h), 'w' => max(self::MIN_W, (float) $caja['w']), 'h' => $h];
    }

    private static function libs(): void
    {
        $lib = dirname(APP_RAIZ) . '/lib';
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', $lib . '/fpdf/font/');
        }
        require_once $lib . '/fpdf/fpdf.php';
        require_once $lib . '/fpdi/autoload.php';
    }

    /**
     * Estampa el garabato en el área y registra la huella. @param string[] $lineas texto bajo el garabato (nombre, rol)
     * @return string código de verificación de la firma
     */
    public static function estampar(string $origenAbs, string $salidaAbs, array $area, string $png, array $lineas, string $folio, int $documentoId, int $firmaId, int $usuarioId, string $nombre, string $contexto = 'titulacion'): string
    {
        self::libs();
        $limpio = FirmaAutografa::limpiarTrazo($png);
        $codigo = FirmaAutografaPdf::codigoNuevo();
        $tmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'tfa_' . bin2hex(random_bytes(8));
        file_put_contents($tmp . '.png', $limpio);
        $shaAntes = hash_file('sha256', $origenAbs) ?: '';
        $lineas[] = 'Firma autógrafa · ' . date('d/m/Y H:i') . ' · código ' . $codigo;
        try {
            try {
                self::generar($origenAbs, $salidaAbs, $area, $tmp . '.png', $lineas, $codigo, $folio);
            } catch (\Throwable $e) {
                $norm = FirmaAutografaPdf::normalizar($origenAbs, $tmp . '_n.pdf');
                if ($norm === null) {
                    throw new RuntimeException('No se pudo preparar el PDF para firmarlo.');
                }
                self::generar($norm, $salidaAbs, $area, $tmp . '.png', $lineas, $codigo, $folio);
            }
        } finally {
            @unlink($tmp . '.png');
            @unlink($tmp . '_n.pdf');
        }
        $orden = 1 + (int) Database::valor("SELECT COUNT(*) FROM firma_autografas WHERE contexto = ? AND documento_id = ?", [$contexto, $documentoId]);
        Database::ejecutar(
            "INSERT INTO firma_autografas (contexto, codigo, solicitud_id, documento_id, firmante_id, usuario_id, nombre_firmante, orden, sha256_antes, sha256_despues, pagina, posicion)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'area')",
            [$contexto, $codigo, $firmaId, $documentoId, $firmaId, $usuarioId, mb_substr($nombre, 0, 160), $orden, $shaAntes, hash_file('sha256', $salidaAbs) ?: '', (string) ($area['p'] + 1)]
        );
        return $codigo;
    }

    private static function generar(string $origen, string $salida, array $area, string $png, array $lineas, string $codigo, string $folio): void
    {
        $pdf = new class extends \setasign\Fpdi\Fpdi {
            public function meta(string $clave, string $valor): void
            {
                $this->metadata[$clave] = $valor;
            }
        };
        $pdf->SetAutoPageBreak(false);
        $total = $pdf->setSourceFile($origen);
        $objetivo = min(max(0, (int) $area['p']), $total - 1);
        $mm = 25.4 / 72;
        for ($i = 0; $i < $total; $i++) {
            $tpl = $pdf->importPage($i + 1);
            $dim = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($dim['orientation'], [$dim['width'], $dim['height']]);
            $pdf->useTemplate($tpl);
            // Copia del garabato (sin texto), p. ej. la hoja de datos del autor de la carta del RI.
            $copia = $area['copia'] ?? null;
            if (is_array($copia) && (int) $copia['p'] === $i) {
                $cw = min((float) $copia['w'] * $mm, $dim['width'] - 4);
                $ch = min((float) $copia['h'] * $mm, $dim['height'] - 4);
                $info = getimagesize($png);
                $rel = $info && $info[1] > 0 ? $info[0] / $info[1] : 3.0;
                $ww = min($cw - 2, $ch * $rel);
                $hh = $ww / $rel;
                $pdf->Image($png, (float) $copia['x'] * $mm + ($cw - $ww) / 2, (float) $copia['y'] * $mm + ($ch - $hh), $ww, $hh);
            }
            // Documentos de varias hojas (p. ej. un oficio por sinodal): el mismo recuadro en cada hoja indicada.
            if (!in_array($i, array_map('intval', (array) ($area['paginas'] ?? [$objetivo])), true)) {
                continue;
            }
            // Recuadro en mm, recortado a la página.
            $w = min((float) $area['w'] * $mm, $dim['width'] - 4);
            $h = min((float) $area['h'] * $mm, $dim['height'] - 4);
            $x = max(2.0, min($dim['width'] - $w - 2, (float) $area['x'] * $mm));
            $y = max(2.0, min($dim['height'] - $h - 2, (float) $area['y'] * $mm));
            $texto = 2.6 * count($lineas);
            $altoFirma = max(5.0, $h - $texto - 0.6);
            $info = getimagesize($png);
            $rel = $info && $info[1] > 0 ? $info[0] / $info[1] : 3.0;
            $ww = min($w - 2, $altoFirma * $rel);
            $hh = $ww / $rel;
            $pdf->Image($png, $x + ($w - $ww) / 2, $y + ($altoFirma - $hh), $ww, $hh);
            $pdf->SetTextColor(25, 25, 25);
            $pdf->SetXY($x, $y + $altoFirma + 0.3);
            foreach ($lineas as $k => $l) {
                $pdf->SetFont('Helvetica', $k === 0 ? 'B' : '', $k === 0 ? 6.8 : 5.6);
                $pdf->Cell($w, 2.6, self::l1(mb_strimwidth($l, 0, (int) max(30, $w * 1.9), '…')), 0, 2, 'C');
            }
        }
        $pdf->SetCreator('Traza FI', true);
        $pdf->SetSubject('Documento con firma autógrafa digitalizada. Verificación en /' . FirmaAutografaPdf::URL_VERIFICAR, true);
        $pdf->meta('TrazaFI_Registro', $folio);
        $pdf->meta('TrazaFI_Codigo', $codigo);
        $pdf->meta('TrazaFI_Verificacion', rtrim((string) \App\Core\App::config('app.url_publica', 'https://fingenieria.mx'), '/') . '/' . FirmaAutografaPdf::URL_VERIFICAR);
        if (!is_dir(dirname($salida))) {
            mkdir(dirname($salida), 0755, true);
        }
        $pdf->Output('F', $salida);
    }

    private static function l1(string $s): string
    {
        return (string) iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
    }
}

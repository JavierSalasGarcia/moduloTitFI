<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Modules\Titulacion\Services\Qr;
use RuntimeException;

if (!class_exists('FPDF', false)) {
    if (!defined('FPDF_FONTPATH')) {
        define('FPDF_FONTPATH', dirname(APP_RAIZ) . '/lib/fpdf/font/');
    }
    require_once dirname(APP_RAIZ) . '/lib/fpdf/fpdf.php';
}

/**
 * Firma autógrafa «quemada» en el oficio.
 *
 * El PDF del oficio se rasteriza (Ghostscript, 200 ppp) y sobre cada página se funden, en este orden: el sello de la Subdirección,
 * el garabato del titular, el código QR (si el PDF aún no lo trae) y, encima de todo, una trama finísima de ondas entrecruzadas.
 * El resultado es un PDF cuyas páginas son una sola imagen: la firma y el sello ya no son objetos que se puedan copiar o quitar, y
 * cualquier retoque (borrar, pegar o reescribir texto, cambiar un renglón) corta la trama y deja una discontinuidad visible al
 * ampliar la imagen o subirle el contraste. La trama es determinista (depende del código del oficio y del número de página), de
 * modo que se puede regenerar para comprobar una copia.
 *
 * No depende de la base de datos: recibe el PDF, las imágenes y las cajas (en mm) donde se estampan.
 */
final class FirmaAutografa
{
    public const DPI = 200;
    private const TINTA_FIRMA = [18, 34, 110];       // azul de bolígrafo
    private const COLOR_TRAMA = [46, 84, 64];        // verde institucional muy apagado

    /**
     * @param array{
     *   semilla:string, otra_firma?:?string, otra_pagina?:?int, sello_pagina?:?int, otra_caja?:array{x:float,y:float,w:float,h:float}, pagina_firma?:int, firma?:string, firma_caja?:array{x:float,y:float,w:float,h:float},
     *   sello?:?string, sello_caja?:array{x:float,y:float,w:float,h:float}, sello_giro?:float,
     *   qr?:?array{url:string,x:float,y:float,lado:float,leyenda:string[]}, titulo?:string, autor?:string, calidad?:int,
     *   enlaces?:array<int,array{pagina:int,x:float,y:float,w:float,h:float,url:string}>
     * } $o  Cajas en mm desde la esquina superior izquierda; pagina_firma 1 = primera, 0 o ausente = última.
     */
    public static function estampar(string $pdf, array $o): string
    {
        $r = Rasterizador::renderizar($pdf, self::DPI);
        try {
            $total = count($r['archivos']);
            $paginaFirma = (int) ($o['pagina_firma'] ?? 0);
            $paginaFirma = ($paginaFirma < 1 || $paginaFirma > $total) ? $total : $paginaFirma;
            $salida = null;
            foreach ($r['archivos'] as $i => $png) {
                $n = $i + 1;
                $img = @imagecreatefrompng($png);
                if ($img === false) {
                    throw new RuntimeException('No se pudo leer la página ' . $n . ' rasterizada.');
                }
                imagealphablending($img, true);
                $w = imagesx($img);
                $h = imagesy($img);
                $wMm = $w * 25.4 / self::DPI;
                $hMm = $h * 25.4 / self::DPI;
                if ($n === (int) ($o['sello_pagina'] ?? $paginaFirma) && !empty($o['sello']) && !empty($o['sello_caja'])) {
                    self::colocar($img, (string) $o['sello'], $o['sello_caja'], (float) ($o['sello_giro'] ?? 0), false);
                }
                if ($n === $paginaFirma && !empty($o['firma']) && !empty($o['firma_caja'])) {
                    self::colocar($img, (string) $o['firma'], $o['firma_caja'], 0.0, true);
                }
                $otra = $n === (int) ($o['otra_pagina'] ?? $paginaFirma) && !empty($o['otra_firma']) && !empty($o['otra_caja']);   // oficio con dos firmas
                if ($otra) {
                    self::colocar($img, (string) $o['otra_firma'], $o['otra_caja'], 0.0, true);
                }
                if (!empty($o['qr'])) {
                    self::qr($img, $o['qr'], $n);
                }
                if ($n === $paginaFirma && !empty($o['firma_caja'])) {
                    self::microtexto($img, (string) $o['semilla'], $o['firma_caja']);
                }
                if ($otra) {
                    self::microtexto($img, (string) $o['semilla'], $o['otra_caja']);
                }
                self::trama($img, (string) $o['semilla'], $n);

                $jpg = $png . '.jpg';
                imagejpeg($img, $jpg, (int) ($o['calidad'] ?? 82));
                imagedestroy($img);
                if ($salida === null) {
                    $salida = new \FPDF('P', 'mm', [round($wMm, 2), round($hMm, 2)]);
                    $salida->SetCompression(true);
                    $salida->SetMargins(0, 0, 0);
                    $salida->SetAutoPageBreak(false);
                    $salida->SetTitle((string) ($o['titulo'] ?? 'Oficio'), true);
                    $salida->SetAuthor((string) ($o['autor'] ?? ''), true);
                    $salida->SetCreator('Traza FI · Facultad de Ingeniería', true);
                }
                $salida->AddPage('P', [round($wMm, 2), round($hMm, 2)]);
                $salida->Image($jpg, 0, 0, round($wMm, 2), round($hMm, 2), 'JPG');
                foreach ((array) ($o['enlaces'] ?? []) as $e) {
                    if ($e['pagina'] === $n) {
                        $salida->Link($e['x'], $e['y'], $e['w'], $e['h'], $e['url']);
                    }
                }
            }
            return $salida instanceof \FPDF ? $salida->Output('S') : '';
        } finally {
            Rasterizador::limpiar($r['dir']);
        }
    }

    // ------------------------------------------------------------------ garabato

    /**
     * Valida y normaliza el garabato recibido del navegador: PNG, tamaño acotado, con tinta suficiente; se recolorea al azul de bolígrafo,
     * se recorta a la tinta y se devuelve como PNG con transparencia. Acepta fondo transparente o blanco.
     */
    public static function limpiarTrazo(string $bytes): string
    {
        if ($bytes === '' || strlen($bytes) > 1_500_000 || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException('El trazo no es una imagen PNG válida.');
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] < 40 || $info[1] < 20 || $info[0] > 3000 || $info[1] > 2000) {
            throw new RuntimeException('El trazo tiene un tamaño no permitido.');
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            throw new RuntimeException('No se pudo leer el trazo.');
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $conAlfa = false;
        for ($y = 0; $y < $h && !$conAlfa; $y += 5) {
            for ($x = 0; $x < $w; $x += 5) {
                if (((imagecolorat($src, $x, $y) >> 24) & 0x7F) > 100) {
                    $conAlfa = true;
                    break;
                }
            }
        }
        $alfa = [];
        $x0 = $w;
        $y0 = $h;
        $x1 = $y1 = -1;
        $tinta = 0;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($src, $x, $y);
                if ($conAlfa) {
                    $a = (int) round((127 - (($c >> 24) & 0x7F)) * 255 / 127);
                } else {
                    $l = (($c >> 16) & 255) * 0.299 + (($c >> 8) & 255) * 0.587 + ($c & 255) * 0.114;
                    $a = (int) max(0, min(255, (235 - $l) * 255 / 160));
                }
                if ($a > 0) {
                    $alfa[$y * $w + $x] = $a;
                    if ($a > 60) {
                        $tinta++;
                        $x0 = min($x0, $x);
                        $x1 = max($x1, $x);
                        $y0 = min($y0, $y);
                        $y1 = max($y1, $y);
                    }
                }
            }
        }
        if ($tinta < 250 || ($x1 - $x0) < 30) {
            throw new RuntimeException('El trazo está vacío o es demasiado corto. Dibuja tu firma completa.');
        }
        $cw = $x1 - $x0 + 1;
        $ch = $y1 - $y0 + 1;
        $out = imagecreatetruecolor($cw, $ch);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $paleta = [];
        for ($y = 0; $y < $ch; $y++) {
            for ($x = 0; $x < $cw; $x++) {
                $a = $alfa[($y + $y0) * $w + $x + $x0] ?? 0;
                $g = 127 - (int) round($a * 127 / 255);
                $paleta[$g] ??= imagecolorallocatealpha($out, self::TINTA_FIRMA[0], self::TINTA_FIRMA[1], self::TINTA_FIRMA[2], $g);
                imagesetpixel($out, $x, $y, $paleta[$g]);
            }
        }
        ob_start();
        imagepng($out, null, 9);
        return (string) ob_get_clean();
    }

    // ------------------------------------------------------------------ piezas sobre la hoja

    /**
     * Estampa un PNG con transparencia dentro de la caja (mm): se ajusta sin deformarse; la firma va centrada y apoyada en el borde
     * inferior de la caja (como una firma sobre la línea), el sello centrado.
     * @param array{x:float,y:float,w:float,h:float} $caja
     */
    private static function colocar(\GdImage $img, string $png, array $caja, float $giro, bool $abajo): void
    {
        $src = @imagecreatefromstring($png);
        if ($src === false) {
            throw new RuntimeException('Imagen de estampa inválida.');
        }
        $k = self::DPI / 25.4;
        $sw = imagesx($src);
        $sh = imagesy($src);
        $escala = min($caja['w'] * $k / $sw, $caja['h'] * $k / $sh);
        $tw = max(1, (int) round($sw * $escala));
        $th = max(1, (int) round($sh * $escala));
        $tmp = imagecreatetruecolor($tw, $th);
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
        imagecopyresampled($tmp, $src, 0, 0, 0, 0, $tw, $th, $sw, $sh);
        if (abs($giro) > 0.01) {
            $rot = imagerotate($tmp, $giro, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
            if ($rot !== false) {
                imagealphablending($rot, false);
                imagesavealpha($rot, true);
                $tmp = $rot;
                $tw = imagesx($tmp);
                $th = imagesy($tmp);
            }
        }
        $cx = ($caja['x'] + $caja['w'] / 2) * $k;
        $x = (int) round($cx - $tw / 2);
        $y = (int) round($abajo ? ($caja['y'] + $caja['h']) * $k - $th : ($caja['y'] + $caja['h'] / 2) * $k - $th / 2);
        imagealphablending($img, true);
        imagecopy($img, $tmp, $x, $y, 0, 0, $tw, $th);
    }

    /** QR de verificación y su leyenda, en la esquina indicada (mm). Se estampa en todas las páginas. */
    private static function qr(\GdImage $img, array $qr, int $pagina): void
    {
        $k = self::DPI / 25.4;
        $m = Qr::matriz((string) $qr['url']);
        $n = count($m);
        $lado = (float) $qr['lado'] * $k;
        $x0 = (int) round($qr['x'] * $k);
        $y0 = (int) round($qr['y'] * $k);
        $blanco = imagecolorallocate($img, 255, 255, 255);
        $negro = imagecolorallocate($img, 0, 0, 0);
        imagefilledrectangle($img, $x0, $y0, $x0 + (int) $lado, $y0 + (int) $lado, $blanco);
        $paso = $lado / ($n + 4);
        foreach ($m as $f => $fila) {
            foreach ($fila as $c => $oscuro) {
                if ($oscuro) {
                    imagefilledrectangle(
                        $img, (int) round($x0 + (2 + $c) * $paso), (int) round($y0 + (2 + $f) * $paso),
                        (int) round($x0 + (3 + $c) * $paso) - 1, (int) round($y0 + (3 + $f) * $paso) - 1, $negro
                    );
                }
            }
        }
        $ttf = self::fuente();
        if ($ttf !== null) {
            $gris = imagecolorallocate($img, 90, 90, 90);
            $linea = 0;
            foreach ((array) ($qr['leyenda'] ?? []) as $t) {
                $t = str_replace('{p}', (string) $pagina, (string) $t);
                $caja = imagettfbbox(7 * self::DPI / 96, 0, $ttf, $t);
                $ancho = $caja ? abs($caja[2] - $caja[0]) : 0;
                imagettftext($img, 7 * self::DPI / 96, 0, (int) ($x0 - 1.0 * $k - $ancho), (int) ($y0 + (12 + 4 * $linea) * $k), $gris, $ttf, $t);
                $linea++;
            }
        }
    }

    /** Microtexto con el número y el código del oficio alrededor de la firma: ilegible a simple vista, se lee ampliando. */
    private static function microtexto(\GdImage $img, string $semilla, array $caja): void
    {
        $ttf = self::fuente();
        if ($ttf === null) {
            return;
        }
        $k = self::DPI / 25.4;
        $col = imagecolorallocatealpha($img, self::COLOR_TRAMA[0], self::COLOR_TRAMA[1], self::COLOR_TRAMA[2], 117);
        $texto = str_repeat(strtoupper($semilla) . ' · ', 40);
        $pt = 2.4 * self::DPI / 96;
        $x = (int) (($caja['x'] - 8) * $k);
        for ($y = ($caja['y'] - 4) * $k; $y < ($caja['y'] + $caja['h'] + 6) * $k; $y += 1.9 * $k) {
            imagettftext($img, $pt, 0, $x, (int) $y, $col, $ttf, $texto);
        }
    }

    // ------------------------------------------------------------------ trama

    /**
     * Trama de ondas entrecruzadas (guilloché) casi invisible: dos familias de líneas de 1 px, a ~0.55 mm una de otra, con opacidad ≈ 6 %.
     * Depende solo de ($semilla, $pagina): se puede regenerar idéntica para comparar.
     */
    public static function trama(\GdImage $img, string $semilla, int $pagina): void
    {
        $w = imagesx($img);
        $h = imagesy($img);
        mt_srand(crc32($semilla . '|' . $pagina));
        $k = self::DPI / 25.4;
        $col = imagecolorallocatealpha($img, self::COLOR_TRAMA[0], self::COLOR_TRAMA[1], self::COLOR_TRAMA[2], 119);
        imagealphablending($img, true);
        imagesetthickness($img, 1);
        $paso = 0.55 * $k;
        // Familia A: ondas casi horizontales.
        $lon = (11 + mt_rand(0, 40) / 10) * $k;
        $amp = (0.9 + mt_rand(0, 6) / 10) * $k;
        $fase = mt_rand(0, 6283) / 1000;
        $deriva = 0.045 + mt_rand(0, 30) / 1000;
        for ($j = 0, $v = -$amp; $v < $h + $amp; $v += $paso, $j++) {
            $px = 0;
            $py = (int) round($v + $amp * sin($fase + $j * $deriva));
            for ($x = 4; $x <= $w + 4; $x += 4) {
                $y = (int) round($v + $amp * sin(2 * M_PI * $x / $lon + $fase + $j * $deriva));
                imageline($img, $px, $py, $x, $y, $col);
                $px = $x;
                $py = $y;
            }
        }
        // Familia B: ondas inclinadas (~ 62°) que cruzan a la anterior.
        $ang = deg2rad(58 + mt_rand(0, 8));
        $c = cos($ang);
        $s = sin($ang);
        $lon2 = (9 + mt_rand(0, 40) / 10) * $k;
        $amp2 = (0.7 + mt_rand(0, 6) / 10) * $k;
        $fase2 = mt_rand(0, 6283) / 1000;
        $deriva2 = 0.05 + mt_rand(0, 30) / 1000;
        $diag = hypot($w, $h);
        $paso2 = 0.62 * $k;
        for ($j = 0, $v = -$diag; $v < $diag; $v += $paso2, $j++) {
            $pu = null;
            for ($u = -$diag; $u <= $diag; $u += 5) {
                $vv = $v + $amp2 * sin(2 * M_PI * $u / $lon2 + $fase2 + $j * $deriva2);
                $x = (int) round($u * $c - $vv * $s + $w / 2);
                $y = (int) round($u * $s + $vv * $c + $h / 2);
                if ($pu !== null && max($x, $pu[0]) >= 0 && min($x, $pu[0]) <= $w && max($y, $pu[1]) >= 0 && min($y, $pu[1]) <= $h) {
                    imageline($img, $pu[0], $pu[1], $x, $y, $col);
                }
                $pu = [$x, $y];
            }
        }
        mt_srand();
    }

    private static function fuente(): ?string
    {
        $f = dirname(APP_RAIZ) . '/lib/fpdf/font/unifont/DMSans-Regular.ttf';
        return function_exists('imagettftext') && is_file($f) ? $f : null;
    }
}

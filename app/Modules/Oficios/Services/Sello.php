<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\App;
use App\Core\Audit;
use App\Core\Cifrado;
use RuntimeException;

/**
 * Sello de la Subdirección Académica para los oficios con firma autógrafa. La imagen NO se versiona (el repositorio es público y un
 * sello limpio y recortado serviría para falsificar): se sube desde Configuración, se normaliza a PNG con fondo transparente y se
 * guarda cifrada en reposo en `storage/oficios_sub/sello.dat`.
 */
final class Sello
{
    private const CONTEXTO = 'oficios_sub.sello';
    private const TINTA = [44, 40, 84];     // gris azulado de la tinta del sello de goma
    private const MAX_LADO = 1000;          // px: más que suficiente para estampar a 220 ppp (34 mm ≈ 295 px)

    private static ?string $cache = null;

    private static function archivo(): string
    {
        // El sello (cifrado) vive fuera de public_html; se conserva el respaldo a la ubicación antigua por si falta la clave.
        $sello = App::config('archivos')['sello'] ?? '';
        if (is_string($sello) && $sello !== '') {
            return $sello;
        }
        return rtrim((string) App::config('archivos')['storage'], '/\\') . '/oficios_sub/sello.dat';
    }

    public static function existe(): bool
    {
        return is_file(self::archivo());
    }

    /** PNG con transparencia del sello, o null si aún no se ha cargado. */
    public static function cargar(): ?string
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $f = self::archivo();
        if (!is_file($f)) {
            return null;
        }
        $claro = Cifrado::descifrar((string) file_get_contents($f), self::CONTEXTO);
        $png = $claro !== null ? base64_decode($claro, true) : false;
        return self::$cache = ($png === false || $png === '') ? null : $png;
    }

    public static function guardar(string $imagen): void
    {
        $png = self::normalizar($imagen);
        $dir = dirname(self::archivo());
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo crear la carpeta de oficios.');
        }
        file_put_contents(self::archivo(), Cifrado::cifrar(base64_encode($png), self::CONTEXTO), LOCK_EX);
        self::$cache = $png;
        Audit::record('oficios_config', 'correcto', 'Carga el sello de la Subdirección');
    }

    public static function quitar(): void
    {
        @unlink(self::archivo());
        self::$cache = null;
        Audit::record('oficios_config', 'correcto', 'Quita el sello de la Subdirección');
    }

    /**
     * Convierte la imagen (foto o escaneo del sello, o PNG que ya trae transparencia) en un PNG de tinta sobre fondo transparente,
     * recortado al sello. En una foto el fondo no es parejo (sombras, papel gris): se estima por bloques (percentil alto de cada bloque)
     * y la opacidad sale de qué tan oscuro es cada punto frente a su fondo.
     */
    public static function normalizar(string $bytes): string
    {
        if (strlen($bytes) > 12_000_000 || ($info = @getimagesizefromstring($bytes)) === false || $info[0] * $info[1] > 24_000_000) {
            throw new RuntimeException('La imagen del sello no es válida o es demasiado grande.');
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            throw new RuntimeException('No se pudo leer la imagen del sello (usa PNG, JPG o WebP).');
        }
        $w = imagesx($src);
        $h = imagesy($src);
        if (max($w, $h) > self::MAX_LADO) {                      // se reduce antes de procesar: es más rápido y basta para estampar
            $r = self::MAX_LADO / max($w, $h);
            $src = imagescale($src, max(1, (int) round($w * $r)), max(1, (int) round($h * $r)), IMG_BICUBIC) ?: $src;
            $w = imagesx($src);
            $h = imagesy($src);
        }
        // ¿Ya trae transparencia real?
        $conAlfa = false;
        for ($y = 0; $y < $h && !$conAlfa; $y += 7) {
            for ($x = 0; $x < $w; $x += 7) {
                if (((imagecolorat($src, $x, $y) >> 24) & 0x7F) > 100) {
                    $conAlfa = true;
                    break;
                }
            }
        }
        $alfa = array_fill(0, $w * $h, 0);
        if ($conAlfa) {
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $alfa[$y * $w + $x] = (int) round((127 - ((imagecolorat($src, $x, $y) >> 24) & 0x7F)) * 255 / 127);
                }
            }
        } else {
            $lum = [];
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $c = imagecolorat($src, $x, $y);
                    $lum[$y * $w + $x] = (int) ((($c >> 16) & 255) * 0.299 + (($c >> 8) & 255) * 0.587 + ($c & 255) * 0.114);
                }
            }
            $fondo = self::fondo($lum, $w, $h);
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $i = $y * $w + $x;
                    $r = $lum[$i] / max(1.0, $fondo($x, $y));       // 1 = igual que el fondo; menor = más tinta
                    $a = ($r >= 0.80) ? 0.0 : (($r <= 0.42) ? 1.0 : (0.80 - $r) / 0.38);
                    $alfa[$i] = (int) round($a * 255);
                }
            }
        }
        // Motas sueltas (polvo, grano del papel): se quitan los puntos de tinta casi aislados, para que no estiren el recorte ni ensucien.
        $fuerte = [];
        foreach ($alfa as $i => $a) {
            if ($a > 100) {
                $fuerte[$i] = true;
            }
        }
        foreach ($alfa as $i => $a) {
            if ($a === 0) {
                continue;
            }
            $x = $i % $w;
            $y = intdiv($i, $w);
            $n = 0;
            for ($dy = -3; $dy <= 3 && $n < 5; $dy++) {
                for ($dx = -3; $dx <= 3; $dx++) {
                    if ($x + $dx >= 0 && $x + $dx < $w && isset($fuerte[($y + $dy) * $w + $x + $dx])) {
                        $n++;
                    }
                }
            }
            if ($n < 5) {
                $alfa[$i] = 0;
            }
        }
        unset($fuerte);
        // Recorte a la tinta (con un pequeño margen) y composición del PNG final.
        $x0 = $w;
        $y0 = $h;
        $x1 = -1;
        $y1 = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if ($alfa[$y * $w + $x] > 40) {
                    $x0 = min($x0, $x);
                    $x1 = max($x1, $x);
                    $y0 = min($y0, $y);
                    $y1 = max($y1, $y);
                }
            }
        }
        if ($x1 < 0 || ($x1 - $x0) < 40 || ($y1 - $y0) < 40) {
            throw new RuntimeException('No se distingue el sello en la imagen. Usa una foto con buena luz y el sello bien marcado.');
        }
        $m = 4;
        $x0 = max(0, $x0 - $m);
        $y0 = max(0, $y0 - $m);
        $x1 = min($w - 1, $x1 + $m);
        $y1 = min($h - 1, $y1 + $m);
        $cw = $x1 - $x0 + 1;
        $ch = $y1 - $y0 + 1;
        $out = imagecreatetruecolor($cw, $ch);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $cache = [];
        for ($y = 0; $y < $ch; $y++) {
            for ($x = 0; $x < $cw; $x++) {
                $a = $alfa[($y + $y0) * $w + $x + $x0];
                $g = 127 - (int) round($a * 127 / 255);
                $cache[$g] ??= imagecolorallocatealpha($out, self::TINTA[0], self::TINTA[1], self::TINTA[2], $g);
                imagesetpixel($out, $x, $y, $cache[$g]);
            }
        }
        ob_start();
        imagepng($out, null, 9);
        return (string) ob_get_clean();
    }

    /** Fondo estimado: percentil 90 de la luminancia en bloques de 40 px, interpolado de forma bilineal. */
    private static function fondo(array $lum, int $w, int $h): \Closure
    {
        $b = 40;
        $nx = (int) ceil($w / $b);
        $ny = (int) ceil($h / $b);
        $niv = [];
        for ($by = 0; $by < $ny; $by++) {
            for ($bx = 0; $bx < $nx; $bx++) {
                $hist = array_fill(0, 256, 0);
                $n = 0;
                for ($y = $by * $b; $y < min($h, ($by + 1) * $b); $y += 2) {
                    for ($x = $bx * $b; $x < min($w, ($bx + 1) * $b); $x += 2) {
                        $hist[$lum[$y * $w + $x]]++;
                        $n++;
                    }
                }
                $acum = 0;
                $p = 255;
                for ($v = 0; $v < 256; $v++) {
                    $acum += $hist[$v];
                    if ($acum >= $n * 0.9) {
                        $p = $v;
                        break;
                    }
                }
                $niv[$by][$bx] = $p;
            }
        }
        // Los bloques con mucha tinta quedan oscuros; se sustituyen por el mayor de sus vecinos para no «comerse» el sello.
        $suav = $niv;
        for ($by = 0; $by < $ny; $by++) {
            for ($bx = 0; $bx < $nx; $bx++) {
                $mx = $niv[$by][$bx];
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $mx = max($mx, $niv[$by + $dy][$bx + $dx] ?? 0);
                    }
                }
                $suav[$by][$bx] = $mx;
            }
        }
        return static function (int $x, int $y) use ($suav, $b, $nx, $ny): float {
            $fx = min($nx - 1, max(0.0, $x / $b - 0.5));
            $fy = min($ny - 1, max(0.0, $y / $b - 0.5));
            $ix = (int) floor($fx);
            $iy = (int) floor($fy);
            $jx = min($nx - 1, $ix + 1);
            $jy = min($ny - 1, $iy + 1);
            $tx = $fx - $ix;
            $ty = $fy - $iy;
            $a = $suav[$iy][$ix] * (1 - $tx) + $suav[$iy][$jx] * $tx;
            $c = $suav[$jy][$ix] * (1 - $tx) + $suav[$jy][$jx] * $tx;
            return $a * (1 - $ty) + $c * $ty;
        };
    }
}

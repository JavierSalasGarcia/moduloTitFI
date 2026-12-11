<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use RuntimeException;

/**
 * Convierte un PDF en una imagen PNG por página con Ghostscript (`gs`), sin pasar por la shell: el PDF se escribe en una carpeta
 * temporal y los argumentos van como lista. Se usa para «quemar» la firma autógrafa: tras rasterizar, la firma, el sello y la trama
 * quedan fundidos con el resto de la hoja en un solo mapa de bits y ya no existen como objetos que se puedan extraer del PDF.
 *
 * El ejecutable se toma de la variable de entorno TRAZAFI_GS o, si no existe, de `gs` / `gswin64c` en el PATH.
 */
final class Rasterizador
{
    /** @return string|null ruta o nombre del ejecutable que responde a --version */
    public static function ejecutable(): ?string
    {
        static $cache = false;
        if ($cache !== false) {
            return $cache;
        }
        $candidatos = array_values(array_filter([(string) getenv('TRAZAFI_GS'), 'gs', 'gswin64c', 'gswin32c']));
        foreach ($candidatos as $c) {
            $p = @proc_open([$c, '--version'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
            if (!is_resource($p)) {
                continue;
            }
            $v = trim((string) stream_get_contents($tuberias[1]));
            fclose($tuberias[1]);
            fclose($tuberias[2]);
            if (proc_close($p) === 0 && preg_match('/^\d+\.\d+/', $v)) {
                return $cache = $c;
            }
        }
        return $cache = null;
    }

    /**
     * @return array{dir:string,archivos:string[]} carpeta temporal y PNG de cada página, en orden; llamar a limpiar() al terminar
     */
    public static function renderizar(string $pdf, int $dpi): array
    {
        $gs = self::ejecutable();
        if ($gs === null) {
            throw new RuntimeException('El servidor no tiene Ghostscript para preparar la firma autógrafa.');
        }
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'ofs_' . bin2hex(random_bytes(8));
        if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo crear la carpeta temporal.');
        }
        try {
            $entrada = $dir . DIRECTORY_SEPARATOR . 'entrada.pdf';
            file_put_contents($entrada, $pdf);
            $p = proc_open(
                [$gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-sDEVICE=png16m', '-r' . $dpi,
                    '-sOutputFile=' . $dir . DIRECTORY_SEPARATOR . 'p%03d.png', $entrada],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $tuberias
            );
            if (!is_resource($p)) {
                throw new RuntimeException('No se pudo ejecutar Ghostscript.');
            }
            $salida = stream_get_contents($tuberias[1]) . stream_get_contents($tuberias[2]);
            fclose($tuberias[1]);
            fclose($tuberias[2]);
            $codigo = proc_close($p);
            $archivos = glob($dir . DIRECTORY_SEPARATOR . 'p*.png') ?: [];
            sort($archivos);
            if ($codigo !== 0 || !$archivos) {
                throw new RuntimeException('Ghostscript no pudo leer el PDF: ' . mb_substr(trim($salida), 0, 200));
            }
            @unlink($entrada);
            return ['dir' => $dir, 'archivos' => $archivos];
        } catch (\Throwable $e) {
            self::limpiar($dir);
            throw $e;
        }
    }

    public static function limpiar(string $dir): void
    {
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}

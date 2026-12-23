<?php
declare(strict_types=1);

namespace App\Modules\VozTutoriales\Services;

use App\Core\App;
use App\Modules\Titulacion\Services\SubdireccionFirma;

/**
 * Grabación de la narración de los videos tutoriales con la voz del Subdirector Académico (docs/TUTORIALES_VIDEO.md,
 * «Voz grabada»). Los párrafos salen de narraciones.json (tools/tutoriales/narraciones.py); cada toma se guarda en
 * storage/tutoriales_voz/<clave>.<ext>, solo la última, con su <clave>.json (texto, video, párrafo y fecha).
 */
final class Voz
{
    /** Formatos que graban los navegadores: WebM/Opus (Chrome, Firefox, Android) y MP4/AAC (Safari en iPhone). */
    private const TIPOS = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a',
        'video/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'm4a'];
    private const MAXIMO = 20 * 1024 * 1024;

    /** Solo quien ocupa hoy la Subdirección Académica: es su voz. */
    public static function puede(): bool
    {
        return SubdireccionFirma::esSubdirector();
    }

    /** @return array<int,array{numero:string,guion:string,titulo:string,parrafos:array<int,array{clave:string,tipo:string,texto:string}>}> */
    public static function videos(): array
    {
        static $v = null;
        return $v ??= (json_decode((string) file_get_contents(dirname(__DIR__) . '/narraciones.json'), true)['videos'] ?? []);
    }

    public static function carpeta(): string
    {
        return rtrim((string) App::config('archivos')['storage'], '/\\') . '/tutoriales_voz';
    }

    /** Tomas guardadas: clave => metadatos (texto, guion, indice, fecha, ext, bytes). */
    public static function tomas(): array
    {
        $t = [];
        foreach (glob(self::carpeta() . '/*.json') ?: [] as $f) {
            $m = json_decode((string) file_get_contents($f), true);
            if (is_array($m) && is_file(self::carpeta() . '/' . basename($f, '.json') . '.' . ($m['ext'] ?? ''))) {
                $t[basename($f, '.json')] = $m;
            }
        }
        return $t;
    }

    /**
     * Estado de cada párrafo de un video: grabado, falta o «cambio» (ya había una toma de ese párrafo, pero su texto
     * cambió en el guion y hay que volver a grabarlo).
     */
    public static function estados(array $video, array $tomas): array
    {
        // Una toma que sigue vigente en otra posición (se insertó un párrafo antes) no indica que este texto cambió.
        $vigentes = array_flip(array_column($video['parrafos'], 'clave'));
        $previas = [];
        foreach (array_diff_key($tomas, $vigentes) as $m) {
            $previas[($m['guion'] ?? '') . '|' . ($m['indice'] ?? '')] = true;
        }
        $r = [];
        foreach ($video['parrafos'] as $i => $p) {
            $r[$i] = isset($tomas[$p['clave']]) ? 'grabado' : (isset($previas[$video['guion'] . '|' . $i]) ? 'cambio' : 'falta');
        }
        return $r;
    }

    /** Busca un párrafo por su clave: [video, índice] o null. */
    public static function parrafo(string $clave): ?array
    {
        foreach (self::videos() as $v) {
            foreach ($v['parrafos'] as $i => $p) {
                if ($p['clave'] === $clave) {
                    return [$v, $i];
                }
            }
        }
        return null;
    }

    /** Guarda la toma de un párrafo y borra la anterior. */
    public static function guardar(string $clave, array $archivo): array
    {
        $hallado = preg_match('/^[0-9a-f]{16}$/', $clave) ? self::parrafo($clave) : null;
        if (!$hallado) {
            throw new \InvalidArgumentException('Ese párrafo ya no está en los guiones; recarga la página.');
        }
        if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $archivo['tmp_name'])) {
            throw new \InvalidArgumentException('No llegó el audio; vuelve a grabarlo.');
        }
        $bytes = (int) filesize($archivo['tmp_name']);
        if ($bytes < 1000 || $bytes > self::MAXIMO) {
            throw new \InvalidArgumentException('La grabación salió vacía o demasiado larga; vuelve a grabarla.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
        $ext = self::TIPOS[$mime] ?? null;
        if ($ext === null) {
            throw new \InvalidArgumentException('El navegador entregó un formato de audio que no reconozco (' . $mime . ').');
        }
        $dir = self::carpeta();
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new \RuntimeException('No se pudo crear la carpeta de las grabaciones.');
        }
        foreach (glob($dir . '/' . $clave . '.*') ?: [] as $viejo) {
            unlink($viejo);
        }
        if (!move_uploaded_file($archivo['tmp_name'], $dir . '/' . $clave . '.' . $ext)) {
            throw new \RuntimeException('No se pudo guardar la grabación.');
        }
        [$video, $i] = $hallado;
        $m = ['texto' => $video['parrafos'][$i]['texto'], 'guion' => $video['guion'], 'indice' => $i, 'ext' => $ext,
            'bytes' => $bytes, 'fecha' => date('Y-m-d H:i:s')];
        file_put_contents($dir . '/' . $clave . '.json', json_encode($m, JSON_UNESCAPED_UNICODE));
        return $m;
    }

    /** Ruta del audio de una toma, o null. */
    public static function archivo(string $clave): ?array
    {
        if (!preg_match('/^[0-9a-f]{16}$/', $clave)) {
            return null;
        }
        $m = self::tomas()[$clave] ?? null;
        return $m ? [self::carpeta() . '/' . $clave . '.' . $m['ext'], $m['ext']] : null;
    }
}

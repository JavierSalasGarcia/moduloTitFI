<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\Database;
use InvalidArgumentException;

/**
 * Evidencias del curso: el «folder bolsa» que se entrega en Servicios Escolares, en digital (docs/MIS_CLASES.md).
 * Una sola carpeta ZIP (hasta 10 MB) o un enlace de lectura, más el aviso de lo que se entrega en papel.
 */
final class Evidencias
{
    public const MAX_BYTES = 10485760;

    public static function de(int $grupoId): ?array
    {
        return Database::una('SELECT * FROM cls_evidencias WHERE grupo_id = ?', [$grupoId]);
    }

    /** ¿El grupo ya entregó algo: carpeta, enlace o aviso de papel? */
    public static function entregadas(?array $e): bool
    {
        return $e !== null && ($e['archivo'] !== '' || $e['enlace'] !== '' || (int) $e['en_papel'] === 1);
    }

    /**
     * Guarda las evidencias del grupo. $zip es $_FILES['carpeta'] (opcional: si no se sube otro, se conserva el que había).
     * $d: 'enlace', 'en_papel', 'descripcion_papel'.
     */
    public static function guardar(array $g, ?array $zip, array $d): void
    {
        $antes = self::de((int) $g['id']);
        $enlace = trim((string) ($d['enlace'] ?? ''));
        if ($enlace !== '' && (!preg_match('~^https://[^\s<>"\']{4,480}$~i', $enlace))) {
            throw new InvalidArgumentException('El enlace debe empezar con https:// y ser el de la carpeta compartida (OneDrive, Google Drive…) con permiso de lectura para quien tenga el enlace.');
        }
        $papel = !empty($d['en_papel']);
        $descripcion = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($d['descripcion_papel'] ?? '')) ?? ''), 0, 500);
        if ($papel && $descripcion === '') {
            throw new InvalidArgumentException('Describe brevemente qué contiene el folder bolsa en papel (por ejemplo: exámenes parciales en papel).');
        }
        $nuevo = null;
        if ($zip && ($zip['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($zip['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($zip['tmp_name']) || $zip['size'] > self::MAX_BYTES || $zip['size'] < 22
                || strtolower(pathinfo((string) $zip['name'], PATHINFO_EXTENSION)) !== 'zip' || file_get_contents($zip['tmp_name'], false, null, 0, 2) !== 'PK') {
                throw new InvalidArgumentException('Sube una sola carpeta comprimida en ZIP de hasta 10 MB. Si pesa más, compártela con un enlace.');
            }
            $rel = 'clases/evidencias/' . (int) $g['id'] . '/' . bin2hex(random_bytes(12)) . '.zip';
            $abs = Acuerdos::storage() . '/' . $rel;
            if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0750, true) && !is_dir(dirname($abs))) {
                throw new \RuntimeException('No se pudo preparar la carpeta de evidencias.');
            }
            if (!move_uploaded_file($zip['tmp_name'], $abs)) {
                throw new \RuntimeException('No se pudo guardar la carpeta de evidencias.');
            }
            $nuevo = ['archivo' => $rel, 'nombre' => mb_substr(basename((string) $zip['name']), 0, 200), 'bytes' => (int) $zip['size'], 'sha256' => (string) hash_file('sha256', $abs)];
        }
        $a = $nuevo ?? ['archivo' => (string) ($antes['archivo'] ?? ''), 'nombre' => (string) ($antes['nombre'] ?? ''), 'bytes' => (int) ($antes['bytes'] ?? 0), 'sha256' => (string) ($antes['sha256'] ?? '')];
        if ($a['archivo'] === '' && $enlace === '' && !$papel) {
            if ($nuevo) {
                @unlink(Acuerdos::storage() . '/' . $nuevo['archivo']);
            }
            throw new InvalidArgumentException('Sube la carpeta ZIP, pega un enlace o marca que las evidencias están en papel.');
        }
        Database::ejecutar('INSERT INTO cls_evidencias (grupo_id, archivo, nombre, bytes, sha256, enlace, en_papel, descripcion_papel, actualizado_por) VALUES (?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE archivo = VALUES(archivo), nombre = VALUES(nombre), bytes = VALUES(bytes), sha256 = VALUES(sha256), enlace = VALUES(enlace),
              en_papel = VALUES(en_papel), descripcion_papel = VALUES(descripcion_papel), actualizado_por = VALUES(actualizado_por), actualizado_en = NOW()',
            [$g['id'], $a['archivo'], $a['nombre'], $a['bytes'], $a['sha256'], $enlace, $papel ? 1 : 0, $papel ? $descripcion : '', Auth::id()]);
        if ($nuevo && $antes && $antes['archivo'] !== '') {
            @unlink(Acuerdos::storage() . '/' . $antes['archivo']);
        }
    }

    /** Quita la carpeta ZIP (el enlace y el aviso de papel se conservan). */
    public static function quitarArchivo(array $g): void
    {
        $e = self::de((int) $g['id']);
        if ($e && $e['archivo'] !== '') {
            @unlink(Acuerdos::storage() . '/' . $e['archivo']);
            Database::ejecutar("UPDATE cls_evidencias SET archivo = '', nombre = '', bytes = 0, sha256 = '', actualizado_por = ?, actualizado_en = NOW() WHERE grupo_id = ?", [Auth::id(), $g['id']]);
        }
    }

    /** Ruta absoluta de la carpeta ZIP, si existe. */
    public static function ruta(?array $e): ?string
    {
        $f = $e && $e['archivo'] !== '' ? Acuerdos::storage() . '/' . $e['archivo'] : null;
        return $f !== null && is_file($f) ? $f : null;
    }
}

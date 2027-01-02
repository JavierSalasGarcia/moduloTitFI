<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\App;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Identidad;

/**
 * Personas sin cuenta en Traza FI que reciben un oficio (docs/OFICIOS.md, «Personas externas»): su enlace personal para descargarlo y su lugar en el
 * catálogo de destinatarios, para reconocerlas la próxima vez. No se les crea cuenta.
 *
 * El enlace no caduca: vale hasta que alguien lo anule o el oficio deje de tener esa versión firmada. En la base solo queda la huella del token.
 */
final class Externos
{
    public static function tieneCuenta(string $correo): bool
    {
        return Identidad::resolver($correo)['usuario_id'] !== null;
    }

    /** Solo a quien puede registrarse con su correo institucional se le invita a hacerlo. */
    public static function puedeRegistrarse(string $correo): bool
    {
        return (bool) preg_match('/@(?:[a-z0-9-]+\.)*uaemex\.mx$/i', $correo);
    }

    // ------------------------------------------------------------------ enlace

    /** @return array{0:int,1:string} id y dirección completa; solo se puede conocer ahora */
    public static function crearEnlace(int $oficioId, string $version, string $clave, string $nombre): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $id = Database::ejecutar('INSERT INTO ofs_enlaces (oficio_id, version, clave, nombre, token_hash, creado_por) VALUES (?, ?, ?, ?, ?, ?)',
            [$oficioId, $version, $clave, mb_substr($nombre, 0, 160), hash('sha256', $token), OficiosSub::actorId() ?: null]);
        return [(int) $id, rtrim((string) App::config('app.url_publica', ''), '/') . '/oficios/entrega/' . $token];
    }

    /** El correo no salió: nadie conoce ese enlace. */
    public static function descartar(int $enlaceId): void
    {
        Database::ejecutar('DELETE FROM ofs_enlaces WHERE id = ? AND descargas = 0', [$enlaceId]);
    }

    /** @return array{estado:string,enlace:?array,oficio:?array} estado: vigente | anulado | otra_version | no_existe */
    public static function porToken(string $token): array
    {
        $e = preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) ? Database::una('SELECT * FROM ofs_enlaces WHERE token_hash = ?', [hash('sha256', $token)]) : null;
        $o = $e ? OficiosSub::obtener((int) $e['oficio_id']) : null;
        if (!$e || !$o) {
            return ['estado' => 'no_existe', 'enlace' => null, 'oficio' => null];
        }
        $vigente = $o['estado'] === 'firmado' && $o['pdf_firmado'] && hash_equals((string) $e['version'], substr((string) $o['sha256'], 0, 16));
        return ['estado' => $e['anulado_en'] !== null ? 'anulado' : ($vigente ? 'vigente' : 'otra_version'), 'enlace' => $e, 'oficio' => $o];
    }

    public static function contarDescarga(array $e): void
    {
        Database::ejecutar('UPDATE ofs_enlaces SET descargas = descargas + 1, primera_descarga = COALESCE(primera_descarga, NOW()), ultima_descarga = NOW() WHERE id = ?', [(int) $e['id']]);
        if ((int) $e['descargas'] === 0) {
            Database::ejecutar("INSERT INTO ofs_historial (oficio_id, accion, usuario_id, nota) VALUES (?, 'descarga_externa', NULL, ?)", [(int) $e['oficio_id'], 'Desde el enlace de ' . $e['nombre']]);
        }
    }

    /** Anula todos los enlaces que se le mandaron a esa persona para este oficio. */
    public static function anular(int $oficioId, string $clave): int
    {
        $n = (int) Database::valor('SELECT COUNT(*) FROM ofs_enlaces WHERE oficio_id = ? AND clave = ? AND anulado_en IS NULL', [$oficioId, $clave]);
        if ($n) {
            Database::ejecutar('UPDATE ofs_enlaces SET anulado_en = NOW() WHERE oficio_id = ? AND clave = ? AND anulado_en IS NULL', [$oficioId, $clave]);
        }
        return $n;
    }

    // ------------------------------------------------------------------ catálogo

    /** Guarda (o corrige) el correo de una persona sin cuenta ni registro en el directorio. */
    public static function guardar(string $nombre, string $correo): void
    {
        $yo = Identidad::resolver($correo);
        if ($yo['usuario_id'] || $yo['profesor_id']) {
            return;
        }
        $d = Destinatarios::crear($nombre, '', '', null, null, $correo);
        Database::ejecutar('UPDATE ofs_destinatarios SET correo_cifrado = ?, correo_huella = ? WHERE id = ? AND usuario_id IS NULL AND profesor_id IS NULL AND (correo_huella IS NULL OR correo_huella <> ?)',
            [Cifrado::cifrar(Identidad::normalizar($correo), 'ofs_destinatarios.correo_cifrado'), Destinatarios::huellaCorreo($correo), $d['id'], Destinatarios::huellaCorreo($correo)]);
    }

    /** @return array<int,array{nombre:string,correo:string}> */
    public static function catalogo(): array
    {
        $r = [];
        foreach (Database::todas("SELECT nombre, correo_cifrado FROM ofs_destinatarios WHERE activo = 1 AND tipo = 'persona' AND usuario_id IS NULL AND profesor_id IS NULL AND correo_cifrado IS NOT NULL ORDER BY id") as $f) {
            $c = (string) Cifrado::descifrar((string) $f['correo_cifrado'], 'ofs_destinatarios.correo_cifrado');
            if ($c !== '') {
                $r[] = ['nombre' => (string) $f['nombre'], 'correo' => $c];
            }
        }
        return $r;
    }
}

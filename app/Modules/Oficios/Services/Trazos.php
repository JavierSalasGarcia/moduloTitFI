<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Cifrado;
use App\Core\Database;
use RuntimeException;

/**
 * Relevo celular → computadora del garabato. La computadora pide un enlace de un solo uso (10 min) que se muestra como QR; el celular
 * abre esa página sin sesión, dibuja y envía el trazo; la computadora lo recibe, lo muestra y solo la sesión del titular puede
 * confirmarlo para estamparlo. El enlace se guarda como huella SHA-256 y el trazo, cifrado, se borra al usarse o al vencer.
 */
final class Trazos
{
    private const VIDA_ENLACE = 600;     // s para dibujar en el celular
    private const VIDA_TRAZO = 1800;     // s que el trazo recibido espera confirmación

    /** @return array{id:int,token:string} */
    public static function crear(int $oficioId, int $usuarioId): array
    {
        self::depurar();
        Database::ejecutar('DELETE FROM ofs_trazos WHERE oficio_id = ? AND usuario_id = ?', [$oficioId, $usuarioId]);
        $token = bin2hex(random_bytes(24));
        $id = Database::ejecutar(
            'INSERT INTO ofs_trazos (oficio_id, usuario_id, token_hash, vence_en) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . self::VIDA_ENLACE . ' SECOND))',
            [$oficioId, $usuarioId, hash('sha256', $token)]
        );
        return ['id' => (int) $id, 'token' => $token];
    }

    /** Fila vigente del enlace (aún sin trazo) o null. */
    public static function porToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        return Database::una(
            'SELECT t.id, t.oficio_id, o.numero_texto FROM ofs_trazos t JOIN ofs_oficios o ON o.id = t.oficio_id
              WHERE t.token_hash = ? AND t.trazo IS NULL AND t.vence_en > NOW() AND o.estado = \'en_firma\'',
            [hash('sha256', $token)]
        );
    }

    /** Guarda el trazo recibido del celular (una sola vez por enlace). */
    public static function recibir(string $token, string $dataUrl): void
    {
        $t = self::porToken($token);
        if (!$t) {
            throw new RuntimeException('El enlace ya se usó o venció. Pide uno nuevo en la computadora.');
        }
        $png = self::png($dataUrl);
        $limpio = FirmaAutografa::limpiarTrazo($png);
        Database::ejecutar(
            'UPDATE ofs_trazos SET trazo = ?, recibido_en = NOW(), vence_en = DATE_ADD(NOW(), INTERVAL ' . self::VIDA_TRAZO . ' SECOND) WHERE id = ? AND trazo IS NULL',
            [Cifrado::cifrar(base64_encode($limpio), 'ofs_trazos.trazo'), (int) $t['id']]
        );
    }

    /** PNG recibido para (id, oficio, usuario) sin consumirlo; null si aún no llega. */
    public static function ver(int $id, int $oficioId, int $usuarioId): ?string
    {
        $v = Database::valor(
            'SELECT trazo FROM ofs_trazos WHERE id = ? AND oficio_id = ? AND usuario_id = ? AND vence_en > NOW()',
            [$id, $oficioId, $usuarioId]
        );
        if ($v === false || $v === null || $v === '') {
            return null;
        }
        $png = base64_decode((string) Cifrado::descifrar((string) $v, 'ofs_trazos.trazo'), true);
        return $png === false ? null : $png;
    }

    /** Entrega el PNG y lo borra (un trazo se estampa una sola vez). */
    public static function consumir(int $id, int $oficioId, int $usuarioId): ?string
    {
        $png = self::ver($id, $oficioId, $usuarioId);
        if ($png !== null) {
            Database::ejecutar('DELETE FROM ofs_trazos WHERE id = ?', [$id]);
        }
        return $png;
    }

    /** Garabato de la primera de dos firmas: espera cifrado a que firme la segunda persona (Firmas::primera). */
    public static function guardarFirma(int $oficioId, int $usuarioId, string $png): void
    {
        self::borrarFirmas($oficioId);
        Database::ejecutar(
            'INSERT INTO ofs_trazos (oficio_id, usuario_id, token_hash, trazo, recibido_en, vence_en) VALUES (?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 5 YEAR))',
            [$oficioId, $usuarioId, hash('sha256', random_bytes(24)), Cifrado::cifrar(base64_encode($png), 'ofs_trazos.trazo')]
        );
    }

    public static function firmaGuardada(int $oficioId, int $usuarioId): ?string
    {
        $id = Database::valor('SELECT id FROM ofs_trazos WHERE oficio_id = ? AND usuario_id = ? AND trazo IS NOT NULL ORDER BY id DESC LIMIT 1', [$oficioId, $usuarioId]);
        return $id ? self::ver((int) $id, $oficioId, $usuarioId) : null;
    }

    public static function borrarFirmas(int $oficioId): void
    {
        Database::ejecutar('DELETE FROM ofs_trazos WHERE oficio_id = ?', [$oficioId]);
    }

    public static function depurar(): void
    {
        Database::ejecutar('DELETE FROM ofs_trazos WHERE vence_en < NOW()');
    }

    /** Extrae los bytes PNG de un «data:image/png;base64,…» (o de base64 a secas). */
    public static function png(string $dataUrl): string
    {
        $b64 = preg_replace('#^data:image/png;base64,#', '', trim($dataUrl)) ?? '';
        $bytes = strlen($b64) <= 2_000_000 ? base64_decode($b64, true) : false;
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('El trazo no es válido.');
        }
        return $bytes;
    }
}

<?php
declare(strict_types=1);

namespace App\Core;


/**
 * Garabato guardado para reutilizarlo en las firmas autógrafas (docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md).
 * Lo puede guardar toda persona con cuenta (decisión del Subdirector Académico, 2026-12-21). Cuando la administración firma
 * por ausencia con «Entrar como…» se ofrece el garabato guardado de esa persona (si no tiene, se dibuja); el punto antes del
 * nombre y `firma_ausencias` siguen distinguiendo esa firma.
 * Quien firma por enlace sin cuenta lo dibuja cada vez. Se guarda cifrado; solo su dueño lo lee.
 */
final class GarabatoGuardado
{
    private const MAX_BYTES = 1500000;

    public static function permitido(?array $usuario = null): bool
    {
        $usuario ??= Auth::usuario();
        if (!$usuario) {
            return false;
        }
        return (int) ($usuario['id'] ?? 0) > 0;
    }

    /** Garabato guardado como «data:image/png;base64,…», o null. */
    public static function obtener(int $usuarioId): ?string
    {
        $v = Database::valor('SELECT png FROM usuario_garabatos WHERE usuario_id = ?', [$usuarioId]);
        if (!$v) {
            return null;
        }
        try {
            $b64 = Cifrado::descifrar((string) $v, 'usuario_garabatos.png#' . $usuarioId);
        } catch (\Throwable) {
            return null;
        }
        return $b64 ? 'data:image/png;base64,' . $b64 : null;
    }

    public static function existe(int $usuarioId): bool
    {
        return (bool) Database::valor('SELECT 1 FROM usuario_garabatos WHERE usuario_id = ?', [$usuarioId]);
    }

    /** @throws \InvalidArgumentException si no es un PNG razonable */
    public static function guardar(int $usuarioId, string $dataUrl): void
    {
        if (!str_starts_with($dataUrl, 'data:image/png;base64,')) {
            throw new \InvalidArgumentException('El garabato no es válido.');
        }
        $bin = base64_decode(substr($dataUrl, 22), true);
        if ($bin === false || strlen($bin) > self::MAX_BYTES || strncmp($bin, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            throw new \InvalidArgumentException('El garabato no es válido o es demasiado grande.');
        }
        $info = @getimagesizefromstring($bin);
        if (!$info || $info[0] < 40 || $info[1] < 20 || $info[0] > 4000 || $info[1] > 2000) {
            throw new \InvalidArgumentException('El garabato no es válido.');
        }
        Database::ejecutar(
            'INSERT INTO usuario_garabatos (usuario_id, png) VALUES (?, ?) ON DUPLICATE KEY UPDATE png = VALUES(png)',
            [$usuarioId, Cifrado::cifrar(base64_encode($bin), 'usuario_garabatos.png#' . $usuarioId)]
        );
    }

    public static function quitar(int $usuarioId): void
    {
        Database::ejecutar('DELETE FROM usuario_garabatos WHERE usuario_id = ?', [$usuarioId]);
    }
}

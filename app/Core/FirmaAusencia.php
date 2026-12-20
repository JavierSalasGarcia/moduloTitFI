<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Firma por ausencia: la administración, con «Entrar como…», firma o acusa en nombre de otra persona (docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md).
 * En el documento solo cambia un punto antes del nombre de quien firma; en la base queda quién lo hizo realmente (`firma_ausencias`).
 */
final class FirmaAusencia
{
    /** ¿La firma de $firmanteId la está haciendo la administración desde su cuenta? Falso en firmas automáticas o de otra persona. */
    public static function activa(?int $firmanteId): bool
    {
        return (int) $firmanteId > 0 && isset($_SESSION['impersonador']['id']) && (int) Auth::id() === (int) $firmanteId;
    }

    /** Nombre como va en el documento: con un punto antes si se firma por ausencia. */
    public static function nombre(string $nombre, ?int $firmanteId): string
    {
        return self::activa($firmanteId) ? self::conPunto($nombre) : $nombre;
    }

    public static function conPunto(string $nombre): string
    {
        return $nombre === '' || $nombre[0] === '.' ? $nombre : '.' . $nombre;
    }

    /** Nota de quién firmó realmente. No hace nada si la persona firma con su propia sesión. */
    public static function registrar(string $contexto, int $registroId, ?int $firmanteId, string $sha256 = ''): void
    {
        if (!self::activa($firmanteId)) {
            return;
        }
        $admin = (int) $_SESSION['impersonador']['id'];
        Database::ejecutar(
            'INSERT INTO firma_ausencias (contexto, registro_id, titular_id, admin_id, sha256) VALUES (?, ?, ?, ?, ?)',
            [$contexto, $registroId, (int) $firmanteId, $admin, $sha256 !== '' ? $sha256 : null]
        );
        Audit::record('firma::por_ausencia', 'correcto', $contexto . ' #' . $registroId);
    }

    /** ¿Se firmó por ausencia? Para documentos que se vuelven a generar; $desde descarta firmas de una vuelta anterior. */
    public static function hubo(string $contexto, int $registroId, ?string $desde = null): bool
    {
        return (bool) Database::valor(
            'SELECT 1 FROM firma_ausencias WHERE contexto = ? AND registro_id = ? AND creado_en >= ? LIMIT 1',
            [$contexto, $registroId, $desde ?: '2000-01-01 00:00:00']
        );
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * «Dispositivo conocido»: tras entrar correctamente, el navegador guarda una cookie firmada para esa cuenta.
 * Sirve solo para los topes de intentos: desde un dispositivo conocido no cuenta el tope general de la cuenta,
 * así que otra persona no puede bloquear al dueño probando contraseñas. No inicia sesión ni omite ningún factor.
 * La firma usa el hash de la contraseña como llave: al cambiarla, las cookies anteriores dejan de valer.
 */
final class DispositivoConocido
{
    private const DURACION = 180 * 86400;

    private static function nombre(int $usuarioId): string
    {
        return 'trazafi_disp_' . substr(hash('sha256', 'dispositivo|' . $usuarioId), 0, 12);
    }

    private static function firma(int $usuarioId, string $dato, string $passwordHash): string
    {
        return hash_hmac('sha256', 'dispositivo|' . APP_RAIZ . '|' . $usuarioId . '|' . $dato, $passwordHash);
    }

    /** Identificador del dispositivo si la cookie es válida para esa cuenta; null si no lo es. */
    public static function identificar(int $usuarioId, string $passwordHash): ?string
    {
        $partes = explode('.', (string) ($_COOKIE[self::nombre($usuarioId)] ?? ''));
        if (count($partes) !== 3 || $passwordHash === '') {
            return null;
        }
        [$vence, $aleatorio, $firma] = $partes;
        if (!ctype_digit($vence) || (int) $vence < time()
            || !hash_equals(self::firma($usuarioId, $vence . '.' . $aleatorio, $passwordHash), $firma)) {
            return null;
        }
        return $usuarioId . ':' . $aleatorio;
    }

    /** Se llama cuando la persona demostró ser la dueña: ingreso completo o contraseña restablecida. */
    public static function recordar(int $usuarioId): void
    {
        if (headers_sent()) {
            return;
        }
        $hash = (string) AccessControl::internal(fn () => Database::valor('SELECT password_hash FROM usuarios WHERE id = ?', [$usuarioId]));
        if ($hash === '') {
            return;
        }
        $anterior = self::identificar($usuarioId, $hash);
        $aleatorio = $anterior !== null ? explode(':', $anterior)[1] : bin2hex(random_bytes(12));
        $vence = time() + self::DURACION;
        $dato = $vence . '.' . $aleatorio;
        $parametros = session_get_cookie_params();
        setcookie(self::nombre($usuarioId), $dato . '.' . self::firma($usuarioId, $dato, $hash), [
            'expires' => $vence,
            'path' => $parametros['path'] ?: '/',
            'secure' => (bool) ($parametros['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

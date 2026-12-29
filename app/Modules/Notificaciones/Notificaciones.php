<?php
declare(strict_types=1);

namespace App\Modules\Notificaciones;

use App\Core\Database;
use Throwable;

/**
 * Bandeja única de notificaciones de la plataforma: todo aviso dirigido a una persona (por su correo) llega aquí;
 * el correo electrónico solo la alerta y la trae de vuelta a esta bandeja.
 */
final class Notificaciones
{
    /** @param bool $correo además un correo, cuando a la persona le toca hacer algo y nadie más se lo manda (App\Core\CorreoAviso) */
    public static function crear(string $email, string $titulo, string $cuerpo, ?string $enlace = null, string $origen = 'plataforma', ?int $tramiteId = null, bool $correo = false): int
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 0;
        }
        try {
            $id = Database::ejecutar(
                'INSERT INTO notificaciones (email, titulo, cuerpo, enlace, origen, tramite_id) VALUES (?, ?, ?, ?, ?, ?)',
                [$email, mb_substr($titulo, 0, 200), mb_substr($cuerpo, 0, 20000), $enlace !== null ? mb_substr($enlace, 0, 500) : null, mb_substr($origen, 0, 40), $tramiteId]
            );
            // También al teléfono o computadora donde la persona activó las notificaciones push.
            Push::aCorreo($email, $titulo, $cuerpo, 'notificaciones/' . $id);
            if ($correo) {
                \App\Core\CorreoAviso::encolar($id);   // con tope diario
            }
            return $id;
        } catch (Throwable $e) {
            error_log('Notificaciones: no se registró: ' . $e->getMessage());
            return 0;
        }
    }

    /** Correos (uno o varios: la persona puede haber cambiado de dominio) normalizados y sin repetir. @return string[] */
    private static function correos(string|array $email): array
    {
        return array_values(array_unique(array_filter(array_map(static fn($e): string => strtolower(trim((string) $e)), (array) $email))));
    }

    public static function de(string|array $email, int $limite = 300): array
    {
        $c = self::correos($email);
        return $c ? Database::todas('SELECT * FROM notificaciones WHERE email IN (' . implode(',', array_fill(0, count($c), '?')) . ') ORDER BY id DESC LIMIT ' . max(1, $limite), $c) : [];
    }

    public static function una(int $id): ?array
    {
        return Database::una('SELECT * FROM notificaciones WHERE id = ?', [$id]);
    }

    public static function noLeidas(string|array $email): int
    {
        try {
            $c = self::correos($email);
            return $c ? (int) Database::valor('SELECT COUNT(*) FROM notificaciones WHERE email IN (' . implode(',', array_fill(0, count($c), '?')) . ') AND leida_en IS NULL', $c) : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    public static function marcarLeida(int $id): void
    {
        Database::ejecutar('UPDATE notificaciones SET leida_en = NOW() WHERE id = ? AND leida_en IS NULL', [$id]);
    }

    /** Quien abre la página a la que lleva una notificación ya la vio, aunque haya llegado por otro camino: deja de contar como sin leer. */
    public static function marcarVista(string|array $email, string $ruta): void
    {
        $c = self::correos($email);
        $ruta = trim($ruta, '/');
        if (!$c || $ruta === '') {
            return;
        }
        try {
            // Interna: sin correo verificado la base no admite escrituras y la página (también la de verificar el correo) respondería 403.
            \App\Core\AccessControl::internal(static fn() => Database::ejecutar('UPDATE notificaciones SET leida_en = NOW() WHERE email IN (' . implode(',', array_fill(0, count($c), '?')) . ") AND leida_en IS NULL
                AND SUBSTRING_INDEX(SUBSTRING_INDEX(enlace, '#', 1), '?', 1) IN (?, ?, ?)", [...$c, $ruta, '/' . $ruta, 'https://fingenieria.mx/' . $ruta]));
        } catch (Throwable $e) {
            error_log('Notificaciones, vista: ' . $e->getMessage());
        }
    }

    public static function marcarTodas(string|array $email): void
    {
        $c = self::correos($email);
        if ($c) {
            Database::ejecutar('UPDATE notificaciones SET leida_en = NOW() WHERE email IN (' . implode(',', array_fill(0, count($c), '?')) . ') AND leida_en IS NULL', $c);
        }
    }
}

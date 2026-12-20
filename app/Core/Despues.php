<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Trabajo que no tiene que hacer esperar a quien publica: se ejecuta después de enviarle la respuesta (LiteSpeed o
 * FastCGI cierran la conexión y el proceso sigue). Las tareas que se agreguen mientras corren las demás también se
 * ejecutan. Al terminar se guarda la auditoría que hayan generado.
 */
final class Despues
{
    /** @var callable[] */
    private static array $tareas = [];
    private static bool $programado = false;

    public static function agregar(callable $tarea): void
    {
        self::$tareas[] = $tarea;
        if (!self::$programado) {
            self::$programado = true;
            register_shutdown_function([self::class, 'ejecutar']);
        }
    }

    public static function ejecutar(): void
    {
        if (!self::$tareas) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        ignore_user_abort(true);
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        @set_time_limit(150);
        while ($tarea = array_shift(self::$tareas)) {
            try {
                $tarea();
            } catch (\Throwable $e) {
                error_log('Tarea en segundo plano: ' . $e->getMessage());
            }
        }
        Audit::flush();
    }
}

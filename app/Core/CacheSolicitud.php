<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Resultados de consultas que se repiten muchas veces en una misma petición (quién ocupa un puesto, quién coordina una
 * licenciatura, si alguien tiene una concesión): se consultan una vez y se reutilizan hasta que termina la petición.
 *
 * No guarda nada entre peticiones. Cualquier escritura en la base (INSERT, UPDATE, DELETE…), un commit o un rollback lo
 * vacía, así que después de asignar un puesto o una concesión la siguiente lectura ya ve el cambio (GuardPDO y
 * GuardStatement llaman a limpiar()). La clave incluye si la consulta corre como operación interna de la plataforma.
 */
final class CacheSolicitud
{
    /** @var array<string,mixed> */
    private static array $datos = [];

    public static function recordar(string $clave, callable $calcular): mixed
    {
        $clave .= AccessControl::isInternal() ? '|i' : '|s';
        if (array_key_exists($clave, self::$datos)) {
            return self::$datos[$clave];
        }
        return self::$datos[$clave] = $calcular();
    }

    public static function limpiar(): void
    {
        self::$datos = [];
    }

    /** Vacía si la sentencia escribe (todo lo que no sea una lectura). */
    public static function trasSentencia(string $sql): void
    {
        if (self::$datos && !preg_match('/^\s*\(?\s*(SELECT|SHOW|EXPLAIN|DESCRIBE|DESC|WITH)\b/i', $sql)) {
            self::$datos = [];
        }
    }
}

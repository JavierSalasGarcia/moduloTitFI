<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Core\{AccessControl, App, Database};

/**
 * Llaves del servidor MCP (docs/MCP.md). Viven en `oficios_api_tokens` con nombre «MCP»: en la base solo queda su
 * huella SHA-256, tienen vigencia y se revocan. Una llave actúa como su dueño (mismos roles y concesiones) sin segundo
 * factor, por eso solo se emiten para las cuentas de `mcp.cuentas` (config), del ajuste `mcp_cuentas` o con solicitud aprobada (Solicitudes).
 */
final class Llaves
{
    public const NOMBRE = 'MCP';

    /** Crea una llave y la devuelve una sola vez. Uso: subir.py php -e "return App\Modules\Mcp\Llaves::crear(<id>);" */
    public static function crear(int $usuarioId, int $dias = 90): array
    {
        $u = Database::una('SELECT id, email FROM usuarios WHERE id = ? AND activo = 1', [$usuarioId]);
        if (!$u) {
            throw new \InvalidArgumentException('La cuenta no existe o no está activa.');
        }
        if (!self::permitida((string) $u['email'])) {
            throw new \InvalidArgumentException('Esa cuenta no está autorizada para usar el MCP (mcp.cuentas, ajuste mcp_cuentas o solicitud aprobada).');
        }
        $dias = max(1, min(365, $dias));
        $llave = 'mcp_' . bin2hex(random_bytes(24));
        AccessControl::internal(fn () => Database::ejecutar(
            'INSERT INTO oficios_api_tokens (usuario_id, nombre, token_hash, vence_en) VALUES (?,?,?, CURDATE() + INTERVAL ? DAY)',
            [(int) $u['id'], self::NOMBRE, hash('sha256', $llave), $dias]
        ));
        self::auditar((int) $u['id'], (string) $u['email'], 'mcp_llave_creada', 'Vigencia: ' . $dias . ' días');
        return ['llave' => $llave, 'cuenta' => $u['email'], 'dias' => $dias,
            'url' => rtrim((string) App::config('app.url_publica', ''), '/') . '/mcp'];
    }

    /** Llave nueva de la persona; las que tenía dejan de servir en la misma operación. */
    public static function reemplazar(int $usuarioId, int $dias): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::una('SELECT id FROM usuarios WHERE id = ? FOR UPDATE', [$usuarioId]);
            self::revocarDe($usuarioId);
            $nueva = self::crear($usuarioId, $dias);
            $pdo->commit();
            return $nueva;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function revocarDe(int $usuarioId): void
    {
        AccessControl::internal(fn () => Database::ejecutar(
            'UPDATE oficios_api_tokens SET revocado_en = NOW() WHERE usuario_id = ? AND nombre = ? AND revocado_en IS NULL', [$usuarioId, self::NOMBRE]
        ));
    }

    /** La llave que hoy sirve a esa persona, sin su valor. */
    public static function vigenteDe(int $usuarioId): ?array
    {
        return Database::una('SELECT id, creado_en, vence_en, ultimo_uso, vence_en < CURDATE() AS vencida FROM oficios_api_tokens WHERE usuario_id = ? AND nombre = ? AND revocado_en IS NULL ORDER BY id DESC LIMIT 1',
            [$usuarioId, self::NOMBRE]);
    }

    /** Llaves vigentes o revocadas (sin su valor, que no se guarda). */
    public static function listar(): array
    {
        return Database::todas(
            'SELECT t.id, u.nombre, u.email, t.creado_en, t.vence_en, t.ultimo_uso, t.revocado_en FROM oficios_api_tokens t
               JOIN usuarios u ON u.id = t.usuario_id WHERE t.nombre = ? ORDER BY t.id DESC', [self::NOMBRE]
        );
    }

    public static function revocar(int $id): void
    {
        AccessControl::internal(fn () => Database::ejecutar(
            'UPDATE oficios_api_tokens SET revocado_en = NOW() WHERE id = ? AND nombre = ? AND revocado_en IS NULL', [$id, self::NOMBRE]
        ));
    }

    /** Cuentas activas autorizadas para tener llave. @return list<array{id:int,nombre:string,email:string}> */
    public static function cuentas(): array
    {
        $lista = array_values(array_unique(self::autorizados()));
        return $lista ? Database::todas('SELECT id, nombre, email FROM usuarios WHERE activo = 1 AND LOWER(email) IN (' . implode(',', array_fill(0, count($lista), '?')) . ') ORDER BY nombre', $lista) : [];
    }

    public static function permitida(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || in_array($email, self::autorizados(), true)) {
            return $email !== '';
        }
        try {
            return Database::valor('SELECT s.estado FROM mcp_solicitudes s JOIN usuarios u ON u.id = s.usuario_id WHERE LOWER(u.email) = ? ORDER BY s.id DESC LIMIT 1', [$email]) === 'aprobada';
        } catch (\Throwable) {      // la tabla aún no existe
            return false;
        }
    }

    /** Correos de `mcp.cuentas` (config) y del ajuste `mcp_cuentas`. @return list<string> */
    private static function autorizados(): array
    {
        $lista = array_map('strtolower', (array) App::config('mcp.cuentas', []));
        try {
            $extra = (string) Database::valor('SELECT valor FROM ajustes WHERE clave = ?', ['mcp_cuentas']);
        } catch (\Throwable) {
            $extra = '';
        }
        foreach (explode(',', $extra) as $e) {
            if (trim($e) !== '') {
                $lista[] = strtolower(trim($e));
            }
        }
        return $lista;
    }

    /** @return array{token_id:int,id:int,email:string,huella:string}|null */
    public static function autenticar(string $llave): ?array
    {
        if (!preg_match('/^mcp_[0-9a-f]{48}$/D', $llave)) {
            return null;
        }
        $huella = hash('sha256', $llave);
        $u = Database::una(
            'SELECT t.id AS token_id, u.id, u.email FROM oficios_api_tokens t JOIN usuarios u ON u.id = t.usuario_id
              WHERE t.token_hash = ? AND t.nombre = ? AND t.revocado_en IS NULL AND t.vence_en >= CURDATE() AND u.activo = 1',
            [$huella, self::NOMBRE]
        );
        if (!$u || !self::permitida((string) $u['email'])) {
            return null;
        }
        AccessControl::internal(fn () => Database::ejecutar('UPDATE oficios_api_tokens SET ultimo_uso = NOW() WHERE id = ?', [$u['token_id']]));
        return ['token_id' => (int) $u['token_id'], 'id' => (int) $u['id'], 'email' => (string) $u['email'], 'huella' => $huella];
    }

    public static function auditar(int $id, string $email, string $accion, string $detalle): void
    {
        try {
            AccessControl::internal(fn () => Database::ejecutar(
                'INSERT INTO auditoria_acciones (actor_id,actor_email,usuario_id,usuario_email,accion,resultado,detalle,creado_en) VALUES (?,?,?,?,?,?,?,NOW())',
                [$id, $email, $id, $email, mb_substr($accion, 0, 180), 'correcto', mb_substr($detalle, 0, 500)]
            ));
        } catch (\Throwable) {
        }
    }
}

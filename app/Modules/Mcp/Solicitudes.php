<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Core\{AccessControl, Audit, Auth, Database};
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Titulacion\Services\Autoridades;
use InvalidArgumentException;

/**
 * Permiso para tener llave MCP (docs/MCP.md, «Llaves»): la persona lo solicita en Herramientas, la administración o la Subdirección Académica
 * lo aprueba o lo niega, y la llave la genera ella misma. Manda la última solicitud de cada persona.
 */
final class Solicitudes
{
    private const ROLES = ['admin', 'titular', 'operativo', 'coordinador', 'profesor', 'bibliotecario', 'alumno'];

    /** Papeles que pueden solicitarla: ajuste `mcp_roles_solicitud` (separados por coma); sin él, todos. @return list<string> */
    public static function roles(): array
    {
        $v = Database::valor('SELECT valor FROM ajustes WHERE clave = ?', ['mcp_roles_solicitud']);
        return $v === null || $v === false ? self::ROLES : array_values(array_intersect(self::ROLES, array_map('trim', explode(',', strtolower((string) $v)))));
    }

    /** ¿La persona de la sesión ve «Llave MCP»? Nunca al entrar como otra persona, con el correo sin verificar ni con cuenta de egresado. */
    public static function disponible(): bool
    {
        $u = Auth::usuario();
        if (!$u || isset($_SESSION['impersonador']) || !empty($u['egresado_externo']) || AccessControl::pending()) {
            return false;
        }
        return Llaves::permitida((string) $u['email']) || (bool) array_intersect(Auth::roles(), self::roles());
    }

    public static function puedeResolver(): bool
    {
        $u = Auth::usuario();
        return $u && !isset($_SESSION['impersonador']) && (Auth::tieneRol('admin') || Autoridades::esSubdirector((string) $u['email'], (int) $u['id']));
    }

    public static function ultima(int $usuarioId): ?array
    {
        return Database::una('SELECT * FROM mcp_solicitudes WHERE usuario_id = ? ORDER BY id DESC LIMIT 1', [$usuarioId]);
    }

    /** @return array<int,array> pendientes primero */
    public static function listar(): array
    {
        return Database::todas("SELECT s.*, u.nombre, u.email, u.rol, u.activo, p.siglas AS programa, d.nombre AS area, r.nombre AS resolvio FROM mcp_solicitudes s JOIN usuarios u ON u.id = s.usuario_id
            LEFT JOIN programas p ON p.id = u.programa_id LEFT JOIN departamentos d ON d.id = u.departamento_id LEFT JOIN usuarios r ON r.id = s.resuelto_por
            WHERE s.id = (SELECT MAX(x.id) FROM mcp_solicitudes x WHERE x.usuario_id = s.usuario_id) ORDER BY s.estado = 'pendiente' DESC, s.id DESC LIMIT 300");
    }

    public static function solicitar(string $motivo): void
    {
        $id = (int) Auth::id();
        $motivo = mb_substr(trim(preg_replace('/\s+/u', ' ', $motivo) ?? ''), 0, 400);
        if (mb_strlen($motivo) < 10) {
            throw new InvalidArgumentException('Escribe en una frase para qué la usarás.');
        }
        if (AccessControl::limited('mcp_solicitud:' . $id, 5, 86400)) {
            throw new InvalidArgumentException('Ya enviaste varias solicitudes hoy. Intenta mañana.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::una('SELECT id FROM usuarios WHERE id = ? FOR UPDATE', [$id]);      // dos envíos a la vez no crean dos solicitudes
            $u = self::ultima($id);
            if (($u && $u['estado'] === 'pendiente') || Llaves::permitida((string) Auth::usuario()['email'])) {
                throw new InvalidArgumentException($u && $u['estado'] === 'pendiente' ? 'Tu solicitud ya está en revisión.' : 'Ya puedes generar tu llave.');
            }
            Database::ejecutar('INSERT INTO mcp_solicitudes (usuario_id, motivo) VALUES (?, ?)', [$id, $motivo]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        Audit::record('mcp::solicitud', 'correcto');
        foreach (self::quienesResuelven() as $correo) {
            Notificaciones::crear($correo, 'Solicitud de llave MCP', Auth::usuario()['nombre'] . ' solicita una llave MCP para usar Traza FI con un asistente. Motivo: ' . $motivo, 'seguridad/llaves-mcp', 'mcp', null, true);
        }
    }

    /** @return list<string> correos de la administración y de quien ocupa la Subdirección Académica */
    private static function quienesResuelven(): array
    {
        $r = array_column(Database::todas("SELECT DISTINCT u.email FROM usuarios u LEFT JOIN usuario_roles x ON x.usuario_id = u.id AND x.rol = 'admin' WHERE u.activo = 1 AND (u.rol = 'admin' OR x.id IS NOT NULL)"), 'email');
        $r[] = (string) (Autoridades::subdirector()['email'] ?? '');
        return array_values(array_unique(array_filter(array_map('strtolower', $r))));
    }

    public static function resolver(int $id, bool $aprobar, string $nota): void
    {
        $s = Database::una('SELECT s.id, s.usuario_id, u.email, u.activo FROM mcp_solicitudes s JOIN usuarios u ON u.id = s.usuario_id WHERE s.id = ?', [$id]);
        if (!$s || !$s['activo']) {
            throw new InvalidArgumentException('Esa solicitud ya no existe.');
        }
        $nota = mb_substr(trim($nota), 0, 400);
        $st = Database::pdo()->prepare("UPDATE mcp_solicitudes SET estado = ?, nota = ?, resuelto_por = ?, resuelto_en = NOW() WHERE id = ? AND estado = 'pendiente'");
        $st->execute([$aprobar ? 'aprobada' : 'negada', $nota !== '' ? $nota : null, Auth::id(), $id]);
        if (!$st->rowCount()) {
            throw new InvalidArgumentException('Alguien más ya respondió esa solicitud.');
        }
        Audit::record($aprobar ? 'mcp::solicitud_aprobada' : 'mcp::solicitud_negada', 'correcto', 'Cuenta ' . $s['usuario_id']);
        Notificaciones::crear((string) $s['email'], $aprobar ? 'Ya puedes generar tu llave MCP' : 'Tu solicitud de llave MCP no se aprobó',
            ($aprobar ? 'Entra a Herramientas, «Llave MCP», y genérala tú. Se muestra una sola vez.' : 'La solicitud se revisó y no se aprobó.') . ($nota !== '' ? ' Nota: ' . $nota : ''), 'seguridad/mi-llave-mcp', 'mcp');
    }

    /** Quita el permiso obtenido por solicitud; la persona tendría que volver a pedirla. */
    public static function retirar(int $usuarioId): bool
    {
        $st = Database::pdo()->prepare("UPDATE mcp_solicitudes SET estado = 'retirada', resuelto_por = ?, resuelto_en = NOW() WHERE usuario_id = ? AND estado = 'aprobada'");
        $st->execute([Auth::id(), $usuarioId]);
        return $st->rowCount() > 0;
    }

    /** Para la bandeja de Notificaciones de quien resuelve. */
    public static function pendientes(): array
    {
        if (!self::puedeResolver()) {
            return [];
        }
        return array_map(static fn(array $s): array => ['tipo' => 'Llave MCP', 'texto' => 'Responder la solicitud de ' . $s['nombre'], 'enlace' => 'seguridad/llaves-mcp', 'fecha' => $s['creado_en']],
            Database::todas("SELECT s.creado_en, u.nombre FROM mcp_solicitudes s JOIN usuarios u ON u.id = s.usuario_id AND u.activo = 1 WHERE s.estado = 'pendiente' ORDER BY s.id LIMIT 25"));
    }
}

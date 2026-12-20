<?php
declare(strict_types=1);

namespace App\Modules\Notificaciones;

use App\Core\AccessControl;
use App\Core\Auth;
use App\Core\Database;
use App\Core\WebPush;

/**
 * Suscripciones de notificaciones push por dispositivo y envío. Los envíos se acumulan y salen al terminar la petición
 * (ya enviada la página), para no hacer esperar a quien publica.
 */
final class Push
{
    private static array $cola = [];
    private static bool $programado = false;

    public static function guardar(int $usuarioId, string $endpoint, string $p256dh, string $auth, string $agente): void
    {
        Database::ejecutar('INSERT INTO push_suscripciones (usuario_id, endpoint, p256dh, auth, agente) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE usuario_id = VALUES(usuario_id), p256dh = VALUES(p256dh), auth = VALUES(auth), agente = VALUES(agente), fallos = 0',
            [$usuarioId, $endpoint, $p256dh, $auth, mb_substr($agente, 0, 200)]);
    }

    /** Con $usuarioId solo se quita la suscripción de esa cuenta; sin él, la que el servicio de push ya dio por muerta. */
    public static function quitar(string $endpoint, ?int $usuarioId = null): void
    {
        if ($usuarioId !== null) {
            Database::ejecutar('DELETE FROM push_suscripciones WHERE endpoint = ? AND usuario_id = ?', [$endpoint, $usuarioId]);
            return;
        }
        Database::ejecutar('DELETE FROM push_suscripciones WHERE endpoint = ?', [$endpoint]);
    }

    public static function dispositivos(int $usuarioId): int
    {
        try {
            return (int) Database::valor('SELECT COUNT(*) FROM push_suscripciones WHERE usuario_id = ?', [$usuarioId]);
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Encola una notificación para las personas indicadas. $url relativa (p. ej. «notificaciones/12»). */
    public static function aUsuarios(array $ids, string $titulo, string $cuerpo, string $url): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return;
        }
        self::$cola[] = [$ids, mb_substr($titulo, 0, 120), mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($cuerpo))), 0, 180), '/' . ltrim($url, '/')];
        if (!self::$programado) {
            self::$programado = true;
            \App\Core\Despues::agregar([self::class, 'despachar']);
        }
    }

    public static function aCorreo(string $email, string $titulo, string $cuerpo, string $url): void
    {
        try {
            $u = AccessControl::internal(fn() => \App\Core\Identidad::usuarioPorCorreo($email));
            if ($u) {
                self::aUsuarios([(int) $u['id']], $titulo, $cuerpo, $url);
            }
        } catch (\Throwable) {
        }
    }

    /** Personas con dispositivo suscrito que pueden ver el aviso oficial (mismo alcance que la página de avisos). */
    public static function destinatariosAviso(int $comunicadoId): array
    {
        $ids = [];
        $original = $_SESSION['usuario'] ?? null;
        try {
            foreach (Database::todas('SELECT DISTINCT usuario_id FROM push_suscripciones') as $r) {
                $u = AccessControl::user((int) $r['usuario_id']);
                if (!$u) {
                    continue;
                }
                $_SESSION['usuario'] = $u;
                if (in_array($comunicadoId, array_map('intval', array_column(\App\Modules\Comunicados\Avisos::visibles(false), 'id')), true)) {
                    $ids[] = (int) $u['id'];
                }
            }
        } catch (\Throwable) {
        } finally {
            if ($original === null) {
                unset($_SESSION['usuario']);
            } else {
                $_SESSION['usuario'] = $original;
            }
        }
        return $ids;
    }

    /**
     * Guarda lo pedido en la cola (un lote por petición, escalonado si es masivo) y manda lo que ya toca. Corre después
     * de responder (App\Core\Despues), así que quien publica no espera. Ver ColaPush.
     */
    public static function despachar(): void
    {
        $cola = self::$cola;
        self::$cola = [];
        self::$programado = false;
        if (!$cola) {
            return;
        }
        try {
            ColaPush::encolar($cola);
            ColaPush::procesar(25);
        } catch (\Throwable $e) {
            error_log('Push: ' . $e->getMessage());
        }
    }
}

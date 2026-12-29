<?php
declare(strict_types=1);

namespace App\Modules\Asuntos;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Notificaciones\Notificaciones;

/**
 * Próxima fecha de seguimiento de un expediente. Solo se avisa a quien la programó y mientras siga en la lista de
 * acceso. No hay cron: la consulta de pendientes que hace el sitio en cada visita dispara los avisos que ya tocan.
 */
final class Recordatorios
{
    /** Casos de la sesión cuyo seguimiento ya llegó (manifiesto `pendientes`). */
    public static function pendientes(): array
    {
        try {
            self::avisar();
        } catch (\Throwable $e) {
            error_log('Recordatorios de expedientes: ' . $e->getMessage());
        }
        $r = [];
        foreach (Database::todas(
            "SELECT e.id, e.oficina, e.folio, e.asunto, e.proximo_seguimiento FROM asunto_expedientes e
               JOIN asunto_expediente_accesos a ON a.expediente_id = e.id AND a.email = ?
              WHERE e.proximo_por = ? AND e.proximo_seguimiento <= ? AND e.estado <> 'cerrado'
              ORDER BY e.proximo_seguimiento",
            [strtolower(trim((string) (Auth::usuario()['email'] ?? ''))), Auth::id(), date('Y-m-d')]
        ) as $c) {
            $r[] = ['tipo' => 'Seguimiento', 'texto' => 'Dar seguimiento al ' . ($c['oficina'] === 'OF' ? 'ticket ' : 'caso ') . (int) $c['id'] . ': ' . ($c['asunto'] ?: $c['folio']),
                'enlace' => self::ruta($c), 'fecha' => $c['proximo_seguimiento'] . ' 00:00:00'];
        }
        return $r;
    }

    /** Crea una sola vez la notificación (bandeja y push) de cada fecha cumplida, a partir de las 7:00. */
    public static function avisar(): void
    {
        if ((int) date('G') < 7) {
            return;
        }
        $vencidos = Database::todas(
            "SELECT e.id, e.oficina, e.folio, u.email FROM asunto_expedientes e
               JOIN usuarios u ON u.id = e.proximo_por AND u.activo = 1
               JOIN asunto_expediente_accesos a ON a.expediente_id = e.id AND a.email COLLATE utf8mb4_unicode_ci = LOWER(u.email) COLLATE utf8mb4_unicode_ci
              WHERE e.proximo_seguimiento <= ? AND e.estado <> 'cerrado'
                AND (e.proximo_avisado IS NULL OR e.proximo_avisado <> e.proximo_seguimiento)
              LIMIT 20",
            [date('Y-m-d')]
        );
        foreach ($vencidos as $c) {
            // Se reserva antes de avisar para que dos visitas simultáneas no dupliquen la notificación.
            $reserva = Database::pdo()->prepare('UPDATE asunto_expedientes SET proximo_avisado = proximo_seguimiento, actualizado_en = actualizado_en
                WHERE id = ? AND (proximo_avisado IS NULL OR proximo_avisado <> proximo_seguimiento)');
            $reserva->execute([$c['id']]);
            if ($reserva->rowCount() === 1) {
                // Texto genérico: se ve en la pantalla bloqueada y el caso es de acceso restringido.
                Notificaciones::crear((string) $c['email'], 'Seguimiento pendiente',
                    'Llegó la fecha de seguimiento que programaste en el ' . ($c['oficina'] === 'OF' ? 'ticket ' : 'caso ') . (int) $c['id'] . '. Ábrelo para atenderlo.', url(self::ruta($c)), 'asuntos', null, true);
            }
        }
    }

    private static function ruta(array $c): string
    {
        $oficina = ((array) App::config('asuntos.oficinas', []))[$c['oficina']] ?? [];
        return 'fila/' . ($oficina['ruta'] ?? strtolower((string) $c['oficina'])) . '/reg.php?' . $c['folio'];
    }
}

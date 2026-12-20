<?php
declare(strict_types=1);

namespace App\Modules\Reuniones\Services;

use App\Modules\Reuniones\Repositories\ReunionRepository;
use App\Core\Database;
use App\Modules\Notificaciones\Notificaciones;

final class ConfirmacionNotifier
{
    public function enviar(array $reunion, int $id, ReunionRepository $repositorio): void
    {
        $asunto = 'Fecha confirmada: ' . $reunion['asunto'];
        $mailer = new HostingerMailer();
        $conf = Database::una('SELECT fecha_confirmada, hora_confirmada_inicio, hora_confirmada_fin FROM reuniones WHERE id = ?', [$id]) ?: [];
        $cuando = !empty($conf['fecha_confirmada'])
            ? self::fechaLarga((string) $conf['fecha_confirmada']) . ', de ' . substr((string) $conf['hora_confirmada_inicio'], 0, 5) . ' a ' . substr((string) $conf['hora_confirmada_fin'], 0, 5) . ' h'
            : 'el horario elegido';
        $participantes = Database::todas(
            'SELECT id, usuario_id, correo, nombre FROM reuniones_participantes WHERE reunion_id = ? AND estado_invitacion <> \'revocada\'',
            [$id]
        );
        foreach ($participantes as $p) {
            $token = $repositorio->generarTokenExterno((int) $p['id']);
            $enlace = url('reuniones/invitacion/' . rawurlencode($token));
            $texto = "La reunión #{$id} tiene una fecha y hora confirmadas.\n\nConsulta el expediente y detalles aquí: {$enlace}";
            $ok = $mailer->enviar($p['correo'], $asunto, $texto);
            $repositorio->registrarNotificacion($id, $p['correo'], $ok ? 'enviado' : 'fallido', $ok ? null : 'No se pudo enviar la confirmación.', 'confirmacion');
            // Panel de Notificaciones y push al teléfono, solo para participantes con cuenta (los externos no tienen panel).
            if (!empty($p['usuario_id'])) {
                $correoCuenta = (string) (Database::valor('SELECT email FROM usuarios WHERE id = ?', [(int) $p['usuario_id']]) ?: $p['correo']);
                Notificaciones::crear($correoCuenta, 'Reunión confirmada: ' . $reunion['asunto'],
                    'Quedó confirmada para el ' . $cuando . '. Ya está en tu agenda; desde la reunión puedes agregarla a Outlook o Teams.',
                    'reuniones/' . $id, 'reuniones');
            }
        }
    }

    private static function fechaLarga(string $fecha): string
    {
        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $t = strtotime($fecha);
        return $dias[(int) date('w', $t)] . ' ' . (int) date('j', $t) . ' de ' . $meses[(int) date('n', $t)];
    }
}

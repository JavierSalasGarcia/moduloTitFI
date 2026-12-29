<?php
declare(strict_types=1);

namespace App\Modules\Reuniones\Services;

use App\Core\Database;
use App\Core\PorHacer;
use App\Modules\Reuniones\Repositories\ReunionRepository;

/**
 * Envía las convocatorias de una o de varias reuniones (bache).
 * Cada persona recibe UN solo correo con todas las reuniones a las que la invitan; el presidente,
 * si no es quien convoca, recibe el aviso de que preside, con el enlace a la reunión (sin token).
 */
final class ConvocatoriaService
{
    /** @return array{reuniones:int,correos:int,enviados:int} */
    public function enviar(array $reunionIds, int $usuarioId, ReunionRepository $repo): array
    {
        @set_time_limit(300);
        $porCorreo = [];
        $porCuenta = [];
        $reuniones = $repo->gestionables($reunionIds, $usuarioId, true);
        foreach ($reuniones as $r) {
            $id = (int) $r['id'];
            $detalle = Database::una('SELECT descripcion FROM reuniones WHERE id = ?', [$id]);
            $participantes = Database::todas('SELECT id, usuario_id, correo, nombre, tipo FROM reuniones_participantes WHERE reunion_id = ? AND estado_invitacion <> \'revocada\'', [$id]);
            foreach ($participantes as $p) {
                $esPresidente = $p['tipo'] === 'organizador';
                if ($esPresidente && (int) $p['usuario_id'] === $usuarioId) continue;   // quien convoca y preside no se avisa a sí mismo
                $enlace = $esPresidente ? url('reuniones/' . $id) : url('reuniones/invitacion/' . rawurlencode($repo->generarTokenExterno((int) $p['id'])));
                if ($p['usuario_id']) $porCuenta[(int) $p['usuario_id']][] = ['id' => $id, 'asunto' => (string) $r['asunto'], 'preside' => $esPresidente];
                $clave = strtolower((string) $p['correo']);
                $porCorreo[$clave]['nombre'] = $porCorreo[$clave]['nombre'] ?? ($p['nombre'] ?: 'Invitado');
                $porCorreo[$clave]['correo'] = $p['correo'];
                $porCorreo[$clave]['items'][] = ['id' => $id, 'asunto' => $r['asunto'], 'descripcion' => (string) ($detalle['descripcion'] ?? ''), 'enlace' => $enlace, 'preside' => $esPresidente, 'participante' => (int) $p['id'], 'rango' => $r['rango_inicio'] . ' a ' . $r['rango_fin']];
            }
        }
        foreach ($porCuenta as $cuenta => $suyas) {
            if (count($suyas) === 1) PorHacer::avisar($cuenta, ($suyas[0]['preside'] ? 'Presides la reunión: ' : 'Te invitan a una reunión: ') . $suyas[0]['asunto'],
                $suyas[0]['preside'] ? 'Cuando las personas respondan su disponibilidad, elige el horario definitivo.' : 'Ábrela para responder tu disponibilidad.', 'reuniones/' . $suyas[0]['id'], 'reuniones', false);
            else PorHacer::avisar($cuenta, 'Te invitan a ' . count($suyas) . ' reuniones', 'Ábrelas para responder tu disponibilidad en cada una.', 'reuniones', 'reuniones', false);
        }
        $mailer = new HostingerMailer();
        $enviados = 0;
        foreach ($porCorreo as $persona) {
            $items = $persona['items'];
            if (count($items) === 1) {
                $i = $items[0];
                $asunto = ($i['preside'] ? 'Presides la reunión: ' : 'Invitación a reunión: ') . $i['asunto'];
                $texto = "Hola {$persona['nombre']},\n\n" . ($i['preside']
                    ? "Te designaron presidente de la reunión #{$i['id']}: {$i['asunto']}.\nCuando las personas respondan su disponibilidad, tú eliges el horario definitivo aquí: {$i['enlace']}"
                    : "Has sido invitado a la reunión #{$i['id']}: {$i['asunto']}.\n\nResponde tu disponibilidad aquí: {$i['enlace']}")
                    . ($i['descripcion'] !== '' ? "\n\nDescripción:\n" . $i['descripcion'] : '');
            } else {
                $asunto = 'Invitación a ' . count($items) . ' reuniones';
                $texto = "Hola {$persona['nombre']},\n\nTe invitan a " . count($items) . " reuniones. Responde tu disponibilidad en cada una:\n";
                foreach ($items as $i) $texto .= "\n• {$i['asunto']} (#{$i['id']}, entre {$i['rango']})" . ($i['preside'] ? " — TÚ PRESIDES: eliges el horario definitivo" : '') . "\n  {$i['enlace']}\n";
            }
            $ok = $mailer->enviar((string) $persona['correo'], $asunto, $texto);
            if ($ok) $enviados++;
            foreach ($items as $i) {
                $repo->registrarNotificacion($i['id'], (string) $persona['correo'], $ok ? 'enviado' : 'fallido', $ok ? null : 'Hostinger no confirmó el envío.');
                $repo->marcarInvitacionEnviada($i['participante'], $ok);
            }
        }
        foreach ($reuniones as $r) {
            $repo->marcarConvocada((int) $r['id'], $usuarioId);
            $repo->auditar((int) $r['id'], $usuarioId, 'convocatoria', ['lote' => count($reuniones)]);
        }
        return ['reuniones' => count($reuniones), 'correos' => count($porCorreo), 'enviados' => $enviados];
    }

    /** Cuando ya respondieron todas las personas invitadas, a quien preside le toca elegir el horario. */
    public static function alResponder(int $reunionId): void
    {
        $r = Database::una("SELECT asunto, organizador_id FROM reuniones WHERE id = ? AND estado IN ('convocada', 'en_respuesta')", [$reunionId]);
        if (!$r || Database::valor("SELECT 1 FROM reuniones_participantes WHERE reunion_id = ? AND tipo <> 'organizador' AND respondio_en IS NULL AND estado_invitacion <> 'revocada' LIMIT 1", [$reunionId])) return;
        PorHacer::avisar((int) $r['organizador_id'], 'Ya respondieron todos: ' . $r['asunto'], 'Ábrela para elegir el horario definitivo.', 'reuniones/' . $reunionId, 'reuniones');
    }

    /** Recuerda a quienes no han respondido: internos con enlace a la plataforma, externos con un enlace nuevo. */
    public function recordar(int $reunionId, int $usuarioId, ReunionRepository $repo): array
    {
        $r = Database::una('SELECT id, asunto FROM reuniones WHERE id = ? AND organizador_id = ? AND estado IN (\'convocada\', \'en_respuesta\')', [$reunionId, $usuarioId]);
        if (!$r) return ['ok' => false, 'mensaje' => 'Solo el presidente puede enviar recordatorios, y solo mientras se reciben respuestas.'];
        $reciente = Database::valor('SELECT COUNT(*) FROM reuniones_auditoria WHERE reunion_id = ? AND accion = \'recordatorio\' AND creado_en > DATE_SUB(NOW(), INTERVAL 2 HOUR)', [$reunionId]);
        if ((int) $reciente > 0) return ['ok' => false, 'mensaje' => 'Ya se envió un recordatorio hace menos de 2 horas.'];
        $pendientes = Database::todas('SELECT id, usuario_id, correo, nombre FROM reuniones_participantes WHERE reunion_id = ? AND tipo <> \'organizador\' AND respondio_en IS NULL AND estado_invitacion <> \'revocada\'', [$reunionId]);
        $mailer = new HostingerMailer();
        $enviados = 0;
        PorHacer::avisar(array_filter(array_column($pendientes, 'usuario_id')), 'Falta tu disponibilidad: ' . $r['asunto'], 'Ábrela para responder en qué horarios puedes.', 'reuniones/' . $reunionId, 'reuniones', false);
        foreach ($pendientes as $p) {
            $enlace = $p['usuario_id'] ? url('reuniones/' . $reunionId) : url('reuniones/invitacion/' . rawurlencode($repo->generarTokenExterno((int) $p['id'])));
            $ok = $mailer->enviar((string) $p['correo'], 'Recordatorio: indica tu disponibilidad — ' . $r['asunto'], "Hola " . ($p['nombre'] ?: 'Invitado') . ",\n\nFalta tu disponibilidad para la reunión #{$reunionId}: {$r['asunto']}.\nIndícala aquí (toma menos de un minuto): {$enlace}");
            $repo->registrarNotificacion($reunionId, (string) $p['correo'], $ok ? 'enviado' : 'fallido', $ok ? null : 'Hostinger no confirmó el envío.');
            if ($ok) $enviados++;
        }
        $repo->auditar($reunionId, $usuarioId, 'recordatorio', ['pendientes' => count($pendientes), 'enviados' => $enviados]);
        return ['ok' => true, 'mensaje' => $pendientes ? "Recordatorio enviado a {$enviados} de " . count($pendientes) . ' personas.' : 'Todas las personas ya respondieron.'];
    }
}

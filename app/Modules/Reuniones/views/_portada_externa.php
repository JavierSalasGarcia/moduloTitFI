<?php
/** Portada de la invitación por enlace. Sin nombres ni correos de otras personas: la abre quien tenga el enlace. Variables: $invitacion. */
use App\Core\Portada;

$yoRespondi = (bool) array_filter($invitacion['horarios'] ?? [], static fn(array $h): bool => ($h['mi_estado'] ?? null) !== null);
$fechaX = !empty($invitacion['fecha_confirmada']);
$finX = in_array($invitacion['estado'], ['finalizada', 'cancelada'], true);
Portada::poner([
    'sobre' => (string) $invitacion['asunto'],
    'dato' => $fechaX ? fecha_corta_dia((string) $invitacion['fecha_confirmada']) . ', ' . substr((string) $invitacion['hora_confirmada_inicio'], 0, 5) . ' a ' . substr((string) $invitacion['hora_confirmada_fin'], 0, 5) . ' h'
        : ($finX ? 'Esta reunión ya se cerró' : ($yoRespondi ? 'Ya respondiste. Falta que se elija la fecha' : 'Marca en qué horarios puedes')),
    'texto' => $fechaX ? 'Es la fecha definitiva.' : ($finX ? '' : 'Quien preside elige la fecha con las respuestas y te llega por correo.'),
    'pasos' => [
        ['titulo' => 'Invitación', 'quien' => 'Quien convoca', 'estado' => 'hecho'],
        ['titulo' => 'Tus horarios', 'quien' => 'Tú', 'estado' => $yoRespondi || $fechaX ? 'hecho' : ($finX ? 'alto' : 'actual')],
        ['titulo' => 'Fecha definitiva', 'quien' => 'Quien preside', 'estado' => $fechaX ? 'hecho' : ($yoRespondi && !$finX ? 'actual' : 'futuro')],
    ],
]);

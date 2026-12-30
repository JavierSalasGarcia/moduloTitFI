<?php
/** Portada de una solicitud a un área: quién la tiene y en qué paso va (docs/DISENO_VISUAL.md). Variables: $ticket, $eventos, $destinatarios. */
use App\Core\Auth;
use App\Core\Portada;

$estT = (string) $ticket['estado'];
$redirigida = in_array('redireccion', array_column($eventos, 'tipo'), true);
$motivoT = '';
foreach ($eventos as $evT) {
    if ($evT['tipo'] === 'rechazo') {
        $motivoT = (string) $evT['contenido'];
    }
}
$miaT = (int) $ticket['usuario_id'] === Auth::id();
$pasosT = [
    ['titulo' => 'Enviada', 'quien' => $miaT ? 'Tú' : (string) $ticket['solicitante'], 'estado' => 'hecho'],
    ['titulo' => $estT === 'rechazado' ? 'Rechazada' : 'En atención', 'quien' => (string) $ticket['destino'], 'estado' => match ($estT) { 'abierto', 'en_atencion' => 'actual', 'rechazado' => 'alto', default => 'hecho' }],
];
if ($estT !== 'rechazado') {
    $pasosT[] = ['titulo' => 'Respuesta', 'quien' => (string) $ticket['destino'], 'estado' => in_array($estT, ['resuelto', 'cerrado'], true) ? 'hecho' : 'futuro'];
    $pasosT[] = ['titulo' => 'Cierre', 'quien' => (string) $ticket['destino'], 'estado' => $estT === 'cerrado' ? 'hecho' : 'futuro'];
}
Portada::poner([
    'sobre' => match ($estT) { 'abierto' => 'La tiene ' . $ticket['destino'], 'en_atencion' => 'La atiende ' . $ticket['destino'], 'resuelto' => 'Ya tiene respuesta', 'rechazado' => 'No procedió', default => 'Terminada' },
    'dato' => (string) $ticket['asunto'],
    'texto' => match ($estT) {
        'abierto' => $redirigida ? 'Se envió a esta área porque le corresponde. Aún no la toman.' : 'Aún no la toman.',
        'en_atencion' => 'Revisa los mensajes por si falta información.',
        'resuelto' => 'Revisa la respuesta en los mensajes.',
        'rechazado' => $motivoT !== '' ? 'Motivo: ' . mb_strimwidth($motivoT, 0, 200, '…') : 'Revisa el motivo en los mensajes.',
        default => 'Puedes consultar su historial.',
    },
    'pasos' => $pasosT,
]);

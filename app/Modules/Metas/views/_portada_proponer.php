<?php
/** Portada de la ficha de una comisión del plan: la participación de quien la abre. Variables: $e, $disponible, $propuesto, $mi, $comision. */
use App\Core\Portada;

$dentro = $mi === 'aceptado' && !$disponible;
$pasosPr = [];
if ($disponible || $dentro || $mi) {
    $pasosPr = [
        ['titulo' => 'Postulación', 'quien' => 'Tú', 'estado' => $propuesto || $mi ? 'hecho' : 'actual'],
        ['titulo' => 'Invitación', 'quien' => 'Coordinación', 'estado' => $mi ? 'hecho' : ($propuesto && $disponible ? 'actual' : 'futuro')],
        ['titulo' => $mi === 'rechazado' ? 'No aceptaste' : 'Tu respuesta', 'quien' => 'Tú', 'estado' => match ($mi) { 'aceptado' => 'hecho', 'rechazado' => 'alto', 'invitado' => $disponible ? 'actual' : 'alto', default => 'futuro' }],
    ];
    if (!in_array($mi, ['rechazado'], true) && ($disponible || $dentro)) {
        $pasosPr[] = ['titulo' => 'Comisión integrada', 'quien' => 'Coordinación', 'estado' => $dentro ? 'hecho' : ($mi === 'aceptado' ? 'actual' : 'futuro')];
        $pasosPr[] = ['titulo' => 'Oficio', 'quien' => 'Subdirección y Dirección', 'estado' => $dentro ? (in_array($comision['estado'] ?? '', ['aprobada', 'cumplida', 'constancia'], true) ? 'hecho' : 'actual') : 'futuro'];
    }
}
Portada::poner([
    'sobre' => 'Comisión ' . (int) $e['anio'],
    'dato' => match (true) { $dentro => 'Formas parte de esta comisión', $mi === 'aceptado' => 'Aceptaste. Falta que se cierre la integración', $mi === 'invitado' && $disponible => 'Te invitaron: responde si participas', $mi === 'rechazado' => 'No aceptaste la invitación', $propuesto && $disponible => 'Ya te postulaste', $disponible => 'Puedes postularte', default => 'La comisión ya se integró' },
    'pasos' => $pasosPr,
]);

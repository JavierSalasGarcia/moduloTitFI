<?php
/** Portada de la ficha de una comisión de acreditación: la participación de quien la abre. Variables: $f, $anio, $cerrada, $mia, $integrantes. */
use App\Core\Portada;

$eMia = (string) ($mia['estado'] ?? '');
$oficioFi = (bool) array_filter($integrantes, static fn(array $x): bool => ($x['estado'] ?? '') === 'comisionado');
$pasosFi = $cerrada && $eMia !== 'aceptada' ? [] : [
    ['titulo' => 'Postulación', 'quien' => 'Tú', 'estado' => in_array($eMia, ['propuesta', 'aceptada'], true) ? 'hecho' : 'actual'],
    ['titulo' => 'Decisión', 'quien' => 'Coordinación', 'estado' => $eMia === 'aceptada' ? 'hecho' : ($eMia === 'propuesta' ? 'actual' : 'futuro')],
    ['titulo' => 'Comisión integrada', 'quien' => 'Coordinación', 'estado' => $cerrada ? 'hecho' : ($eMia === 'aceptada' ? 'actual' : 'futuro')],
    ['titulo' => 'Oficio de comisión', 'quien' => 'Subdirección y Dirección', 'estado' => $oficioFi && $cerrada ? 'hecho' : ($cerrada ? 'actual' : 'futuro')],
];
Portada::poner([
    'sobre' => $f['programa']['nombre'] . ' · comisión de ' . (int) $anio,
    'dato' => match (true) { $eMia === 'aceptada' => 'Formas parte de esta comisión', $cerrada => 'La comisión ya se integró', $eMia === 'propuesta' => 'Tu postulación está en revisión', $eMia === 'rechazada' => 'Puedes postularte con otro papel', default => 'Puedes postularte' },
    'pasos' => $pasosFi,
]);

<?php
/** Portada de una entrega trimestral: fecha límite y quién la tiene. Variables: $e, $atraso, $puedeEnviar, $puedeRevisar, $revisa. */
use App\Core\Portada;

$eEn = (string) $e['estado'];
$subeEn = $puedeEnviar && in_array($eEn, ['pendiente', 'observaciones'], true) ? 'Tú' : \App\Modules\Metas\Services\Puestos::nombre($e['puesto']);
$revEn = $puedeRevisar ? 'Tú' : (is_string($revisa) && $revisa !== '' ? $revisa : 'Quien valida');
$pasosEn = [
    ['titulo' => 'Subir evidencia', 'quien' => $subeEn, 'estado' => $eEn === 'pendiente' ? 'actual' : 'hecho'],
    ['titulo' => 'Revisión', 'quien' => $revEn, 'estado' => $eEn === 'enviada' ? 'actual' : ($eEn === 'pendiente' ? 'futuro' : 'hecho')],
];
if ($eEn === 'observaciones') {
    $pasosEn[] = ['titulo' => 'Corregir', 'quien' => $subeEn, 'estado' => 'actual'];
}
$pasosEn[] = ['titulo' => 'Aceptada', 'quien' => $revEn, 'estado' => $eEn === 'aceptada' ? 'hecho' : 'futuro'];
$limEn = fecha_corta_dia((string) $e['fecha_limite']);
Portada::poner([
    'sobre' => $e['meta_id'] . ' · ' . (int) $e['trimestre'] . '.º trimestre de ' . (int) $e['anio'],
    'dato' => match ($eEn) { 'pendiente' => ($atraso ? 'Venció el ' : 'Se entrega antes del ') . $limEn, 'enviada' => $puedeRevisar ? 'Te toca revisar la evidencia' : 'La evidencia está en revisión', 'observaciones' => 'Hay que corregir la evidencia', default => 'La evidencia fue aceptada' },
    'pasos' => $pasosEn,
]);

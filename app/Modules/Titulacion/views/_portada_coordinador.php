<?php
/** Portada de la ratificación del sínodo. Variables: $a, $examen, $sinodales. */
use App\Core\Portada;

$sinJ = $sinodales ?? [];
$ratJ = $a['estado'] === 'firmada';
$ofJ = $ratJ && $sinJ && !array_filter($sinJ, static fn(array $s): bool => $s['estado'] === 'esperando_firma');
$acJ = count(array_filter($sinJ, static fn(array $s): bool => $s['estado'] === 'acuse'));
$todosJ = $ofJ && $acJ === count($sinJ);
$pasoFecha = $a['fecha'] < date('Y-m-d');
Portada::poner([
    'sobre' => $ratJ ? 'Ya ratificaste el sínodo' : 'Te toca ratificar el sínodo',
    'dato' => mb_strtoupper(mb_substr((string) $examen, 0, 1)) . mb_substr((string) $examen, 1) . ': ' . fecha_corta_dia((string) $a['fecha']) . ', ' . substr((string) $a['hora'], 0, 5) . ' h',
    'pasos' => [
        ['titulo' => 'Solicitud', 'quien' => 'Pasante', 'estado' => 'hecho'],
        ['titulo' => 'Ratificar sínodo', 'quien' => 'Coordinación de Docencia', 'estado' => $ratJ ? 'hecho' : 'actual'],
        ['titulo' => 'Oficios firmados', 'quien' => 'Subdirección Académica', 'estado' => $ofJ ? 'hecho' : ($ratJ ? 'actual' : 'futuro')],
        ['titulo' => 'Acuses', 'quien' => $ratJ ? $acJ . ' de ' . count($sinJ) . ' sinodales' : 'Sinodales', 'estado' => $todosJ ? 'hecho' : ($ofJ ? 'actual' : 'futuro')],
        ['titulo' => 'Examen', 'quien' => date('d/m/Y', (int) strtotime((string) $a['fecha'])), 'estado' => $pasoFecha && $ratJ ? 'hecho' : ($todosJ ? 'actual' : 'futuro')],
    ],
]);

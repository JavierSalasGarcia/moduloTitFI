<?php
/** Portada de la citación a un sinodal. Variables: $a, $s, $examen. */
use App\Core\Portada;

$canJ = $a['estado'] === 'cancelada';
$ofiJ = $s['estado'] !== 'esperando_firma';
$acuJ = $s['estado'] === 'acuse';
Portada::poner([
    'sobre' => $canJ ? 'Esta citación se canceló' : ($acuJ ? 'Ya acusaste de recibido' : ($ofiJ ? 'Te toca firmar de recibido' : 'Tu oficio está en firma')),
    'dato' => fecha_corta_dia((string) $a['fecha']) . ', ' . substr((string) $a['hora'], 0, 5) . ' h',
    'texto' => (string) $a['lugar'],
    'pasos' => $canJ ? [] : [
        ['titulo' => 'Designación', 'quien' => 'Coordinación de Docencia', 'estado' => 'hecho'],
        ['titulo' => 'Oficio firmado', 'quien' => 'Subdirección Académica', 'estado' => $ofiJ ? 'hecho' : 'actual'],
        ['titulo' => 'Acusar recibido', 'quien' => 'Tú', 'estado' => $acuJ ? 'hecho' : ($ofiJ ? 'actual' : 'futuro')],
        ['titulo' => 'Examen', 'quien' => date('d/m/Y', (int) strtotime((string) $a['fecha'])), 'estado' => $a['fecha'] < date('Y-m-d') ? 'hecho' : ($acuJ ? 'actual' : 'futuro')],
    ],
]);

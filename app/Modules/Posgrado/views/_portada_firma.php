<?php
/** Portada de la firma de un documento del trámite de grado: qué va antes y qué sigue. Variables: $f, $documento, $alumno, $abierto, $fechaExamen, $firmasDoc, $hitosFirma, $previo. */
use App\Core\Portada;

$docP = (string) $f['documento'];
$miaP = $f['estado'] === 'firmada';
$miP = $miaP ? 'hecho' : ($abierto ? 'actual' : 'alto');
$progP = isset($hitosFirma[$previo ? 'programacion_previo' : 'programacion']);
$filasP = $firmasDoc[$docP]['firmas'] ?? [];
$vanP = count(array_filter($filasP, static fn(array $x): bool => $x['estado'] === 'firmada')) . ' de ' . count($filasP);
$todasP = $filasP && !array_filter($filasP, static fn(array $x): bool => $x['estado'] !== 'firmada');
$otras = ['titulo' => 'Todas las firmas', 'quien' => $vanP, 'estado' => $todasP ? 'hecho' : ($miaP ? 'actual' : 'futuro')];
$auxP = 'Estudios Avanzados';
$pasosPf = match (true) {
    in_array($docP, ['acuse', 'acuse_previo'], true) && $f['rol'] === 'sinodal' => [
        ['titulo' => 'Examen programado', 'quien' => $auxP, 'estado' => 'hecho'],
        ['titulo' => 'Acusar recibido', 'quien' => 'Tú', 'estado' => $miP],
        ['titulo' => 'Examen', 'quien' => 'Sínodo', 'estado' => $miaP ? 'actual' : 'futuro'],
    ],
    in_array($docP, ['solicitud', 'visto_bueno', 'solicitud_previo', 'vb_previo'], true) => [
        ['titulo' => 'Propuesta', 'quien' => 'Egresado', 'estado' => 'hecho'],
        ['titulo' => 'Tu firma', 'quien' => 'Tú', 'estado' => $miP],
        ...(count($filasP) > 1 ? [$otras] : []),
        ['titulo' => 'Programar examen', 'quien' => $auxP, 'estado' => $progP ? 'hecho' : ($todasP ? 'actual' : 'futuro')],
        ['titulo' => 'Examen', 'quien' => 'Sínodo', 'estado' => $progP ? 'actual' : 'futuro'],
    ],
    in_array($docP, ['voto', 'datos_interesado'], true) => [
        ['titulo' => 'Datos completos', 'quien' => 'Egresado', 'estado' => 'hecho'],
        ['titulo' => 'Tu firma', 'quien' => 'Tú', 'estado' => $miP],
        ...(count($filasP) > 1 ? [$otras] : []),
        ['titulo' => 'Cotejo', 'quien' => $auxP, 'estado' => isset($hitosFirma['cotejo']) ? 'hecho' : ($todasP ? 'actual' : 'futuro')],
    ],
    default => [],
};
Portada::poner([
    'sobre' => $miaP ? 'Ya firmaste' : ($abierto ? 'Te toca firmar' : 'Ya no se puede firmar'),
    'dato' => (string) $documento,
    'texto' => 'De ' . $alumno . ($fechaExamen !== '' && $conOficio ? '. Examen: ' . \App\Modules\Posgrado\Flujo::fechaLarga($fechaExamen) : '') . '.',
    'pasos' => $pasosPf,
]);

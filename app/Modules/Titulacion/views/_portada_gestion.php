<?php
/** Portada del expediente para el personal de Titulación: a quién le toca la etapa actual. Variables: $t, $flujo. */
use App\Core\Portada;
use App\Modules\Titulacion\Flujo;

$pausaG = $t['estado'] === 'abandonado';
$pasosG = [];
$actualG = null;
foreach ($flujo['etapas'] as $eG) {
    $esActual = $eG['situacion'] === 'actual';
    $quienG = '';
    if ($esActual) {
        $actualG = $eG;
        $quienG = Flujo::quienSigue($eG);
    }
    $pasosG[] = ['titulo' => Flujo::nombreCorto($eG, (string) $t['tipo']), 'quien' => $quienG, 'url' => '#etapa-' . $eG['clave'],
        'estado' => $eG['situacion'] === 'completa' ? 'hecho' : ($esActual ? ($pausaG || $t['estado'] === 'cancelado' ? 'alto' : 'actual') : 'futuro')];
}
Portada::poner([
    'sobre' => $t['folio'] . ' · ' . $t['alumno_nombre'],
    'dato' => $pausaG ? 'El trámite está en pausa' : ($t['estado'] === 'cancelado' ? 'El trámite está cancelado' : ($actualG ? 'Le toca a: ' . Flujo::quienSigue($actualG) : 'Todas las etapas están completas')),
    'texto' => $pausaG || !$actualG ? '' : (string) ($actualG['paso']['texto'] ?? ''),
    'boton' => $actualG && !$pausaG && $t['estado'] === 'abierto' ? ['texto' => 'Ir a la etapa en turno', 'href' => '#etapa-' . $actualG['clave']] : null,
    'pasos' => $pasosG,
]);

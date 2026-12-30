<?php
/** Portada del trámite de licenciatura: el siguiente paso y la ruta por etapas. Nunca nombra a quien revisa el protocolo (doble ciego). */
use App\Core\Portada;
use App\Modules\Titulacion\Flujo;

$pausaT = $t['estado'] === 'abandonado';
$pasosP = [];
foreach ($etapasLista as $i => $x) {
    $quienX = '';
    if ($x['situacion'] === 'actual') {
        $quienX = Flujo::quienSigue($x);
        $quienX = $quienX === 'Pasante' && $esDueno ? 'Te toca a ti' : $quienX;
    }
    $pasosP[] = ['titulo' => Flujo::nombreCorto($x, (string) $t['tipo']), 'quien' => $quienX, 'ver' => $i === $idxSel,
        'estado' => $x['situacion'] === 'completa' ? 'hecho' : ($x['situacion'] === 'actual' ? ($pausaT || $t['estado'] === 'cancelado' ? 'alto' : 'actual') : 'futuro'),
        'url' => $x['situacion'] === 'bloqueada' ? null : $urlEtapa($x['clave'])];
}
Portada::poner([
    'sobre' => ($pausaT ? 'Trámite en pausa' : ($sig['turno'] === 'alumno' ? ($esDueno ? 'Te toca a ti' : 'Le toca al pasante') : ($sig['turno'] === 'listo' ? 'Trámite terminado' : 'Le toca a: ' . ($act ? Flujo::quienSigue($act) : 'Titulación')))) . ' · ' . ($modalidad['nombre'] ?? $t['modalidad']),
    'dato' => $pausaT ? ($esDueno ? 'Dejaste este trámite en pausa' : 'El trámite está en pausa') : $sig['titulo'],
    'texto' => $pausaT ? 'Todo lo que lleva se conserva tal como estaba.' : $sig['texto'],
    'boton' => !$pausaT && $sig['boton'] ? ['texto' => $sig['boton'], 'href' => $sig['href']] : null,
    'cifras' => [[$hechas . ' de ' . $nEtapas, 'etapas listas'], [(string) $t['folio'], 'folio']],
    'pasos' => $pasosP,
]);

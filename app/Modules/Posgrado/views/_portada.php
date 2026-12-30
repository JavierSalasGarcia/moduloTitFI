<?php
/** Portada del trámite de grado, para el egresado, su dirección de tesis y el personal. Variables: $t, $ev, $momentos, $actual; $esDueno y $editable en la vista del egresado. */
use App\Core\Portada;
use App\Modules\Posgrado\Flujo;

$pausaPo = $t['estado'] === 'abandonado';
$duenoPo = $esDueno ?? false;
$quienPo = Flujo::quienSigue($ev);
$quienPo = $quienPo === 'Egresado' && $duenoPo ? 'Tú' : $quienPo;
$pasosPo = [];
foreach ($momentos as $n => $m) {
    $esAct = $n === $actual && !$ev['hecho'][$n];
    $pasosPo[] = ['titulo' => $m['breve'], 'quien' => $esAct ? $quienPo : '', 'estado' => $ev['hecho'][$n] ? 'hecho' : ($esAct ? ($t['estado'] !== 'abierto' ? 'alto' : 'actual') : 'futuro'), 'url' => '#momento-' . (int) $n];
}
$botonPo = $ev['paso']['turno'] === 'tuyo' && !empty($ev['paso']['boton']) && !empty($editable) && $duenoPo;
Portada::poner([
    'sobre' => $pausaPo ? 'Trámite en pausa' : ($ev['paso']['turno'] === 'nadie' ? 'Folio ' . $t['folio'] : ($quienPo === 'Tú' ? 'Te toca a ti' : 'Le toca a: ' . $quienPo)),
    'dato' => $pausaPo ? 'El trámite está en pausa' : (string) $ev['paso']['titulo'],
    'texto' => $pausaPo ? 'Todo lo que lleva se conserva tal como estaba.' : (string) $ev['paso']['texto'],
    'boton' => $botonPo && !$pausaPo ? ['texto' => (string) $ev['paso']['boton'], 'href' => '#' . $ev['paso']['ancla']] : null,
    'cifras' => [[count(array_filter($ev['hecho'])) . ' de ' . count($momentos), 'momentos listos'], [(string) $t['folio'], 'folio']],
    'pasos' => $pasosPo,
]);

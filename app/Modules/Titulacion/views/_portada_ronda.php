<?php
/** Portada de una vuelta de revisión, solo para quien coordina el comité (ve ambos lados). Variables: $r, $activas, $vuelta. */
use App\Core\Portada;

$firmadasR = count(array_filter($activas, static fn(array $a): bool => $a['estado'] === 'firmada'));
$totR = count($activas);
$eRo = (string) $r['estado'];
$dictR = $eRo === 'dictaminada';
$revisando = $eRo === 'en_evaluacion' && $totR > 0;
$porDict = $eRo === 'por_dictaminar';
$pasosRo = [
    ['titulo' => 'Protocolo firmado', 'quien' => 'Pasante y asesoría', 'estado' => 'hecho'],
    ['titulo' => 'Elegir revisores', 'quien' => 'Comité', 'estado' => $dictR || $revisando || $porDict ? 'hecho' : 'actual'],
    ['titulo' => 'Revisión', 'quien' => $totR ? $firmadasR . ' de ' . $totR . ' entregadas' : 'Revisores', 'estado' => $dictR || $porDict ? 'hecho' : ($revisando ? 'actual' : 'futuro')],
    ['titulo' => 'Dictamen', 'quien' => 'Comité', 'estado' => $dictR ? 'hecho' : ($porDict ? 'actual' : 'futuro')],
];
if ($dictR && $r['dictamen'] !== 'aprobado') {
    $pasosRo[] = ['titulo' => 'Corrección', 'quien' => 'Pasante', 'estado' => 'actual'];
} elseif (!$dictR) {
    $pasosRo[] = ['titulo' => 'Oficio del tema', 'quien' => 'Jefatura y Subdirección', 'estado' => 'futuro'];
}
Portada::poner([
    'sobre' => $r['folio'] . ' · ' . $vuelta . ' vuelta',
    'dato' => match (true) { $eRo === 'cancelada' => 'Esta vuelta se canceló', $dictR => $r['dictamen'] === 'aprobado' ? 'El protocolo quedó aprobado' : 'Se pidieron correcciones', $porDict => 'Ya puedes dictaminar', $revisando => $firmadasR . ' de ' . $totR . ' revisiones entregadas', default => 'Elige a quienes revisarán' },
    'pasos' => $eRo === 'cancelada' ? [] : $pasosRo,
]);

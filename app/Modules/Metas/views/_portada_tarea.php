<?php
/** Portada de una tarea del Plan de Desarrollo: evidencias del año y, si hay comisión, su ruta. Variables: $e, $anio, $comision, $hechos, $firmaComision, $firmaConstancia. */
use App\Core\Portada;

$totM = count($anio);
$oM = ['abierta' => 0, 'cerrada' => 1, 'enviada' => 2, 'aprobada' => 3, 'cumplida' => 4, 'constancia' => 5];
if ($comision) {
    $iM = $oM[$comision['estado']] ?? 0;
    $enFirmaM = $iM === 5 && ($firmaConstancia ?? '') !== 'completada';
    $pasosM = Portada::enOrden([
        ['Integrar comisión', 'Coordinación'],
        ['Enviar a Consejos', 'Coordinación'],
        ['Aprobar comisión', 'Subdirección Académica'],
        ['Subir evidencias', $hechos . ' de ' . $totM . ' aceptadas'],
        ['Emitir constancia', 'Subdirección Académica'],
        ['Constancia firmada', 'Subdirección y Dirección'],
    ], $iM === 5 && !$enFirmaM ? 6 : $iM);
    $datoM = ['Integra la comisión', 'Falta enviarla a los HH. Consejos', 'Espera la aprobación de la comisión', $hechos . ' de ' . $totM . ' evidencias aceptadas', 'Falta emitir la constancia', $enFirmaM ? 'La constancia está en firma' : 'La constancia está firmada'][$iM];
} else {
    $pasosM = Portada::enOrden([['Subir evidencias', $hechos . ' de ' . $totM], ['Todas aceptadas', 'Quien valida']], $totM && $hechos === $totM ? 2 : 0);
    $datoM = $hechos . ' de ' . $totM . ' evidencias aceptadas';
}
Portada::poner(['sobre' => \App\Modules\Metas\Services\Puestos::nombre($e['puesto']) . ' · ' . (int) $e['anio'], 'dato' => $datoM, 'pasos' => $pasosM]);

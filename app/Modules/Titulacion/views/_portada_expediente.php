<?php
/** Portada de la verificación final del expediente. Variables: $t, $estado, $elegible, $completo, $items. */
use App\Core\Portada;

$faltanE = count(\App\Modules\Titulacion\Services\ExpedienteFinal::faltantes($items));
$intE = $completo || $estado !== 'en_integracion';
Portada::poner([
    'sobre' => $t['folio'] . ' · ' . $t['alumno_nombre'],
    'dato' => match (true) { $estado === 'enviado' => 'Se envió a Servicios Escolares', $estado === 'verificado' => 'Falta exportarlo y enviarlo', !$elegible => 'Aún no tiene evaluación aprobada', $completo => 'Está completo: falta verificarlo', default => $faltanE === 1 ? 'Falta 1 requisito' : 'Faltan ' . $faltanE . ' requisitos' },
    'pasos' => [
        ['titulo' => 'Evaluación aprobada', 'quien' => 'Titulación', 'estado' => $elegible ? 'hecho' : 'actual'],
        ['titulo' => 'Integrar expediente', 'quien' => 'Titulación', 'estado' => !$elegible ? 'futuro' : ($intE ? 'hecho' : 'actual')],
        ['titulo' => 'Verificar', 'quien' => 'Titulación', 'estado' => $estado !== 'en_integracion' ? 'hecho' : ($elegible && $completo ? 'actual' : 'futuro')],
        ['titulo' => 'Enviar', 'quien' => 'A Servicios Escolares', 'estado' => $estado === 'enviado' ? 'hecho' : ($estado === 'verificado' ? 'actual' : 'futuro')],
    ],
]);

<?php
/** Portada de la comisión anual de una carrera. Variables: $programa, $perfil, $anio, $estado, $criterios, $completos, $firmaComision, $firmaConstancia. */
use App\Core\Portada;

$nCr = count($criterios);
$apro = in_array($estado, ['aprobada', 'cumplida', 'constancia'], true);
$cump = in_array($estado, ['cumplida', 'constancia'], true);
$firmaOk = ($firmaConstancia ?? '') === 'completada';
Portada::poner([
    'sobre' => $programa['nombre'] . ' · ' . $perfil['siglas'] . ' · ' . (int) $anio,
    'dato' => match ($estado) { 'enviada' => 'Espera la aprobación de la comisión', 'aprobada' => $completos . ' de ' . $nCr . ' criterios con sus cortes validados', 'cumplida' => 'Falta emitir la constancia', 'constancia' => $firmaOk ? 'La constancia está firmada' : 'La constancia está en firma', default => $nCr ? 'Falta enviarla a los HH. Consejos' : 'Falta asignar responsables' },
    'pasos' => [
        ['titulo' => 'Asignar responsables', 'quien' => $nCr . ' criterios', 'estado' => $nCr || $estado !== '' ? 'hecho' : 'actual'],
        ['titulo' => 'Enviar a Consejos', 'quien' => 'Coordinación', 'estado' => $estado !== '' ? 'hecho' : ($nCr ? 'actual' : 'futuro')],
        ['titulo' => 'Aprobar comisión', 'quien' => 'Subdirección Académica', 'estado' => $apro ? 'hecho' : ($estado === 'enviada' ? 'actual' : 'futuro')],
        ['titulo' => 'Validar cortes', 'quien' => $completos . ' de ' . $nCr, 'estado' => $cump ? 'hecho' : ($estado === 'aprobada' ? 'actual' : 'futuro')],
        ['titulo' => 'Emitir constancia', 'quien' => 'Subdirección Académica', 'estado' => $estado === 'constancia' ? 'hecho' : ($estado === 'cumplida' ? 'actual' : 'futuro')],
        ['titulo' => 'Constancia firmada', 'quien' => 'Subdirección y Dirección', 'estado' => $estado === 'constancia' ? ($firmaOk ? 'hecho' : 'actual') : 'futuro'],
    ],
]);

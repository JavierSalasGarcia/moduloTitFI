<?php
/** Portada de una solicitud de altas y bajas: en qué va y a quién le toca. Variables: $s (null si aún no existe), $esAlumno, $nombreRevisor, $periodo (al capturar). */
use App\Core\Portada;

$eRe = (string) ($s['estado'] ?? 'borrador');
$tuRe = !empty($esAlumno);
$alRe = $tuRe ? 'Tú' : (string) ($s['alumno'] ?? 'Alumno');
$revRe = !empty($esRevisor) ? 'Tú' : (string) ($s['revisor']['nombre'] ?? $nombreRevisor ?? 'Coordinación de Docencia');
$volvio = (int) ($s['devuelta'] ?? 0) === 1;
$fin = in_array($eRe, ['autorizada', 'no_autorizada'], true);
$pasosIn = [['titulo' => 'Captura', 'quien' => $alRe, 'estado' => $eRe === 'borrador' ? 'actual' : 'hecho']];
if ($eRe === 'cancelada') {
    $pasosIn[] = ['titulo' => 'Cancelada', 'quien' => '', 'estado' => 'alto'];
} else {
    $pasosIn[] = ['titulo' => 'Revisión', 'quien' => $revRe, 'estado' => $eRe === 'enviada' ? 'actual' : ($volvio || $fin ? 'hecho' : 'futuro')];
    if ($volvio) {
        $pasosIn[] = ['titulo' => 'Corrección', 'quien' => $alRe, 'estado' => $eRe === 'devuelta' ? 'actual' : 'hecho'];
    }
    $pasosIn[] = ['titulo' => $eRe === 'no_autorizada' ? 'No procedió' : 'Decisión y firma', 'quien' => $revRe, 'estado' => $eRe === 'reenviada' ? 'actual' : ($eRe === 'autorizada' ? 'hecho' : ($eRe === 'no_autorizada' ? 'alto' : 'futuro'))];
    if ($eRe !== 'no_autorizada') {
        $pasosIn[] = ['titulo' => 'Entregar formato', 'quien' => 'En Servicios Escolares', 'estado' => $eRe === 'autorizada' ? 'actual' : 'futuro'];
    }
}
Portada::poner([
    'sobre' => (string) ($s['ambito_nombre'] ?? $ambitoNombre ?? '') . ($tuRe || empty($s['alumno']) ? '' : ' · ' . $s['alumno']),
    'dato' => match ($eRe) {
        'borrador' => 'Captura tus movimientos y envíalos',
        'enviada', 'reenviada' => !empty($esRevisor) ? 'Te toca revisarla' : 'Está en revisión',
        'devuelta' => $tuRe ? 'Corrígela y vuelve a enviarla' : 'La está corrigiendo el alumno',
        'autorizada' => $tuRe ? 'Imprime tu formato y entrégalo' : 'Quedó autorizada',
        'no_autorizada' => 'Ningún movimiento procedió',
        default => 'La solicitud se canceló',
    },
    'texto' => match (true) { $eRe === 'devuelta' && $tuRe => 'Solo se devuelve una vez: revisa bien las observaciones.', $eRe === 'autorizada' && $tuRe => 'La copia se entrega en Servicios Escolares.', in_array($eRe, ['enviada', 'reenviada'], true) && empty($esRevisor) => 'La revisa ' . $revRe . '.', default => '' },
    'pasos' => $pasosIn,
]);

<?php
/** Portada de un justificante de inasistencia: lo ven el alumno que lo pidió y la coordinación que resuelve. Variables: $j, $areaNombre, $esAlumnoJ. */
use App\Core\Portada;
use App\Modules\Grupos\Services\Justificantes;

$eJ = (string) $j['estado'];
$emitido = $j['origen'] === 'emitido';
$alJ = $esAlumnoJ ? 'Tú' : (string) $j['alumno'];
$puedeJ = Justificantes::puedeSubsanar($j);
$corrigio = $j['subsanado_en'] !== null;
$pasosJ = [];
if (!$emitido) {
    $pasosJ[] = ['titulo' => 'Solicitud', 'quien' => $alJ, 'estado' => 'hecho'];
    $pasosJ[] = ['titulo' => 'Revisión', 'quien' => $areaNombre, 'estado' => $eJ === 'solicitado' && !$corrigio ? 'actual' : 'hecho'];
    if ($j['negado_en'] !== null) {
        $pasosJ[] = ['titulo' => 'Corrección', 'quien' => $alJ, 'estado' => $corrigio ? 'hecho' : ($puedeJ ? 'actual' : 'alto')];
    }
    if ($corrigio) {
        $pasosJ[] = ['titulo' => 'Respuesta final', 'quien' => $areaNombre, 'estado' => $eJ === 'solicitado' ? 'actual' : ($eJ === 'negado' ? 'alto' : 'hecho')];
    }
}
$negadoJ = $eJ === 'negado' || ($eJ === 'por_subsanar' && !$puedeJ);
if (!$negadoJ) {
    if ($emitido) {
        $pasosJ[] = ['titulo' => 'Justificante emitido', 'quien' => $areaNombre, 'estado' => 'hecho'];
    }
    $pasosJ[] = ['titulo' => 'Oficio firmado', 'quien' => $areaNombre, 'estado' => $eJ !== 'aprobado' ? 'futuro' : match ((string) $j['oficio_estado']) { 'firmado' => 'hecho', 'cancelado' => 'alto', default => 'actual' }];
}
$limiteJ = !empty($j['responder_antes']) ? date('d/m/Y', (int) strtotime((string) $j['responder_antes'])) : '';
Portada::poner([
    'sobre' => $esAlumnoJ ? 'Tu justificante' : (string) $j['alumno'],
    'dato' => match (true) {
        $eJ === 'aprobado' && $j['oficio_estado'] === 'cancelado' => 'El oficio se canceló',
        $eJ === 'aprobado' => 'Las faltas quedaron justificadas',
        $eJ === 'solicitado' => $esAlumnoJ ? 'Está en revisión' : 'Te toca responder',
        $puedeJ => $esAlumnoJ ? 'Corrígelo: tienes una oportunidad' : 'Lo está corrigiendo el alumno',
        default => 'No procedió',
    },
    'texto' => match (true) {
        $eJ === 'solicitado' && $limiteJ !== '' => 'Se responde a más tardar el ' . $limiteJ . '.',
        $puedeJ => 'A más tardar el ' . date('d/m/Y', (int) strtotime(Justificantes::limiteSubsanar($j))) . '.',
        default => '',
    },
    'pasos' => $pasosJ,
]);

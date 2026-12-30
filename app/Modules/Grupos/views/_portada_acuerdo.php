<?php
/** Portada del acuerdo de evaluación de un grupo, para el profesor. Solo conteos: no nombra a quien falta o rechazó. Variables: $g, $alumnos, $acuerdo, $firmados. */
use App\Core\Auth;
use App\Core\Portada;

$conFirmaA = $acuerdo && $acuerdo['solicitud_id'];
$totalA = count($acuerdo['firmantes'] ?? []);
$abiertoA = $conFirmaA && $acuerdo['abierto'];
$cerroA = $conFirmaA && $acuerdo['firma_estado'] === 'completada';
$profA = (int) $g['profesor_id'] === Auth::id() ? 'Tú' : (string) $g['profesor'];
$pasosA = [
    ['titulo' => 'Aceptar alumnos', 'quien' => $alumnos ? count($alumnos) . ' en el grupo' : $profA, 'estado' => $alumnos || $acuerdo ? 'hecho' : 'actual'],
    ['titulo' => 'Subir acuerdo', 'quien' => $profA, 'estado' => $acuerdo ? 'hecho' : ($alumnos ? 'actual' : 'futuro')],
];
if (!$acuerdo || $conFirmaA) {
    if ($acuerdo && $acuerdo['firma_profesor'] !== null) {
        $pasosA[] = ['titulo' => 'Tu firma', 'quien' => $profA, 'estado' => match (true) { $acuerdo['firma_profesor'] === 'firmado' => 'hecho', $acuerdo['firma_profesor'] === 'rechazado', !$abiertoA => 'alto', default => 'actual' }];
    }
    $pasosA[] = ['titulo' => 'Firman alumnos', 'quien' => $acuerdo ? $firmados . ' de ' . $totalA : 'Alumnos', 'estado' => $cerroA ? 'hecho' : ($abiertoA ? 'actual' : ($acuerdo ? 'alto' : 'futuro'))];
    if (!$acuerdo || $abiertoA || $cerroA) {
        $pasosA[] = ['titulo' => 'Acuerdo cerrado', 'quien' => 'Queda guardado', 'estado' => $cerroA ? 'hecho' : 'futuro'];
    }
}
Portada::poner([
    'sobre' => 'Grupo ' . $g['grupo'] . ' · ' . $g['periodo'],
    'dato' => match (true) {
        !$acuerdo => $alumnos ? 'Sube tu acuerdo de evaluación' : 'Acepta primero a tus alumnos',
        !$conFirmaA => 'El acuerdo está publicado',
        $cerroA => 'El acuerdo ya tiene todas las firmas',
        $abiertoA => $firmados . ' de ' . $totalA . ' alumnos firmaron',
        $acuerdo['firma_estado'] !== 'en_ruta' => 'La recolección de firmas se detuvo',
        default => 'El plazo para firmar terminó: ' . $firmados . ' de ' . $totalA . ' firmaron',
    },
    'texto' => $abiertoA ? 'Se firma hasta el ' . date('d/m/Y, H:i', (int) strtotime((string) $acuerdo['vence_en'])) . ' h.' : ($acuerdo && !$conFirmaA ? 'No pide firma.' : ''),
    'pasos' => $pasosA,
]);

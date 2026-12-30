<?php
/** Portada de una solicitud de firma: a quién se espera y la ruta real (docs/DISENO_VISUAL.md). Variables: $s, $firmantes, $meToca. */
use App\Core\Auth;
use App\Core\Portada;

$cuentaF = array_count_values(array_column($firmantes, 'estado'));
$firmaron = $cuentaF['firmado'] ?? 0;
$rechazaron = $cuentaF['rechazado'] ?? 0;
$totalF = count($firmantes);
$detenida = in_array($s['estado'], ['rechazada', 'cancelada', 'vencida'], true);
$enTurno = null;
$pasosF = [['titulo' => 'Enviar a firma', 'quien' => (string) $s['creador'], 'estado' => 'hecho']];
if ($s['modo'] === 'secuencial') {
    foreach ($firmantes as $f) {
        $turno = $f['estado'] === 'pendiente' && (int) $f['orden'] === (int) $s['paso_actual'];
        if ($turno) {
            $enTurno = (string) $f['nombre'];
        }
        // Detenida la solicitud, los turnos que ya no llegarán no se pintan: parecerían pendientes.
        if ($f['estado'] === 'pendiente' && $detenida && (!$turno || $s['estado'] === 'rechazada')) {
            continue;
        }
        $pasosF[] = ['titulo' => $f['estado'] === 'rechazado' ? 'Rechazó' : 'Firma', 'quien' => (int) ($f['usuario_id'] ?? 0) === Auth::id() ? 'Tú' : (string) $f['nombre'],
            'estado' => match (true) { $f['estado'] === 'firmado' => 'hecho', $f['estado'] === 'rechazado', $turno && $detenida => 'alto', $turno => 'actual', default => 'futuro' }];
    }
} else {
    // En paralela firman en cualquier orden: solo el conteo, sin nombres (puede ser un grupo completo de alumnos).
    $pasosF[] = ['titulo' => 'Reunir firmas', 'quien' => $firmaron . ' de ' . $totalF, 'estado' => $s['estado'] === 'completada' ? 'hecho' : ($detenida ? 'alto' : 'actual')];
}
if (!$detenida && !$rechazaron) {
    $pasosF[] = ['titulo' => 'Documento firmado', 'quien' => (string) $s['creador'], 'estado' => $s['estado'] === 'completada' ? 'hecho' : 'futuro'];
}
Portada::poner([
    'sobre' => $meToca ? 'Te toca firmar' : (string) $s['folio'],
    'dato' => (string) $s['titulo'],
    'texto' => match (true) {
        $meToca => 'Lo envió ' . $s['creador'] . (!empty($s['vence_en']) ? '. Se firma antes del ' . date('d/m/Y, H:i', (int) strtotime((string) $s['vence_en'])) . ' h' : '') . '.',
        $s['estado'] === 'completada' => 'Ya tiene todas las firmas. Puedes descargarlo.',
        $s['estado'] === 'rechazada' => 'Se cerró con un rechazo. Para continuar hay que enviar una solicitud nueva.',
        $s['estado'] === 'cancelada' => 'Se canceló antes de completarse.',
        $s['estado'] === 'vencida' => 'El plazo para firmar terminó.',
        $enTurno !== null => 'Falta la firma de ' . $enTurno . '.',
        default => 'Faltan ' . ($totalF - $firmaron - $rechazaron) . ' de ' . $totalF . ' firmas.',
    },
    'boton' => $meToca ? ['texto' => 'Firmar', 'href' => '#firmar'] : null,
    'pasos' => $pasosF,
]);

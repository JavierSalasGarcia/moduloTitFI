<?php
/** Portada de una reunión: cuándo es o qué falta para saberlo, y la ruta de la cita (docs/DISENO_VISUAL.md). Variables: $reunion, $panel, $avance. */
use App\Core\Auth;
use App\Core\Portada;

$estR = (string) $reunion['estado'];
$borradorR = in_array($estR, ['borrador', 'precargada'], true);
$abiertaR = in_array($estR, ['convocada', 'en_respuesta'], true);
$conFecha = !empty($reunion['fecha_confirmada']);
$cerradaR = in_array($estR, ['finalizada', 'cancelada'], true);
$yaPaso = $conFecha && strtotime($reunion['fecha_confirmada'] . ' ' . $reunion['hora_confirmada_fin']) < time();
$vencidaR = $abiertaR && $reunion['rango_fin'] < date('Y-m-d');
$presidoR = (int) $reunion['organizador_id'] === Auth::id();
$convocoR = $presidoR || (int) $reunion['creador_id'] === Auth::id();
$respondieron = (int) ($avance['respondieron'] ?? 0);
$invitados = (int) ($avance['total'] ?? 0);
$todosR = $invitados > 0 && $respondieron >= $invitados;
$conMinuta = (int) ($avance['minutas'] ?? 0) > 0;
$yaRespondiR = (bool) array_filter($reunion['horarios'] ?? [], static fn(array $h): bool => ($h['mi_estado'] ?? null) !== null);
$presideR = $presidoR ? 'Tú' : (string) ($reunion['presidente_nombre'] ?? 'Quien preside');
$convocaR = (int) $reunion['creador_id'] === Auth::id() ? 'Tú' : (string) ($reunion['creador_nombre'] ?? 'Quien convoca');
$fechaR = $conFecha ? fecha_corta_dia((string) $reunion['fecha_confirmada']) . ', ' . substr((string) $reunion['hora_confirmada_inicio'], 0, 5) . ' a ' . substr((string) $reunion['hora_confirmada_fin'], 0, 5) . ' h' : '';
// Quien preside puede decidir con la primera respuesta; no tiene que esperar a todas.
$puedeElegir = $abiertaR && !$conFecha && ($todosR || ($presidoR && $respondieron > 0));

$pasosR = [
    ['titulo' => 'Convocar', 'quien' => $convocaR, 'estado' => $borradorR ? ($conFecha ? 'hecho' : 'actual') : 'hecho'],
    ['titulo' => 'Disponibilidad', 'quien' => $invitados ? $respondieron . ' de ' . $invitados . ' respondieron' : 'Personas invitadas',
        'estado' => $conFecha ? 'hecho' : ($borradorR ? 'futuro' : ($cerradaR ? 'alto' : ($puedeElegir ? 'hecho' : 'actual')))],
];
if (!$cerradaR || $conFecha) {
    $pasosR[] = ['titulo' => 'Elegir horario', 'quien' => $presideR, 'estado' => $conFecha ? 'hecho' : ($puedeElegir ? 'actual' : 'futuro')];
    $pasosR[] = ['titulo' => 'Reunión', 'quien' => $conFecha ? date('d/m/Y', (int) strtotime((string) $reunion['fecha_confirmada'])) : 'Todas las personas', 'estado' => !$conFecha ? 'futuro' : ($yaPaso || $cerradaR ? 'hecho' : 'actual')];
    if ($conMinuta || !$cerradaR) {
        $pasosR[] = ['titulo' => 'Minuta', 'quien' => 'Quien asistió', 'estado' => $conMinuta ? 'hecho' : ($yaPaso ? 'actual' : 'futuro')];
    }
}
$pasosR[] = ['titulo' => $estR === 'cancelada' ? 'Cancelada' : 'Cierre', 'quien' => $presideR, 'estado' => $cerradaR ? 'hecho' : ($yaPaso && $conMinuta ? 'actual' : 'futuro')];

[$sobreR, $datoR, $textoR, $botonR] = match (true) {
    $cerradaR => ['Reunión terminada', $fechaR !== '' ? 'Fue el ' . $fechaR : 'Se cerró sin fecha confirmada', 'La conversación y los archivos quedaron guardados para consulta.', null],
    $conFecha && $yaPaso => ['La fecha ya pasó', $fechaR, $conMinuta ? 'La minuta ya está compartida.' : 'Falta compartir la minuta con quienes asistieron.',
        $conMinuta ? null : ['texto' => 'Compartir la minuta', 'href' => url('reuniones/minutas/nueva?reunion=' . (int) $reunion['id'])]],
    $conFecha => ['Fecha confirmada', $fechaR, 'Guárdala en tu calendario para que no se te pase.',
        ['texto' => 'Agregar a Outlook', 'href' => \App\Modules\Reuniones\Services\IcsReunion::enlaceOutlook($reunion, 'reuniones/' . (int) $reunion['id'])]],
    $borradorR => ['Aún no se envía', $convocoR ? 'Revisa los datos y envía la convocatoria' : 'La convocatoria está en preparación', 'Cuando se envíe, cada persona marcará en qué horarios puede.', $convocoR ? ['texto' => 'Ir a enviarla', 'href' => '#acciones-reunion'] : null],
    $presidoR => [$respondieron . ' de ' . $invitados . ' personas respondieron', $respondieron > 0 ? 'Ya puedes elegir el horario' : 'Esperas las primeras respuestas',
        $vencidaR ? 'El periodo propuesto ya terminó; aún puedes confirmar una fecha.' : 'No es necesario esperar a todas las personas.', $respondieron > 0 ? ['texto' => 'Elegir el horario', 'href' => '#disponibilidad'] : null],
    empty($reunion['participante_id']) => ['En espera de respuestas', $respondieron . ' de ' . $invitados . ' personas respondieron', $presideR . ' elige la fecha con esas respuestas.', null],
    !$yaRespondiR => ['Te toca a ti', 'Marca en qué horarios puedes', 'Con las respuestas, ' . $presideR . ' elegirá la fecha.', ['texto' => 'Marcar mis horarios', 'href' => '#disponibilidad']],
    default => ['Ya respondiste', 'Falta que se elija la fecha', $presideR . ' la elige y te avisamos.', null],
};
Portada::poner(['sobre' => $sobreR, 'dato' => $datoR, 'texto' => $textoR, 'boton' => $botonR, 'pasos' => $pasosR]);

<?php
/** Portada de un evento: cuándo es y, si da puntos de formación integral, la ruta de la asistencia de quien lo abre. Variables: $ev, $asistencia. */
use App\Core\Portada;
use App\Modules\Eventos\Asistencias;

$iniE = (int) strtotime((string) $ev['inicio']);
$datosE = ['sobre' => fecha_corta_dia(date('Y-m-d', $iniE)) . (date('H:i', $iniE) !== '00:00' ? ', ' . date('H:i', $iniE) . ' h' : '') . (trim((string) ($ev['lugar'] ?? '')) !== '' ? ' · ' . $ev['lugar'] : ''), 'dato' => (string) $ev['titulo']];
if (Asistencias::aplica($ev)) {
    $finE = Asistencias::fin($ev) < time();
    $eaE = $asistencia['estado'] ?? null;
    $plazoE = Asistencias::constanciaPermitida($ev);
    $conConstancia = ($asistencia['metodo'] ?? '') === 'constancia';
    $pasosE = [
        ['titulo' => 'Evento', 'quien' => (string) $ev['depto'], 'estado' => $finE ? 'hecho' : ($iniE <= time() ? 'actual' : 'futuro')],
        ['titulo' => 'Tu registro', 'quien' => 'Tú', 'estado' => $eaE ? 'hecho' : ($plazoE ? 'actual' : ($finE ? 'alto' : 'futuro'))],
    ];
    if ($conConstancia) {
        $pasosE[] = ['titulo' => 'Revisión', 'quien' => 'Difusión Cultural', 'estado' => $eaE === 'pendiente' ? 'actual' : ($eaE === 'rechazada' ? 'alto' : 'hecho')];
    }
    if ($eaE !== 'rechazada' && ($eaE || $plazoE || !$finE)) {
        $pasosE[] = ['titulo' => 'Asistencia validada', 'quien' => 'Folio y puntos', 'estado' => $eaE === 'validada' ? 'hecho' : 'futuro'];
    }
    $datosE['pasos'] = $pasosE;
}
Portada::poner($datosE);

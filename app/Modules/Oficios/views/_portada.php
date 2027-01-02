<?php
/** Portada de un oficio: quién lo tiene y si ya llegó a su destinatario (docs/DISENO_VISUAL.md). Variables: $o, $historial, $area, $faltaAviso, $puedeFirmar. */
use App\Core\Portada;
use App\Modules\Oficios\Services\Lote;

$eO = (string) $o['estado'];
$turnoO = \App\Modules\Oficios\Services\Firmas::turno($o);
$segO = \App\Modules\Oficios\Services\Firmas::segunda($o);
$tit1O = (string) ($area['firmante']['nombre'] ?? 'Titular del área');
$tit2O = $segO !== '' ? (string) (\App\Modules\Oficios\Services\Areas::de($segO)['firmante']['nombre'] ?? 'Titular del área') : '';
$titO = $turnoO === 2 || ($eO === 'firmado' && $segO !== '') ? $tit2O : $tit1O;   // a quien le toca ahora
$destO = (string) ($o['dest'][0]['nombre'] ?? 'Destinatario') . (count($o['dest']) > 1 ? ' y ' . (count($o['dest']) - 1) . ' más' : '');
$ultO = static function (array $q, int $desde = 0) use ($historial): ?array {
    $r = null;
    foreach ($historial as $h) {
        if ((int) $h['id'] > $desde && in_array($h['accion'], $q, true) && (int) $h['id'] > (int) ($r['id'] ?? 0)) {
            $r = $h;
        }
    }
    return $r;
};
$vuelveO = $eO === 'borrador' && $o['numero'] !== null;   // ya se había enviado: lo devolvieron o se editó
$avisoO = '';
$entregaMal = false;
if ($eO === 'cancelado') {
    $pasosO = [['titulo' => 'Redactar', 'quien' => (string) $o['autor'], 'estado' => 'hecho'], ['titulo' => 'Cancelado', 'quien' => (string) ($ultO(['cancelado'])['nombre'] ?? ''), 'estado' => 'alto']];
    $avisoO = (string) $o['motivo_cancelacion'];
} else {
    $pasosO = [['titulo' => 'Redactar y enviar', 'quien' => (string) $o['autor'], 'estado' => $eO === 'borrador' && !$vuelveO ? 'actual' : 'hecho']];
    if ($vuelveO) {
        if ($o['observacion']) {
            $pasosO[] = ['titulo' => 'Devuelto', 'quien' => $titO, 'estado' => 'hecho'];
        }
        $pasosO[] = ['titulo' => 'Corregir y reenviar', 'quien' => (string) $o['autor'], 'estado' => 'actual'];
    }
    if ($segO !== '') {
        $pasosO[] = ['titulo' => 'Primera firma', 'quien' => $tit1O, 'estado' => $turnoO === 2 || $eO === 'firmado' ? 'hecho' : ($eO === 'en_firma' ? 'actual' : 'futuro')];
        $pasosO[] = ['titulo' => 'Segunda firma', 'quien' => $tit2O, 'estado' => $eO === 'firmado' ? 'hecho' : ($turnoO === 2 && $eO === 'en_firma' ? 'actual' : 'futuro')];
    } else {
        $pasosO[] = ['titulo' => 'Firmar', 'quien' => $eO === 'firmado' ? (string) ($ultO(['firmado'])['nombre'] ?? $titO) : $titO, 'estado' => $eO === 'firmado' ? 'hecho' : ($eO === 'en_firma' ? 'actual' : 'futuro')];
    }
    $corteO = (int) ($ultO(['firmado', 'sustituido'])['id'] ?? 0);
    $entO = $eO === 'firmado' ? (string) ($ultO(['correo', 'correo_fallo', 'sin_correo', 'entrega_externa', 'aviso_sustitucion'], $corteO)['accion'] ?? '') : '';
    $avanceO = $eO === 'firmado' ? \App\Modules\Oficios\Services\Entrega::avance($o) : [];   // con implicados, se entrega a varias personas
    if ($avanceO) {
        $estadosO = array_column($avanceO, 'estado');
        $entO = array_intersect(['fallo', 'enviando', 'pendiente'], $estadosO) ? 'correo_fallo' : (in_array('sin_correo', $estadosO, true) ? 'sin_correo' : 'correo');
    }
    $siO = $eO === 'firmado' && ($ultO(['confirmado', 'confirmado_quitado'])['accion'] ?? '') === 'confirmado';
    $entregaMal = !$faltaAviso && in_array($entO, ['correo_fallo', 'sin_correo'], true);
    $pasosO[] = ['titulo' => 'Entregar', 'quien' => $destO, 'estado' => match (true) {
        $eO !== 'firmado' => 'futuro', $faltaAviso => 'actual', $siO, in_array($entO, ['correo', 'aviso_sustitucion'], true) => 'hecho', default => 'actual' }];
    if (!empty(Lote::datos($o)['confirmar'])) {
        $pasosO[] = ['titulo' => 'Confirmar recibido', 'quien' => $destO, 'estado' => $siO ? 'hecho' : ($eO === 'firmado' && $o['fecha'] <= date('Y-m-d') && in_array($entO, ['correo', 'aviso_sustitucion'], true) ? 'actual' : 'futuro')];
    }
    if ($eO === 'firmado') {
        $avisoO = match (true) {
            $faltaAviso => 'Falta avisar de la versión nueva a su destinatario.',
            $avanceO && $entO !== 'correo' => 'Falta entregarlo a ' . count(array_filter($estadosO, static fn(string $x): bool => !in_array($x, ['enviado', 'otro_medio'], true))) . ' de ' . count($avanceO) . ' personas implicadas.',
            $avanceO !== [] => 'Se entregó a todas las personas implicadas.',
            $entO === 'sin_correo' => 'No tiene correo registrado: entrégalo por otro medio.',
            $entO === 'correo_fallo' => 'El correo no salió: entrégalo por otro medio.',
            $entO === 'entrega_externa' => 'El envío se hace fuera de la plataforma.',
            $entO === 'correo' => 'Se envió por correo.',
            default => '',
        };
    }
}
Portada::poner([
    'sobre' => ($o['numero_texto'] ?: 'Borrador sin número') . ' · para ' . $destO,
    'dato' => (string) $o['asunto'],
    'texto' => match ($eO) { 'borrador' => $vuelveO ? 'Hay que corregirlo y volver a enviarlo a firma.' : 'Falta enviarlo a firma.', 'en_firma' => $puedeFirmar ? 'Te toca firmarlo.' : 'Espera la firma de ' . $titO . '.', default => $avisoO },
    'pasos' => $pasosO,
]);

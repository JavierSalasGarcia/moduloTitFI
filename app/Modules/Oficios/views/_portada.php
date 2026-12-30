<?php
/** Portada de un oficio: quién lo tiene y si ya llegó a su destinatario (docs/DISENO_VISUAL.md). Variables: $o, $historial, $area, $faltaAviso, $puedeFirmar. */
use App\Core\Portada;
use App\Modules\Oficios\Services\Lote;

$eO = (string) $o['estado'];
$titO = (string) ($area['firmante']['nombre'] ?? 'Titular del área');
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
    $pasosO[] = ['titulo' => 'Firmar', 'quien' => $eO === 'firmado' ? (string) ($ultO(['firmado'])['nombre'] ?? $titO) : $titO, 'estado' => $eO === 'firmado' ? 'hecho' : ($eO === 'en_firma' ? 'actual' : 'futuro')];
    $corteO = (int) ($ultO(['firmado', 'sustituido'])['id'] ?? 0);
    $entO = $eO === 'firmado' ? (string) ($ultO(['correo', 'correo_fallo', 'sin_correo', 'entrega_externa', 'aviso_sustitucion'], $corteO)['accion'] ?? '') : '';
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

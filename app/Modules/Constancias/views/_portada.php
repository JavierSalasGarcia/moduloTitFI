<?php
/** Portada de una constancia, para quien la solicita y para quien la firma (docs/DISENO_VISUAL.md). Variables: $s. */
use App\Core\Auth;
use App\Core\Portada;

$eC = (string) $s['estado'];
$solC = (int) $s['solicitante_id'] === Auth::id() ? 'Tú' : (string) $s['solicitante_nombre'];
$firC = (int) $s['firmante_id'] === Auth::id() ? 'Tú' : (string) $s['firmante_nombre'];
$pasosC = [['titulo' => 'Redactar y enviar', 'quien' => $solC, 'estado' => $eC === 'borrador' ? 'actual' : 'hecho']];
if ($eC === 'cancelada') {
    $pasosC[] = ['titulo' => 'Descartada', 'quien' => $solC, 'estado' => 'alto'];
} else {
    if ($eC === 'devuelta') {
        $pasosC[] = ['titulo' => 'Devuelta sin firmar', 'quien' => $firC, 'estado' => 'hecho'];
        $pasosC[] = ['titulo' => 'Corregir y reenviar', 'quien' => $solC, 'estado' => 'actual'];
    }
    $pasosC[] = ['titulo' => 'Revisar y firmar', 'quien' => $firC, 'estado' => $eC === 'firmada' ? 'hecho' : ($eC === 'en_firma' ? 'actual' : 'futuro')];
    $pasosC[] = ['titulo' => 'Constancia lista', 'quien' => $solC, 'estado' => $eC === 'firmada' ? 'hecho' : 'futuro'];
}
Portada::poner([
    'sobre' => (string) ($s['folio'] ?: 'Sin folio todavía'),
    'dato' => match ($eC) {
        'borrador' => $solC === 'Tú' ? 'Revísala y envíala a firma' : 'Está en preparación',
        'en_firma' => $firC === 'Tú' ? 'Te toca firmarla' : 'Espera la firma de ' . $firC,
        'devuelta' => $solC === 'Tú' ? 'Corrígela y vuelve a enviarla' : 'La está corrigiendo ' . $solC,
        'firmada' => 'La constancia está firmada',
        default => 'Se descartó esta constancia',
    },
    'texto' => $eC === 'en_firma' && $firC === 'Tú' ? 'La solicitó ' . $s['solicitante_nombre'] . '.' : ($eC === 'firmada' ? 'Ya se puede descargar.' : ''),
    'pasos' => $pasosC,
]);

<?php
/**
 * Portada de una solicitud a los HH. Consejos. La ruta termina en «Pasa a reunión»: el resultado del caso solo lo ven quienes lo
 * gestionan o están mencionados en él. Variables: $s, $soy, $coord, $deTit, $necesitaEscaneado, $caso.
 */
use App\Core\Portada;

$eS = (string) $s['estado'];
$conVobo = in_array($eS, ['visto_bueno', 'incorporada'], true);
$quienS = $soy ? 'Tú' : (string) $nombreSol;
$coordS = $coord ? 'Tú' : (string) $s['coordinacion'];
if ($deTit) {
    $pasosS = [
        ['titulo' => 'Firmas en línea', 'quien' => 'Asesor y coasesor', 'estado' => 'hecho'],
        ['titulo' => 'Envío', 'quien' => (string) $s['coordinacion'], 'estado' => $eS === 'devuelta' ? 'actual' : 'hecho'],
    ];
} else {
    $pasosS = [
        ['titulo' => $eS === 'devuelta' ? 'Corregir y reenviar' : 'Redacción', 'quien' => $quienS, 'estado' => in_array($eS, ['borrador', 'devuelta'], true) ? 'actual' : 'hecho'],
        ['titulo' => $s['vobo_tipo'] === 'enterado' ? 'De enterado' : 'Visto bueno', 'quien' => $coordS, 'estado' => $conVobo ? 'hecho' : ($eS === 'enviada' ? 'actual' : 'futuro')],
    ];
    if ($necesitaEscaneado) {
        $pasosS[] = ['titulo' => 'Oficio firmado', 'quien' => $quienS, 'estado' => !empty($s['escaneado_ruta']) ? 'hecho' : ($eS === 'visto_bueno' ? 'actual' : 'futuro')];
    }
}
$faltaOficio = $necesitaEscaneado && $eS === 'visto_bueno' && empty($s['escaneado_ruta']);
$pasosS[] = ['titulo' => 'Pasa a reunión', 'quien' => 'Subdirección Académica', 'estado' => $eS === 'incorporada' ? ($caso ? 'hecho' : 'alto') : ($eS === 'visto_bueno' && !$faltaOficio ? 'actual' : 'futuro')];
Portada::poner([
    'sobre' => 'Solicitud ' . $s['folio'],
    'dato' => match ($eS) {
        'borrador' => $soy ? 'Termínala y envíala a la coordinación' : 'Está en preparación',
        'enviada' => $coord ? 'Te toca dar el visto bueno' : 'La revisa ' . $s['coordinacion'],
        'devuelta' => $soy && !$deTit ? 'Corrígela y vuelve a enviarla' : 'Se devolvió con observaciones',
        'visto_bueno' => $faltaOficio && $soy ? 'Falta subir el oficio firmado' : 'En espera de una reunión del Consejo',
        'incorporada' => $caso ? 'Ya es un caso de la reunión' : 'Su caso se retiró de la reunión',
        default => 'Se canceló esta solicitud',
    },
    'texto' => $eS === 'incorporada' && $caso ? 'El resultado se consulta en «Menciones en Consejo».' : '',
    'pasos' => $eS === 'cancelada' ? [['titulo' => 'Redacción', 'quien' => $quienS, 'estado' => 'hecho'], ['titulo' => 'Cancelada', 'quien' => $quienS, 'estado' => 'alto']] : $pasosS,
]);

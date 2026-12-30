<?php
/** Portada de una reunión de los HH. Consejos (solo la abre quien los gestiona). Variables: $r, $asuntos, $oficios. */
use App\Core\Portada;

$acaFin = !empty($r['academico_fin']);
$gobFin = !empty($r['gobierno_fin']);
$pasosRe = [
    ['titulo' => 'Casos', 'quien' => $asuntos ? count($asuntos) . ' capturados' : 'Por capturar', 'estado' => $asuntos ? 'hecho' : 'actual', 'url' => '#paso-casos'],
    ['titulo' => 'Consejo Académico', 'quien' => !empty($r['academico_fecha']) ? date('d/m/Y', (int) strtotime((string) $r['academico_fecha'])) : 'Sesión', 'url' => '#paso-academico',
        'estado' => $acaFin ? 'hecho' : ($gobFin ? 'alto' : ($asuntos && in_array($r['estado'], ['preparacion', 'academico'], true) ? 'actual' : 'futuro'))],
    ['titulo' => 'Consejo de Gobierno', 'quien' => !empty($r['gobierno_fecha']) ? date('d/m/Y', (int) strtotime((string) $r['gobierno_fecha'])) : 'Sesión', 'url' => '#paso-gobierno',
        'estado' => $gobFin ? 'hecho' : ($acaFin || $r['estado'] === 'gobierno' ? 'actual' : 'futuro')],
    ['titulo' => 'Dictámenes', 'quien' => 'Subdirección Académica', 'estado' => $oficios ? 'hecho' : ($gobFin ? 'actual' : 'futuro'), 'url' => '#paso-dictamenes'],
];
Portada::poner([
    'sobre' => (string) $r['etiqueta'],
    'dato' => match (true) {
        !$asuntos => 'Captura los casos de la reunión',
        $gobFin && $oficios => 'Los dictámenes ya se generaron',
        $gobFin => 'Genera los dictámenes',
        $acaFin || $r['estado'] === 'gobierno' => 'Sigue la sesión del Consejo de Gobierno',
        default => 'Sigue la sesión del Consejo Académico',
    },
    'texto' => $gobFin && !$acaFin ? 'La sesión del Consejo Académico no se marcó como terminada.' : '',
    'pasos' => $pasosRe,
]);

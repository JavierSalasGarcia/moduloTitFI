<?php
/** Portada de quien revisa un protocolo. Doble ciego: ni pasante, ni asesoría, ni otras personas revisoras, ni el sentido del dictamen. Variables: $a, $r, $editable. */
use App\Core\Portada;

$firmadaV = $a['estado'] === 'firmada';
$listoV = $a['estado'] === 'borrador' && !empty($a['propuesta']) && $a['requiere_coord'] !== null;
$cortadaV = !$editable && !$firmadaV;
$dictV = $r['estado'] === 'dictaminada';
Portada::poner([
    'sobre' => 'Protocolo ' . $r['folio'],
    'dato' => $firmadaV ? 'Ya entregaste tu revisión' : ($cortadaV ? 'Esta revisión ya no está disponible' : 'Entrega tu revisión antes del ' . fecha_corta_dia((string) $a['fecha_limite'])),
    'texto' => $firmadaV || $cortadaV ? '' : ($listoV ? 'Tu borrador está completo: falta firmarlo.' : 'Lee el protocolo, escribe tus recomendaciones y firma.'),
    'pasos' => [
        ['titulo' => 'Asignado', 'quien' => 'Comité', 'estado' => 'hecho'],
        ['titulo' => 'Leer y observar', 'quien' => 'Tú', 'estado' => $firmadaV || $listoV ? 'hecho' : ($cortadaV ? 'alto' : 'actual')],
        ['titulo' => 'Firmar', 'quien' => 'Tú', 'estado' => $firmadaV ? 'hecho' : ($listoV ? ($cortadaV ? 'alto' : 'actual') : 'futuro')],
        ['titulo' => 'Dictamen', 'quien' => 'Comité', 'estado' => $dictV ? 'hecho' : ($firmadaV ? 'actual' : 'futuro')],
    ],
]);

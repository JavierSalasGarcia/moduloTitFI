<?php
/** Portada de la firma de un formato: quién firma antes y después. En el protocolo el paso siguiente es solo «Comité» (doble ciego). Variables: $f, $firmantesDoc, $docClave, $asunto. */
use App\Core\Portada;

$pasosX = [];
$todasX = true;
foreach ($firmantesDoc as $x) {
    $todasX = $todasX && $x['estado'] === 'firmada';
    $pasosX[] = ['titulo' => 'Firma ' . mb_strtolower(\App\Modules\Titulacion\Services\FirmasExternas::etiquetaRol((string) $x['rol'])), 'quien' => (int) $x['id'] === (int) $f['id'] ? 'Tú' : (string) $x['nombre'],
        'estado' => $x['estado'] === 'firmada' ? 'hecho' : ($x['estado'] === 'pendiente' ? 'actual' : 'futuro')];
}
$pasosX[] = ['titulo' => match ($docClave) { 'protocolo_firmado' => 'Revisión', 'solicitud_coasesoria' => 'Consejos', default => 'Validación' },
    'quien' => match ($docClave) { 'protocolo_firmado' => 'Comité de titulación', 'solicitud_coasesoria' => 'HH. Consejos', default => 'Titulación' }, 'estado' => $todasX ? 'actual' : 'futuro'];
Portada::poner([
    'sobre' => $f['estado'] === 'firmada' ? 'Ya firmaste' : ($f['estado'] === 'espera' ? 'Aún no es tu turno' : 'Te toca firmar'),
    'dato' => (string) $asunto,
    'texto' => $f['rol'] === 'pasante' ? '' : 'De ' . $alumno . '.',
    'pasos' => $pasosX,
]);

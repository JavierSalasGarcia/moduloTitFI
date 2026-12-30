<?php
/** Portada de la solicitud de acceso de un egresado, abierta por enlace. Sin prevalidación ni nombre de quien revisa. Variables: $s, $docs. */
use App\Core\Portada;

$eEg = (string) $s['estado'];
$verif = $eEg !== 'sin_verificar';
$venc = $eEg === 'aprobada' && !(!empty($s['clave_expira']) && strtotime((string) $s['clave_expira']) > time());
$pasosEg = [
    ['titulo' => 'Solicitud', 'quien' => 'Tú', 'estado' => 'hecho'],
    ['titulo' => 'Verificar correo', 'quien' => 'Tú', 'estado' => $verif ? 'hecho' : 'actual'],
];
if ($eEg !== 'rechazada') {
    $pasosEg[] = ['titulo' => 'Subir documentos', 'quien' => 'Tú', 'estado' => $eEg === 'requiere_docs' ? 'actual' : ($verif ? 'hecho' : 'futuro')];
}
$pasosEg[] = ['titulo' => 'Revisión', 'quien' => 'Evaluación Profesional', 'estado' => match ($eEg) { 'pendiente' => 'actual', 'aprobada', 'activa' => 'hecho', 'rechazada' => 'alto', default => 'futuro' }];
if ($eEg !== 'rechazada') {
    $pasosEg[] = ['titulo' => 'Crear contraseña', 'quien' => 'Tú', 'estado' => $eEg === 'activa' ? 'hecho' : ($eEg === 'aprobada' ? ($venc ? 'alto' : 'actual') : 'futuro')];
}
Portada::poner([
    'dato' => match ($eEg) { 'sin_verificar' => 'Verifica tu correo', 'requiere_docs' => !empty($s['motivo']) ? 'Corrige tus documentos' : 'Sube tus documentos', 'pendiente' => 'Tu solicitud está en revisión', 'aprobada' => $venc ? 'El enlace para tu contraseña venció' : 'Crea tu contraseña', 'activa' => 'Tu cuenta está activa', default => 'La solicitud no procedió' },
    'pasos' => $pasosEg,
]);

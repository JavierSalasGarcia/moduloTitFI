<?php
declare(strict_types=1);

use App\Modules\Seguridad\SeguridadController;

return [
    'clave' => 'seguridad',
    // Catálogo de consulta del asistente (docs/ASISTENTE_JEV_GEMINI.md).
    'consulta' => [
        ['ruta' => 'seguridad', 'descripcion' => 'Segundo factor de autenticación, huella o llave de acceso para tu cuenta.', 'palabras' => 'contraseña mfa totp huella llave acceso seguridad'],
    ],
    'menu'  => [
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Mi seguridad (segundo factor)', 'ruta' => 'seguridad', 'orden' => 98, 'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor', 'alumno', 'bibliotecario']],
    ],
    'rutas' => [
        'GET /seguridad' => [SeguridadController::class, 'index'],
        'GET /seguridad/biometria/registro-challenge' => [SeguridadController::class, 'biometriaRegistroChallenge'],
        'POST /seguridad/biometria/registrar' => [SeguridadController::class, 'registrarBiometria'],
        'POST /seguridad/biometria/eliminar' => [SeguridadController::class, 'eliminarBiometria'],
        'GET /seguridad/totp/generar' => [SeguridadController::class, 'totpGenerar'],
        'POST /seguridad/totp/vincular' => [SeguridadController::class, 'totpVincular'],
        'POST /seguridad/totp/desvincular' => [SeguridadController::class, 'totpDesvincular'],
    ],
];

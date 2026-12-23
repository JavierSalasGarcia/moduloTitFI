<?php
declare(strict_types=1);

use App\Modules\Seguridad\SeguridadController;

return [
    'clave' => 'seguridad',
    // Catálogo de consulta del asistente (docs/ASISTENTE_JEV_GEMINI.md).
    'consulta' => [
        ['ruta' => 'seguridad/llaves-mcp', 'descripcion' => 'Llaves MCP: genera, consulta y revoca las llaves con las que un asistente de IA usa Traza FI.', 'palabras' => 'mcp llave llaves asistente inteligencia artificial antigravity conectar token', 'roles' => ['admin']],
        ['ruta' => 'seguridad', 'descripcion' => 'Segundo factor de autenticación, huella o llave de acceso para tu cuenta.', 'palabras' => 'contraseña mfa totp huella llave acceso seguridad'],
    ],
    'menu'  => [
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Mi seguridad (segundo factor)', 'ruta' => 'seguridad', 'orden' => 98, 'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor', 'alumno', 'bibliotecario']],
        ['seccion' => 'ADMINISTRACIÓN', 'titulo' => 'Llaves MCP', 'ruta' => 'seguridad/llaves-mcp', 'orden' => 45, 'roles' => ['admin'],
         'descripcion' => 'Genera, consulta y revoca las llaves con las que un asistente de IA usa Traza FI.'],
    ],
    'rutas' => [
        // Aquí y no en Ajustes: el servidor MCP tiene vedado este módulo, así una llave no puede crear ni revocar otras.
        'GET /seguridad/llaves-mcp' => [\App\Modules\Mcp\LlavesController::class, 'index'],
        'POST /seguridad/llaves-mcp' => [\App\Modules\Mcp\LlavesController::class, 'crear'],
        'POST /seguridad/llaves-mcp/{id}/revocar' => [\App\Modules\Mcp\LlavesController::class, 'revocar'],
        'GET /seguridad' => [SeguridadController::class, 'index'],
        'GET /seguridad/biometria/registro-challenge' => [SeguridadController::class, 'biometriaRegistroChallenge'],
        'POST /seguridad/biometria/registrar' => [SeguridadController::class, 'registrarBiometria'],
        'POST /seguridad/biometria/eliminar' => [SeguridadController::class, 'eliminarBiometria'],
        'GET /seguridad/totp/generar' => [SeguridadController::class, 'totpGenerar'],
        'POST /seguridad/totp/vincular' => [SeguridadController::class, 'totpVincular'],
        'POST /seguridad/totp/desvincular' => [SeguridadController::class, 'totpDesvincular'],
    ],
];

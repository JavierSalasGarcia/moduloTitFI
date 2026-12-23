<?php
declare(strict_types=1);

use App\Modules\Seguridad\SeguridadController;

return [
    'clave' => 'seguridad',
    'pendientes' => 'App\Modules\Mcp\Solicitudes::pendientes',
    // Catálogo de consulta del asistente (docs/ASISTENTE_JEV_GEMINI.md).
    'consulta' => [
        ['ruta' => 'seguridad/llaves-mcp', 'descripcion' => 'Llaves MCP: genera, consulta y revoca las llaves con las que un asistente de IA usa Traza FI.', 'palabras' => 'mcp llave llaves asistente inteligencia artificial antigravity token administrar aprobar solicitudes', 'condicion' => 'App\Modules\Mcp\Solicitudes::puedeResolver'],
        ['ruta' => 'seguridad/mi-llave-mcp', 'descripcion' => 'Llave MCP: solicita y genera tu llave para usar Traza FI con un asistente de IA.', 'palabras' => 'mcp llave asistente inteligencia artificial antigravity conectar solicitar generar', 'condicion' => 'App\Modules\Mcp\Solicitudes::disponible'],
        ['ruta' => 'seguridad', 'descripcion' => 'Segundo factor de autenticación, huella o llave de acceso para tu cuenta.', 'palabras' => 'contraseña mfa totp huella llave acceso seguridad'],
    ],
    'menu'  => [
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Mi seguridad (segundo factor)', 'ruta' => 'seguridad', 'orden' => 98, 'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor', 'alumno', 'bibliotecario']],
        ['seccion' => 'ADMINISTRACIÓN', 'titulo' => 'Llaves MCP', 'ruta' => 'seguridad/llaves-mcp', 'orden' => 45, 'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor', 'alumno', 'bibliotecario'], 'condicion' => 'App\Modules\Mcp\Solicitudes::puedeResolver',
         'descripcion' => 'Responde solicitudes, consulta y revoca las llaves con las que un asistente de IA usa Traza FI.'],
        ['seccion' => 'RECURSOS', 'titulo' => 'Llave MCP', 'ruta' => 'seguridad/mi-llave-mcp', 'orden' => 41, 'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor', 'alumno', 'bibliotecario'], 'condicion' => 'App\Modules\Mcp\Solicitudes::disponible',
         'descripcion' => 'Solicita y genera tu llave para usar Traza FI con un asistente de inteligencia artificial.'],
    ],
    'rutas' => [
        // Aquí y no en Ajustes: el servidor MCP tiene vedado este módulo, así una llave no puede crear ni revocar otras.
        'GET /seguridad/llaves-mcp' => [\App\Modules\Mcp\LlavesController::class, 'index'],
        'POST /seguridad/llaves-mcp' => [\App\Modules\Mcp\LlavesController::class, 'crear'],
        'POST /seguridad/llaves-mcp/{id}/revocar' => [\App\Modules\Mcp\LlavesController::class, 'revocar'],
        'POST /seguridad/llaves-mcp/solicitudes/{id}' => [\App\Modules\Mcp\LlavesController::class, 'resolver'],
        'GET /seguridad/mi-llave-mcp' => [\App\Modules\Mcp\MiLlaveController::class, 'index'],
        'POST /seguridad/mi-llave-mcp/solicitar' => [\App\Modules\Mcp\MiLlaveController::class, 'solicitar'],
        'POST /seguridad/mi-llave-mcp/generar' => [\App\Modules\Mcp\MiLlaveController::class, 'generar'],
        'POST /seguridad/mi-llave-mcp/revocar' => [\App\Modules\Mcp\MiLlaveController::class, 'revocar'],
        'GET /seguridad' => [SeguridadController::class, 'index'],
        'GET /seguridad/biometria/registro-challenge' => [SeguridadController::class, 'biometriaRegistroChallenge'],
        'POST /seguridad/biometria/registrar' => [SeguridadController::class, 'registrarBiometria'],
        'POST /seguridad/biometria/eliminar' => [SeguridadController::class, 'eliminarBiometria'],
        'GET /seguridad/totp/generar' => [SeguridadController::class, 'totpGenerar'],
        'POST /seguridad/totp/vincular' => [SeguridadController::class, 'totpVincular'],
        'POST /seguridad/totp/desvincular' => [SeguridadController::class, 'totpDesvincular'],
    ],
];

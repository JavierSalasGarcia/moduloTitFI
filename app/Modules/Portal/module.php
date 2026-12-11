<?php

use App\Modules\Portal\PortalController;
use App\Modules\Portal\SeccionController;

return [
    'clave' => 'portal',
    'menu'  => [
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Mi Portal', 'ruta' => '',
         'roles' => ['admin', 'titular', 'operativo', 'profesor', 'alumno', 'bibliotecario'], 'orden' => 1],
    ],
    'rutas' => [
        'GET /'          => [PortalController::class, 'index'],
        'GET /acerca'    => [PortalController::class, 'acerca', 'publico'],
        'POST /consulta' => [PortalController::class, 'consultar'],
        // Página de entrada de un grupo del menú (tarjetas con las entradas que la persona puede ver).
        'GET /seccion/{clave}' => [SeccionController::class, 'ver'],
        // Visor CA-DSyC (carpeta estática ca_dsyc/): solo con sesión.
        'GET /ca_dsyc' => [\App\Modules\Portal\VisorCaController::class, 'inicio'],
        'GET /ca_dsyc/{archivo}' => [\App\Modules\Portal\VisorCaController::class, 'archivo'],
        'GET /ca_dsyc/assets/{archivo}' => [\App\Modules\Portal\VisorCaController::class, 'recurso'],
    ],
];

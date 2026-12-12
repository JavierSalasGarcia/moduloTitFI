<?php

use App\Modules\Justificantes\JustificantesController;

return [
    'clave' => 'justificantes',
    'rutas' => [
        // Las pantallas anteriores redirigen a «Emitir oficio»; solo se conserva la descarga de los PDF ya generados.
        'GET /justificantes'              => [JustificantesController::class, 'index'],
        'GET /justificantes/nuevo'        => [JustificantesController::class, 'nuevo'],
        'GET /justificantes/{id}/archivo' => [JustificantesController::class, 'archivo'],
    ],
];

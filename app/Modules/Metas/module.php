<?php

use App\Modules\Metas\MetasController;

return [
    'clave' => 'metas',
    'nombre' => 'Metas del Plan de Desarrollo',
    'pendientes' => 'App\\Modules\\Metas\\MetasController::pendientes',
    'consulta' => [
        ['ruta' => 'metas', 'descripcion' => 'Metas del Plan de Desarrollo de tu área: lo programado por trimestre, sus evidencias y su revisión.',
         'palabras' => 'metas plan de desarrollo evidencias trimestre avance indicadores planeacion', 'condicion' => 'App\\Modules\\Metas\\Services\\Puestos::disponible'],
    ],
    'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor'],
    'menu' => [
        ['seccion' => 'RECURSOS', 'titulo' => 'Metas del Plan de Desarrollo', 'ruta' => 'metas', 'icono' => 'lista',
         'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor'], 'orden' => 31,
         'descripcion' => 'Lo que tu área debe ejecutar y registrar cada trimestre, con sus evidencias y su revisión.',
         'condicion' => 'App\\Modules\\Metas\\Services\\Puestos::disponible'],
    ],
    'rutas' => [
        'GET /metas' => [MetasController::class, 'index'],
        'GET /metas/entrega/{id}' => [MetasController::class, 'entrega'],
        'GET /metas/tarea/{id}' => [MetasController::class, 'tarea'],
        'POST /metas/tarea/{id}/comision' => [MetasController::class, 'comision'],
        'GET /metas/personas' => [MetasController::class, 'personas'],
        'GET /metas/catalogo' => [MetasController::class, 'catalogo'],
        'GET /metas/catalogo/{puesto}' => [MetasController::class, 'catalogoPdf'],
        'GET /metas/proponer/{id}' => [MetasController::class, 'proponer'],
        'POST /metas/proponer/{id}' => [MetasController::class, 'proponerAccion'],
        'POST /metas/entrega/{id}/enviar' => [MetasController::class, 'enviar'],
        'POST /metas/entrega/{id}/revisar' => [MetasController::class, 'revisar'],
        'GET /metas/entrega/{id}/evidencia' => [MetasController::class, 'evidencia'],
        'GET /metas/programacion/{id}' => [MetasController::class, 'programacion'],
        'POST /metas/programacion/{id}' => [MetasController::class, 'reprogramar'],
    ],
];

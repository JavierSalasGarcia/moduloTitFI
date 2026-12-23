<?php

use App\Modules\Metas\MetasController;

return [
    'clave' => 'metas',
    'nombre' => 'Metas del Plan de Desarrollo',
    'pendientes' => 'App\\Modules\\Metas\\MetasController::pendientes',
    'consulta' => [
        ['ruta' => 'metas', 'descripcion' => 'Metas del Plan de Desarrollo de tu área: lo programado por trimestre, sus evidencias y su revisión.',
         'palabras' => 'metas plan de desarrollo evidencias trimestre avance indicadores planeacion', 'condicion' => 'App\\Modules\\Metas\\Services\\Puestos::disponible'],
        ['ruta' => 'metas/tablero', 'descripcion' => 'Tablero del Plan de Desarrollo: avance de las metas por eje, proyecto y área, con semáforo de lo logrado contra lo programado.',
         'palabras' => 'tablero avance semaforo plan de desarrollo ejes proyectos porcentaje indicadores atrasadas', 'condicion' => 'App\\Modules\\Metas\\Services\\Puestos::veTablero'],
    ],
    'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor'],
    'menu' => [
        ['seccion' => 'RECURSOS', 'titulo' => 'Metas del Plan de Desarrollo', 'ruta' => 'metas', 'icono' => 'lista',
         'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor'], 'orden' => 31,
         'descripcion' => 'Lo que tu área debe ejecutar cada trimestre y, para los profesores, los catálogos de comisiones y el seguimiento de las suyas.',
         'condicion' => 'App\\Modules\\Metas\\Services\\Puestos::disponible'],
        ['seccion' => 'RECURSOS', 'titulo' => 'Tablero del Plan de Desarrollo', 'ruta' => 'metas/tablero', 'icono' => 'panel',
         'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor'], 'orden' => 30,
         'descripcion' => 'Avance de las metas por eje, proyecto y área: lo logrado contra lo programado hasta hoy, con semáforo.',
         'condicion' => 'App\\Modules\\Metas\\Services\\Puestos::veTablero'],
    ],
    'rutas' => [
        'GET /metas/tablero' => [MetasController::class, 'tablero'],
        'GET /metas/tablero/{meta}' => [MetasController::class, 'tableroMeta'],
        'GET /metas' => [MetasController::class, 'index'],
        'GET /metas/entrega/{id}' => [MetasController::class, 'entrega'],
        'GET /metas/tarea/{id}' => [MetasController::class, 'tarea'],
        'POST /metas/tarea/{id}/comision' => [MetasController::class, 'comision'],
        'GET /metas/personas' => [MetasController::class, 'personas'],
        'GET /metas/catalogo' => [MetasController::class, 'catalogo'],
        'GET /metas/catalogo/{puesto}' => [MetasController::class, 'catalogoPdf'],
        'GET /metas/c/{codigo}' => [MetasController::class, 'proponer'],
        'POST /metas/c/{codigo}' => [MetasController::class, 'proponerAccion'],
        'POST /metas/entrega/{id}/enviar' => [MetasController::class, 'enviar'],
        'POST /metas/entrega/{id}/revisar' => [MetasController::class, 'revisar'],
        'GET /metas/entrega/{id}/evidencia' => [MetasController::class, 'evidencia'],
        'GET /metas/programacion/{id}' => [MetasController::class, 'programacion'],
        'POST /metas/programacion/{id}' => [MetasController::class, 'reprogramar'],
    ],
];

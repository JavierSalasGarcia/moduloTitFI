<?php
use App\Modules\Enlaces\EnlacesController;

return [
    'clave' => 'enlaces',
    'consulta' => [
        ['ruta' => 'enlaces', 'descripcion' => 'Otros recursos: tu lista personal de enlaces (documentos compartidos, sitios web) con descripción y buscador.', 'palabras' => 'enlace enlaces link sitio web documento compartido recurso favorito'],
    ],
    'menu' => [
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Otros recursos', 'ruta' => 'enlaces',
         'roles' => ['admin', 'coordinador', 'titular', 'operativo', 'profesor', 'alumno'], 'orden' => 3],
    ],
    'rutas' => [
        'GET /enlaces'                  => [EnlacesController::class, 'index'],
        'POST /enlaces'                 => [EnlacesController::class, 'crear'],
        'POST /enlaces/{id}/editar'     => [EnlacesController::class, 'editar'],
        'POST /enlaces/{id}/eliminar'   => [EnlacesController::class, 'eliminar'],
    ],
];

<?php
use App\Modules\Enlaces\EnlacesController;

return [
    'clave' => 'enlaces',
    'consulta' => [
        ['ruta' => 'enlaces', 'descripcion' => 'Mis enlaces: tu lista personal de enlaces (documentos compartidos, sitios web) con descripción y buscador.', 'palabras' => 'enlace enlaces link sitio web documento compartido recurso favorito'],
    ],
    'menu' => [
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Mis enlaces', 'ruta' => 'enlaces',
         'roles' => ['admin', 'coordinador', 'titular', 'operativo', 'profesor', 'alumno', 'bibliotecario'], 'orden' => 3],
    ],
    'rutas' => [
        'GET /enlaces'                  => [EnlacesController::class, 'index'],
        'POST /enlaces'                 => [EnlacesController::class, 'crear'],
        'POST /enlaces/{id}/editar'     => [EnlacesController::class, 'editar'],
        'POST /enlaces/{id}/eliminar'   => [EnlacesController::class, 'eliminar'],
    ],
];

<?php
use App\Modules\Asuntos\AsuntosController;

return [
    'clave' => 'asuntos',
    'pendientes' => 'App\\Modules\\Asuntos\\Recordatorios::pendientes',
    'consulta' => [
        ['ruta' => 'asuntos', 'descripcion' => 'Seguimiento de los casos de la Subdirección: avances, archivos y cierre.', 'palabras' => 'seguimiento caso expediente avance'],
    ],
    'menu' => [
        ['seccion' => 'RECURSOS', 'titulo' => 'Seguimiento', 'ruta' => 'asuntos', 'icono' => 'lista',
         'roles' => ['admin', 'coordinador', 'titular', 'operativo', 'profesor'], 'orden' => 30,
         'condicion' => 'App\\Modules\\Asuntos\\AsuntosAccess::esGestorDeAlguna'],
    ],
    'rutas' => [
        'GET /asuntos' => [AsuntosController::class, 'seguimiento'],
        'GET /asuntos/personas' => [AsuntosController::class, 'personas'],
        // El segmento identifica la oficina; SA conserva los QR ya impresos.
        'GET /fila/{oficina}/reg.php' => [AsuntosController::class, 'index', 'publico'],
        'POST /fila/{oficina}/reg.php' => [AsuntosController::class, 'procesar', 'publico'],
        'GET /fila/{oficina}/archivo/{id}' => [AsuntosController::class, 'descargar', 'token'],
    ],
];

<?php

use App\Modules\Directorio\DirectorioController;

return [
    'clave' => 'directorio',
    // Catálogo de consulta del asistente (docs/ASISTENTE_JEV_GEMINI.md).
    'consulta' => [
        ['ruta' => 'directorio', 'descripcion' => 'Directorio de áreas, titulares y contactos de la Facultad.', 'palabras' => 'teléfono correo extensión contacto quién titular jefe coordinador'],
    ],
    'menu'  => [
        ['seccion' => 'RECURSOS', 'titulo' => 'Directorio', 'ruta' => 'directorio',
         'roles' => ['admin', 'titular', 'operativo', 'profesor', 'alumno', 'bibliotecario'], 'orden' => 39],
        ['seccion' => 'RECURSOS', 'titulo' => 'Estructura académica', 'ruta' => 'directorio/estructura',
         'descripcion' => 'Profesores por carrera o posgrado, Cuerpos Académicos, NAB, CAP y coordinaciones (consulta).',
         'roles' => ['admin', 'titular', 'operativo', 'profesor', 'alumno', 'bibliotecario'], 'orden' => 40],
    ],
    'rutas' => [
        'GET /directorio'      => [DirectorioController::class, 'index'],
        // Estructura académica en lectura para toda la comunidad (la edición sigue en /ajustes/organizacion, solo administración).
        'GET /directorio/estructura' => [\App\Modules\Organizacion\OrganizacionController::class, 'consulta'],
        'GET /directorio/estructura/buscar-profesores' => [\App\Modules\Organizacion\OrganizacionController::class, 'buscarProfesores'],
        'POST /directorio/modulos' => [DirectorioController::class, 'modulos'],
        'GET /directorio/{id}' => [DirectorioController::class, 'detalle'],
    ],
];

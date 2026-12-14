<?php

use App\Modules\Ajustes\AjustesController;

return [
    'clave' => 'ajustes',
    'roles' => ['admin'],
    // Catálogo de consulta (búsqueda del encabezado y asistente): sin esto estas pantallas no tienen texto que buscar.
    'consulta' => [
        ['ruta' => 'ajustes', 'descripcion' => 'Ajustes generales de la plataforma: correo, avisos, seguridad y servicios.', 'palabras' => 'ajustes configuración parámetros plataforma sistema'],
        ['ruta' => 'ajustes/usuarios', 'descripcion' => 'Usuarios de la plataforma: crea, edita o elimina cuentas y asigna roles, permisos y coordinaciones.', 'palabras' => 'usuarios cuentas personas alta baja roles permisos coordinaciones coordinadores titulares operativos profesores alumnos'],
        ['ruta' => 'ajustes/accesos', 'descripcion' => 'Cuentas y acceso: quién ha entrado, activación de cuentas y acceso como otra persona para dar soporte.', 'palabras' => 'accesos cuentas activar sesión impersonar soporte contraseña usuarios'],
        ['ruta' => 'ajustes/auditoria', 'descripcion' => 'Registro de acciones de la plataforma: quién hizo qué y cuándo.', 'palabras' => 'auditoría bitácora registro acciones historial seguridad'],
    ],
    'menu'  => [
        ['seccion'=>'ADMINISTRACIÓN','titulo'=>'Cuentas y acceso','ruta'=>'ajustes/accesos','roles'=>['admin'],'orden'=>43],
        ['seccion'=>'ADMINISTRACIÓN','titulo'=>'Registro de acciones','ruta'=>'ajustes/auditoria','roles'=>['admin'],'orden'=>44],
        ['seccion' => 'ADMINISTRACIÓN', 'titulo' => 'Ajustes', 'ruta' => 'ajustes',
         'roles' => ['admin'], 'orden' => 40],
        ['seccion' => 'ADMINISTRACIÓN', 'titulo' => 'Permisos y coordinaciones', 'ruta' => 'ajustes/usuarios',
         'roles' => ['admin'], 'orden' => 42],
    ],
    'rutas' => [
        'GET /ajustes/ia' => [\App\Modules\Ajustes\InteligenciaController::class,'index'],
        'POST /ajustes/ia' => [\App\Modules\Ajustes\InteligenciaController::class,'guardar'],
        'POST /ajustes/ia/probar' => [\App\Modules\Ajustes\InteligenciaController::class,'probar'],
        'POST /ajustes/ia/probar-jev' => [\App\Modules\Ajustes\InteligenciaController::class,'probarJev'],
        'POST /ajustes/ia/clasificar' => [\App\Modules\Ajustes\InteligenciaController::class,'clasificar'],
        'GET /ajustes/accesos' => [\App\Modules\Ajustes\AccesosController::class,'index'],
        'POST /ajustes/accesos/activar' => [\App\Modules\Ajustes\AccesosController::class,'activar'],
        'GET /ajustes/accesos/personas' => [\App\Modules\Ajustes\AccesosController::class,'personas'],
        'POST /ajustes/accesos/impersonar' => [\App\Modules\Ajustes\AccesosController::class,'impersonar'],
        'GET /ajustes/auditoria' => [\App\Modules\Ajustes\AccesosController::class,'historial'],
        'GET /ajustes'  => [AjustesController::class, 'index'],
        'POST /ajustes' => [AjustesController::class, 'guardar'],
        'POST /ajustes/probar-nvidia' => [AjustesController::class, 'probarNvidia'],
        'GET /ajustes/usuarios' => [AjustesController::class, 'usuarios'],
        'GET /ajustes/usuarios/exportar' => [AjustesController::class, 'exportar'],
        'POST /ajustes/usuarios/crear' => [AjustesController::class, 'crearUsuario'],
        'POST /ajustes/usuarios/{id}/actualizar' => [AjustesController::class, 'actualizarUsuario'],
        'POST /ajustes/usuarios/{id}/eliminar' => [AjustesController::class, 'eliminarUsuario'],
    ],
];

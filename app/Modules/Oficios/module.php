<?php

use App\Modules\Oficios\BorradoresController;
use App\Modules\Oficios\EntregasController;
use App\Modules\Oficios\LoteController;
use App\Modules\Oficios\OficiosController;
use App\Modules\Oficios\SubdireccionController;

return [
    'clave' => 'oficios',
    'por_firmar' => 'App\\Modules\\Oficios\\SubdireccionController::porFirmar',
    // Catálogo de consulta del asistente (docs/ASISTENTE_JEV_GEMINI.md).
    'consulta' => [
        ['ruta' => 'oficios', 'descripcion' => 'Archivo de oficios anteriores de tu área: consulta y seguimiento.', 'palabras' => 'oficio enviado folio archivo'],
        ['ruta' => 'oficios/subdireccion', 'descripcion' => 'Emitir oficio: redactar, numerar, enviar a firma y firmar los oficios de tu área (Subdirección, Coordinaciones y Departamentos).', 'palabras' => 'oficio emitir redactar firmar número de oficio coordinación subdirección justificante',
         'condicion' => 'App\\Modules\\Oficios\\OficiosAccess::puedeRedactar'],
    ],
    // «profesor»: las coordinaciones suelen tener esa cuenta. Cada ruta comprueba el área; el archivo anterior no se abre a profesores (OficiosController).
    'roles' => ['admin', 'titular', 'coordinador', 'operativo', 'profesor'],
    'menu'  => [
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Archivo de oficios anteriores', 'ruta' => 'oficios',
         'roles' => ['admin', 'titular', 'coordinador', 'operativo'], 'orden' => 36],
        ['seccion' => 'MI ESPACIO', 'titulo' => 'Emitir oficio', 'ruta' => 'oficios/subdireccion',
         'descripcion' => 'Redacta, numera y firma los oficios de tu área: Subdirección, Coordinaciones y Departamentos.',
         'roles' => ['admin', 'titular', 'operativo', 'coordinador', 'profesor'], 'condicion' => 'App\\Modules\\Oficios\\OficiosAccess::puedeRedactar', 'orden' => 35],
    ],
    'rutas' => [
        // Las rutas literales van antes que /oficios/{id}.
        'GET /oficios/subdireccion'                          => [SubdireccionController::class, 'index'],
        'GET /oficios/subdireccion/nuevo'                    => [SubdireccionController::class, 'nuevo'],
        'POST /oficios/subdireccion'                         => [SubdireccionController::class, 'crear'],
        // Lienzo del MCP (docs/MCP.md): muestra cómo quedaría el oficio; no guarda nada.
        'POST /oficios/subdireccion/previa'                  => [SubdireccionController::class, 'previa', 'previa'],
        'GET /oficios/subdireccion/destinatarios'            => [SubdireccionController::class, 'buscarDestinatarios'],
        'POST /oficios/subdireccion/destinatarios'           => [SubdireccionController::class, 'crearDestinatario'],
        'GET /oficios/subdireccion/personas'                 => [SubdireccionController::class, 'personas'],
        'GET /oficios/subdireccion/destinatarios/sugerencia/{usuario}' => [SubdireccionController::class, 'sugerenciaDestinatario'],
        'GET /oficios/subdireccion/configuracion'            => [SubdireccionController::class, 'configuracion'],
        'POST /oficios/subdireccion/configuracion'           => [SubdireccionController::class, 'guardarConfiguracion'],
        'POST /oficios/subdireccion/configuracion/certificado/{id}/quitar' => [SubdireccionController::class, 'quitarCertificado'],
        'GET /oficios/subdireccion/firmar-lote'              => [SubdireccionController::class, 'firmarLote'],
        // A quién le llega el oficio firmado: correos de una lista de nombres y reintento de los que fallaron.
        'POST /oficios/subdireccion/implicados/previa'       => [SubdireccionController::class, 'buscarImplicados', 'previa'],
        'POST /oficios/subdireccion/{id}/entregas/reintentar' => [SubdireccionController::class, 'reintentarEntrega'],
        // Personas a las que les falta correo: capturarlo, entregar por otro medio, reenviar y anular su enlace (docs/OFICIOS.md, «Personas externas»).
        'GET /oficios/subdireccion/entregas'                 => [EntregasController::class, 'index'],
        'POST /oficios/subdireccion/entregas'                => [EntregasController::class, 'guardar'],
        'POST /oficios/subdireccion/entregas/avisar'         => [EntregasController::class, 'avisar'],
        // Borradores compartidos entre quien redacta y quien firma (docs/OFICIOS.md, «Borradores»).
        'GET /oficios/subdireccion/borradores'               => [BorradoresController::class, 'index'],
        'GET /oficios/subdireccion/borradores/estado'        => [BorradoresController::class, 'estado'],
        'POST /oficios/subdireccion/{id}/borrador'           => [BorradoresController::class, 'guardar'],
        'GET /oficios/subdireccion/{id}/cambios'             => [BorradoresController::class, 'cambios'],
        'POST /oficios/subdireccion/{id}/cambios/recuperar'  => [BorradoresController::class, 'recuperar'],
        'POST /oficios/subdireccion/{id}/a-borrador'         => [BorradoresController::class, 'regresar'],
        'POST /oficios/subdireccion/enviar-lote'             => [SubdireccionController::class, 'enviarLote'],
        // Oficios por lote desde una lista de profesores (docs/OFICIOS.md). La previa no guarda nada.
        'POST /oficios/subdireccion/lote/previa'             => [LoteController::class, 'previa', 'previa'],
        'POST /oficios/subdireccion/lote'                    => [LoteController::class, 'crear'],
        'GET /oficios/subdireccion/lote/{clave}'             => [LoteController::class, 'estado'],
        'GET /oficios/subdireccion/lote/{clave}/cursos'      => [LoteController::class, 'cursos'],
        'POST /oficios/subdireccion/lote/{clave}/avisar'     => [LoteController::class, 'avisar'],
        'POST /oficios/subdireccion/lote/{clave}/confirmar'  => [LoteController::class, 'confirmarAMano'],
        'GET /oficios/subdireccion/{id}'                     => [SubdireccionController::class, 'ver'],
        'GET /oficios/subdireccion/{id}/editar'              => [SubdireccionController::class, 'editar'],
        'POST /oficios/subdireccion/{id}'                    => [SubdireccionController::class, 'actualizar'],
        'GET /oficios/subdireccion/{id}/adjunto/{aid}'       => [SubdireccionController::class, 'adjunto'],
        'POST /oficios/subdireccion/{id}/adjunto/{aid}/quitar' => [SubdireccionController::class, 'quitarAnexo'],
        'GET /oficios/subdireccion/{id}/pdf'                 => [SubdireccionController::class, 'pdf'],
        'POST /oficios/subdireccion/{id}/enviar'             => [SubdireccionController::class, 'enviar'],
        'POST /oficios/subdireccion/{id}/devolver'           => [SubdireccionController::class, 'devolver'],
        'POST /oficios/subdireccion/{id}/reabrir'            => [SubdireccionController::class, 'reabrir'],
        'POST /oficios/subdireccion/{id}/cancelar'           => [SubdireccionController::class, 'cancelar'],
        'GET /oficios/subdireccion/{id}/firmar'              => [SubdireccionController::class, 'firmar'],
        'POST /oficios/subdireccion/{id}/firma/preparar'     => [SubdireccionController::class, 'firmaPreparar'],
        'POST /oficios/subdireccion/{id}/firma/guardar'      => [SubdireccionController::class, 'firmaGuardar'],
        'POST /oficios/subdireccion/{id}/firma/trazo-enlace' => [SubdireccionController::class, 'trazoEnlace'],
        'GET /oficios/subdireccion/{id}/firma/trazo-estado'  => [SubdireccionController::class, 'trazoEstado'],
        'POST /oficios/subdireccion/{id}/firma/autografa'    => [SubdireccionController::class, 'firmaAutografa'],
        // Lugar de cada firma, antes de firmar: se guarda en el oficio y la firma en lote lo respeta.
        'GET /oficios/subdireccion/{id}/lugar-firma'         => [SubdireccionController::class, 'lugarFirma'],
        'POST /oficios/subdireccion/{id}/firma/lugar'        => [SubdireccionController::class, 'guardarLugarFirma'],
        // Corregir la firma de un oficio ya firmado (o emitirlo de nuevo en sustitución, si ya se entregó).
        'GET /oficios/subdireccion/{id}/corregir-firma'      => [SubdireccionController::class, 'corregirFirma'],
        'POST /oficios/subdireccion/{id}/firma/corregir'     => [SubdireccionController::class, 'firmaCorregir'],
        'POST /oficios/subdireccion/{id}/firma/avisar'       => [SubdireccionController::class, 'avisarSustitucion'],
        // Página del celular para dibujar la firma: enlace de un solo uso, sin sesión.
        'GET /oficios/trazo/{token}'                         => [SubdireccionController::class, 'trazoPagina', 'publico'],
        'POST /oficios/trazo/{token}'                        => [SubdireccionController::class, 'trazoRecibir', 'publico'],
        // «Ya lo hice» del destinatario de un oficio por lote: enlace personal, sin sesión.
        'GET /oficios/confirmar/{token}'                     => [LoteController::class, 'confirmarPagina', 'publico'],
        'POST /oficios/confirmar/{token}'                    => [LoteController::class, 'confirmarRecibir', 'publico'],
        'GET /oficios/confirmar/{token}/calendario'          => [LoteController::class, 'calendario', 'publico'],
        // Enlace personal de quien recibe un oficio y no tiene cuenta. Abrirlo no descarga nada: se descarga con el botón.
        'GET /oficios/entrega/{token}'                       => [EntregasController::class, 'pagina', 'publico'],
        'POST /oficios/entrega/{token}'                      => [EntregasController::class, 'descargar', 'publico'],
        // Verificación del QR y kit de confianza: sin iniciar sesión.
        'GET /oficios/verificar/{codigo}'                    => [SubdireccionController::class, 'verificar', 'publico'],
        'GET /oficios/confianza'                             => [SubdireccionController::class, 'confianza', 'publico'],
        'GET /oficios/confianza/{id}'                        => [SubdireccionController::class, 'descargarCertificado', 'publico'],
        // Oficios enviados (módulo original)
        'GET /oficios'              => [OficiosController::class, 'index'],
        'GET /oficios/nuevo'        => [OficiosController::class, 'nuevo'],
        'POST /oficios'             => [OficiosController::class, 'crear'],
        'GET /oficios/{id}/archivo' => [OficiosController::class, 'archivo'],
        'GET /oficios/{id}'         => [OficiosController::class, 'detalle'],
        'POST /oficios/{id}'        => [OficiosController::class, 'actualizar'],
    ],
];

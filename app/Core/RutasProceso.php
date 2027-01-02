<?php
declare(strict_types=1);

namespace App\Core;

/**
 * La ruta de cada proceso, para mostrarla también antes de que exista un trámite: al iniciarlo, en su bandeja y en su página
 * principal. Un trámite ya abierto pone su avance real con `Portada::poner(['pasos' => …])`, y entonces esta no se usa.
 * Al cambiar los pasos de un flujo se cambia aquí y en su parcial `_portada*.php`. Ver docs/DISENO_VISUAL.md.
 */
final class RutasProceso
{
    /** Proceso => [nombre, [[paso, quién], …]]. */
    private const PROCESOS = [
        'reunion' => ['Ruta de una reunión', [['Convocar', 'Quien convoca'], ['Disponibilidad', 'Personas invitadas'], ['Elegir horario', 'Quien preside'], ['Reunión', 'Todas las personas'], ['Minuta', 'Quien asistió'], ['Cierre', 'Quien preside']]],
        'firma' => ['Ruta de un documento a firma', [['Enviar a firma', 'Quien lo necesita'], ['Firmar', 'Cada persona designada'], ['Documento firmado', 'Quien lo envió']]],
        'ticket' => ['Ruta de una solicitud', [['Enviar', 'Quien solicita'], ['En atención', 'El área'], ['Respuesta', 'El área'], ['Cierre', 'El área']]],
        'constancia' => ['Ruta de una constancia', [['Redactar y enviar', 'Quien la solicita'], ['Revisar y firmar', 'Quien firma'], ['Constancia lista', 'Quien la solicitó']]],
        'oficio' => ['Ruta de un oficio', [['Redactar y enviar', 'Quien lo redacta'], ['Firmar', 'Titular del área'], ['Entregar', 'Destinatario'], ['Confirmar', 'Destinatario, si se pide']]],
        'consejo_solicitud' => ['Ruta de una solicitud a los Consejos', [['Redacción', 'Quien solicita'], ['Visto bueno', 'Coordinación'], ['Pasa a reunión', 'Subdirección Académica'], ['Sesión', 'HH. Consejos'], ['Dictamen', 'Subdirección Académica']]],
        'consejo_reunion' => ['Ruta de una reunión de los Consejos', [['Casos', 'Subdirección Académica'], ['Consejo Académico', 'Sesión'], ['Consejo de Gobierno', 'Sesión'], ['Dictámenes', 'Subdirección Académica']]],
        'comision' => ['Ruta de una comisión', [['Creación', 'El departamento'], ['Integración', 'Personas invitadas'], ['Seguimiento', 'Integrantes'], ['Conclusión', 'El departamento']]],
        'aviso' => ['Ruta de un aviso', [['Redactar', 'Quien publica'], ['Publicar', 'Quien publica'], ['Avisar', 'Solo a su público'], ['Lectura', 'Cada persona']]],
        'asistencia' => ['Ruta de tu asistencia a un evento', [['Evento', 'Quien organiza'], ['Registro', 'Tú'], ['Revisión', 'Si subes constancia'], ['Asistencia validada', 'Folio y puntos']]],
        'concurso' => ['Ruta de un concurso', [['Recepción', 'Participantes'], ['Prefiltro', 'Comité organizador'], ['Votación', 'Comunidad'], ['Cómputo', 'Comité organizador'], ['Resultados', 'Comité organizador']]],
        'acuerdo' => ['Ruta del acuerdo de evaluación', [['Abrir grupo', 'Profesor'], ['Aceptar alumnos', 'Profesor'], ['Subir acuerdo', 'Profesor'], ['Firma', 'Profesor'], ['Firman alumnos', 'Alumnos'], ['Acuerdo cerrado', 'Queda guardado']]],
        'justificante' => ['Ruta de un justificante', [['Solicitud', 'Alumno'], ['Revisión', 'Coordinación'], ['Respuesta', 'Coordinación'], ['Oficio firmado', 'Coordinación']]],
        'reinscripcion' => ['Ruta de altas y bajas', [['Captura', 'Alumno'], ['Revisión', 'Coordinación de Docencia'], ['Decisión y firma', 'Coordinación de Docencia'], ['Entregar formato', 'En Servicios Escolares']]],
        'meta' => ['Ruta de una entrega', [['Subir evidencia', 'Responsable'], ['Revisión', 'Quien revisa'], ['Aceptada', 'Quien revisa']]],
        'acreditacion' => ['Ruta de un criterio', [['Responsable', 'Coordinación'], ['Subir evidencias', 'Integrantes'], ['Cerrar corte', 'Responsable'], ['Validar corte', 'Coordinación'], ['Constancia', 'Subdirección y Dirección']]],
        'titulacion' => ['Ruta de tu titulación', [['Tus datos', 'Pasante'], ['Protocolo o solicitud', 'Pasante y Titulación'], ['Documentos', 'Pasante'], ['Examen o protesta', 'Titulación'], ['Resultado', 'Titulación']]],
        'protocolo' => ['Ruta de un protocolo', [['Protocolo firmado', 'Pasante y asesoría'], ['Elegir revisores', 'Comité'], ['Revisión', 'Revisores'], ['Dictamen', 'Comité'], ['Oficio del tema', 'Jefatura y Subdirección']]],
        'expediente' => ['Ruta del expediente final', [['Evaluación aprobada', 'Titulación'], ['Integrar expediente', 'Titulación'], ['Verificar', 'Titulación'], ['Enviar', 'A Servicios Escolares']]],
        'egresado' => ['Ruta de tu acceso', [['Solicitud', 'Egresado'], ['Verificar correo', 'Egresado'], ['Subir documentos', 'Egresado'], ['Revisión', 'Evaluación Profesional'], ['Crear contraseña', 'Egresado']]],
        'libro' => ['Ruta de la donación de un libro', [['Elegir de la lista', 'Egresado'], ['Entregar el libro', 'En la Biblioteca'], ['Registro', 'Biblioteca'], ['Subir comprobante', 'Egresado'], ['Validación', 'Quien lleva el trámite']]],
        'cuenta' => ['Ruta de una cuenta', [['Registro', 'La persona'], ['Cotejo', 'Con el padrón'], ['Validación', 'Quien valida'], ['Aviso', 'A la persona']]],
        'perfil' => ['Ruta de un cambio de perfil', [['Solicitud', 'La persona'], ['Validación', 'Administración o Subdirección'], ['Aviso', 'A la persona']]],
        'foro' => ['Ruta de una petición', [['Petición', 'Quien la publica'], ['Apoyos', 'Comunidad'], ['Trazabilidad', 'Comisión'], ['Conclusión', 'Comisión']]],
        'asunto' => ['Ruta de un caso', [['Caso abierto', 'Subdirección Académica'], ['Seguimiento', 'Avances y archivos'], ['Atendido', 'Subdirección Académica'], ['Cerrado', 'Subdirección Académica']]],
        'encuesta' => ['Ruta de una votación', [['Crear', 'Quien convoca'], ['Votar', 'Comunidad, anónimo'], ['Cerrar', 'Quien convoca'], ['Resultados', 'Comunidad']]],
        'formulario' => ['Ruta de un formulario', [['Abrir', 'Responsable'], ['Responder', 'Quien recibe el enlace'], ['Cerrar', 'Responsable'], ['Descargar', 'Responsable']]],
        'turno' => ['Ruta de un turno', [['Tomar turno', 'Quien acude'], ['En espera', 'Quien acude'], ['Atención', 'El área'], ['Minuta', 'El área']]],
    ];

    /**
     * Página => [proceso, paso, inicia]. El paso (desde 0) es el que se hace en esa página; null cuando la página abarca todo el
     * proceso. Con `inicia`, la persona está dando ese paso y se le dice «Tú». `*` es un tramo cualquiera de la dirección.
     */
    private const PAGINAS = [
        'reuniones' => ['reunion', null], 'reuniones/nueva' => ['reunion', 0, true], 'reuniones/lote' => ['reunion', 0, true], 'reuniones/tabla' => ['reunion', 0, true],
        'reuniones/coordinadores' => ['reunion', 0, true], 'reuniones/minutas/nueva' => ['reunion', 4, true],
        'firmas' => ['firma', null], 'firmas/nuevo' => ['firma', 0, true],
        'tickets' => ['ticket', null], 'tickets/nuevo' => ['ticket', 0, true],
        'constancias' => ['constancia', null], 'constancias/solicitar' => ['constancia', 0, true], 'constancias/solicitud/*/editar' => ['constancia', 0, true], 'constancias/firmar' => ['constancia', 1],
        'oficios/subdireccion' => ['oficio', null], 'oficios/subdireccion/nuevo' => ['oficio', 0, true], 'oficios/subdireccion/*/editar' => ['oficio', 0, true],
        'oficios/subdireccion/borradores' => ['oficio', 0, true], 'oficios/subdireccion/firmar-lote' => ['oficio', 1, true], 'oficios/subdireccion/*/firmar' => ['oficio', 1, true], 'oficios/subdireccion/*/corregir-firma' => ['oficio', 1, true], 'oficios/subdireccion/*/lugar-firma' => ['oficio', 1], 'oficios/subdireccion/lote/*' => ['oficio', null],
        'consejos/solicitudes' => ['consejo_solicitud', null], 'consejos/solicitudes/nueva' => ['consejo_solicitud', 0, true], 'consejos/solicitudes/*/editar' => ['consejo_solicitud', 0, true],
        'consejos' => ['consejo_reunion', null], 'consejos/nueva' => ['consejo_reunion', 0], 'consejos/reunion/*/editar' => ['consejo_reunion', 0], 'consejos/reunion/*/asunto/nuevo' => ['consejo_reunion', 0],
        'consejos/asunto/*/editar' => ['consejo_reunion', 0], 'consejos/reunion/*/preparar' => ['consejo_reunion', 0], 'consejos/reunion/*/dictamenes' => ['consejo_reunion', 3],
        'comisiones' => ['comision', null], 'comisiones/nueva' => ['comision', 0, true],
        'eventos/nuevo' => ['aviso', 0, true], 'eventos/expediente' => ['asistencia', null],
        'concursos' => ['concurso', null], 'concursos/gestion' => ['concurso', null], 'concursos/gestion/nuevo' => ['concurso', null], 'concursos/*/prefiltro' => ['concurso', 1],
        'acuerdos-evaluacion' => ['acuerdo', null], 'acuerdos-evaluacion/nuevo' => ['acuerdo', 0, true],
        'oficios-justificantes' => ['justificante', null], 'oficios-justificantes/nuevo' => ['justificante', null], 'herramientas/mis-asistencias/justificante' => ['justificante', 0, true],
        'reinscripciones' => ['reinscripcion', null], 'reinscripciones/datos' => ['reinscripcion', 0, true], 'reinscripciones/revision' => ['reinscripcion', 1],
        'metas' => ['meta', null], 'acreditaciones' => ['acreditacion', null], 'acreditaciones/mis' => ['acreditacion', null], 'acreditaciones/programa/*' => ['acreditacion', null],
        'seccion/titulacion' => ['titulacion', null], 'titulacion' => ['titulacion', null], 'titulacion/licenciatura' => ['titulacion', null], 'titulacion/gestion' => ['titulacion', null], 'titulacion/asesorados' => ['titulacion', null],
        'titulacion/seguimiento' => ['titulacion', null], 'titulacion/pendientes' => ['titulacion', null], 'titulacion/trazabilidad' => ['titulacion', null], 'titulacion/licenciatura/modalidad/*/cambio' => ['titulacion', null],
        'titulacion/protocolos' => ['protocolo', null], 'titulacion/protocolos/todos' => ['protocolo', null], 'titulacion/comision' => ['protocolo', null], 'titulacion/revision' => ['protocolo', 2],
        'titulacion/expedientes' => ['expediente', null], 'titulacion/accesos-egresados' => ['egresado', 3], 'titulacion/accesos-egresados/*' => ['egresado', 3],
        'titulacion/libros' => ['libro', null], 'titulacion/libros/donaciones' => ['libro', 2], 'titulacion/libros/*' => ['libro', null],
        'posgrado' => ['posgrado', null], 'posgrado/modalidad/*' => ['posgrado', null], 'posgrado/iniciar/cambio' => ['posgrado', null], 'posgrado/asesorados' => ['posgrado', null], 'posgrado/seguimiento' => ['posgrado', null],
        'posgrado/gestion' => ['posgrado', null], 'posgrado/comites' => ['posgrado', null], 'posgrado/firmas' => ['posgrado', null],
        'padron/validar' => ['cuenta', 2], 'perfil/cambios' => ['perfil', 1], 'foro' => ['foro', null], 'asuntos' => ['asunto', null],
        'encuestas' => ['encuesta', null], 'encuestas/nueva' => ['encuesta', 0, true], 'encuestas/*' => ['encuesta', null], 'formularios' => ['formulario', null], 'formularios/*' => ['formulario', null], 'fila' => ['turno', null],
        'registro/egresado' => ['egresado', 0, true],
    ];

    /** Portada (`ruta`, `pasos`) de la página, o vacía si no es de un proceso. Gana la dirección más específica. */
    public static function dePagina(string $pagina): array
    {
        if (http_response_code() === 404) {
            return [];
        }
        $pagina = trim($pagina, '/');
        $p = self::PAGINAS[$pagina] ?? null;
        if ($p === null) {
            foreach (self::PAGINAS as $patron => $datos) {
                if (str_contains($patron, '*') && preg_match('#^' . str_replace('\*', '[^/]+', preg_quote($patron, '#')) . '$#', $pagina)) {
                    $p = $datos;
                    break;
                }
            }
        }
        return $p === null ? [] : self::armar($p[0], $p[1], $p[2] ?? false);
    }

    /** Ruta de un proceso sin trámite: ningún paso se da por hecho. */
    public static function armar(string $proceso, ?int $aqui = null, bool $inicia = false): array
    {
        [$nombre, $pasos] = $proceso === 'posgrado'
            ? ['Ruta para obtener el grado', array_map(static fn(array $m, string $q): array => [$m['breve'], $q], array_values(\App\Modules\Posgrado\Catalogo::momentos()),
                ['Egresado y evaluadores', 'Egresado', 'Egresado', 'Estudios Avanzados y sínodo', 'Sínodo'])]
            : self::PROCESOS[$proceso];
        return ['ruta' => $nombre, 'pasos' => self::guia($pasos, $aqui, $inicia)];
    }

    /** @param array<int,array{0:string,1:string}> $pasos */
    public static function guia(array $pasos, ?int $aqui = null, bool $inicia = false): array
    {
        $r = [];
        foreach (array_values($pasos) as $i => $p) {
            $r[] = ['titulo' => $p[0], 'quien' => $i === $aqui && $inicia ? 'Tú' : $p[1], 'estado' => $i === $aqui ? 'aqui' : 'guia'];
        }
        return $r;
    }
}

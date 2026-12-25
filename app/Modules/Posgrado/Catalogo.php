<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

/**
 * Catálogos del trámite de evaluación de grado (fuente: formulariosPosgrado/, «REQUISITOS EVALUACION DE GRADO CEA-FI»,
 * «PROCEDIMIENTO EVALUACION DE GRADO» y «PUNTOS A CONSIDERAR»).
 */
final class Catalogo
{
    /** Costos vigentes de los recibos (requisitos 9, 10 y 11). */
    public const COSTOS = ['examen' => '$5,710.00', 'titulo' => '$1,787.00', 'certificado' => '$589.00'];

    public const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    public const DIAS = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

    /** Mínimo de días hábiles entre hoy y la fecha propuesta, y lo que se sugiere. */
    public const DIAS_MINIMOS = 10;
    public const DIAS_SUGERIDOS = 15;

    /**
     * Plan de estudios de posgrado del padrón de SICDE (p. ej. MSCING-02) para la cuenta validada de la persona; '' si no
     * lo hay o si su registro es de licenciatura. El catálogo de Planes de estudio aún no tiene los planes de posgrado.
     */
    public static function planDelPadron(int $usuarioId): string
    {
        $c = $usuarioId > 0 ? \App\Core\PadronAlumnos::deUsuario($usuarioId) : null;
        if (($c['estado'] ?? '') !== 'validada' || in_array((string) ($c['programa_sicde'] ?? ''), ['ICI', 'ICO', 'IEL', 'IME', 'ISES', 'IIA'], true)
            || str_starts_with((string) ($c['programa_sicde'] ?? ''), 'PME')) {
            return '';
        }
        return (string) ($c['plan_version'] ?? '');
    }

    public static function niveles(): array
    {
        return ['maestria' => 'Maestría', 'doctorado' => 'Doctorado', 'especialidad' => 'Especialidad'];
    }

    /** Modalidades del trabajo de grado, en el orden del formato de integración de expediente. */
    public static function modalidades(): array
    {
        return [
            'proyecto_terminal' => 'Proyecto terminal',
            'tesis' => 'Tesis',
            'trabajo_terminal' => 'Trabajo terminal de grado',
            'articulos' => 'Tesis por artículos especializados o capítulo para libro',
        ];
    }

    /** Cómo se nombra el trabajo dentro de un oficio: «su tesis», «su trabajo terminal de grado». */
    public static function trabajo(string $modalidad): string
    {
        return match ($modalidad) {
            'trabajo_terminal' => 'trabajo terminal de grado',
            'proyecto_terminal' => 'proyecto terminal',
            'articulos' => 'tesis por artículos especializados',
            default => 'tesis',
        };
    }

    public static function tiposMiembro(): array
    {
        return [
            'director' => 'Director de tesis',
            'codirector' => 'Co-Director de tesis',
            'tutor' => 'Tutor',
            'nab' => 'Miembro del NAB del programa',
            'profesor' => 'Profesor de la UAEMéx',
            'externo' => 'Evaluador externo',
        ];
    }

    /** Tipos que elige el egresado al proponer su sínodo (una sola lista: de ahí sale si el integrante es externo). */
    public static function tiposSinodo(): array
    {
        return [
            'director' => 'Director de tesis',
            'codirector' => 'Codirector',
            'tutor' => 'Tutor',
            'nab' => 'Miembro del NAB del programa',
            'profesor' => 'Profesor de la UAEMéx externo al programa',
            'externo' => 'Externo a la UAEMéx',
        ];
    }

    /** Etiqueta del tipo de miembro como va en los oficios («Miembro del NAB de la MMT»). */
    public static function tipoMiembro(string $tipo, string $siglas = ''): string
    {
        if ($tipo === 'nab' && $siglas !== '') {
            return 'Miembro del NAB de la ' . $siglas;
        }
        return self::tiposMiembro()[$tipo] ?? $tipo;
    }

    public static function resultados(): array
    {
        return ['unanimidad' => 'Aprobado por unanimidad', 'mayoria' => 'Aprobado por mayoría', 'aplazado' => 'Aplazado'];
    }

    public static function estados(): array
    {
        return ['abierto' => 'En proceso', 'concluido' => 'Concluido', 'cancelado' => 'Cancelado', 'abandonado' => 'Abandonado (en pausa)'];
    }

    /**
     * Los momentos, como se muestran al egresado: el 0 es el examen previo (guía «Requisitos para exámenes previos» de la
     * Coordinación de Estudios Avanzados) y del 1 al 4 el examen definitivo.
     */
    public static function momentos(): array
    {
        return [
            0 => ['titulo' => 'Examen previo', 'breve' => 'Examen previo', 'texto' => 'Sube los requisitos del previo; tu director solicita la evaluación previa y cada integrante del sínodo da su visto bueno en línea. La Auxiliar de Estudios Avanzados la programa, la Coordinación firma las invitaciones y cada sinodal acusa de recibido en línea. Mientras el previo no quede registrado no se puede solicitar el examen de grado.'],
            1 => ['titulo' => 'Reúne tus requisitos', 'breve' => 'Requisitos', 'texto' => 'Con tu examen previo aprobado y sus observaciones atendidas: captura tus datos (con la fecha del previo), pide el voto aprobatorio a tu director, sube tus documentos en PDF y lleva los originales a cotejo a Estudios Avanzados, en cualquier momento del trámite.'],
            2 => ['titulo' => 'Propón sínodo y fecha del examen definitivo', 'breve' => 'Sínodo y fecha', 'texto' => 'Propón a los siete integrantes de tu sínodo y la fecha de tu examen definitivo; tu director y tu sínodo firman en línea desde su correo.'],
            3 => ['titulo' => 'Invitaciones al sínodo', 'breve' => 'Invitaciones', 'texto' => 'La Coordinación firma las invitaciones a tu examen definitivo; cada integrante recibe la suya por correo y acusa de recibido en línea.'],
            4 => ['titulo' => 'Examen definitivo y cierre', 'breve' => 'Examen definitivo', 'texto' => 'Presentas tu examen definitivo (examen de grado), registras tu grado en el SICDE y la Auxiliar de Estudios Avanzados integra tu expediente.'],
        ];
    }

    /** Mínimo de días hábiles entre la recepción total de requisitos del previo y su fecha; acuse al menos 2 días antes. */
    public const PREVIO_DIAS_MINIMOS = 10;
    public const PREVIO_DIAS_SUGERIDOS = 15;
    public const PREVIO_ACUSE_DIAS_ANTES = 2;
    public const PREVIO_REPORTE_DIAS = 3;
    /** Art. 65 del REA: cinco propietarios y dos suplentes; a lo más un propietario externo al programa. */
    public const SINODO_PROPIETARIOS = 5;
    public const PREVIO_MIN_SINODALES = 7;
    public const PREVIO_MAX_SINODALES = 7;

    /** Modelo de tesis que se presenta en el previo. */
    public static function modelosPrevio(): array
    {
        return ['tradicional' => 'Tesis tradicional', 'articulo' => 'Tesis por artículo'];
    }

    /** Campos del interesado que necesita la solicitud de evaluación previa. */
    public const OBLIGATORIOS_PREVIO = [
        'nombre' => 'nombre', 'cuenta' => 'número de cuenta', 'programa' => 'programa', 'nivel' => 'nivel', 'titulo' => 'título del trabajo',
        'modalidad' => 'modalidad', 'director_nombre' => 'nombre del director', 'director_grado' => 'grado del director', 'director_correo' => 'correo del director',
    ];

    /**
     * Requisitos del examen previo (guía de la Coordinación de Estudios Avanzados). Los tres primeros son los mismos documentos
     * que después cuentan para el examen definitivo (requisitos 21, 19 y 23): se suben y se validan una sola vez.
     * aplica: todos | articulo (modelo de tesis por artículo) | en_linea (previo en línea, después del examen).
     */
    public static function requisitosPrevio(): array
    {
        $r = self::requisitos();
        return [
            'registro_protocolo' => ['n' => '1', 'nombre' => 'Constancia de registro de protocolo ante la Secretaría de Ciencias', 'ayuda' => $r['registro_protocolo']['ayuda'] . ' Cuenta también para tu examen definitivo.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'certificado_autenticidad' => ['n' => '2', 'nombre' => 'Constancia de análisis de autenticidad', 'ayuda' => 'Emitida y firmada por el coordinador de tu programa de posgrado (Art. 55 del REA). Cuenta también para tu examen definitivo.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'folio_egresados' => ['n' => '5', 'nombre' => 'Folio del Sistema de Seguimiento de Egresados de posgrado', 'ayuda' => 'Se obtiene en alumniversitario.uaemex.mx/posgrado. Si el sistema falla, pide por correo a la Dirección de Alumniversitario una constancia de la falla (con tu nombre, número de cuenta, programa, captura de la falla e identificación oficial) y súbela aquí. Cuenta también para tu examen definitivo.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'articulo_previo' => ['n' => '*', 'nombre' => 'Primera hoja del artículo a publicar', 'ayuda' => 'Solo para tesis por artículo: la primera hoja donde aparece la línea de autores.', 'aplica' => 'articulo', 'tipo' => 'pdf'],
            'reporte_previo' => ['n' => 'L', 'nombre' => 'Reporte final de observaciones firmado por el sínodo', 'ayuda' => 'Solo si el previo fue en línea: tu director lo entrega a más tardar 3 días hábiles después del examen, junto con la USB con la grabación (esa va en persona a la Auxiliar de Estudios Avanzados).', 'aplica' => 'en_linea', 'tipo' => 'pdf'],
        ];
    }

    /** Nombre de cualquier documento que sube el egresado (requisitos del definitivo o del previo). */
    public static function nombreDocumento(string $clave): string
    {
        return self::requisitos()[$clave]['nombre'] ?? self::requisitosPrevio()[$clave]['nombre'] ?? $clave;
    }

    /** Grupos de requisitos, en el orden en que se muestran. */
    public static function grupos(): array
    {
        return [
            'identidad' => 'Identidad y antecedentes académicos',
            'pagos' => 'Pagos',
            'trabajo' => 'Trabajo de grado',
            'constancias' => 'Constancias y no adeudos',
            'fisico' => 'Entregas en físico',
            'formatos' => 'Formatos',
        ];
    }

    /** Leyenda para el egresado sobre el cotejo de originales. */
    public const AVISO_COTEJO = 'Puedes llevar tus originales a cotejo en cualquier momento del trámite, después de enviar tus PDF; no tienes que esperar al día de tu examen previo. También puede llevarlos un amigo o familiar a Estudios Avanzados, con la Auxiliar de Estudios Avanzados. Solo se comparan con tu PDF y se te devuelven: no se sellan ni necesitas copias. Para proponer tu sínodo y programar tu examen definitivo, todos deben estar validados y cotejados.';

    /**
     * Requisitos para examen de grado (26, más la evidencia de publicación del doctorado).
     * aplica: todos | doctorado | art53 | art53_suficiencia. tipo: pdf | fisico | generado. cuenta=false: no lo entrega el egresado antes del cotejo. cotejo=true: además se compara con el original.
     * @return array<string,array{n:string,grupo:string,nombre:string,ayuda:string,aplica:string,tipo:string,formato?:string,cuenta?:bool,nota?:string}>
     */
    public static function requisitos(): array
    {
        $c = self::COSTOS;
        $originales = 'Súbelo escaneado: legible, en tamaño carta y por ambos lados cuando corresponda. El original se coteja en Estudios Avanzados, en cualquier momento del trámite.';
        return [
            'acta_nacimiento' => ['n' => '1', 'grupo' => 'identidad', 'nombre' => 'Acta de nacimiento', 'ayuda' => 'Sube el PDF con código QR, tal como lo descargas (no hay original ni copia que cotejar). Su fecha de expedición no debe ser de más de 6 meses.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'certificado_parcial' => ['n' => '2', 'grupo' => 'identidad', 'nombre' => 'Certificado parcial del posgrado', 'ayuda' => $originales, 'aplica' => 'todos', 'tipo' => 'pdf', 'cotejo' => true],
            'certificado_licenciatura' => ['n' => '3', 'grupo' => 'identidad', 'nombre' => 'Certificado total de licenciatura', 'ayuda' => $originales, 'aplica' => 'todos', 'tipo' => 'pdf', 'cotejo' => true],
            'certificado_maestria' => ['n' => '4', 'grupo' => 'identidad', 'nombre' => 'Certificado total de maestría', 'ayuda' => $originales, 'aplica' => 'doctorado', 'tipo' => 'pdf', 'cotejo' => true],
            'cedula_licenciatura' => ['n' => '5', 'grupo' => 'identidad', 'nombre' => 'Cédula profesional de licenciatura', 'ayuda' => $originales, 'aplica' => 'todos', 'tipo' => 'pdf', 'cotejo' => true],
            'cedula_maestria' => ['n' => '6', 'grupo' => 'identidad', 'nombre' => 'Cédula profesional de maestría', 'ayuda' => $originales, 'aplica' => 'doctorado', 'tipo' => 'pdf', 'cotejo' => true],
            'curp' => ['n' => '22', 'grupo' => 'identidad', 'nombre' => 'CURP', 'ayuda' => 'Impresión actual con la leyenda «Verificada por el Registro Civil».', 'aplica' => 'todos', 'tipo' => 'pdf'],

            'pago_examen' => ['n' => '9', 'grupo' => 'pagos', 'nombre' => 'Pago de derechos de examen recepcional', 'ayuda' => 'Recibo de ' . $c['examen'] . '. La referencia se pide en Servicios Escolares de la F.I. ' . $originales, 'aplica' => 'todos', 'tipo' => 'pdf', 'cotejo' => true, 'nota' => 'Los pagos solo valen para presentar el examen en el mismo año en que se expiden y pagan.'],
            'pago_titulo' => ['n' => '10', 'grupo' => 'pagos', 'nombre' => 'Pago de expedición de título de grado', 'ayuda' => 'Recibo de ' . $c['titulo'] . '. La referencia se pide en Servicios Escolares de la F.I. ' . $originales, 'aplica' => 'todos', 'tipo' => 'pdf', 'cotejo' => true],
            'pago_certificado' => ['n' => '11', 'grupo' => 'pagos', 'nombre' => 'Hoja de referencia de pago del certificado total', 'ayuda' => 'Recibo de ' . $c['certificado'] . '. La referencia se pide en Servicios Escolares de la F.I. ' . $originales, 'aplica' => 'todos', 'tipo' => 'pdf', 'cotejo' => true],

            'registro_protocolo' => ['n' => '21', 'grupo' => 'trabajo', 'nombre' => 'Oficio-constancia de registro de protocolo de tesis', 'ayuda' => 'El título de tu trabajo debe ser igual al de esta constancia.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'certificado_autenticidad' => ['n' => '19', 'grupo' => 'trabajo', 'nombre' => 'Certificado de autenticidad del trabajo', 'ayuda' => 'Lo emite el coordinador de tu programa.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'trabajo_digital' => ['n' => '12', 'grupo' => 'trabajo', 'nombre' => 'Tu tesis o trabajo terminal (versión final, PDF)', 'ayuda' => 'El documento completo que evaluará tu sínodo. La fecha de tu examen se cuenta desde que la Auxiliar de Estudios Avanzados lo valida.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'resumen' => ['n' => '13', 'grupo' => 'trabajo', 'nombre' => 'Resumen del trabajo (PDF)', 'ayuda' => 'De no más de cinco cuartillas.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'articulo_aceptado' => ['n' => 'D', 'grupo' => 'trabajo', 'nombre' => 'Evidencia de artículo aceptado o capítulo de libro', 'ayuda' => 'Artículo de investigación original aceptado por una revista especializada arbitrada e indexada de reconocimiento internacional, o capítulo de libro.', 'aplica' => 'doctorado', 'tipo' => 'pdf', 'nota' => 'Art. 60 Ter, fracciones III, IV y V del REA y normatividad 15.10 del DCI.'],
            'autorizacion_art53' => ['n' => '8', 'grupo' => 'trabajo', 'nombre' => 'Autorización de la Comisión Académica del Programa para presentar el examen', 'ayuda' => 'Se pide cuando pasaron más de 6 meses desde el registro de tu última calificación. La solicitas al coordinador de tu programa. Al cotejo lleva el original.', 'aplica' => 'art53', 'tipo' => 'pdf', 'nota' => 'Art. 53 del Reglamento de Estudios Avanzados.'],
            'suficiencia_academica' => ['n' => '8', 'grupo' => 'trabajo', 'nombre' => 'Constancia del examen de suficiencia académica aprobado', 'ayuda' => 'Se pide en el último periodo de dos años (más de 24 meses desde tu última calificación); además, el programa debe seguir ofertándose y el tema de tu trabajo seguir vigente.', 'aplica' => 'art53_suficiencia', 'tipo' => 'pdf', 'nota' => 'Art. 53, fracciones I a III del Reglamento de Estudios Avanzados.'],

            'no_adeudo_biblioteca' => ['n' => '16', 'grupo' => 'constancias', 'nombre' => 'Constancia de no adeudo bibliotecario', 'ayuda' => 'Se tramita directamente en la biblioteca de la F.I.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'donacion_libro' => ['n' => '17', 'grupo' => 'constancias', 'nombre' => 'Oficio de donación del libro', 'ayuda' => 'Dona un ejemplar de la lista «Libros para donación». Cómpralo con tiempo: puedes donarlo antes, aunque no obtengas el grado ese año; la Biblioteca guarda el registro y no caduca. La biblioteca de la F.I. te entrega el documento en papel: escanéalo y súbelo aquí.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'no_adeudo_mobiliario' => ['n' => '18', 'grupo' => 'constancias', 'nombre' => 'Constancia de no adeudo de mobiliario y equipo', 'ayuda' => 'La emite la Auxiliar de Estudios Avanzados y la firma en línea la Coordinación de Estudios Avanzados; aparecerá aquí cuando esté firmada.', 'aplica' => 'todos', 'tipo' => 'generado', 'formato' => 'no_adeudo'],
            'cvu' => ['n' => '20', 'grupo' => 'constancias', 'nombre' => 'Constancia del llenado del CVU', 'ayuda' => 'Avalada por el coordinador de tu programa.', 'aplica' => 'todos', 'tipo' => 'pdf'],
            'folio_egresados' => ['n' => '23', 'grupo' => 'constancias', 'nombre' => 'Folio del Sistema de Seguimiento de Egresados de posgrado', 'ayuda' => 'Se obtiene en alumniversitario.uaemex.mx/posgrado. Si el sistema falla, pide por correo a la Dirección de Alumniversitario una constancia de la falla.', 'aplica' => 'todos', 'tipo' => 'pdf'],

            'fotos_ovalo' => ['n' => '14', 'grupo' => 'fisico', 'nombre' => '7 fotografías tamaño óvalo miñón', 'ayuda' => 'Blanco y negro, papel mate opalina, fondo blanco, de frente. Saco negro, camisa blanca y corbata lisa negra, o blazer negro y blusa blanca, aretes pequeños y sin cabello en la frente.', 'aplica' => 'todos', 'tipo' => 'fisico'],
            'fotos_semititulo' => ['n' => '15', 'grupo' => 'fisico', 'nombre' => '2 fotografías tamaño semitítulo', 'ayuda' => 'Blanco y negro, papel mate, fondo gris claro, de frente con retoque. Camisa blanca, saco y corbata oscuros, o blazer oscuro y blusa blanca, aretes pequeños y sin cabello en la frente.', 'aplica' => 'todos', 'tipo' => 'fisico'],

            'voto_aprobatorio' => ['n' => '7', 'grupo' => 'formatos', 'nombre' => 'Voto aprobatorio de la dirección de tesis', 'ayuda' => 'Lo firman en línea tu director y, si tienes, tu codirector y tu tutor (Art. 64, fracción III del REA): la plataforma llena el formato y envía a cada quien su enlace personal. No hay que imprimir ni subir nada.', 'aplica' => 'todos', 'tipo' => 'firma', 'formato' => 'voto'],
            'datos_interesado' => ['n' => '24', 'grupo' => 'formatos', 'nombre' => 'Formato de datos del interesado', 'ayuda' => 'Se llena con tus datos. Revísalo y fírmalo en línea con el botón «Firmar mi formato».', 'aplica' => 'todos', 'tipo' => 'generado', 'formato' => 'datos_interesado'],
            'formato_revision' => ['n' => '26', 'grupo' => 'formatos', 'nombre' => 'Formato de revisión para autorización de evaluación de grado', 'ayuda' => 'Lo llena la Auxiliar de Estudios Avanzados y lo firma en línea la Coordinación de Estudios Avanzados antes de programar tu examen definitivo; no tienes que hacer nada.', 'aplica' => 'todos', 'tipo' => 'generado', 'formato' => 'revision', 'cuenta' => false],
            'integracion' => ['n' => '25', 'grupo' => 'formatos', 'nombre' => 'Formato de integración de expediente', 'ayuda' => 'Lo prepara la Auxiliar de Estudios Avanzados al final, al integrar tu expediente.', 'aplica' => 'todos', 'tipo' => 'generado', 'formato' => 'integracion', 'cuenta' => false],
        ];
    }

    /**
     * Casillas del formato 26 (Dirección de Servicios Escolares): revisión en el SICDE y revisión documental. De faltar
     * cualquiera, la evaluación no puede programarse.
     */
    public const REVISION = [
        'sicde' => [
            'creditos' => 'La trayectoria académica cuenta con los créditos acumulados necesarios de forma que cuando se agreguen los créditos de la Evaluación de Grado, se tenga el Indicador de Egreso.',
            'certificado' => 'Al ingresar al menú Alumnos, en la opción Estudios y buscar al pasante, en la pestaña Detalle se observa que cuenta con registro de certificado parcial, para aquellos programas cuya evaluación de grado tiene valor en créditos. En caso contrario, debe tener registro de certificado total.',
            'nombre' => 'El nombre del interesado coincide con el acta de nacimiento y CURP.',
            'nacimiento' => 'La fecha de nacimiento del interesado coincide con el acta de nacimiento y CURP.',
            'genero' => 'El género del interesado coincide con el acta de nacimiento y CURP.',
        ],
        'documental' => [
            'curp' => 'La CURP del interesado es correcta de acuerdo con la verificación en línea de RENAPO y muestra la leyenda de "verificada por el Registro Civil".',
            'solicitud' => 'Existe una solicitud con firma autógrafa de solicitud de evaluación final o de grado, así como la autorización expresa de la Subdirección Académica con firma y sello.',
            'anterior' => "Si el certificado del nivel de estudios anterior es UAEM, el número de cuenta en éste es igual al que se encuentra en el certificado del nivel actual.\nSi el certificado del nivel de estudios no es UAEM, el interesado cuenta con cédula profesional del nivel anterior.",
            'tiempo' => 'El interesado no ha excedido el tiempo reglamentario para obtener el diploma de especialidad o grado académico. En caso de haber excedido el tiempo reglamentario para obtenerlo, se tiene la autorización para continuar con los trámites de obtención de grado, con fundamento en el artículo 53° del Reglamento de Estudios Avanzados.',
        ],
    ];

    /** Claves de todas las casillas del formato 26. @return string[] */
    public static function casillasRevision(): array
    {
        return array_merge(array_keys(self::REVISION['sicde']), array_keys(self::REVISION['documental']));
    }

    /**
     * Casillas del formato 26 que Traza FI ya puede respaldar con lo registrado en el trámite (documentos validados y
     * cotejados, solicitud firmada, plazos del Art. 53). Las demás las revisa el personal en el SICDE.
     * @return array<string,string> clave => por qué se sugiere
     */
    public static function revisionSugerida(array $ev): array
    {
        $ok = static fn(string $k): bool => !empty($ev['requisitos'][$k]['listo']) && (empty($ev['requisitos'][$k]['cotejo']) || !empty($ev['requisitos'][$k]['doc']['cotejado_en']));
        $r = [];
        if ($ok('certificado_parcial')) {
            $r['certificado'] = 'certificado parcial validado y cotejado en Traza FI';
        }
        $anteriores = ($ev['nivel'] ?? '') === 'doctorado' ? ['certificado_maestria', 'cedula_maestria'] : ['certificado_licenciatura', 'cedula_licenciatura'];
        if (array_filter($anteriores, $ok)) {
            $r['anterior'] = 'certificado o cédula del nivel anterior validado y cotejado en Traza FI';
        }
        if ($ok('curp')) {
            $r['curp'] = 'CURP validada en Traza FI; confirma la leyenda de RENAPO';
        }
        if (!empty($ev['firmas']['solicitud']['completo'])) {
            $r['solicitud'] = 'solicitud de evaluación de grado firmada en Traza FI';
        }
        $art53 = (int) ($ev['art53'] ?? 0);
        if ($art53 === 0) {
            $r['tiempo'] = 'dentro del plazo del Art. 53 según la fecha de última calificación';
        } elseif ($art53 < 3 && $ok('autorizacion_art53')) {
            $r['tiempo'] = 'autorización del Art. 53 validada en Traza FI';
        }
        return $r;
    }

    /** ¿El requisito aplica al trámite? */
    public static function aplica(array $req, string $nivel, int $art53): bool
    {
        return match ($req['aplica']) {
            'doctorado' => $nivel === 'doctorado',
            'art53' => $art53 >= 1,
            'art53_suficiencia' => $art53 >= 2,
            default => true,
        };
    }

    /**
     * Documentos que se firman en línea: nombre, cómo se nombra en un correo y quién firma.
     * @return array<string,array{nombre:string,que:string,firman:string[]}>
     */
    public static function firmables(): array
    {
        return [
            'voto' => ['nombre' => 'Voto aprobatorio', 'que' => 'el voto aprobatorio', 'firman' => ['director', 'codirector', 'tutor']],
            'datos_interesado' => ['nombre' => 'Formato de datos del interesado', 'que' => 'el formato de datos del interesado', 'firman' => ['egresado']],
            'solicitud' => ['nombre' => 'Solicitud de evaluación de grado', 'que' => 'la solicitud de evaluación de grado', 'firman' => ['director']],
            'visto_bueno' => ['nombre' => 'Visto bueno del sínodo', 'que' => 'el visto bueno para la evaluación de grado', 'firman' => ['sinodal']],
            'solicitud_previo' => ['nombre' => 'Solicitud de evaluación previa', 'que' => 'el oficio de solicitud de evaluación previa', 'firman' => ['director']],
            'vb_previo' => ['nombre' => 'Visto bueno para la evaluación previa', 'que' => 'el visto bueno para la realización de la evaluación previa', 'firman' => ['sinodal']],
            'invitaciones_previo' => ['nombre' => 'Oficios de invitación al examen previo', 'que' => 'los oficios de invitación al examen previo', 'firman' => ['coordinacion']],
            'acuse_previo' => ['nombre' => 'Acuse de entrega de oficios de invitación (examen previo)', 'que' => 'el acuse de recibido de su oficio de invitación al examen previo y de la tesis', 'firman' => ['coordinacion', 'sinodal']],
            'cotejo' => ['nombre' => 'Oficio de cotejo', 'que' => 'el oficio de cotejo', 'firman' => ['coordinacion']],
            'invitaciones' => ['nombre' => 'Oficios de invitación al sínodo', 'que' => 'los oficios de invitación', 'firman' => ['coordinacion']],
            'acuse' => ['nombre' => 'Acuse de recibido de oficios', 'que' => 'el acuse de recibido de su oficio de invitación', 'firman' => ['coordinacion', 'sinodal']],
            'notificacion' => ['nombre' => 'Notificación al director de tesis', 'que' => 'la notificación al director', 'firman' => ['coordinacion']],
            'constancias_revisores' => ['nombre' => 'Constancias de revisores', 'que' => 'las constancias de revisores', 'firman' => ['coordinacion']],
            'constancias_direccion' => ['nombre' => 'Constancias de director, codirector y tutor', 'que' => 'las constancias de dirección', 'firman' => ['coordinacion']],
            'no_adeudo' => ['nombre' => 'Constancia de no adeudo de equipo y mobiliario', 'que' => 'la constancia de no adeudo', 'firman' => ['coordinacion']],
            'revision' => ['nombre' => 'Formato de revisión para autorización de evaluación de grado', 'que' => 'el formato de revisión para autorización de evaluación de grado', 'firman' => ['coordinacion']],
            'integracion' => ['nombre' => 'Formato de integración de expediente', 'que' => 'el formato de integración de expediente', 'firman' => ['coordinacion']],
        ];
    }

    /** Preguntas del visto bueno del sínodo, en el orden de las columnas del formato. */
    public static function preguntasVistoBueno(): array
    {
        return ['concluida' => 'Tesis concluida', 'entregada' => 'Tesis entregada a usted', 'periodo' => 'Revisión en el periodo solicitado'];
    }

    /**
     * Vistas previas que el egresado (y el personal) pueden abrir antes de pedir las firmas; no se firman ni se suben:
     * lo que se firma es el documento que la plataforma genera una sola vez al pedir las firmas.
     */
    public static function formatosEgresado(): array
    {
        return [
            'voto' => 'Voto aprobatorio (R 7)',
            'datos_interesado' => 'Formato de datos del interesado (R 24)',
            'solicitud' => 'Solicitud de evaluación de grado',
            'visto_bueno' => 'Visto bueno del sínodo',
            'solicitud_previo' => 'Solicitud de evaluación previa (la firma tu director)',
            'vb_previo' => 'Visto bueno para la evaluación previa (lo firma cada sinodal)',
        ];
    }

    /** Documentos firmables del examen previo (sus sinodales están en datos.previo, no en datos.sinodo). */
    public const DOCS_PREVIO = ['solicitud_previo', 'vb_previo', 'invitaciones_previo', 'acuse_previo'];

    public static function esDePrevio(string $doc): bool
    {
        return in_array($doc, self::DOCS_PREVIO, true);
    }

    /** Oficios y constancias que emite el personal y se guardan en el expediente. */
    public static function emitibles(): array
    {
        return [
            'cotejo' => ['nombre' => 'Oficio de cotejo', 'momento' => 1],
            'invitaciones_previo' => ['nombre' => 'Oficios de invitación al examen previo', 'momento' => 0],
            'acuse_previo' => ['nombre' => 'Acuse de entrega de oficios de invitación (examen previo)', 'momento' => 0],
            'invitaciones' => ['nombre' => 'Oficios de invitación al sínodo', 'momento' => 3],
            'acuse' => ['nombre' => 'Acuse de recibido de oficios', 'momento' => 3],
            'notificacion' => ['nombre' => 'Notificación al director de tesis', 'momento' => 3],
            'constancias_revisores' => ['nombre' => 'Constancias de revisores', 'momento' => 4],
            'constancias_direccion' => ['nombre' => 'Constancias de director, codirector y tutor', 'momento' => 4],
            'no_adeudo' => ['nombre' => 'Constancia de no adeudo de equipo y mobiliario', 'momento' => 1],
            'revision' => ['nombre' => 'Formato de revisión para autorización de evaluación de grado', 'momento' => 2],
            'integracion' => ['nombre' => 'Formato de integración de expediente', 'momento' => 4],
        ];
    }

    /** Presentación del estado de un documento: [clase CSS, icono, texto]. */
    public static function estadoDocumento(string $estado): array
    {
        return match ($estado) {
            'subido' => ['pos-e-rev', 'reloj', 'En revisión'],
            'borrador' => ['pos-e-pend', '', 'Por enviar'],
            'validado' => ['pos-e-ok', 'ok', 'Validado'],
            'recibido' => ['pos-e-ok', 'ok', 'Recibido'],
            'listo' => ['pos-e-ok', 'ok', 'Listo'],
            'devuelto' => ['pos-e-mal', 'alerta', 'Corregir'],
            'en_firma' => ['pos-e-rev', 'reloj', 'En firma'],
            'firmado' => ['pos-e-ok', 'ok', 'Firmado'],
            'por_firmar' => ['pos-e-pend', '', 'Por firmar'],
            'por_pedir' => ['pos-e-pend', '', 'Por pedir'],
            'al_final' => ['pos-e-na', '', 'Al final'],
            default => ['pos-e-pend', '', 'Pendiente'],
        };
    }

    /** Grados más comunes para el director y el sínodo. */
    public static function grados(): array
    {
        return ['Dr.', 'Dra.', 'Mtro.', 'Mtra.', 'M. en C.', 'M. en I.', 'Ing.'];
    }
}

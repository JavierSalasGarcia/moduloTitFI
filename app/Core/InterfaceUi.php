<?php
declare(strict_types=1);
namespace App\Core;

/** Presentation labels and navigation; permissions still come from module manifests. */
final class InterfaceUi
{
    public const NAMES = [''=>'Inicio','portal'=>'Inicio','consulta'=>'Consulta','tickets'=>'Pedir apoyo a un área',
        'solicitudes'=>'Gestión entre áreas','firmas'=>'Firmas de documentos','reuniones'=>'Reuniones',
        'calendario'=>'Calendario','eventos'=>'Avisos y eventos','comunicados'=>'Avisos oficiales','fila'=>'Fila',
        'foro'=>'Foro','comisiones'=>'Comisiones de trabajo','encuestas'=>'Encuestas','grupos-destinatarios'=>'Grupos de destinatarios',
        'busqueda'=>'Buscar en Traza FI','directorio'=>'Directorio','funciones'=>'Funciones de mi área','metas'=>'Metas del Plan de Desarrollo',
        'teams'=>'Carpetas de Teams','enlaces'=>'Mis enlaces','recursos'=>'Recursos','ajustes'=>'Ajustes','seguridad'=>'Acceso seguro',
        'alumnos'=>'Alumnos','usuarios'=>'Usuarios y coordinadores','accesos'=>'Cuentas y acceso','auditoria'=>'Registro de acciones','cuenta'=>'Mi cuenta','verificar'=>'Verificar correo','plan'=>'Plan de Desarrollo FI','posgrado'=>'Obtención de grado','titulacion'=>'Titulación','constancias'=>'Constancias firmadas','consejos'=>'Consejos','herramientas'=>'Herramientas'];

    /** Un enlace por grupo en el menú lateral; las páginas de entrada viven en `seccion/<slug>`. */
    public const GRUPOS = [
        'Inicio' => ['slug' => 'inicio', 'icono' => 'panel', 'frase' => 'Tu portada y los avisos que requieren tu atención.'],
        'Acreditaciones' => ['slug' => 'acreditaciones', 'icono' => 'premio', 'frase' => 'Organismo acreditador de cada carrera, marcos de referencia y alineación con el SEAES.'],
        'Trámites y seguimiento' => ['etiqueta' => 'Trámites', 'slug' => 'tramites', 'icono' => 'flujo', 'frase' => 'Apoyo de otras áreas, turnos de atención, firmas y constancias: lo que envías y lo que te toca atender.'],
        'Titulación de licenciatura' => ['slug' => 'titulacion', 'icono' => 'academia', 'frase' => 'Titulación de licenciatura (Departamento de Titulación): tu trámite, protocolos, validación, constancias y oficios.'],
        'Obtención de grado' => ['slug' => 'posgrado', 'icono' => 'premio', 'frase' => 'Maestría, doctorado y especialidad (Coordinación de Estudios Avanzados): tu trámite de grado y, para su personal, la validación y la configuración.'],
        'Consejos' => ['slug' => 'consejos', 'icono' => 'portafolio', 'frase' => 'Solicitudes a los HH. Consejos, comisiones, reuniones, actas y dictámenes.'],
        'Avisos y agenda' => ['slug' => 'agenda', 'icono' => 'reloj', 'frase' => 'Avisos y eventos de la Facultad, oficios, tu calendario y reuniones, y la ocupación de auditorios y salas.'],
        'Comunidad' => ['slug' => 'comunidad', 'icono' => 'usuarios', 'frase' => 'Directorio, estructura académica, foro, encuestas y comisiones para conocer y participar con la comunidad.', 'directo' => true],
        'Documentos' => ['slug' => 'documentos', 'icono' => 'lista', 'frase' => 'Planes de estudio, carpetas de Teams, documentos de la Facultad y tus enlaces.'],
        'Herramientas' => ['slug' => 'herramientas', 'icono' => 'herramienta', 'frase' => 'Utilerías rápidas para tu día a día: genera códigos QR y lleva el control de asistencias.', 'siempre' => true],
        // Primer nivel del menú, igual para todos: dentro, «Mis asistencias» (lo que cursa) y «Mis grupos» (lo que imparte), según la cuenta.
        'Mis clases' => ['slug' => 'mis-clases', 'icono' => 'laboratorio', 'frase' => 'Tus clases del semestre: asistencia, temas y fechas del curso, exámenes, acuerdo de evaluación y justificantes.', 'siempre' => true],
        'Gestión' => ['slug' => 'gestion', 'icono' => 'edificio', 'frase' => 'Lo que administras para tu área (seguimiento de casos, profesores, formularios, accesos especiales) y las metas del Plan de Desarrollo, con sus comisiones.'],
        'Administración' => ['slug' => 'administracion', 'icono' => 'engrane', 'frase' => 'Personas y permisos, ajustes y registro de acciones de la plataforma.'],
    ];

    /**
     * ruta de la entrada => [combo ('-' = fuera del menú), subcombo ('' = directo en el combo), descripción de la tarjeta, título opcional].
     * El combo y el subcombo solo se usan en los grupos «directo» (hoy ninguno los ocupa: las tareas con varias páginas son centros con
     * pestañas, App\Core\Pestanas); el título, la descripción y el «-» se aplican en todos los grupos.
     * Solo ordena y describe: los roles, concesiones y condiciones siguen viniendo de cada manifiesto.
     * `recursos/*` cubre los recursos dinámicos que configura la administración.
     */
    private const NIVELES = [
        // Titulación
        'titulacion/licenciatura' => ['Mi trámite', 'Licenciatura', 'Inicia o continúa tu trámite de titulación de licenciatura.'],
        'titulacion/estado' => ['Mi trámite', 'Licenciatura', 'Consulta en qué etapa va tu trámite y qué sigue.'],
        'posgrado' => ['', '', 'Tu trámite de evaluación de grado de maestría, doctorado o especialidad.', 'Mi trámite de grado'],
        'titulacion/pendientes' => ['Me toca atender', '', 'Lo que está esperando tu acción en Titulación.'],
        'titulacion/seguimiento' => ['Me toca atender', '', 'Seguimiento de los casos de titulación que atiendes.'],
        'titulacion/asesorados' => ['', '', 'Cómo va cada estudiante de licenciatura que asesoras o coasesoras y lo que falta de su expediente.'],
        'posgrado/asesorados' => ['', '', 'Cómo va el trámite de grado de cada estudiante que diriges o codiriges y lo que falta de su expediente.'],
        'titulacion/revision' => ['Me toca atender', 'Revisión de protocolos', 'Protocolos de licenciatura que te toca revisar.'],
        'titulacion/comision' => ['Me toca atender', 'Revisión de protocolos', 'Casos y rondas de tu comité de revisión de protocolos.'],
        'titulacion/gestion' => ['Gestión del departamento', 'Licenciatura', 'Valida los trámites de titulación que llegan al departamento.'],
        'titulacion/expedientes' => ['Gestión del departamento', 'Licenciatura', 'Expedientes que se envían a Servicios Escolares.'],
        'titulacion/protocolos' => ['Gestión del departamento', 'Licenciatura', 'Protocolos recibidos y su revisión por el departamento.'],
        'titulacion/trazabilidad' => ['Gestión del departamento', 'Licenciatura', 'Todos los trámites de licenciatura con semáforo: quién se atoró y quién tiene cada asunto.'],
        'posgrado/seguimiento' => ['-', '', ''],
        'titulacion/protocolos/todos' => ['Gestión del departamento', 'Licenciatura', 'Todos los protocolos en curso y los ya registrados.'],
        'titulacion/accesos-egresados' => ['Gestión del departamento', 'Egresados', 'Accesos temporales de egresados a su trámite.'],
        'posgrado/gestion' => ['', '', 'Valida y da seguimiento a los trámites de obtención de grado de posgrado.', 'Validar trámites de grado'],
        'titulacion/constancias/busqueda' => ['Constancias y oficios', '', 'Busca las constancias de un profesor, el archivo histórico y los oficios de titulación.', 'Consultar constancias y registros'],
        'titulacion/constancias/historial' => ['-', '', ''],
        'titulacion/constancias/captura' => ['Constancias y oficios', '', 'Registra a una persona, completa sus datos y genera las constancias de sus profesores.', 'Capturar y generar constancias'],
        'titulacion/constancias/registros' => ['-', '', ''],
        'titulacion/constancias/textos' => ['Configuración del módulo', '', 'Redacción de las constancias y plantillas para «Pedir una constancia».'],
        'titulacion/oficios' => ['-', '', ''],
        'titulacion/libros' => ['Biblioteca', '', 'Catálogo de libros disponibles para donación a la Biblioteca.'],
        'titulacion/estructura' => ['Configuración del módulo', '', 'Encargado y comité de revisión de protocolos de cada licenciatura.'],
        'titulacion/configuracion/examenes' => ['Configuración del módulo', '', 'Cuándo se reciben solicitudes de examen de licenciatura y a quién se le habilita en línea.'],
        'posgrado/configuracion/examenes' => ['Configuración del módulo', '', 'Cuándo se reciben solicitudes de examen de posgrado y a quién se le habilita en línea.'],
        'titulacion/configuracion' => ['Configuración del módulo', '', 'Plazos, textos y demás ajustes del módulo de Titulación.'],
        // Fuera del menú: el buscador del encabezado hace lo mismo y lleva a esta página al pulsar Enter.
        'busqueda' => ['-', '', ''],
        'justificantes' => ['-', '', ''],
        // Documentos: de lo que fue «Archivo y biblioteca» solo queda en el menú «Carpetas de Teams» (decisión del responsable, 2026-12-25);
        // el archivo documental y la biblioteca siguen existiendo en su dirección, fuera del menú.
        'documentos' => ['-', '', 'Expedientes de oficios y documentos con folio: respuestas, tareas y compartir por documento.', 'Archivo documental'],
        'ingesta' => ['-', '', 'Consulta rápida de PDF y enlaces de Teams ya registrados, con su información y su enlace.', 'Biblioteca de PDF y enlaces'],
        'ingesta/nueva' => ['-', '', 'Agrega un PDF, una carpeta de PDF o enlaces de Teams a la biblioteca para poder buscarlos.', 'Agregar PDF o enlaces a la biblioteca'],
        'ingesta/grafo' => ['', '', 'Programas, órganos académicos, estudiantes, protocolos y documentos ligados a tu cuenta.'],
        'teams' => ['', '', 'Equipos y canales de Teams de la Facultad.', 'Carpetas de Teams'],
        'enlaces' => ['', '', 'Tu lista personal de enlaces y documentos compartidos, con buscador.'],
        // Gestión
        'asuntos' => ['', '', 'Avances, archivos y cierre de los casos de la Subdirección.', 'Seguimiento de casos'],
        'funciones' => ['', '', 'Funciones oficiales de tu área según el Manual de Organización y los proyectos del Plan de Desarrollo que atiende.', 'Funciones de mi área'],
        'metas' => ['', '', 'Lo que tu área debe ejecutar cada trimestre del Plan de Desarrollo y los catálogos de comisiones con el seguimiento de las tuyas.', 'Metas del Plan de Desarrollo'],
        'profesores/rrhh' => ['', '', 'Para Recursos Humanos: adscripción y cuenta de cada profesor.', 'Profesores: adscripciones y cuentas'],
        'concesiones' => ['', '', 'Accesos especiales por persona, con vigencia.'],
        'formularios' => ['', '', 'Formularios con enlace privado para recabar datos de personas identificadas y descargarlos en Excel.'],
        // Comunidad: Concursos y Directorio son centros con pestañas (App\Core\Pestanas).
        'concursos' => ['', '', 'Convocatorias vigentes, concursos anteriores con sus resultados y, si organizas alguno, su gestión.'],
        'directorio' => ['', '', 'Titulares de cada área con sus correos y funciones, y la estructura académica de la Facultad.'],
        // Emitir oficio y el archivo anterior son pestañas de «Oficios» (Avisos y agenda); para quien solo tiene una, conservan su nombre.
        'oficios' => ['', '', 'Oficios enviados antes de la firma en línea, con su folio y sus archivos.', 'Archivo de oficios anteriores'],
        'oficios/subdireccion' => ['', '', 'Redacta, numera y firma los oficios de tu área: Subdirección, Coordinaciones y Departamentos.', 'Emitir oficio'],
    ];

    /**
     * Nombre en el menú de entradas que se llamarían igual que su grupo u otro nivel: en el menú ningún nombre se repite entre niveles.
     * La página conserva su título.
     */
    private const TITULOS_MENU = ['consejos' => 'Sesiones y actas', 'fila' => 'Turnos de atención', 'recursos' => 'Recursos del menú'];

    /** Icono de entradas que se pintan sueltas (grupo «Inicio»). */
    private const ICONOS_ENTRADA = ['notificaciones' => 'alerta', 'perfil' => 'usuario'];

    private static ?array $navegacion = null;

    public static function menu(array $sections): array
    {
        // Páginas hermanas de una misma tarea: una sola entrada con pestañas (App\Core\Pestanas).
        $sections = Pestanas::agrupar($sections);
        $groups = array_fill_keys(array_keys(self::GRUPOS), ['items'=>[]]);
        foreach ($sections as $section) foreach ($section['items'] as $item) {
            $root = explode('/', explode('#', $item['ruta'])[0])[0];
            $group = self::grupoDe($item);
            if (empty($item['centro']) && !str_contains($item['ruta'], '/') && !str_contains($item['ruta'], '#') && empty($item['dinamico'])) $item['titulo'] = self::TITULOS_MENU[$root] ?? self::NAMES[$root] ?? $item['titulo'];
            // Título y descripción de la tarjeta en todos los grupos; combo y subcombo solo en los «directo» (ver NIVELES).
            $clave = $root === 'recursos' && !empty($item['dinamico']) ? 'recursos/*' : explode('#', $item['ruta'])[0];
            if (isset(self::NIVELES[$clave])) {
                [$combo, $subcombo, $desc] = self::NIVELES[$clave];
                // Combo «-»: la entrada no va en el menú; se llega a ella por las pestañas de otra página.
                if ($combo === '-') continue;
                if (!empty(self::GRUPOS[$group]['directo'])) [$item['grupo'], $item['subgrupo']] = [$combo, $subcombo];
                if (empty($item['centro']) && !empty(self::NIVELES[$clave][3])) $item['titulo'] = self::NIVELES[$clave][3];
                if ($desc !== '' && trim((string) ($item['descripcion'] ?? '')) === '') $item['descripcion'] = $desc;
            }
            // Fuera de los grupos «directo» no hay combos: se ignora el `grupo` que traiga el manifiesto.
            if (empty(self::GRUPOS[$group]['directo'])) { $item['grupo'] = ''; $item['subgrupo'] = ''; }
            $groups[$group]['items'][] = $item;
        }
        // Un subcombo con una sola entrada no tiene caso: la entrada pasa a colgar directo del combo.
        foreach (array_keys(array_filter(self::GRUPOS, static fn(array $m): bool => !empty($m['directo']))) as $nombre) {
            $cuenta = [];
            foreach ($groups[$nombre]['items'] as $i) { $k = ($i['grupo'] ?? '') . "\n" . ($i['subgrupo'] ?? ''); $cuenta[$k] = ($cuenta[$k] ?? 0) + 1; }
            foreach ($groups[$nombre]['items'] as &$i) {
                if (trim((string) ($i['subgrupo'] ?? '')) !== '' && $cuenta[($i['grupo'] ?? '') . "\n" . $i['subgrupo']] === 1) $i['subgrupo'] = '';
            }
            unset($i);
        }
        // Todo el menú, alfabético en cada nivel (combo, subcombo y entrada), sin distinguir acentos ni mayúsculas; la ñ va después de la n.
        // Lo que no tiene combo o subcombo va primero. «Inicio» (la franja personal: portada, avisos, perfil) conserva su orden.
        $alfabetico = self::claveAlfabetica(...);
        foreach (array_keys($groups) as $nombre) {
            if ($nombre === 'Inicio' || empty($groups[$nombre]['items'])) continue;
            $clave = static function (array $i) use ($alfabetico): string {
                $g = trim((string) ($i['grupo'] ?? ''));
                $s = trim((string) ($i['subgrupo'] ?? ''));
                return ($g === '' ? '0' : '1' . $alfabetico($g)) . "\n" . ($s === '' ? '0' : '1' . $alfabetico($s)) . "\n" . $alfabetico((string) $i['titulo']);
            };
            usort($groups[$nombre]['items'], static fn(array $a, array $b): int => strcmp($clave($a), $clave($b)));
        }
        // Los grupos del menú principal también van en orden alfabético (por el nombre que se ve); «Inicio» siempre primero.
        $visible = static fn(string $n): string => $alfabetico((string) (self::GRUPOS[$n]['etiqueta'] ?? $n));
        uksort($groups, static fn(string $a, string $b): int => $a === 'Inicio' ? -1 : ($b === 'Inicio' ? 1 : strcmp($visible($a), $visible($b))));
        return array_filter($groups, fn($group)=>count($group['items'])>0);
    }

    /**
     * Grupo del menú de una entrada, por su ruta (para un centro con pestañas, la de su primera pestaña visible).
     * Una tarea va en un solo grupo: constancias en Trámites; oficios (recibidos, emitir y archivo) junto a Avisos y eventos; lo que se administra para un área, en «Gestión».
     */
    private static function grupoDe(array $item): string
    {
        $ruta = explode('?', explode('#', (string) $item['ruta'])[0])[0];
        $root = explode('/', $ruta)[0];
        if ($ruta === 'perfil/cambios' || $ruta === 'perfil/whatsapp' || $ruta === 'fila/plan' || str_starts_with($ruta, 'fila/plan/')) return 'Gestión';
        if ($ruta === 'seguridad/llaves-mcp') return 'Administración';
        if ($ruta === 'seguridad/mi-llave-mcp' || $ruta === 'clases/administracion') return 'Herramientas';
        if ($ruta === 'herramientas/mis-asistencias' || $ruta === 'herramientas/asistencias') return 'Mis clases';
        if ($ruta === 'padron/validar') return 'Trámites y seguimiento';
        if ($ruta === 'reinscripciones/configuracion') return 'Gestión';
        return match ($root) {
            '', 'notificaciones', 'seguridad', 'perfil' => 'Inicio',
            'tickets', 'solicitudes', 'firmas', 'grupos-destinatarios', 'verificar-pdf', 'fila', 'constancias', 'reinscripciones' => 'Trámites y seguimiento',
            'calendario', 'reuniones', 'eventos', 'oficios', 'oficios-justificantes', 'espacios' => 'Avisos y agenda',
            'titulacion' => 'Titulación de licenciatura',
            'posgrado' => 'Obtención de grado',
            'consejos' => 'Consejos',
            'acreditaciones' => 'Acreditaciones',
            'foro', 'encuestas', 'comisiones', 'concursos', 'directorio' => 'Comunidad',
            'asuntos', 'profesores', 'formularios', 'concesiones', 'padron', 'funciones', 'metas' => 'Gestión',
            'ajustes', 'registros' => 'Administración',
            'herramientas' => 'Herramientas',
            'recursos' => empty($item['dinamico']) ? 'Administración' : 'Documentos',
            default => 'Documentos',
        };
    }

    /** Clave para ordenar texto visible: sin distinguir acentos ni mayúsculas; la ñ va después de la n. */
    public static function claveAlfabetica(string $t): string
    {
        return strtolower(strtr($t, ['Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','Ñ'=>'n{','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n{']));
    }

    /**
     * Navegación del menú lateral y de las páginas de entrada, calculada una sola vez por petición:
     * grupos con sus entradas (ya filtradas por roles, concesiones y condiciones), contadores y enlaces del menú.
     * @return array{grupos:array<string,array>,enlaces:array<int,array>}
     */
    public static function navegacion(): array
    {
        if (self::$navegacion !== null) return self::$navegacion;
        $usuario = Auth::usuario();
        if (!$usuario) return self::$navegacion = ['grupos' => [], 'enlaces' => []];
        $roles = array_merge([$usuario['rol']], array_column($usuario['roles_extra'] ?? [], 'rol'));
        $egresado = !empty($usuario['egresado_externo']);
        $conteo = [];
        $grupos = [];
        $enlaces = [];
        foreach (self::menu(ModuleManager::menu($roles)) as $nombre => $grupo) {
            $meta = self::GRUPOS[$nombre];
            $total = 0;
            foreach ($grupo['items'] as &$item) {
                $item['contador'] = 0;
                // Un centro con pestañas suma los pendientes de las entradas que reúne (p. ej. «Mi agenda» cuenta las reuniones).
                foreach ($item['contadores'] ?? ($item['ruta'] === $item['clave'] ? [$item['clave']] : []) as $c) {
                    $conteo[$c] ??= self::contador((string) $c, $usuario);
                    $item['contador'] += $conteo[$c];
                }
                $total += $item['contador'];
            }
            unset($item);
            // «Inicio» y las cuentas de egresado (cuyo alcance es solo Titulación, sin página de entrada) se pintan entrada por entrada.
            $suelto = $nombre === 'Inicio' || $egresado;
            // Una sola opción: el grupo se pinta como enlace directo con el nombre de esa opción, salvo los grupos «siempre»,
            // que conservan su nombre… a menos que la opción se llame igual que el grupo (ningún nombre se repite entre niveles).
            $unico = count($grupo['items']) === 1 && (empty($meta['siempre']) || (string) $grupo['items'][0]['titulo'] === (string) ($meta['etiqueta'] ?? $nombre));
            $grupos[$nombre] = $grupo + $meta + ['nombre' => $nombre, 'contador' => $total, 'pagina' => !$suelto && !$unico];
            if ($suelto) {
                // «Mi perfil» es un grupo desplegable: sus apartados (según el rol) y la seguridad de la cuenta.
                // «Notificaciones» también, cuando la persona tiene más de una entrada (administración: «Envíos de notificaciones»).
                $acordeones = $nombre === 'Inicio' ? ['perfil' => ['Mi perfil', 'usuario', 'Resumen de mi cuenta'], 'notificaciones' => ['Notificaciones', 'campana', 'Mis notificaciones']] : [];
                $claveDe = static function (array $i): string {
                    $r = explode('#', (string) $i['ruta'])[0];
                    $raiz = explode('/', $r)[0];
                    return $raiz === 'seguridad' ? 'perfil' : $raiz;
                };
                $miembros = [];
                foreach ($grupo['items'] as $i) {
                    $k = $claveDe($i);
                    if (!isset($acordeones[$k])) continue;
                    // La entrada principal del grupo no puede llamarse igual que el grupo: dentro se llama distinto.
                    if ($i['ruta'] === $k) $i['titulo'] = $acordeones[$k][2];
                    $miembros[$k][] = $i;
                }
                foreach ($grupo['items'] as $item) {
                    $k = $claveDe($item);
                    if (isset($acordeones[$k])) {
                        if (($item['ruta'] === $k) && count($miembros[$k]) > 1) {
                            $enlaces[] = ['etiqueta' => $acordeones[$k][0], 'ruta' => $k, 'icono' => self::ICONOS_ENTRADA[$k] ?? $acordeones[$k][1], 'contador' => array_sum(array_column($miembros[$k], 'contador')),
                                'grupo' => $nombre, 'slug' => $meta['slug'], 'items' => $miembros[$k], 'pagina' => true];
                            continue;
                        }
                        if ($item['ruta'] !== $k && count($miembros[$k]) > 1) continue;
                    }
                    $enlaces[] = ['etiqueta' => $item['titulo'], 'ruta' => $item['ruta'], 'icono' => self::ICONOS_ENTRADA[$item['ruta']] ?? $meta['icono'],
                        'contador' => $item['contador'], 'grupo' => $nombre, 'slug' => $meta['slug'], 'items' => [$item], 'pagina' => false];
                }
            } else {
                $enlaces[] = ['etiqueta' => $unico ? $grupo['items'][0]['titulo'] : ($meta['etiqueta'] ?? $nombre), 'ruta' => $unico ? $grupo['items'][0]['ruta'] : 'seccion/' . $meta['slug'],
                    'icono' => $meta['icono'], 'contador' => $total, 'grupo' => $nombre, 'slug' => $meta['slug'], 'items' => $grupo['items'], 'pagina' => !$unico, 'directo' => !empty($meta['directo'])];
            }
        }
        // Primer nivel del menú: por el nombre que se ve (un grupo de una sola opción se llama como ella).
        // Excepción: «Inicio», «Mi perfil» y «Notificaciones» son siempre las tres primeras, en ese orden.
        // Dentro de «Mi perfil», también alfabético.
        $fijas = ['' => '0', 'perfil' => '1', 'notificaciones' => '2'];
        $orden = static fn(array $e): string => ($fijas[$e['ruta']] ?? '3') . self::claveAlfabetica((string) $e['etiqueta']);
        usort($enlaces, static fn(array $a, array $b): int => strcmp($orden($a), $orden($b)));
        foreach ($enlaces as &$enlace) {
            if ($enlace['grupo'] !== 'Inicio') continue;
            usort($enlace['items'], static fn(array $a, array $b): int => strcmp(self::claveAlfabetica((string) $a['titulo']), self::claveAlfabetica((string) $b['titulo'])));
        }
        unset($enlace);
        return self::$navegacion = ['grupos' => $grupos, 'enlaces' => $enlaces];
    }

    /** Pendientes que se muestran como contador (reuniones por responder, notificaciones, solicitudes abiertas). */
    private static function contador(string $clave, array $usuario): int
    {
        if ($clave !== 'eventos' && AccessControl::sinDocumentos()) return 0;
        if ($clave === 'reuniones') {
            return (int) Database::valor(
                'SELECT COUNT(*) FROM reuniones r
                   JOIN reuniones_participantes rp ON rp.reunion_id = r.id AND rp.usuario_id = ?
                  WHERE rp.estado_invitacion <> \'revocada\'
                    AND (rp.respondio_en IS NULL OR r.actualizado_en > rp.respondio_en)
                    AND r.estado IN (\'convocada\', \'en_respuesta\', \'fecha_confirmada\')
                    AND (CASE WHEN r.fecha_confirmada IS NOT NULL THEN r.fecha_confirmada >= CURDATE()
                              ELSE r.rango_fin IS NULL OR r.rango_fin >= CURDATE() END)',
                [$usuario['id']]
            );
        }
        if ($clave === 'notificaciones') {
            return \App\Core\Pendientes::total() + \App\Modules\Notificaciones\Notificaciones::noLeidas(array_merge(Identidad::correosDeUsuario((int) $usuario['id']), [(string) $usuario['email']]));
        }
        if ($clave === 'eventos') {
            return \App\Modules\Eventos\Lecturas::noLeidos();
        }
        if ($clave === 'tickets') {
            return in_array($usuario['rol'], ['alumno', 'profesor'], true)
                ? (int) Database::valor("SELECT COUNT(*) FROM tickets WHERE usuario_id = ? AND estado IN ('abierto','en_atencion')", [$usuario['id']])
                : (int) Database::valor("SELECT COUNT(*) FROM tickets WHERE depto_destino_id = ? AND estado IN ('abierto','en_atencion')", [Auth::departamentoId()]);
        }
        return 0;
    }

    public static function status(string $value): string
    {
        return ['abierto'=>'Recibida','en_atencion'=>'En atención','resuelto'=>'Resuelta','cerrado'=>'Finalizada',
            'rechazado'=>'Requiere revisión','fecha_confirmada'=>'Fecha confirmada','en_respuesta'=>'Esperando disponibilidad',
            'convocada'=>'Convocada','borrador'=>'Borrador','finalizada'=>'Finalizada','formacion'=>'En formación',
            'en_seguimiento'=>'En seguimiento','concluida'=>'Concluida'][$value] ?? ucfirst(str_replace('_',' ',$value));
    }
}

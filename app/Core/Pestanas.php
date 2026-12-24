<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Centros con pestañas: varias páginas de una misma tarea se ofrecen como **una sola entrada de menú** y, dentro, como pestañas.
 *
 * - Cada pestaña se muestra solo si la persona tiene en su menú alguna de las rutas de `ver` (por omisión, la ruta de la pestaña):
 *   es la misma comprobación (roles, concesiones y `condicion` del manifiesto) que decide el menú. Lo que no le toca no aparece.
 * - Con menos de dos pestañas visibles el centro no existe para esa persona: su menú queda como estaba y no se pinta la barra.
 * - El diseño (`layouts/app.php`) pinta la barra bajo el título en la página exacta de cada pestaña y usa el nombre del centro
 *   como título; las páginas interiores (detalle, formularios) no llevan barra.
 * - Una pestaña `ruta#panel` muestra solo ese panel (`[data-panel]`) de la misma página; la cambia `ux.js` sin recargar.
 * - Una pestaña `ruta?clave=valor` se marca activa cuando la petición trae ese valor.
 *
 * Solo ordena la navegación: cada ruta sigue protegida por su propio controlador. Guía: `docs/GUIA_MODULOS.md` («Pestañas»).
 */
final class Pestanas
{
    /**
     * clave => [titulo, descripcion? (tarjeta de la página de entrada del grupo), pestañas: [ruta, nombre, ayuda?, ver?]].
     * El orden de las pestañas es el que se ve; la primera visible es la página a la que lleva el menú.
     */
    public const CENTROS = [
        'perfil' => ['titulo' => 'Mi perfil', 'descripcion' => 'Tus datos, tu información académica, tus avisos y el teléfono, y la seguridad de tu cuenta.', 'pestanas' => [
            ['perfil#p-datos', 'Mis datos', '', ['perfil']],
            ['perfil#p-academico', 'Académico', '', ['perfil#programas', 'perfil#reconocimientos', 'perfil#academico']],
            ['perfil#p-avisos', 'Avisos y teléfono', '', ['perfil']],
            ['seguridad', 'Seguridad de mi cuenta'],
        ]],
        'avisos' => ['titulo' => 'Avisos y eventos', 'descripcion' => 'Avisos oficiales, convocatorias, exámenes y eventos de la Facultad; tu expediente de formación integral.', 'pestanas' => [
            ['eventos', 'Avisos y eventos'],
            ['eventos/expediente', 'Mi expediente de formación integral'],
            ['eventos/acreditacion', 'Evidencias por carrera'],
        ]],
        'oficios' => ['titulo' => 'Oficios', 'descripcion' => 'Oficios firmados que recibes y, si tu área emite, los que redactas, firmas y archivas.', 'pestanas' => [
            ['eventos/oficios', 'Recibidos'],
            ['oficios/subdireccion', 'Emitir oficio', 'Redacta, numera y firma los oficios de tu área.'],
            ['oficios-justificantes', 'Justificantes', 'Aprueba o niega las solicitudes de los alumnos y emite justificantes de inasistencia.'],
            ['oficios', 'Archivo de oficios anteriores'],
        ]],
        'agenda' => ['titulo' => 'Mi agenda', 'descripcion' => 'Tu calendario y tus reuniones: convoca, responde disponibilidad y comparte minutas.', 'pestanas' => [
            ['calendario', 'Calendario'],
            ['reuniones', 'Reuniones'],
        ]],
        'firmas' => ['titulo' => 'Firmas de documentos', 'descripcion' => 'Lo que espera tu firma, las firmas que pediste, tus grupos, tu imagen de firma y la verificación de un PDF.', 'pestanas' => [
            ['firmas', 'Por firmar'],
            ['firmas?bandeja=mias', 'Mis solicitudes', '', ['firmas']],
            ['firmas/grupos', 'Grupos de firmantes', '', ['firmas']],
            ['grupos-destinatarios', 'Grupos de destinatarios'],
            ['firmas/mi-firma', 'Mi firma', '', ['firmas']],
            ['verificar-pdf', 'Verificar un PDF', '', ['firmas']],
        ]],
        'constancias' => ['titulo' => 'Constancias', 'descripcion' => 'Las constancias firmadas que se te extendieron y la solicitud de una constancia nueva.', 'pestanas' => [
            ['constancias', 'Constancias firmadas'],
            ['constancias/solicitar', 'Pedir una constancia'],
        ]],
        'consejos' => ['titulo' => 'Sesiones y actas', 'descripcion' => 'Reuniones, casos, sesiones, actas y dictámenes de los HH. Consejos, y la búsqueda en las actas.', 'pestanas' => [
            ['consejos', 'Sesiones'],
            ['consejos/buscar', 'Buscar en las actas'],
        ]],
        'directorio' => ['titulo' => 'Directorio', 'pestanas' => [
            ['directorio', 'Titulares y áreas'],
            ['directorio/estructura', 'Estructura académica'],
        ]],
        'concursos' => ['titulo' => 'Concursos', 'pestanas' => [
            ['concursos', 'Actuales'],
            ['concursos/pasados', 'Pasados'],
            ['concursos/gestion', 'Gestión'],
        ]],
        'documentos' => ['titulo' => 'Archivo y biblioteca', 'descripcion' => 'Expedientes con folio, la biblioteca de PDF y enlaces de Teams, las carpetas de Teams y el alta de documentos en la biblioteca.', 'pestanas' => [
            ['documentos', 'Archivo documental'],
            ['ingesta', 'Biblioteca de PDF y enlaces'],
            ['teams', 'Carpetas de Teams'],
            ['ingesta/nueva', 'Agregar a la biblioteca'],
        ]],
        // La primera pestaña visible decide el grupo: con las de la administración va en «Administración»; sin ellas, en «Gestión».
        'personas' => ['titulo' => 'Personas y permisos', 'descripcion' => 'Cuentas, permisos y coordinaciones, puestos y relevos, accesos especiales, adscripciones de profesores y cambios de perfil por validar.', 'pestanas' => [
            ['ajustes/usuarios', 'Permisos y coordinaciones'],
            ['ajustes/accesos', 'Cuentas y acceso'],
            ['ajustes/puestos', 'Puestos y relevos'],
            ['concesiones', 'Accesos especiales'],
            ['profesores/rrhh', 'Profesores: adscripciones y cuentas'],
            ['perfil/cambios', 'Cambios de perfil por validar'],
        ]],
        'ajustes' => ['titulo' => 'Ajustes', 'descripcion' => 'Ajustes generales, inteligencia artificial, recursos del menú y la estructura académica de la Facultad.', 'pestanas' => [
            ['ajustes', 'Generales'],
            ['ajustes/ia', 'Inteligencia artificial', '', ['ajustes']],
            ['recursos', 'Recursos del menú'],
            ['ajustes/organizacion', 'Estructura académica'],
        ]],
        // Titulación de licenciatura (Departamento de Titulación): una entrada por tarea. Posgrado va aparte («Obtención de grado»):
        // otro flujo, otra oficina (Coordinación de Estudios Avanzados) y otros formatos; no se mezclan pestañas de uno y otro.
        'tit-tramite' => ['titulo' => 'Mi trámite', 'descripcion' => 'Tu trámite de titulación de licenciatura y en qué etapa va.', 'pestanas' => [
            ['titulacion/licenciatura', 'Mi trámite'],
            ['titulacion/estado', 'Estado de mi trámite'],
        ]],
        'tit-atender' => ['titulo' => 'Me toca atender', 'descripcion' => 'Lo que espera tu acción en Titulación: pendientes, tus asesorados, casos que sigues, protocolos por revisar y tu comité.', 'pestanas' => [
            ['titulacion/pendientes', 'Mis pendientes'],
            ['titulacion/asesorados', 'Mis asesorados'],
            ['titulacion/seguimiento', 'Seguimiento de casos'],
            ['titulacion/revision', 'Protocolos por revisar'],
            ['titulacion/comision', 'Mi comité de revisión'],
        ]],
        'tit-protocolos' => ['titulo' => 'Protocolos', 'descripcion' => 'Protocolos recibidos y su revisión, todos los que siguen en curso y los registrados, y el seguimiento con semáforo de todos los trámites para detectar rezagos.', 'pestanas' => [
            ['titulacion/protocolos', 'Recibidos'],
            ['titulacion/protocolos/todos', 'En curso y registrados'],
            ['titulacion/trazabilidad', 'Seguimiento y rezagos'],
        ]],
        'tit-validar' => ['titulo' => 'Validar trámites', 'descripcion' => 'Trámites de titulación por validar, expedientes para Servicios Escolares y accesos de egresados.', 'pestanas' => [
            ['titulacion/gestion', 'Trámites por validar'],
            ['titulacion/expedientes', 'Expedientes a Servicios Escolares'],
            ['titulacion/accesos-egresados', 'Accesos de egresados'],
        ]],
        'tit-configurar' => ['titulo' => 'Configuración', 'descripcion' => 'Plazos y ajustes del módulo, comités y estructura de revisión de protocolos y textos de las constancias.', 'pestanas' => [
            ['titulacion/configuracion', 'Plazos y ajustes'],
            ['titulacion/configuracion/examenes', 'Periodo y modalidad de exámenes'],
            ['titulacion/estructura', 'Comités y estructura'],
            ['titulacion/constancias/textos', 'Textos de constancias'],
        ]],
        // Obtención de grado (posgrado; grupo «Obtención de grado»). La configuración la protege la misma regla que la bandeja (personal de Posgrado).
        'pos-validar' => ['titulo' => 'Validar trámites de grado', 'descripcion' => 'Valida documentos, coteja originales, programa exámenes definitivos, da seguimiento a los rezagados y ajusta la configuración del módulo.', 'pestanas' => [
            ['posgrado/gestion', 'Trámites por validar'],
            ['posgrado/seguimiento', 'Seguimiento y rezagos', '', ['posgrado/gestion']],
            ['posgrado/configuracion', 'Configuración', '', ['posgrado/gestion']],
            ['posgrado/configuracion/examenes', 'Periodo y modalidad de exámenes'],
        ]],
        'tit-consultar' => ['titulo' => 'Consultar constancias y registros', 'pestanas' => [
            ['titulacion/constancias/busqueda', 'Constancias de un profesor', 'Busca a un profesor y descarga sus constancias de titulación, por año.'],
            ['titulacion/constancias/registros', 'Archivo histórico', 'Antecedentes de titulación de 2015 a 2026: solicitudes, protocolos recibidos, oficios, artículo 5 y aplazamientos. Solo consulta.'],
            ['titulacion/oficios', 'Oficios', 'Oficios de titulación con su número, destinatario y asunto.'],
        ]],
        'tit-capturar' => ['titulo' => 'Capturar y generar constancias', 'pestanas' => [
            ['titulacion/constancias/captura', 'Registrar a una persona', 'Busca a la persona y captura la etapa que falta de su expediente: protocolo, examen previo o examen definitivo.'],
            ['titulacion/constancias/historial', 'Expedientes capturados', 'Todos los expedientes: completa o corrige datos y genera las constancias de los profesores.'],
        ]],
    ];

    /** @var array<string,true>|null rutas del menú de la persona (antes de juntar centros) */
    private static ?array $menu = null;

    /** Ruta sin `#panel` ni `?consulta`. */
    public static function camino(string $ruta): string
    {
        return explode('?', explode('#', $ruta)[0])[0];
    }

    /**
     * Junta en una sola entrada las entradas de menú de cada centro (lo llama `InterfaceUi::menu`).
     * La entrada conserva la sección y el módulo de la pestaña principal y lleva `centro`, `rutas_centro` y `contadores`.
     */
    public static function agrupar(array $secciones): array
    {
        $rutas = [];
        foreach ($secciones as $s) foreach ($s['items'] as $i) $rutas[(string) $i['ruta']] = true;
        self::$menu = $rutas;
        foreach (self::CENTROS as $clave => $centro) {
            $vis = self::visibles($clave);
            if (count($vis) < 2) continue;
            $caminos = [];
            foreach ($centro['pestanas'] as $p) {
                $caminos[self::camino($p[0])] = true;
                foreach ($p[3] ?? [] as $v) $caminos[self::camino($v)] = true;
            }
            $principal = self::camino($vis[0][0]);
            $entrada = null; $contadores = [];
            foreach ($secciones as $k => $s) {
                foreach ($s['items'] as $n => $i) {
                    if (!empty($i['dinamico']) || !isset($caminos[self::camino((string) $i['ruta'])])) continue;
                    if ($i['ruta'] === ($i['clave'] ?? null)) $contadores[] = (string) $i['clave'];
                    if ($entrada === null && $i['ruta'] === $principal) { $entrada = [$k, $n, $i]; continue; }
                    unset($secciones[$k]['items'][$n]);
                }
            }
            if ($entrada === null) continue;   // la pestaña principal no es entrada de menú: se deja como estaba
            [$k, $n, $i] = $entrada;
            $secciones[$k]['items'][$n] = ['titulo' => $centro['titulo'], 'ruta' => $principal, 'centro' => $clave, 'descripcion' => (string) ($centro['descripcion'] ?? ''), 'grupo' => '', 'subgrupo' => '',
                'rutas_centro' => array_values(array_unique(array_map(static fn(array $p): string => self::camino($p[0]), $vis))),
                'contadores' => array_values(array_unique($contadores))] + $i;
        }
        foreach ($secciones as &$s) $s['items'] = array_values($s['items']);
        return $secciones;
    }

    /** Pestañas del centro que la persona puede abrir. @return array<int,array> */
    public static function visibles(string $clave): array
    {
        $menu = self::$menu ??= self::rutasDelMenu();
        return array_values(array_filter(self::CENTROS[$clave]['pestanas'] ?? [], static function (array $p) use ($menu): bool {
            foreach ($p[3] ?? [self::camino($p[0])] as $v) if (isset($menu[$v])) return true;
            return false;
        }));
    }

    /**
     * Centro al que pertenece la página actual, si es la página exacta de una de sus pestañas visibles.
     * @return array{clave:string,titulo:string,pestanas:array}|null
     */
    public static function actual(string $ruta): ?array
    {
        if (http_response_code() !== 200 || !Auth::usuario()) return null;
        foreach (self::CENTROS as $clave => $centro) {
            $vis = self::visibles($clave);
            if (count($vis) < 2) continue;
            foreach ($vis as $p) if (self::camino($p[0]) === $ruta) return ['clave' => $clave, 'titulo' => $centro['titulo'], 'pestanas' => $vis];
        }
        return null;
    }

    /** Barra de pestañas de la página actual (vacía si no pertenece a un centro). */
    public static function barra(string $ruta): string
    {
        $centro = self::actual($ruta);
        if (!$centro) return '';
        // Pestaña activa: misma ruta y, si la pestaña lleva consulta, los mismos valores; si no, la de la ruta sin consulta.
        $activa = null;
        foreach ($centro['pestanas'] as $i => $p) {
            if (self::camino($p[0]) !== $ruta || str_contains($p[0], '#')) continue;
            parse_str((string) parse_url('x?' . (explode('?', $p[0], 2)[1] ?? ''), PHP_URL_QUERY), $pide);
            $coincide = true;
            foreach ($pide as $k => $v) if ((string) ($_GET[$k] ?? '') !== (string) $v) $coincide = false;
            if ($coincide && ($pide || $activa === null)) $activa = $i;
        }
        // Pestañas de panel (misma página): la primera es la activa hasta que el navegador lea el #.
        if ($activa === null) foreach ($centro['pestanas'] as $i => $p) if (str_contains($p[0], '#') && self::camino($p[0]) === $ruta) { $activa = $i; break; }
        $html = '<nav class="centro-pestanas" aria-label="' . e($centro['titulo']) . '" data-centro="' . e($centro['clave']) . '"><ul>';
        foreach ($centro['pestanas'] as $i => $p) {
            $panel = str_contains($p[0], '#') && self::camino($p[0]) === $ruta ? explode('#', $p[0], 2)[1] : '';
            $html .= '<li><a href="' . e(url($p[0])) . '"' . ($i === $activa ? ' class="activa" aria-current="page"' : '')
                . ($panel !== '' ? ' data-panel-destino="' . e($panel) . '"' : '')
                . (($p[2] ?? '') !== '' ? ' data-ayuda="' . e((string) $p[2]) . '"' : '') . '>' . e($p[1]) . '</a></li>';
        }
        $html .= '</ul></nav>';
        $ayuda = $activa !== null ? (string) ($centro['pestanas'][$activa][2] ?? '') : '';
        $html .= '<p class="centro-ayuda texto-secundario"' . ($ayuda === '' ? ' hidden' : '') . '>' . e($ayuda) . '</p>';
        return $html;
    }

    /**
     * Enlaces a las pestañas que no son la página principal de su centro, para el buscador del encabezado
     * (ya no están en el menú, pero se deben poder encontrar escribiendo su nombre).
     * @return array<int,array{ruta:string,nombre:string,centro:string}>
     */
    public static function atajos(): array
    {
        $r = [];
        foreach (self::CENTROS as $clave => $centro) {
            $vis = self::visibles($clave);
            if (count($vis) < 2) continue;
            foreach (array_slice($vis, 1) as $p) $r[] = ['ruta' => $p[0], 'nombre' => $p[1], 'centro' => $centro['titulo']];
        }
        return $r;
    }

    /** @return array<string,true> */
    private static function rutasDelMenu(): array
    {
        $u = Auth::usuario();
        if (!$u) return [];
        $roles = array_merge([$u['rol']], array_column($u['roles_extra'] ?? [], 'rol'));
        $r = [];
        foreach (ModuleManager::menu($roles) as $s) foreach ($s['items'] as $i) $r[(string) $i['ruta']] = true;
        return $r;
    }
}

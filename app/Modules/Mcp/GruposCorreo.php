<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Core\{Auth, BuscadorPersonas, CalendarioEscolar, Cifrado, Database, Puestos, RecipientGroups};
use App\Modules\Perfil\CuerposAcademicos;

/**
 * Grupos de Traza FI como lista de correo (docs/MCP.md, «Correos a grupos»): «los profesores de la Maestría en Inteligencia Artificial»,
 * «el Cuerpo Académico Sistemas Computacionales». Encuentra el grupo, junta a sus integrantes sin repetirlos y da sus correos en el
 * formato que Outlook acepta al pegar. Solo lee: Traza FI no envía nada.
 *
 * Quién obtiene qué (decidido por el responsable el 2026-12-28):
 *  - grupos de profesores y personal: toda cuenta que no sea solo de alumno; el alumnado no tiene la herramienta;
 *  - grupos de alumnos: la administración y el titular o asistente de la Subdirección Académica, cualquiera; cada coordinación, los de su
 *    programa; cada profesor, los alumnos aceptados en sus propios grupos.
 * El profesorado sale de sus cuentas y del directorio del periodo (fichas sin cuenta), sin repetir a nadie.
 */
final class GruposCorreo
{
    public const TIPOS = ['profesores', 'cuerpo_academico', 'nab', 'cap', 'comite_curricular', 'coordinadores', 'area', 'alumnos', 'grupo_de_clase', 'grupo_guardado'];
    private const ORGANOS = ['nab' => 'NAB', 'cap' => 'CAP', 'comite_curricular' => 'Comité Curricular'];
    private const CATEGORIAS = ['ptc' => 'de tiempo completo', 'asignatura' => 'de asignatura', 'tecnico_academico' => 'técnicos académicos'];
    private const VACIAS = ['de', 'del', 'la', 'las', 'el', 'los', 'en', 'y', 'e', 'a', 'al', 'un', 'una', 'todos', 'todas', 'mi', 'mis', 'grupo', 'miembros', 'integrantes', 'programa',
        'correo', 'correos', 'profesor', 'profesora', 'profesores', 'profesoras', 'docentes', 'profesorado', 'alumno', 'alumna', 'alumnos', 'alumnas', 'estudiantes', 'alumnado',
        'cuerpo', 'academico', 'ca', 'nab', 'cap', 'coordinador', 'coordinadora', 'coordinadores', 'coordinadoras', 'facultad'];

    public static function disponible(): bool
    {
        return Auth::id() > 0 && !BuscadorPersonas::soloAlumno() && !\App\Core\AccessControl::pending();
    }

    // ------------------------------------------------------------------ permisos sobre alumnos

    /** Administración y titular o asistente de la Subdirección Académica: alumnos de cualquier programa. */
    private static function todoElAlumnado(): bool
    {
        return Auth::tieneRol('admin')
            || in_array(Auth::id(), array_column(Puestos::cuentasDe(['subdireccion_academica'], ['titular', 'asistente']), 'id'), true);
    }

    /** Programas que coordina la persona en sesión: por su puesto en la coordinación o por ser responsable del programa. @return int[] */
    private static function programasQueCoordina(): array
    {
        $ids = array_column(Database::todas("SELECT programa_id FROM programa_responsables WHERE usuario_id = ? AND cargo = 'coordinador' AND activo = 1
            AND fecha_inicio <= CURDATE() AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())", [Auth::id()]), 'programa_id');
        $areas = array_column(Database::todas("SELECT d.nombre FROM departamento_responsables r JOIN departamentos d ON d.id = r.departamento_id
            WHERE r.usuario_id = ? AND r.cargo IN ('titular','asistente') AND r.activo = 1 AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE()) AND d.nombre LIKE 'Coordinaci%'", [Auth::id()]), 'nombre');
        foreach ($areas ? self::programas() : [] as $p) {
            foreach ($areas as $a) {
                if (str_ends_with(self::plano((string) $a), ' ' . self::plano((string) $p['nombre']))) {
                    $ids[] = $p['id'];
                }
            }
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Condición SQL sobre `u` (usuarios) con el alumnado que esta cuenta puede encontrar: el mismo límite para los grupos y para
     * trazafi_personas. Solo lleva enteros de la propia base.
     */
    public static function alumnosVisibles(): string
    {
        if (!self::disponible()) {
            return '0 = 1';
        }
        if (self::todoElAlumnado()) {
            return '1 = 1';
        }
        $programas = self::programasQueCoordina();
        return '(' . ($programas ? 'u.programa_id IN (' . implode(',', $programas) . ') OR ' : '')
            . "EXISTS (SELECT 1 FROM gru_alumnos ga JOIN gru_grupos gg ON gg.id = ga.grupo_id WHERE ga.usuario_id = u.id AND ga.estado = 'aceptado' AND gg.activo = 1 AND gg.profesor_id = " . (int) Auth::id() . '))';
    }

    // ------------------------------------------------------------------ catálogo de grupos que la persona puede usar

    /** @return array<int,array<string,mixed>> */
    private static function programas(): array
    {
        static $p = null;
        return $p ??= Database::todas('SELECT id, siglas, nombre, nivel FROM programas ORDER BY nivel, nombre');
    }

    /** @return array<string,array{nombre:string,tipo:string,alias:array<int,string>,saludo:string,alumnos:bool}> */
    private static function catalogo(): array
    {
        $c = [];
        $agrega = static function (string $clave, string $tipo, string $nombre, array $alias, string $saludo, bool $alumnos = false) use (&$c): void {
            $c[$clave] = ['nombre' => $nombre, 'tipo' => $tipo, 'alias' => $alias, 'saludo' => $saludo, 'alumnos' => $alumnos];
        };
        $prof = 'Estimadas profesoras y estimados profesores';
        $int = 'Estimadas y estimados integrantes';
        $agrega('profesores:todos', 'profesores', 'Profesores de la Facultad de Ingeniería', ['ingenieria'], $prof . ' de la Facultad de Ingeniería:');
        foreach (['licenciatura', 'posgrado'] as $n) {
            $agrega('profesores:' . $n, 'profesores', 'Profesores de ' . $n, [$n], $prof . ' de ' . $n . ':');
        }
        $agrega('profesores:PROPE', 'profesores', 'Profesores del curso propedéutico', ['propedeutico', 'curso propedeutico'], $prof . ' del curso propedéutico:');
        $agrega('profesores:INGLES', 'profesores', 'Profesores de inglés', ['ingles'], $prof . ' de inglés:');
        foreach (self::programas() as $p) {
            $de = self::delPrograma($p);
            $alias = [(string) $p['siglas'], (string) $p['nombre'], $p['nivel'] . ' ' . $p['nombre']];
            $agrega('profesores:' . $p['siglas'], 'profesores', 'Profesores ' . $de, $alias, $prof . ' ' . $de . ':');
            foreach ($p['nivel'] === 'posgrado' ? ['nab', 'cap'] : ['comite_curricular'] as $o) {
                $agrega($o . ':' . $p['siglas'], $o, self::ORGANOS[$o] . ' ' . $de, $alias, $int . ' ' . ($o === 'cap' ? 'de la ' : 'del ') . self::ORGANOS[$o] . ' ' . $de . ':');
            }
        }
        foreach (Database::todas("SELECT id, nombre FROM firma_grupos WHERE tipo = 'cuerpo_academico' ORDER BY nombre") as $g) {
            $agrega('ca:' . $g['id'], 'cuerpo_academico', 'Cuerpo Académico «' . $g['nombre'] . '»', [(string) $g['nombre']], $int . ' del Cuerpo Académico «' . $g['nombre'] . '»:');
        }
        $coord = 'Estimadas coordinadoras y estimados coordinadores';
        $agrega('coordinadores:todos', 'coordinadores', 'Titulares de todas las coordinaciones', [''], $coord . ':');
        $agrega('coordinadores:docencia', 'coordinadores', 'Coordinadores de docencia de licenciatura', ['docencia', 'licenciatura', 'docencia licenciatura'], $coord . ' de docencia:');
        $agrega('coordinadores:posgrado', 'coordinadores', 'Coordinadores de los programas de posgrado', ['posgrado'], $coord . ' de posgrado:');
        foreach (Database::todas('SELECT id, nombre FROM departamentos ORDER BY nombre') as $d) {
            $agrega('area:' . $d['id'], 'area', 'Personal de ' . $d['nombre'], [(string) $d['nombre']], 'Estimadas y estimados integrantes de ' . $d['nombre'] . ':');
        }
        // Alumnado: solo aparecen los grupos que la persona puede usar.
        $todos = self::todoElAlumnado();
        $mios = $todos ? [] : self::programasQueCoordina();
        $alum = 'Estimadas alumnas y estimados alumnos';
        if ($todos) {
            $agrega('alumnos:todos', 'alumnos', 'Alumnos de la Facultad de Ingeniería', ['ingenieria'], $alum . ' de la Facultad de Ingeniería:', true);
            foreach (['licenciatura', 'posgrado'] as $n) {
                $agrega('alumnos:' . $n, 'alumnos', 'Alumnos de ' . $n, [$n], $alum . ' de ' . $n . ':', true);
            }
        }
        foreach (self::programas() as $p) {
            if ($todos || in_array((int) $p['id'], $mios, true)) {
                $de = self::delPrograma($p);
                $agrega('alumnos:' . $p['siglas'], 'alumnos', 'Alumnos ' . $de, [(string) $p['siglas'], (string) $p['nombre'], $p['nivel'] . ' ' . $p['nombre']], $alum . ' ' . $de . ':', true);
            }
        }
        try {
            $clases = Database::todas('SELECT g.id, g.materia, g.grupo, g.programa, g.periodo, u.nombre AS profesor FROM gru_grupos g JOIN usuarios u ON u.id = g.profesor_id WHERE g.activo = 1'
                . ($todos ? '' : ' AND g.profesor_id = ?') . ' ORDER BY g.periodo DESC, g.materia, g.grupo', $todos ? [] : [Auth::id()]);
        } catch (\Throwable) {
            $clases = [];
        }
        foreach ($clases as $g) {
            $n = $g['materia'] . ', grupo ' . $g['grupo'];
            $agrega('clase:' . $g['id'], 'grupo_de_clase', 'Alumnos de ' . $n . ' (' . $g['programa'] . ', ' . $g['periodo'] . ($todos ? ', ' . $g['profesor'] : '') . ')',
                [(string) $g['materia'], $g['materia'] . ' ' . $g['grupo'], (string) $g['grupo']], $alum . ' de ' . $n . ':', true);
        }
        foreach (RecipientGroups::visible() as $g) {
            $agrega('guardado:' . $g['id'], 'grupo_guardado', 'Grupo de destinatarios «' . $g['nombre'] . '»', [(string) $g['nombre']], 'Estimadas y estimados integrantes de «' . $g['nombre'] . '»:');
        }
        return $c;
    }

    private static function delPrograma(array $p): string
    {
        $n = (string) $p['nombre'];
        return str_starts_with($n, 'Doctorado') ? 'del ' . $n : (str_starts_with($n, 'Ingenier') ? 'de ' . $n : 'de la ' . $n);
    }

    // ------------------------------------------------------------------ a qué grupo se refiere

    private static function plano(string $t): string
    {
        $t = strtr(mb_strtolower($t), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    /** @return string[] palabras con contenido, sin repetir y en orden */
    private static function palabras(string $t): array
    {
        $w = array_values(array_unique(array_diff(array_filter(explode(' ', self::plano($t)), 'strlen'), self::VACIAS)));
        sort($w);
        return $w;
    }

    private static function tipoDe(string $texto): string
    {
        $t = ' ' . self::plano($texto) . ' ';
        foreach (['/ (cuerpos? academicos?|ca) /' => 'cuerpo_academico', '/ (nab|nucleo academico) /' => 'nab', '/ (cap|(comision|comite) academic[ao]) /' => 'cap', '/ comite curricular /' => 'comite_curricular',
            '/ (coordinador\w*) /' => 'coordinadores', '/ (alumn\w+|estudiantes) /' => 'alumnos', '/ (profesor\w*|docentes) /' => 'profesores'] as $re => $tipo) {
            if (preg_match($re, $t)) {
                return $tipo;
            }
        }
        return '';
    }

    /**
     * Un grupo por su clave o por como lo nombra la persona. Solo se da por identificado si coincide completo y es el único;
     * si no, se devuelven los parecidos para que la persona elija.
     * @return array{clave:?string,opciones:array<string,array<string,mixed>>,catalogo:array<string,array<string,mixed>>}
     */
    private static function identificar(string $texto, string $tipo): array
    {
        $todo = self::catalogo();
        $texto = mb_substr(trim($texto), 0, 200);
        foreach ($todo as $clave => $g) {
            if (strcasecmp($clave, $texto) === 0) {
                return ['clave' => $clave, 'opciones' => [], 'catalogo' => $todo];
            }
        }
        $tipo = in_array($tipo, self::TIPOS, true) ? $tipo : self::tipoDe($texto);
        $c = $tipo === '' ? $todo : array_filter($todo, static fn(array $g): bool => $g['tipo'] === $tipo || ($tipo === 'alumnos' && $g['tipo'] === 'grupo_de_clase'));
        $busca = self::palabras($texto);
        if (!$busca) {
            $general = $tipo . ':todos';
            return ['clave' => $texto !== '' && isset($c[$general]) ? $general : null, 'opciones' => $c, 'catalogo' => $todo];
        }
        $exactos = $completos = $puntos = [];
        foreach ($c as $clave => $g) {
            foreach ($g['alias'] as $alias) {
                $w = self::palabras($alias);
                if ($w === $busca) {
                    $exactos[$clave] = $g;
                }
                if ($w && !array_diff($busca, $w)) {
                    $completos[$clave] = $g;
                }
                $comunes = 0;
                foreach ($busca as $b) {
                    foreach ($w as $x) {
                        if (substr($b, 0, 5) === substr($x, 0, 5)) {
                            $comunes++;
                            break;
                        }
                    }
                }
                $puntos[$clave] = max($puntos[$clave] ?? 0, $comunes + ($w ? $comunes / count($w) / 10 : 0));
            }
        }
        foreach ([$exactos, $completos] as $s) {
            if (count($s) === 1) {
                return ['clave' => (string) array_key_first($s), 'opciones' => [], 'catalogo' => $todo];
            }
            if ($s) {
                return ['clave' => null, 'opciones' => array_slice($s, 0, 12, true), 'catalogo' => $todo];
            }
        }
        $puntos = array_filter($puntos, static fn($p): bool => $p >= 1);
        arsort($puntos);
        $mejores = array_filter($puntos, static fn($p): bool => (int) $p === (int) (reset($puntos) ?: 0));
        return ['clave' => null, 'opciones' => array_intersect_key(array_replace(array_flip(array_keys(array_slice($mejores, 0, 8, true))), $c), array_slice($mejores, 0, 8, true)), 'catalogo' => $todo];
    }

    // ------------------------------------------------------------------ integrantes

    /** Cuentas que cumplen una condición. @return array<int,array<string,mixed>> */
    private static function cuentas(string $donde, array $p = [], bool $alumnos = false): array
    {
        $filas = Database::todas("SELECT DISTINCT u.id, u.nombre, u.email, u.rol, p.id AS profesor_id, COALESCE(p.categoria, LOWER(u.tipo_contratacion)) AS categoria
            FROM usuarios u LEFT JOIN profesores p ON p.usuario_id = u.id WHERE u.activo = 1 AND ($donde)", $p);
        if (!$alumnos) {
            // En un grupo de personal, una cuenta cuyo único papel es alumno no cuenta (salvo que tenga ficha de profesor).
            $filas = array_filter($filas, static fn(array $f): bool => $f['rol'] !== 'alumno' || $f['profesor_id'] !== null);
        }
        return array_map(static fn(array $f): array => ['uid' => (int) $f['id'], 'pid' => $f['profesor_id'] !== null ? (int) $f['profesor_id'] : null, 'nombre' => (string) $f['nombre'],
            'correos' => [(string) $f['email']], 'categoria' => (string) $f['categoria']], array_values($filas));
    }

    /** Fichas del directorio de profesores, tengan o no cuenta. @return array<int,array<string,mixed>> */
    private static function fichas(string $donde, array $p = []): array
    {
        return array_map(static fn(array $f): array => ['uid' => $f['usuario_id'] !== null ? (int) $f['usuario_id'] : null, 'pid' => (int) $f['id'],
            'nombre' => trim(preg_replace('/\s+/u', ' ', $f['nombre'] . ' ' . $f['apellido1'] . ' ' . $f['apellido2']) ?? ''), 'correos' => [], 'categoria' => (string) $f['categoria']],
            Database::todas("SELECT DISTINCT p.id, p.usuario_id, p.nombre, p.apellido1, p.apellido2, p.categoria FROM profesores p WHERE $donde", $p));
    }

    /** @param string $unidad condición sobre `x` (profesor_unidades) */
    private static function delDirectorio(string $unidad, array $p = []): array
    {
        return self::fichas("EXISTS (SELECT 1 FROM profesor_adscripciones a JOIN profesor_unidades x ON x.id = a.unidad_id WHERE a.profesor_id = p.id
            AND a.periodo = (SELECT MAX(periodo) FROM profesor_adscripciones) AND $unidad)", $p);
    }

    /** @return array<int,array<string,mixed>> */
    private static function integrantes(string $clave): array
    {
        [$tipo, $id] = explode(':', $clave, 2);
        $vig = static fn(string $t): string => "$t.activo = 1 AND $t.fecha_inicio <= CURDATE() AND ($t.fecha_fin IS NULL OR $t.fecha_fin >= CURDATE())";
        $programa = 0;
        foreach (self::programas() as $p) {
            $programa = $p['siglas'] === $id ? (int) $p['id'] : $programa;
        }
        $nivel = in_array($id, ['licenciatura', 'posgrado'], true);
        switch ($tipo) {
            case 'profesores':
                $en = 'EXISTS (SELECT 1 FROM programa_profesores pp JOIN programas g ON g.id = pp.programa_id WHERE pp.usuario_id = u.id AND ' . $vig('pp') . ' AND %s)';
                if ($id === 'todos') {
                    return array_merge(self::cuentas("u.rol = 'profesor' OR EXISTS (SELECT 1 FROM usuario_roles r WHERE r.usuario_id = u.id AND r.rol = 'profesor') OR " . sprintf($en, '1 = 1')), self::delDirectorio('1 = 1'));
                }
                if ($nivel) {
                    return array_merge(self::cuentas(sprintf($en, 'g.nivel = ?'), [$id]), self::delDirectorio('x.nivel = ?', [$id]));
                }
                return $programa ? array_merge(self::cuentas(sprintf($en, 'g.id = ?'), [$programa]), self::delDirectorio('x.programa_id = ?', [$programa])) : self::delDirectorio('x.clave = ?', [$id]);
            case 'ca':
                $r = self::cuentas('EXISTS (SELECT 1 FROM firma_grupo_miembros m WHERE m.usuario_id = u.id AND m.grupo_id = ?)', [(int) $id], true);
                foreach (Database::todas('SELECT profesor_id, nombre FROM ca_integrantes WHERE grupo_id = ? AND sincronizado = 0', [(int) $id]) as $i) {
                    $ficha = $i['profesor_id'] !== null ? self::fichas('p.id = ?', [(int) $i['profesor_id']]) : [];
                    if (!$ficha) {
                        try {
                            $ficha = [['uid' => null, 'pid' => null, 'nombre' => (string) Cifrado::descifrar((string) $i['nombre'], CuerposAcademicos::contextoNombre((int) $id)), 'correos' => [], 'categoria' => '']];
                        } catch (\Throwable $e) {
                            error_log('Integrante de CA ilegible: ' . $e->getMessage());
                        }
                    }
                    $r = array_merge($r, $ficha);
                }
                return $r;
            case 'nab':
            case 'cap':
            case 'comite_curricular':
                $firma = 'EXISTS (SELECT 1 FROM firma_grupo_miembros m JOIN firma_grupos g ON g.id = m.grupo_id WHERE m.usuario_id = u.id AND g.programa_id = ? AND g.tipo = ?)';
                if ($tipo === 'comite_curricular') {
                    return self::cuentas($firma, [$programa, 'cc']);
                }
                return self::cuentas('EXISTS (SELECT 1 FROM programa_organo_miembros m JOIN programa_organos o ON o.id = m.organo_id WHERE m.usuario_id = u.id AND o.activo = 1 AND o.programa_id = ? AND o.tipo = ? AND '
                    . $vig('m') . ") OR $firma", [$programa, strtoupper($tipo), $programa, $tipo]);
            case 'coordinadores':
                $area = "EXISTS (SELECT 1 FROM departamento_responsables r JOIN departamentos d ON d.id = r.departamento_id WHERE r.usuario_id = u.id AND r.cargo = 'titular' AND r.activo = 1
                    AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE()) AND %s)";
                $resp = "EXISTS (SELECT 1 FROM programa_responsables pr JOIN programas g ON g.id = pr.programa_id WHERE pr.usuario_id = u.id AND pr.cargo = 'coordinador' AND " . $vig('pr') . ' AND %s)';
                return match ($id) {
                    'docencia' => self::cuentas(sprintf($area, "d.nombre LIKE 'Coordinación de Docencia%'") . ' OR ' . sprintf($resp, "g.nivel = 'licenciatura'")),
                    'posgrado' => self::cuentas(sprintf($area, "(d.nombre LIKE 'Coordinación de la Maestría%' OR d.nombre LIKE 'Coordinación del Doctorado%')") . ' OR ' . sprintf($resp, "g.nivel = 'posgrado'")),
                    default => self::cuentas(sprintf($area, "d.nombre LIKE 'Coordinación%'") . ' OR ' . sprintf($resp, '1 = 1')),
                };
            case 'area':
                return self::cuentas('u.departamento_id = ? OR EXISTS (SELECT 1 FROM departamento_responsables r WHERE r.usuario_id = u.id AND r.departamento_id = ? AND r.activo = 1 AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE()))', [(int) $id, (int) $id]);
            case 'alumnos':
                $sql = "u.rol = 'alumno'" . ($id === 'todos' ? '' : ($nivel ? ' AND u.programa_id IN (SELECT id FROM programas WHERE nivel = ?)' : ' AND u.programa_id = ?'));
                return self::cuentas($sql, $id === 'todos' ? [] : [$nivel ? $id : $programa], true);
            case 'clase':
                return self::cuentas("EXISTS (SELECT 1 FROM gru_alumnos a WHERE a.usuario_id = u.id AND a.grupo_id = ? AND a.estado = 'aceptado')", [(int) $id], true);
            case 'guardado':
                // Un grupo guardado puede mezclar públicos: los alumnos solo salen para quien puede obtener a todo el alumnado.
                return self::cuentas('EXISTS (SELECT 1 FROM destinatario_grupo_miembros m WHERE m.usuario_id = u.id AND m.grupo_id = ?)', [(int) $id], self::todoElAlumnado());
        }
        return [];
    }

    private static function rango(string $correo): int
    {
        $d = substr((string) strrchr(strtolower($correo), '@'), 1);
        return ['uaemex.mx' => 0, 'profesor.uaemex.mx' => 1, 'alumno.uaemex.mx' => 3][$d] ?? 2;
    }

    /**
     * Una fila por persona, con un solo correo: el @uaemex.mx si lo tiene. Se reconoce a la misma persona por su ficha, su cuenta o un correo
     * en común; y por el mismo nombre completo, solo entre personal y si a lo más una de las dos tiene @uaemex.mx (dos cuentas de alguien).
     * @return array<int,array{nombre:string,correo:string,cuenta:bool}>
     */
    private static function unir(array $filas, bool $alumnos): array
    {
        $pids = array_values(array_unique(array_filter(array_column($filas, 'pid'))));
        $extra = [];
        foreach ($pids ? array_chunk($pids, 500) : [] as $lote) {
            foreach (Database::todas('SELECT profesor_id, email FROM profesor_correos WHERE profesor_id IN (' . implode(',', array_map('intval', $lote)) . ') ORDER BY principal DESC, id') as $c) {
                $extra[(int) $c['profesor_id']][] = (string) $c['email'];
            }
        }
        $r = [];
        $indice = [];
        foreach ($filas as $f) {
            $correos = array_values(array_unique(array_filter(array_map(static fn(string $c): string => strtolower(trim($c)), array_merge($f['correos'], $f['pid'] ? $extra[$f['pid']] ?? [] : [])),
                static fn(string $c): bool => (bool) filter_var($c, FILTER_VALIDATE_EMAIL))));
            $llaves = array_map(static fn(string $c): string => 'c' . $c, $correos);
            $f['uid'] && $llaves[] = 'u' . $f['uid'];
            $f['pid'] && $llaves[] = 'p' . $f['pid'];
            $i = null;
            foreach ($llaves as $k) {
                $i ??= $indice[$k] ?? null;
            }
            $nombre = 'n' . self::plano($f['nombre']);
            if ($i === null && !$alumnos && substr_count($nombre, ' ') >= 2 && isset($indice[$nombre])) {
                $otro = $r[$indice[$nombre]]['correos'];
                $i = min(array_map([self::class, 'rango'], $correos) ?: [9]) + min(array_map([self::class, 'rango'], $otro) ?: [9]) > 0 ? $indice[$nombre] : null;
            }
            if ($i === null) {
                $i = count($r);
                $r[] = ['nombre' => $f['nombre'], 'correos' => $correos, 'cuenta' => (bool) $f['uid']];
            } else {
                $r[$i]['correos'] = array_values(array_unique(array_merge($r[$i]['correos'], $correos)));
                $r[$i]['cuenta'] = $r[$i]['cuenta'] || $f['uid'];
            }
            foreach ([...$llaves, $nombre] as $k) {
                $indice[$k] ??= $i;
            }
        }
        $s = array_map(static function (array $x): array {
            usort($x['correos'], static fn(string $a, string $b): int => self::rango($a) <=> self::rango($b));
            return ['nombre' => $x['nombre'], 'correo' => $x['correos'][0] ?? '', 'cuenta' => $x['cuenta']];
        }, $r);
        usort($s, static fn(array $a, array $b): int => strcmp(self::plano($a['nombre']), self::plano($b['nombre'])));
        return $s;
    }

    /**
     * El grupo con su gente, o un mensaje para la persona si no quedó identificado.
     * @return array{error:string}|array{clave:string,nombre:string,saludo:string,alumnos:bool,personas:array<int,array{nombre:string,correo:string,cuenta:bool}>,nota:string}
     */
    public static function resolver(string $texto, string $tipo = '', string $contratacion = ''): array
    {
        $contratacion = ['tiempo completo' => 'ptc', 'técnico académico' => 'tecnico_academico', 'tecnico academico' => 'tecnico_academico'][mb_strtolower(trim($contratacion))] ?? strtolower(trim($contratacion));
        if ($contratacion !== '' && (!isset(self::CATEGORIAS[$contratacion]) || !Auth::tieneRol('admin', 'titular', 'operativo', 'coordinador'))) {
            return ['error' => isset(self::CATEGORIAS[$contratacion]) ? 'Esta cuenta no puede filtrar por contratación; eso corresponde al personal de la Facultad.' : 'Contratación no reconocida. Usa: ptc, asignatura o tecnico_academico.'];
        }
        $i = self::identificar($texto, $tipo);
        if ($i['clave'] === null) {
            return ['error' => self::opciones($texto, $i['opciones'])];
        }
        $g = $i['catalogo'][$i['clave']];
        $filas = self::integrantes($i['clave']);
        $nota = '';
        if ($contratacion !== '') {
            $sin = count(array_filter($filas, static fn(array $f): bool => $f['categoria'] === ''));
            $filas = array_filter($filas, static fn(array $f): bool => $f['categoria'] === $contratacion);
            $nota = $sin ? 'Hay profesores del grupo sin tipo de contratación registrado: no se incluyen.' : '';
            $g['nombre'] .= ', ' . self::CATEGORIAS[$contratacion];
        }
        return ['clave' => $i['clave'], 'nombre' => $g['nombre'], 'saludo' => $g['saludo'], 'alumnos' => $g['alumnos'], 'personas' => self::unir($filas, $g['alumnos']), 'nota' => $nota];
    }

    private static function opciones(string $texto, array $opciones): string
    {
        if (!$opciones) {
            return 'Ningún grupo que esta cuenta pueda usar coincide con «' . $texto . '». Llama a trazafi_grupos sin "grupo" para ver la lista completa.';
        }
        $t = trim($texto) === '' ? "Grupos que esta cuenta puede usar (clave · nombre):\n"
            : 'No hay un único grupo que se llame así: «' . $texto . "». Los más parecidos son estos; muéstralos y pregunta a cuál se refiere, sin elegir por tu cuenta (clave · nombre):\n";
        foreach ($opciones as $clave => $g) {
            $t .= '- ' . $clave . ' · ' . $g['nombre'] . "\n";
        }
        return $t . "\nRepite la llamada con la clave en \"grupo\".";
    }

    /** «Nombre <correo>; …», como Outlook lo acepta al pegar. @param array<int,array{nombre:string,correo:string}> $personas */
    public static function paraOutlook(array $personas): string
    {
        return implode('; ', array_map(static fn(array $p): string => $p['nombre'] !== '' ? self::nombre($p['nombre']) . ' <' . $p['correo'] . '>' : $p['correo'],
            array_filter($personas, static fn(array $p): bool => $p['correo'] !== '')));
    }

    /** Sin los signos que Outlook usa para separar direcciones. */
    public static function nombre(string $n): string
    {
        return trim((string) preg_replace('/[\s;,<>"\x00-\x1f]+/u', ' ', $n));
    }

    /** Aviso de la regla del sitio: en vacaciones no se envía correo al profesorado. */
    public static function vacaciones(bool $alumnos): string
    {
        return !$alumnos && CalendarioEscolar::enVacaciones()
            ? 'Estamos en periodo vacacional (termina el ' . (new \DateTimeImmutable(CalendarioEscolar::inicioPlazo()))->format('d/m/Y') . '): al profesorado no se le envía correo en vacaciones. Deja el borrador listo y envíalo al regreso.' : '';
    }

    /** Respuesta de `trazafi_grupos`. @param array<string,mixed> $a @return array{texto:string,error:bool,clave:string} */
    public static function responder(array $a): array
    {
        $v = static fn(string $k): string => is_string($a[$k] ?? null) ? $a[$k] : '';
        $g = self::resolver($v('grupo'), $v('tipo'), $v('contratacion'));
        if (isset($g['error'])) {
            return ['texto' => Servidor::ajeno($g['error']), 'error' => false, 'clave' => ''];
        }
        $con = array_values(array_filter($g['personas'], static fn(array $p): bool => $p['correo'] !== ''));
        $sin = array_column(array_filter($g['personas'], static fn(array $p): bool => $p['correo'] === ''), 'nombre');
        $n = count($g['personas']);
        if ($n === 0) {
            return ['texto' => 'Grupo: ' . $g['nombre'] . ' (clave ' . $g['clave'] . "). En Traza FI todavía no hay integrantes registrados en este grupo. Díselo a la persona; no inventes la lista.\n" . $g['nota'], 'error' => false, 'clave' => $g['clave']];
        }
        $directorio = count(array_filter($g['personas'], static fn(array $p): bool => !$p['cuenta']));
        $nombres = $v('formato') === 'nombres';
        $lista = $nombres ? implode("\n", array_column($g['personas'], 'nombre')) : self::paraOutlook($con);
        $t = $g['nombre'] . ' (clave ' . $g['clave'] . '): ' . $n . ($n === 1 ? ' persona' : ' personas') . ($directorio ? ', ' . $directorio . ' sin cuenta en Traza FI (del directorio de profesores)' : '') . ".\n\n" . $lista;
        if (!$nombres && $sin) {
            $t .= "\n\nSin correo registrado: " . implode('; ', $sin) . '.';
        }
        $aviso = trim($g['nota'] . ' ' . self::vacaciones($g['alumnos']));
        return ['clave' => $g['clave'], 'error' => false, 'texto' => Servidor::ajeno($t) . "\n\n" . ($nombres ? 'Da los nombres en una lista. ' : 'Da la lista completa dentro de un bloque de código, tal cual, para copiarla y pegarla en Outlook'
            . (count($con) > 10 ? '; como son más de diez, sugiere pegarla en CCO para que nadie vea los correos de los demás. ' : '. '))
            . 'Encabezado para el mensaje, en su propio renglón: ' . $g['saludo'] . "\n" . ($aviso !== '' ? 'Avisa a la persona: ' . $aviso . ' ' : '')
            . 'Después ofrécele preparar un borrador y pídele la idea del mensaje; con ella, redáctalo y llama a trazafi_correo_lienzo con grupo="' . $g['clave'] . '"'
            . ($v('contratacion') !== '' ? ' y la misma contratacion' : '') . '. Si ya te dio la idea, llámala de una vez. Traza FI no envía el correo: lo envía la persona desde su Outlook.'];
    }
}

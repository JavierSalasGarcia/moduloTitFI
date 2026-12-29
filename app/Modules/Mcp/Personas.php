<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Core\{AccessControl, Auth, Database};

/**
 * Búsqueda de personas, áreas y programas para el MCP (docs/MCP.md, «Personas y grupos»): convierte «Javier Salas, de
 * posgrado» o «el coordinador de Ingeniería Mecánica» en las cuentas que coinciden, para que el asistente las muestre y
 * la persona elija antes de cualquier acción. Reglas de quién encuentra a quién (las mismas ideas que SelectorPersonas):
 *  - hace falta correo verificado;
 *  - alumnos, los mismos límites que en los correos a grupos (GruposCorreo::alumnosVisibles, decisión del responsable del 2026-12-28): la
 *    administración y la Subdirección Académica, todos; cada coordinación, los de su programa; cada profesor, los de sus grupos; el alumnado, ninguno;
 *  - la categoría de contratación (PTC, asignatura…) y el semestre declarado solo los ve el personal;
 *  - el alumnado encuentra a quien ya ve en el Directorio y en Estructura académica (profesorado y titulares), 25 por consulta;
 *  - los papeles internos de la plataforma (administración, operativo, biblioteca) ni se filtran ni se muestran al alumnado.
 * Devuelve datos de identificación y adscripción; nunca expedientes, trámites ni datos de contacto distintos del correo.
 */
final class Personas
{
    private const PERSONAL = ['admin', 'titular', 'operativo', 'coordinador'];
    private const ROLES = ['alumno', 'profesor', 'coordinador', 'operativo', 'titular', 'bibliotecario', 'admin'];
    private const VISIBLES = ['profesor', 'coordinador', 'titular'];      // papeles que se dicen al alumnado
    private const CATEGORIAS = ['ptc' => 'PTC (profesor de tiempo completo)', 'asignatura' => 'Profesor de asignatura', 'tecnico_academico' => 'Técnico académico'];
    private const VIGENTE = 'r.activo = 1 AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE())';

    /** @param array<string,mixed> $a */
    public static function responder(array $a): string
    {
        if (AccessControl::pending()) {
            return 'Verifica tu correo en Traza FI para buscar personas.';
        }
        return match (strtolower(trim((string) ($a['que'] ?? 'personas')))) {
            'areas', 'área', 'areas_y_titulares' => self::areas((string) ($a['texto'] ?? $a['nombre'] ?? '')),
            'programas' => self::programas((string) ($a['texto'] ?? $a['nombre'] ?? '')),
            default => self::personas($a),
        };
    }

    private static function like(string $t): string
    {
        return '%' . strtr($t, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
    }

    /** Programas que coinciden con unas siglas o con parte del nombre. @return int[] */
    private static function idsPrograma(string $texto, string $nivel): array
    {
        $donde = ['1 = 1'];
        $p = [];
        $texto = trim($texto);
        if ($texto !== '') {
            $palabras = array_filter(preg_split('/\s+/u', $texto) ?: [], static fn(string $w): bool => mb_strlen($w) > 2 || mb_strlen($texto) <= 5);
            $sub = ['siglas = ?'];
            $p[] = $texto;
            if ($palabras) {
                $sub[] = '(' . implode(' AND ', array_fill(0, count($palabras), 'nombre LIKE ?')) . ')';
                foreach ($palabras as $w) {
                    $p[] = self::like($w);
                }
            }
            $donde[] = '(' . implode(' OR ', $sub) . ')';
        }
        if (in_array($nivel, ['licenciatura', 'posgrado'], true)) {
            $donde[] = 'nivel = ?';
            $p[] = $nivel;
        }
        return array_map('intval', array_column(Database::todas('SELECT id FROM programas WHERE ' . implode(' AND ', $donde), $p), 'id'));
    }

    /** @param array<string,mixed> $a */
    private static function personas(array $a): string
    {
        $personal = Auth::tieneRol(...self::PERSONAL);
        $nombre = mb_substr(trim((string) ($a['nombre'] ?? '')), 0, 80);
        $rol = strtolower(trim((string) ($a['rol'] ?? '')));
        $programa = mb_substr(trim((string) ($a['programa'] ?? '')), 0, 80);
        $nivel = strtolower(trim((string) ($a['nivel'] ?? '')));
        $area = mb_substr(trim((string) ($a['area'] ?? '')), 0, 80);
        $cargo = strtolower(trim((string) ($a['cargo'] ?? '')));
        $contratacion = strtolower(trim((string) ($a['contratacion'] ?? '')));
        $contratacion = ['tiempo completo' => 'ptc', 'profesor de tiempo completo' => 'ptc', 'técnico académico' => 'tecnico_academico', 'tecnico academico' => 'tecnico_academico'][$contratacion] ?? $contratacion;
        $semestre = (int) ($a['semestre'] ?? 0);
        $alumnado = !$personal && !Auth::tieneRol('profesor', 'bibliotecario');
        $limite = max(1, min($alumnado ? 25 : 100, (int) ($a['limite'] ?? 25)));
        if ($nombre === '' && $rol === '' && $programa === '' && $nivel === '' && $area === '' && $cargo === '' && $contratacion === '' && !$semestre) {
            return 'Indica al menos un dato: nombre, rol, programa, nivel (licenciatura o posgrado), área, cargo (titular o asistente), contratación (PTC, asignatura) o semestre.';
        }
        if ($rol !== '' && !in_array($rol, !$alumnado ? self::ROLES : ['alumno', ...self::VISIBLES], true)) {
            return 'Rol no reconocido. Usa: ' . implode(', ', !$alumnado ? self::ROLES : self::VISIBLES) . '.';
        }
        if (($alumnado && $rol === 'alumno') || (!$personal && ($semestre || $contratacion !== ''))) {
            return 'Esta cuenta no puede ' . ($alumnado ? 'buscar alumnado ni ' : '') . 'filtrar por contratación o semestre; eso corresponde al personal de la Facultad.';
        }
        $donde = ['u.activo = 1'];
        $p = [];
        $visibles = $alumnado ? '0 = 1' : GruposCorreo::alumnosVisibles();
        if ($rol === 'alumno' || $semestre) {
            $donde[] = $visibles;
        } elseif ($alumnado) {
            $donde[] = "u.rol <> 'alumno'";
        } else {
            // Quien además tiene ficha de profesor u otro papel cuenta como personal.
            $donde[] = "(u.rol <> 'alumno' OR pr.usuario_id IS NOT NULL OR EXISTS (SELECT 1 FROM usuario_roles o WHERE o.usuario_id = u.id AND o.rol <> 'alumno') OR $visibles)";
        }
        if ($alumnado) {
            $donde[] = "(u.rol IN ('profesor','coordinador','titular') OR pr.usuario_id IS NOT NULL OR u.tipo_contratacion IS NOT NULL OR EXISTS (SELECT 1 FROM departamento_responsables r WHERE r.usuario_id = u.id AND " . self::VIGENTE . '))';
        }
        foreach (array_slice(preg_split('/\s+/u', $nombre, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $w) {
            $donde[] = '(u.nombre LIKE ? OR u.email LIKE ?)';
            array_push($p, self::like($w), self::like($w));
        }
        if ($rol !== '') {
            $donde[] = '(u.rol = ? OR EXISTS (SELECT 1 FROM usuario_roles x WHERE x.usuario_id = u.id AND x.rol = ?))';
            array_push($p, $rol, $rol);
        }
        if ($programa !== '' || in_array($nivel, ['licenciatura', 'posgrado'], true)) {
            $ids = self::idsPrograma($programa, $nivel);
            if (!$ids) {
                return 'Ningún programa coincide con «' . $programa . '». Usa trazafi_personas con que="programas" para ver la lista.';
            }
            $in = implode(',', $ids);   // enteros de la propia base
            $donde[] = "(u.programa_id IN ($in) OR EXISTS (SELECT 1 FROM programa_profesores pp WHERE pp.usuario_id = u.id AND pp.activo = 1 AND (pp.fecha_fin IS NULL OR pp.fecha_fin >= CURDATE()) AND pp.programa_id IN ($in))"
                . " OR EXISTS (SELECT 1 FROM usuario_roles x WHERE x.usuario_id = u.id AND x.programa_id IN ($in)))";
        }
        if ($area !== '') {
            $condArea = [];
            $p2 = [];
            foreach (array_slice(preg_split('/\s+/u', $area, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $w) {
                if (mb_strlen($w) < 3) {
                    continue;
                }
                $condArea[] = 'dd.nombre LIKE ?';
                $p2[] = self::like($w);
            }
            if (!empty($condArea)) {
                $c = implode(' AND ', $condArea);
                $donde[] = "(EXISTS (SELECT 1 FROM departamentos dd WHERE dd.id = u.departamento_id AND $c)"
                    . " OR EXISTS (SELECT 1 FROM departamento_responsables r JOIN departamentos dd ON dd.id = r.departamento_id WHERE r.usuario_id = u.id AND " . self::VIGENTE . " AND $c))";
                $p = array_merge($p, $p2, $p2);
            }
        }
        if (in_array($cargo, ['titular', 'asistente'], true)) {
            $donde[] = '(u.cargo = ? OR EXISTS (SELECT 1 FROM departamento_responsables r WHERE r.usuario_id = u.id AND r.cargo = ? AND ' . self::VIGENTE . '))';
            array_push($p, $cargo, $cargo);
        } elseif ($cargo !== '') {
            return 'Cargo no reconocido. Usa «titular» o «asistente»; para coordinadores usa rol="coordinador" o cargo="titular" con el área de la coordinación.';
        }
        if ($contratacion !== '') {
            if (!isset(self::CATEGORIAS[$contratacion])) {
                return 'Contratación no reconocida. Usa: ptc, asignatura o tecnico_academico.';
            }
            $donde[] = '(pr.categoria = ? OR LOWER(u.tipo_contratacion) = ?)';
            array_push($p, $contratacion, $contratacion);
        }
        if ($semestre) {
            $donde[] = 'EXISTS (SELECT 1 FROM aviso_preferencias ap WHERE ap.usuario_id = u.id AND ap.semestre = ?)';
            $p[] = $semestre;
        }
        $desde = ' FROM usuarios u LEFT JOIN departamentos d ON d.id = u.departamento_id LEFT JOIN programas g ON g.id = u.programa_id'
            . ' LEFT JOIN profesores pr ON pr.usuario_id = u.id WHERE ' . implode(' AND ', $donde);
        $total = (int) Database::valor('SELECT COUNT(DISTINCT u.id)' . $desde, $p);
        if ($total === 0) {
            return 'Nadie coincide con esos datos' . ($alumnado ? ' (esta cuenta no busca alumnado)' : ($visibles === '1 = 1' ? '' : ' (de los alumnos, esta cuenta solo encuentra a los del programa que coordina y a los de sus propios grupos)')) . '. Prueba con menos filtros o con otra forma del nombre.';
        }
        $filas = Database::todas('SELECT DISTINCT u.id, u.nombre, u.email, u.rol, u.cargo, d.nombre AS area, g.siglas AS programa, COALESCE(pr.categoria, LOWER(u.tipo_contratacion)) AS categoria'
            . $desde . ' ORDER BY u.nombre LIMIT ' . $limite, $p);
        $ids = implode(',', array_map(static fn(array $f): int => (int) $f['id'], $filas));
        $puestos = [];
        foreach (Database::todas("SELECT r.usuario_id, r.cargo, dd.nombre FROM departamento_responsables r JOIN departamentos dd ON dd.id = r.departamento_id WHERE r.usuario_id IN ($ids) AND " . self::VIGENTE) as $r) {
            $puestos[(int) $r['usuario_id']][] = ucfirst((string) $r['cargo']) . ' de ' . $r['nombre'];
        }
        $docencia = [];
        foreach (Database::todas("SELECT pp.usuario_id, g.siglas FROM programa_profesores pp JOIN programas g ON g.id = pp.programa_id WHERE pp.usuario_id IN ($ids) AND pp.activo = 1 AND (pp.fecha_fin IS NULL OR pp.fecha_fin >= CURDATE()) ORDER BY g.nivel, g.siglas") as $r) {
            $docencia[(int) $r['usuario_id']][] = (string) $r['siglas'];
        }
        $semestres = [];
        if ($personal) {
            foreach (Database::todas("SELECT usuario_id, semestre FROM aviso_preferencias WHERE usuario_id IN ($ids) AND semestre IS NOT NULL") as $r) {
                $semestres[(int) $r['usuario_id']] = (int) $r['semestre'];
            }
        }
        $t = $total . ($total === 1 ? ' coincidencia' : ' coincidencias') . ($total > $limite ? ' (se muestran ' . $limite . ': acota con otro dato o pide hasta 100 con «limite»)' : '') . ":\n";
        foreach ($filas as $f) {
            $id = (int) $f['id'];
            $datos = [!$alumnado || in_array($f['rol'], self::VISIBLES, true) ? ucfirst((string) $f['rol']) : 'Personal de la Facultad'];
            if (!empty($puestos[$id])) {
                $datos[] = implode('; ', array_unique($puestos[$id]));
            } elseif (!empty($f['area'])) {
                $datos[] = (string) $f['area'];
            }
            if ($f['rol'] === 'alumno' && !empty($f['programa'])) {
                $datos[] = 'programa ' . $f['programa'] . (isset($semestres[$id]) ? ', semestre ' . $semestres[$id] . ' (declarado)' : '');
            }
            if (!empty($docencia[$id])) {
                $datos[] = 'docente en ' . implode(', ', array_unique($docencia[$id]));
            }
            if ($personal && !empty($f['categoria']) && isset(self::CATEGORIAS[$f['categoria']])) {
                $datos[] = self::CATEGORIAS[$f['categoria']];
            }
            $t .= '- id ' . $id . ' · ' . $f['nombre'] . ' · ' . $f['email'] . ' · ' . implode(' · ', $datos) . "\n";
        }
        return $t . ($total > 1
            ? "\nHay más de una coincidencia: muéstralas a la persona y pregunta a cuál se refiere (o a todas, si pidió un grupo). No elijas por tu cuenta."
            : "\nConfirma con la persona que es quien busca antes de usar su id en una acción.");
    }

    private static function areas(string $texto): string
    {
        $donde = ['1 = 1'];
        $p = [];
        foreach (array_slice(preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $w) {
            if (mb_strlen($w) >= 3) {
                $donde[] = 'd.nombre LIKE ?';
                $p[] = self::like($w);
            }
        }
        $filas = Database::todas('SELECT d.id, d.nombre, (SELECT GROUP_CONCAT(CONCAT(u.nombre, \' (id \', u.id, \')\') SEPARATOR \'; \') FROM departamento_responsables r JOIN usuarios u ON u.id = r.usuario_id AND u.activo = 1'
            . ' WHERE r.departamento_id = d.id AND r.cargo = \'titular\' AND ' . self::VIGENTE . ') AS titular FROM departamentos d WHERE ' . implode(' AND ', $donde) . ' ORDER BY d.nombre LIMIT 40', $p);
        if (!$filas) {
            return 'Ninguna área coincide con «' . $texto . '».';
        }
        $t = count($filas) . " área(s):\n";
        foreach ($filas as $f) {
            $t .= '- área id ' . (int) $f['id'] . ' · ' . $f['nombre'] . ' · titular: ' . ($f['titular'] ?: 'sin titular registrado') . "\n";
        }
        return $t . (count($filas) > 1 ? "\nSi hay varias, pregunta a la persona cuál es." : '');
    }

    private static function programas(string $texto): string
    {
        $ids = self::idsPrograma($texto, '');
        if (!$ids) {
            return 'Ningún programa coincide con «' . $texto . '».';
        }
        $t = "Programas:\n";
        foreach (Database::todas('SELECT id, siglas, nombre, nivel FROM programas WHERE id IN (' . implode(',', $ids) . ') ORDER BY nivel, nombre') as $f) {
            $t .= '- programa id ' . (int) $f['id'] . ' · ' . $f['siglas'] . ' · ' . $f['nombre'] . ' · ' . $f['nivel'] . "\n";
        }
        return $t;
    }
}

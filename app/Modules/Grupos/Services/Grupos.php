<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\CalendarioEscolar;
use App\Core\Database;
use App\Modules\Consejos\ConsejosAccess;
use App\Modules\Notificaciones\Notificaciones;
use InvalidArgumentException;

/** Grupos de clase de cada profesor y alumnos que se unen con un código o un QR (docs/ACUERDOS_DE_EVALUACION.md). */
final class Grupos
{
    /** Sin 0, O, 1, I: se dictan y se copian a mano sin confundirse. */
    public const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    public const LARGO_CODIGO = 6;
    public const COLUMNAS = ['correo_profesor', 'periodo', 'programa', 'clave', 'materia', 'grupo', 'nivel'];
    public const MAX_FILAS = 2000;
    /** Números de grupo que se ofrecen al dar de alta (01 a 20). */
    public const MAX_NUMERO = 20;

    // ------------------------------------------------------------------ quién

    /** Personal de la Facultad: puede llevar sus propios grupos. */
    public static function esPersonal(): bool
    {
        return Auth::id() > 0 && (bool) array_diff(Auth::roles(), ['alumno', 'bibliotecario', '']);
    }

    /** Subdirección Académica: carga los grupos de cualquier profesor. */
    public static function administra(): bool
    {
        return self::esPersonal() && (Auth::tieneRol('admin') || ConsejosAccess::esDeSubdireccion());
    }

    /** Cualquier cuenta puede cursar: unirse a un grupo con su código y ver sus asistencias («Mis clases» → «Mis asistencias»). */
    public static function cursa(): bool
    {
        return Auth::id() > 0;
    }

    public static function esAlumno(): bool
    {
        return Auth::id() > 0 && Auth::tieneRol('alumno');
    }

    /** Grupo que la persona en sesión puede llevar (el suyo; la Subdirección, cualquiera). */
    public static function propio(int $id): ?array
    {
        $g = self::obtener($id);
        return $g && self::esPersonal() && ((int) $g['profesor_id'] === Auth::id() || self::administra()) ? $g : null;
    }

    /** Lo que se perdería al borrar el grupo, para advertirlo. @return array{alumnos:int,sesiones:int,acuerdo:bool,evidencias:bool} */
    public static function contenido(int $id): array
    {
        return ['alumnos' => (int) Database::valor('SELECT COUNT(*) FROM gru_alumnos WHERE grupo_id = ?', [$id]),
            'sesiones' => (int) Database::valor('SELECT COUNT(*) FROM gru_sesiones WHERE grupo_id = ?', [$id]),
            'acuerdo' => (bool) Database::valor('SELECT COUNT(*) FROM gru_acuerdos WHERE grupo_id = ?', [$id]),
            'evidencias' => (bool) Database::valor('SELECT COUNT(*) FROM cls_evidencias WHERE grupo_id = ?', [$id])];
    }

    /**
     * Borra el grupo con todo lo suyo: alumnos inscritos, sesiones y asistencias, acuerdo de evaluación, horario, parciales,
     * calificaciones anotadas y evidencias, incluidos los archivos. No se puede deshacer. Los justificantes son del alumno y se conservan.
     */
    public static function borrar(array $g): void
    {
        $id = (int) $g['id'];
        $archivos = array_merge(
            array_column(Database::todas("SELECT archivo FROM gru_acuerdos WHERE grupo_id = ? AND archivo IS NOT NULL AND archivo <> ''", [$id]), 'archivo'),
            array_column(Database::todas("SELECT archivo FROM cls_evidencias WHERE grupo_id = ? AND archivo IS NOT NULL AND archivo <> ''", [$id]), 'archivo'));
        Database::ejecutar('DELETE FROM gru_grupos WHERE id = ?', [$id]);
        foreach ($archivos as $a) {
            @unlink(Acuerdos::storage() . '/' . $a);
        }
    }

    // ------------------------------------------------------------------ lectura

    public static function obtener(int $id): ?array
    {
        return Database::una('SELECT g.*, u.nombre AS profesor, u.email AS profesor_email FROM gru_grupos g JOIN usuarios u ON u.id = g.profesor_id WHERE g.id = ?', [$id]);
    }

    public static function porCodigo(string $codigo): ?array
    {
        $codigo = self::limpiarCodigo($codigo);
        $id = strlen($codigo) === self::LARGO_CODIGO ? Database::valor('SELECT id FROM gru_grupos WHERE codigo = ? AND activo = 1', [$codigo]) : null;
        return $id ? self::obtener((int) $id) : null;
    }

    public static function limpiarCodigo(string $c): string
    {
        return substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($c)) ?? '', 0, 20);
    }

    /** Grupos con sus cuentas; $profesorId = 0 para los de todos los profesores. */
    public static function lista(int $profesorId, string $periodo = '', string $q = ''): array
    {
        $donde = ['1 = 1'];
        $p = [];
        if ($profesorId > 0) {
            $donde[] = 'g.profesor_id = ?';
            $p[] = $profesorId;
        }
        if ($periodo !== '') {
            $donde[] = 'g.periodo = ?';
            $p[] = $periodo;
        }
        if ($q !== '') {
            $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $donde[] = '(g.materia LIKE ? OR g.grupo LIKE ? OR u.nombre LIKE ?)';
            array_push($p, $like, $like, $like);
        }
        return Database::todas(
            "SELECT g.*, u.nombre AS profesor,
                    (SELECT COUNT(*) FROM gru_alumnos a WHERE a.grupo_id = g.id AND a.estado = 'aceptado') AS aceptados,
                    (SELECT COUNT(*) FROM gru_alumnos a WHERE a.grupo_id = g.id AND a.estado = 'pendiente') AS pendientes,
                    (SELECT COUNT(*) FROM gru_sesiones s WHERE s.grupo_id = g.id) AS sesiones,
                    (SELECT a.modo FROM gru_acuerdos a WHERE a.grupo_id = g.id AND a.vigente = 1 ORDER BY a.version DESC LIMIT 1) AS acuerdo
               FROM gru_grupos g JOIN usuarios u ON u.id = g.profesor_id
              WHERE " . implode(' AND ', $donde) . ' ORDER BY g.activo DESC, g.periodo DESC, u.nombre, g.materia, g.grupo LIMIT 1500', $p);
    }

    /** Alumnos del grupo por nombre. @param string $estado '' = todos */
    public static function alumnos(int $grupoId, string $estado = 'aceptado'): array
    {
        return Database::todas('SELECT a.*, u.nombre, u.email FROM gru_alumnos a JOIN usuarios u ON u.id = a.usuario_id WHERE a.grupo_id = ?'
            . ($estado !== '' ? ' AND a.estado = ?' : '') . ' ORDER BY u.nombre', $estado !== '' ? [$grupoId, $estado] : [$grupoId]);
    }

    /** Grupos a los que pertenece un alumno. */
    public static function deAlumno(int $usuarioId, array $estados = ['aceptado']): array
    {
        return Database::todas('SELECT g.*, a.estado AS mi_estado, u.nombre AS profesor, u.email AS profesor_email FROM gru_alumnos a JOIN gru_grupos g ON g.id = a.grupo_id JOIN usuarios u ON u.id = g.profesor_id
            WHERE a.usuario_id = ? AND g.activo = 1 AND a.estado IN (' . implode(',', array_fill(0, count($estados), '?')) . ') ORDER BY g.periodo DESC, g.materia', array_merge([$usuarioId], $estados));
    }

    public static function esDelGrupo(int $grupoId, int $usuarioId): bool
    {
        return (bool) Database::valor("SELECT 1 FROM gru_alumnos WHERE grupo_id = ? AND usuario_id = ? AND estado = 'aceptado'", [$grupoId, $usuarioId]);
    }

    /** Programas de la Facultad: siglas => [nombre, nivel]. */
    public static function programas(): array
    {
        static $r = null;
        if ($r === null) {
            $r = [];
            foreach (Database::todas('SELECT siglas, nombre, nivel FROM programas ORDER BY nivel, nombre') as $p) {
                $r[(string) $p['siglas']] = ['nombre' => (string) $p['nombre'], 'nivel' => (string) $p['nivel']];
            }
        }
        return $r;
    }

    /** Semestres que se ofrecen: el vigente, los que siguen y los que ya tienen grupos. @return string[] */
    public static function periodos(): array
    {
        $r = array_filter(CalendarioEscolar::semestres(), static fn(string $s): bool => $s >= CalendarioEscolar::vigente());
        foreach (Database::todas('SELECT DISTINCT periodo FROM gru_grupos') as $f) {
            $r[] = (string) $f['periodo'];
        }
        $r = array_values(array_unique($r));
        rsort($r);
        return $r;
    }

    /** Semestre para el que normalmente se cargan grupos: el vigente o, si ya terminaron sus clases, el siguiente. */
    public static function periodoSugerido(): string
    {
        $v = CalendarioEscolar::vigente();
        $s = CalendarioEscolar::semestre($v);
        $sig = array_values(array_filter(CalendarioEscolar::semestres(), static fn(string $x): bool => $x > $v))[0] ?? $v;
        return $s && date('Y-m') >= date('Y-m', (int) strtotime($s['fin'] . '-01 -1 month')) ? $sig : $v;
    }

    // ------------------------------------------------------------------ captura

    /** Valida y normaliza los datos de un grupo. @return array{periodo:string,programa:string,nivel:string,clave:string,materia:string,grupo:string} */
    public static function validar(array $d): array
    {
        $limpio = static fn(string $k, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($d[$k] ?? '')) ?? ''), 0, $max);
        $periodo = strtoupper($limpio('periodo', 10));
        if (!preg_match('/^20\d{2}-[AB]$/D', $periodo)) {
            throw new InvalidArgumentException('El periodo debe escribirse como 2027-A o 2027-B.');
        }
        $programa = strtoupper($limpio('programa', 12));
        $prog = self::programas()[$programa] ?? null;
        if ($prog === null) {
            throw new InvalidArgumentException('El programa «' . $programa . '» no existe. Usa las siglas: ' . implode(', ', array_keys(self::programas())) . '.');
        }
        $nivel = mb_strtolower($limpio('nivel', 20));
        if ($nivel !== '' && $nivel !== $prog['nivel']) {
            throw new InvalidArgumentException('El nivel no corresponde: ' . $programa . ' es de ' . $prog['nivel'] . '.');
        }
        $r = ['periodo' => $periodo, 'programa' => $programa, 'nivel' => $prog['nivel'], 'clave' => $limpio('clave', 20), 'materia' => $limpio('materia', 160), 'grupo' => $limpio('grupo', 20)];
        if ($r['materia'] === '' || $r['grupo'] === '') {
            throw new InvalidArgumentException('Faltan la materia o el grupo.');
        }
        return $r;
    }

    private static function codigoNuevo(): string
    {
        do {
            $c = self::aleatorio(self::LARGO_CODIGO);
        } while (Database::valor('SELECT 1 FROM gru_grupos WHERE codigo = ?', [$c]));
        return $c;
    }

    public static function aleatorio(int $n): string
    {
        $c = '';
        for ($i = 0; $i < $n; $i++) {
            $c .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        }
        return $c;
    }

    private static function repetido(int $profesorId, array $d, int $menos = 0): ?int
    {
        $id = Database::valor('SELECT id FROM gru_grupos WHERE profesor_id = ? AND periodo = ? AND programa = ? AND materia = ? AND grupo = ? AND id <> ?',
            [$profesorId, $d['periodo'], $d['programa'], $d['materia'], $d['grupo'], $menos]);
        return $id ? (int) $id : null;
    }

    public static function crear(int $profesorId, array $datos): int
    {
        $d = self::validar($datos);
        if (self::repetido($profesorId, $d)) {
            throw new InvalidArgumentException('Ese grupo ya está registrado.');
        }
        return self::insertar($profesorId, $d);
    }

    /**
     * Alta de un grupo eligiendo la asignatura de los planes de estudio vigentes (los de /planes) y el número de grupo: nada se escribe
     * a mano. El grupo queda ligado a su asignatura, así que la planeación ya no la pregunta.
     */
    public static function crearDePlan(int $profesorId, int $asignaturaId, int $numero, string $periodo): int
    {
        $a = Database::una('SELECT a.id, a.nombre, pr.siglas FROM plan_asignaturas a JOIN plan_estudios p ON p.id = a.plan_id AND p.vigente = 1 JOIN programas pr ON pr.id = p.programa_id WHERE a.id = ?', [$asignaturaId])
            ?? throw new InvalidArgumentException('Elige la asignatura de la lista.');
        if ($numero < 1 || $numero > self::MAX_NUMERO) {
            throw new InvalidArgumentException('Elige el número de tu grupo.');
        }
        if (!in_array($periodo, self::periodosParaAlta(), true)) {
            throw new InvalidArgumentException('Elige el semestre de la lista.');
        }
        $d = self::validar(['periodo' => $periodo, 'programa' => $a['siglas'], 'materia' => $a['nombre'], 'grupo' => sprintf('%02d', $numero)]);
        if ($id = self::repetido($profesorId, $d)) {
            if (Database::valor('SELECT activo FROM gru_grupos WHERE id = ?', [$id])) {
                throw new InvalidArgumentException('Ese grupo ya está en la lista.');
            }
            Database::ejecutar('UPDATE gru_grupos SET activo = 1 WHERE id = ?', [$id]);
            return $id;
        }
        $id = self::insertar($profesorId, $d);
        Database::ejecutar('UPDATE gru_grupos SET asignatura_id = ? WHERE id = ?', [$a['id'], $id]);
        return $id;
    }

    /** Asignaturas de los planes vigentes, para elegir al dar de alta un grupo. */
    public static function asignaturasDePlanes(): array
    {
        return Database::todas('SELECT a.id, a.nombre, pr.nombre AS carrera, pr.siglas, p.anio FROM plan_asignaturas a JOIN plan_estudios p ON p.id = a.plan_id AND p.vigente = 1
            JOIN programas pr ON pr.id = p.programa_id ORDER BY a.nombre, pr.nombre');
    }

    /** Semestres en los que se puede abrir un grupo: el sugerido y el vigente. @return string[] */
    public static function periodosParaAlta(): array
    {
        return array_values(array_unique([self::periodoSugerido(), CalendarioEscolar::vigente()]));
    }

    private static function insertar(int $profesorId, array $d): int
    {
        return Database::ejecutar('INSERT INTO gru_grupos (profesor_id, periodo, programa, nivel, clave, materia, grupo, codigo, creado_por) VALUES (?,?,?,?,?,?,?,?,?)',
            [$profesorId, $d['periodo'], $d['programa'], $d['nivel'], $d['clave'], $d['materia'], $d['grupo'], self::codigoNuevo(), Auth::id()]);
    }

    public static function editar(array $g, array $datos): void
    {
        $d = self::validar($datos);
        if (self::repetido((int) $g['profesor_id'], $d, (int) $g['id'])) {
            throw new InvalidArgumentException('Ya hay otro grupo con esos datos.');
        }
        Database::ejecutar('UPDATE gru_grupos SET periodo = ?, programa = ?, nivel = ?, clave = ?, materia = ?, grupo = ? WHERE id = ?',
            [$d['periodo'], $d['programa'], $d['nivel'], $d['clave'], $d['materia'], $d['grupo'], $g['id']]);
    }

    /** Cuenta activa de personal con ese correo. */
    public static function profesorPorCorreo(string $correo): ?array
    {
        return Database::una("SELECT id, nombre, email FROM usuarios WHERE email = ? AND activo = 1 AND rol NOT IN ('alumno','bibliotecario')", [strtolower(trim($correo))]);
    }

    /**
     * Carga por lote (CSV o Excel con las columnas de COLUMNAS). Si un renglón está mal no se guarda ninguno.
     * Los grupos que ya existían solo actualizan su clave.
     * @param array<int,array<int,string>> $filas
     * @return array{nuevos:int,existentes:int,errores:string[]}
     */
    public static function importar(array $filas): array
    {
        $plano = static fn(string $s): string => trim(preg_replace('/[^a-z0-9]+/', '_', \App\Core\Profesores::base($s)) ?? '', '_');
        $alias = ['correo' => 'correo_profesor', 'correo_del_profesor' => 'correo_profesor', 'email' => 'correo_profesor', 'asignatura' => 'materia', 'semestre' => 'periodo', 'clave_materia' => 'clave'];
        $enc = [];
        foreach (array_shift($filas) ?? [] as $i => $t) {
            $k = $plano((string) $t);
            $enc[$alias[$k] ?? $k] = $i;
        }
        $faltan = array_diff(['correo_profesor', 'periodo', 'programa', 'materia', 'grupo'], array_keys($enc));
        if ($faltan) {
            return ['nuevos' => 0, 'existentes' => 0, 'errores' => ['Faltan columnas en el primer renglón: ' . implode(', ', $faltan) . '. Descarga la plantilla y respeta sus encabezados.']];
        }
        if (count($filas) > self::MAX_FILAS) {
            return ['nuevos' => 0, 'existentes' => 0, 'errores' => ['Máximo ' . self::MAX_FILAS . ' grupos por archivo.']];
        }
        $listos = $errores = $vistos = [];
        foreach ($filas as $n => $f) {
            $d = [];
            foreach (self::COLUMNAS as $c) {
                $d[$c] = isset($enc[$c]) ? trim((string) ($f[$enc[$c]] ?? '')) : '';
            }
            if (implode('', $d) === '') {
                continue;
            }
            $renglon = 'Renglón ' . ($n + 2) . ': ';
            $prof = self::profesorPorCorreo($d['correo_profesor']);
            if (!$prof) {
                $errores[] = $renglon . 'no hay una cuenta activa de profesor con el correo «' . $d['correo_profesor'] . '».';
                continue;
            }
            try {
                $v = self::validar($d);
            } catch (InvalidArgumentException $e) {
                $errores[] = $renglon . $e->getMessage();
                continue;
            }
            $llave = mb_strtolower($prof['id'] . '|' . $v['periodo'] . '|' . $v['programa'] . '|' . $v['materia'] . '|' . $v['grupo']);
            if (isset($vistos[$llave])) {
                $errores[] = $renglon . 'repite el grupo del renglón ' . $vistos[$llave] . '.';
                continue;
            }
            $vistos[$llave] = $n + 2;
            $listos[] = [(int) $prof['id'], $v];
        }
        if ($errores || !$listos) {
            return ['nuevos' => 0, 'existentes' => 0, 'errores' => $errores ?: ['El archivo no trae grupos.']];
        }
        $nuevos = $existentes = 0;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($listos as [$profesorId, $v]) {
                if ($id = self::repetido($profesorId, $v)) {
                    Database::ejecutar('UPDATE gru_grupos SET clave = ?, activo = 1 WHERE id = ?', [$v['clave'], $id]);
                    $existentes++;
                } else {
                    self::insertar($profesorId, $v);
                    $nuevos++;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return ['nuevos' => $nuevos, 'existentes' => $existentes, 'errores' => []];
    }

    // ------------------------------------------------------------------ alumnos

    /** El alumno pide unirse con el código. @return string mensaje para la persona */
    public static function unirse(array $g, int $usuarioId): string
    {
        $yo = Database::una('SELECT * FROM gru_alumnos WHERE grupo_id = ? AND usuario_id = ?', [$g['id'], $usuarioId]);
        if ($yo && $yo['estado'] !== 'rechazado') {
            return $yo['estado'] === 'aceptado' ? 'Ya estás en este grupo.' : 'Tu solicitud ya está con tu profesor. Aparecerá en tus materias cuando la acepte.';
        }
        if ((int) $g['profesor_id'] === $usuarioId) {
            throw new InvalidArgumentException('Ese grupo es tuyo: lo llevas en «Mis grupos».');
        }
        if (!(int) $g['abierto']) {
            throw new InvalidArgumentException('Este grupo ya no recibe solicitudes. Pide a tu profesor que lo abra.');
        }
        if ($yo) {
            Database::ejecutar("UPDATE gru_alumnos SET estado = 'pendiente', solicitado_en = NOW(), resuelto_en = NULL WHERE id = ?", [$yo['id']]);
        } else {
            Database::ejecutar('INSERT INTO gru_alumnos (grupo_id, usuario_id) VALUES (?, ?)', [$g['id'], $usuarioId]);
        }
        \App\Core\PorHacer::avisar((int) $g['profesor_id'], 'Solicitudes para entrar a tu grupo', 'Hay alumnos que piden entrar a ' . $g['materia'] . ', grupo ' . $g['grupo'] . '. Ábrelo para aceptarlos.', 'acuerdos-evaluacion/' . (int) $g['id'], 'grupos');
        return 'Solicitud enviada. Aparecerá en tus materias cuando tu profesor la acepte.';
    }

    /** Acepta o rechaza solicitudes. @param int[] $ids filas de gru_alumnos del grupo @return int cuántas cambiaron */
    public static function resolver(array $g, array $ids, bool $aceptar): int
    {
        $n = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $a = Database::una('SELECT a.*, u.email FROM gru_alumnos a JOIN usuarios u ON u.id = a.usuario_id WHERE a.id = ? AND a.grupo_id = ?', [$id, $g['id']]);
            $nuevo = $aceptar ? 'aceptado' : 'rechazado';
            if (!$a || $a['estado'] === $nuevo) {
                continue;
            }
            Database::ejecutar('UPDATE gru_alumnos SET estado = ?, resuelto_en = NOW() WHERE id = ?', [$nuevo, $id]);
            $n++;
            if ($aceptar) {
                Notificaciones::crear((string) $a['email'], 'Ya estás en el grupo de ' . $g['materia'], 'Tu profesor aceptó tu solicitud en ' . $g['materia'] . ', grupo ' . $g['grupo'] . '.', 'acuerdos-evaluacion/materia/' . (int) $g['id'], 'grupos');
                Acuerdos::agregarFirmante($g, (int) $a['usuario_id']);
            }
        }
        return $n;
    }

    // ------------------------------------------------------------------ pendientes

    /** Proveedor `pendientes`: solicitudes por aceptar, justificantes por resolver y por subsanar. */
    public static function pendientes(): array
    {
        $r = [];
        if (self::esPersonal()) {
            foreach (Database::todas("SELECT g.id, g.materia, g.grupo, COUNT(*) AS n, MAX(a.solicitado_en) AS f FROM gru_alumnos a JOIN gru_grupos g ON g.id = a.grupo_id
                WHERE g.profesor_id = ? AND g.activo = 1 AND a.estado = 'pendiente' GROUP BY g.id, g.materia, g.grupo", [Auth::id()]) as $g) {
                $r[] = ['tipo' => 'Grupo', 'texto' => $g['n'] . ((int) $g['n'] === 1 ? ' solicitud' : ' solicitudes') . ' para unirse a ' . $g['materia'] . ', grupo ' . $g['grupo'], 'enlace' => 'acuerdos-evaluacion/' . (int) $g['id'], 'fecha' => $g['f']];
            }
        }
        return array_merge($r, Justificantes::pendientes());
    }
}

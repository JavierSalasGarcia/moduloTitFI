<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\CalendarioEscolar;
use App\Core\Database;
use InvalidArgumentException;

/**
 * Sesiones de clase y asistencia (docs/ACUERDOS_DE_EVALUACION.md). Solo se guarda a quien asistió; la falta es la ausencia de registro. Una
 * falta cuenta como justificada si su fecha cae en un justificante aprobado, en todos los grupos y sin tocar lo que registró el profesor.
 */
final class Asistencias
{
    public const LARGO_QR = 12;
    /** Justificante con efecto: aprobado y con su oficio sin cancelar. */
    public const JUS_VALIDO = "j.estado = 'aprobado' AND NOT EXISTS (SELECT 1 FROM ofs_oficios o WHERE o.id = j.oficio_id AND o.estado = 'cancelado')";

    // ------------------------------------------------------------------ QR del alumno

    /** Código del QR del alumno en un semestre: se crea una vez y no cambia. */
    public static function qr(int $usuarioId, string $periodo): string
    {
        $c = Database::valor('SELECT codigo FROM gru_qr WHERE usuario_id = ? AND periodo = ?', [$usuarioId, $periodo]);
        for ($i = 0; !$c && $i < 5; $i++) {
            Database::ejecutar('INSERT IGNORE INTO gru_qr (usuario_id, periodo, codigo) VALUES (?, ?, ?)', [$usuarioId, $periodo, Grupos::aleatorio(self::LARGO_QR)]);
            $c = Database::valor('SELECT codigo FROM gru_qr WHERE usuario_id = ? AND periodo = ?', [$usuarioId, $periodo]);
        }
        return (string) $c;
    }

    /** Semestres cuyo QR puede imprimir el alumno: el vigente y, en su último mes, el siguiente. @return string[] */
    public static function periodosQr(): array
    {
        return array_values(array_unique([CalendarioEscolar::vigente(), Grupos::periodoSugerido()]));
    }

    // ------------------------------------------------------------------ sesiones

    public static function sesion(int $id): ?array
    {
        return Database::una('SELECT * FROM gru_sesiones WHERE id = ?', [$id]);
    }

    public static function crearSesion(array $g, string $fecha, string $hora, string $tema = ''): int
    {
        [$fecha, $hora] = self::validarMomento($fecha, $hora);
        return Database::ejecutar('INSERT INTO gru_sesiones (grupo_id, fecha, hora, tema, creado_por) VALUES (?, ?, ?, ?, ?)', [$g['id'], $fecha, $hora, mb_substr($tema, 0, 160), Auth::id()]);
    }

    /** @return array{0:string,1:string} */
    public static function validarMomento(string $fecha, string $hora): array
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$f || $f->format('Y-m-d') !== $fecha || $fecha > date('Y-m-d')) {
            throw new InvalidArgumentException('Escribe la fecha de la sesión; no puede ser posterior a hoy.');
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:\d\d)?$/D', $hora)) {
            throw new InvalidArgumentException('Escribe la hora de la sesión.');
        }
        return [$fecha, substr($hora, 0, 5) . ':00'];
    }

    /** Marca o quita la asistencia. @return bool si cambió algo */
    public static function marcar(int $sesionId, int $usuarioId, string $metodo, bool $presente = true, ?int $minutos = null): bool
    {
        $ya = (bool) Database::valor('SELECT 1 FROM gru_asistencias WHERE sesion_id = ? AND usuario_id = ?', [$sesionId, $usuarioId]);
        if ($ya === $presente) {
            return false;
        }
        $presente
            ? Database::ejecutar('INSERT IGNORE INTO gru_asistencias (sesion_id, usuario_id, metodo, minutos, registrado_por) VALUES (?, ?, ?, ?, ?)', [$sesionId, $usuarioId, $metodo, $minutos, Auth::id()])
            : Database::ejecutar('DELETE FROM gru_asistencias WHERE sesion_id = ? AND usuario_id = ?', [$sesionId, $usuarioId]);
        return true;
    }

    /** Pase de lista a mano: deja como presentes solo a los indicados. */
    public static function lista(array $g, int $sesionId, array $presentes): void
    {
        $presentes = array_map('intval', $presentes);
        foreach (Grupos::alumnos((int) $g['id']) as $a) {
            self::marcar($sesionId, (int) $a['usuario_id'], 'manual', in_array((int) $a['usuario_id'], $presentes, true));
        }
    }

    /** Lectura del QR en una sesión. @return array{ok:bool,nuevo:bool,mensaje:string,nombre:string} */
    public static function escanear(array $g, array $sesion, string $codigo): array
    {
        $codigo = Grupos::limpiarCodigo($codigo);
        $q = strlen($codigo) === self::LARGO_QR ? Database::una('SELECT q.usuario_id, q.periodo, u.nombre FROM gru_qr q JOIN usuarios u ON u.id = q.usuario_id WHERE q.codigo = ?', [$codigo]) : null;
        $no = static fn(string $m, string $n = ''): array => ['ok' => false, 'nuevo' => false, 'mensaje' => $m, 'nombre' => $n];
        if (!$q) {
            return $no('Ese código no es de un alumno de Traza FI.');
        }
        // El nombre solo se muestra si la persona es del grupo.
        if (!Grupos::esDelGrupo((int) $g['id'], (int) $q['usuario_id'])) {
            return $no('Ese alumno no está en este grupo. Pídele que se una con el código ' . $g['codigo'] . '.');
        }
        if ($q['periodo'] !== $g['periodo']) {
            return $no('El QR es del semestre ' . $q['periodo'] . ' y el grupo es de ' . $g['periodo'] . '. Debe imprimir el nuevo.', (string) $q['nombre']);
        }
        $nuevo = self::marcar((int) $sesion['id'], (int) $q['usuario_id'], 'qr');
        return ['ok' => true, 'nuevo' => $nuevo, 'mensaje' => $nuevo ? 'Asistencia registrada' : 'Ya estaba registrada', 'nombre' => (string) $q['nombre'], 'usuario_id' => (int) $q['usuario_id']];
    }

    // ------------------------------------------------------------------ Teams

    /**
     * Cruza el reporte con los alumnos aceptados, solo por correo (nunca por nombre).
     * @return array{presentes:array,insuficientes:array,ajenos:array,ausentes:array} filas con usuario_id?, nombre y segundos
     */
    public static function cruzarTeams(array $g, array $reporte): array
    {
        $porCorreo = [];
        $alumnos = [];
        foreach (Grupos::alumnos((int) $g['id']) as $a) {
            $alumnos[(int) $a['usuario_id']] = (string) $a['nombre'];
            foreach (self::equivalentes((string) $a['email']) as $c) {
                $porCorreo[$c] = (int) $a['usuario_id'];
            }
        }
        $segundos = [];
        $ajenos = [];
        foreach ($reporte['personas'] as $p) {
            if ($p['organiza'] || in_array(strtolower((string) $g['profesor_email']), $p['correos'], true)) {
                continue;
            }
            $id = null;
            foreach ($p['correos'] as $c) {
                foreach (self::equivalentes($c) as $x) {
                    $id ??= $porCorreo[$x] ?? null;
                }
            }
            if ($id === null) {
                $ajenos[] = ['nombre' => $p['nombre'], 'correo' => $p['correos'][0] ?? '', 'segundos' => $p['segundos']];
            } else {
                $segundos[$id] = ($segundos[$id] ?? 0) + $p['segundos'];
            }
        }
        $r = ['presentes' => [], 'insuficientes' => [], 'ajenos' => $ajenos, 'ausentes' => []];
        foreach ($alumnos as $id => $nombre) {
            $s = $segundos[$id] ?? null;
            $r[$s === null ? 'ausentes' : ($s >= $reporte['minimo'] ? 'presentes' : 'insuficientes')][] = ['usuario_id' => $id, 'nombre' => $nombre, 'segundos' => (int) $s];
        }
        return $r;
    }

    /** El mismo usuario institucional con cualquiera de sus dos dominios. @return string[] */
    private static function equivalentes(string $correo): array
    {
        $correo = strtolower(trim($correo));
        [$u, $d] = array_pad(explode('@', $correo, 2), 2, '');
        return in_array($d, ['uaemex.mx', 'alumno.uaemex.mx'], true) ? [$u . '@uaemex.mx', $u . '@alumno.uaemex.mx'] : [$correo];
    }

    public static function importarTeams(array $g, array $reporte, string $huella, string $fecha, string $hora): int
    {
        [$fecha, $hora] = self::validarMomento($fecha, $hora);
        if (Database::valor('SELECT 1 FROM gru_sesiones WHERE grupo_id = ? AND huella = ?', [$g['id'], $huella])) {
            throw new InvalidArgumentException('Ese reporte ya se había importado en este grupo.');
        }
        $cruce = self::cruzarTeams($g, $reporte);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = Database::ejecutar("INSERT INTO gru_sesiones (grupo_id, fecha, hora, modalidad, tema, huella, creado_por) VALUES (?, ?, ?, 'teams', ?, ?, ?)",
                [$g['id'], $fecha, $hora, mb_substr((string) $reporte['titulo'], 0, 160), $huella, Auth::id()]);
            foreach ($cruce['presentes'] as $p) {
                self::marcar($id, $p['usuario_id'], 'teams', true, min(65535, intdiv($p['segundos'], 60)));
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $id;
    }

    // ------------------------------------------------------------------ porcentajes

    /** Sesiones del grupo con cuántos asistieron. */
    public static function sesiones(int $grupoId): array
    {
        return Database::todas('SELECT s.*, (SELECT COUNT(*) FROM gru_asistencias a WHERE a.sesion_id = s.id) AS presentes FROM gru_sesiones s WHERE s.grupo_id = ? ORDER BY s.fecha DESC, s.hora DESC, s.id DESC', [$grupoId]);
    }

    /**
     * Cuenta por alumno en un grupo. @return array<int,array{presentes:int,justificadas:int,faltas:int,total:int,porcentaje:?float}>
     */
    public static function cuentas(int $grupoId, ?int $soloUsuario = null): array
    {
        $filtro = $soloUsuario !== null ? ' AND al.usuario_id = ' . (int) $soloUsuario : '';
        $r = [];
        foreach (Database::todas(
            "SELECT al.usuario_id, COUNT(s.id) AS total, COUNT(a.usuario_id) AS presentes,
                    COALESCE(SUM(s.id IS NOT NULL AND a.usuario_id IS NULL AND EXISTS (SELECT 1 FROM gru_justificantes j WHERE j.alumno_id = al.usuario_id AND s.fecha BETWEEN j.inicio AND j.fin AND " . self::JUS_VALIDO . ")), 0) AS justificadas
               FROM gru_alumnos al
               LEFT JOIN gru_sesiones s ON s.grupo_id = al.grupo_id
               LEFT JOIN gru_asistencias a ON a.sesion_id = s.id AND a.usuario_id = al.usuario_id
              WHERE al.grupo_id = ? AND al.estado = 'aceptado'" . $filtro . ' GROUP BY al.usuario_id', [$grupoId]) as $f) {
            [$t, $p, $j] = [(int) $f['total'], (int) $f['presentes'], (int) $f['justificadas']];
            // Se trunca a un decimal: 79.96 % no debe leerse como 80 %.
            $r[(int) $f['usuario_id']] = ['presentes' => $p, 'justificadas' => $j, 'faltas' => $t - $p - $j, 'total' => $t, 'porcentaje' => $t > 0 ? floor(($p + $j) * 1000 / $t) / 10 : null];
        }
        return $r;
    }

    /** Alumnos con un justificante válido en esa fecha. @return array<int,int> usuario => id del justificante */
    public static function justificadosEl(int $grupoId, string $fecha): array
    {
        return array_column(Database::todas("SELECT j.alumno_id, MAX(j.id) AS id FROM gru_justificantes j JOIN gru_alumnos al ON al.usuario_id = j.alumno_id AND al.grupo_id = ? AND al.estado = 'aceptado'
            WHERE ? BETWEEN j.inicio AND j.fin AND " . self::JUS_VALIDO . ' GROUP BY j.alumno_id', [$grupoId, $fecha]), 'id', 'alumno_id');
    }

    /** Sesiones de un alumno en un grupo, con su estado: asistencia, justificada o falta. */
    public static function detalle(int $grupoId, int $usuarioId): array
    {
        return Database::todas(
            "SELECT s.fecha, s.hora, s.tema, s.modalidad, CASE WHEN a.usuario_id IS NOT NULL THEN 'asistencia'
                    WHEN EXISTS (SELECT 1 FROM gru_justificantes j WHERE j.alumno_id = ? AND s.fecha BETWEEN j.inicio AND j.fin AND " . self::JUS_VALIDO . ") THEN 'justificada' ELSE 'falta' END AS estado
               FROM gru_sesiones s LEFT JOIN gru_asistencias a ON a.sesion_id = s.id AND a.usuario_id = ?
              WHERE s.grupo_id = ? ORDER BY s.fecha DESC, s.hora DESC", [$usuarioId, $usuarioId, $grupoId]);
    }

    public static function tiempo(int $s): string
    {
        return ($s >= 3600 ? intdiv($s, 3600) . ' h ' : '') . intdiv($s % 3600, 60) . ' min';
    }
}

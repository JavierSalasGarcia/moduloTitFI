<?php
declare(strict_types=1);

namespace App\Modules\Planes;

use App\Core\AccessControl;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\PadronAlumnos;
use App\Core\Profesores;

/**
 * Qué planes ve cada quien (docs/PLANES_DE_ESTUDIO.md): profesores, coordinaciones, personal y administración, todos; el alumno, solo
 * aquel en el que está inscrito según el padrón de SICDE, y para eso necesita su número de cuenta validado.
 */
final class Acceso
{
    /**
     * estado: 'todo', 'propio' (con `plan`), 'sin_plan' (inscrito en algo sin plan publicado, p. ej. posgrado), 'en_revision' (su número),
     * 'sin_cuenta', 'sin_correo' (aún no verifica su correo) o 'profesor_pendiente'.
     * @return array{estado:string,plan:?array}
     */
    public static function deSesion(): array
    {
        $r = static fn(string $estado, ?array $plan = null): array => ['estado' => $estado, 'plan' => $plan];
        if (Auth::rol() !== 'alumno' || Auth::tieneRol('admin', 'titular', 'operativo', 'coordinador', 'profesor', 'bibliotecario')) {
            return $r('todo');
        }
        $id = (int) Auth::id();
        $c = PadronAlumnos::deUsuario($id);
        if (($c['estado'] ?? '') === 'validada') {
            $plan = self::planDeCuenta((string) $c['cuenta']);
            return $r($plan ? 'propio' : 'sin_plan', $plan);
        }
        if (AccessControl::pending()) {
            return $r('sin_correo');
        }
        if (($c['estado'] ?? '') === 'pendiente') {
            return $r('en_revision');
        }
        $correo = (string) (Auth::usuario()['email'] ?? '');
        if (!Identidad::esCorreoDeAlumno($correo) && (Profesores::declaracion($id)['estado'] ?? '') === 'pendiente') {
            return $r('profesor_pendiente');
        }
        return $r('sin_cuenta');
    }

    /** Plan del sitio que corresponde al registro vigente más reciente del padrón; null si su programa no tiene plan publicado. */
    public static function planDeCuenta(string $cuenta): ?array
    {
        $f = PadronAlumnos::porCuenta($cuenta)[0] ?? null;
        if (!$f) {
            return null;
        }
        // Los programas de movilidad estudiantil PME<carrera> del padrón (PMEICI, PMEIME…) llevan las asignaturas del plan anterior de esa carrera.
        if (preg_match('/^PME([A-Z]+)$/', (string) $f['programa_sicde'], $m)) {
            $programa = Database::valor('SELECT id FROM programas WHERE siglas = ?', [$m[1]]);
            return $programa ? self::plan((int) $programa, false) : null;
        }
        if (empty($f['programa_id'])) {
            return null;
        }
        // SICDE y el sitio nombran distinto los planes (F3 ↔ 2004): se corresponden por antigüedad. El más reciente del padrón en esa
        // carrera es el vigente del sitio; cualquier otro es el anterior.
        $anio = static fn(string $plan): int => (int) preg_replace('/\D+/', '', $plan);
        $ultimo = max(array_map($anio, array_column(Database::todas('SELECT DISTINCT plan FROM alumnos_padron WHERE programa_sicde = ?', [$f['programa_sicde']]), 'plan')) ?: [0]);
        $vigente = $anio((string) $f['plan']) === $ultimo;
        return self::plan((int) $f['programa_id'], $vigente);
    }

    /** Plan vigente de una carrera o, si $vigente es falso, el anterior más reciente. */
    private static function plan(int $programaId, bool $vigente): ?array
    {
        foreach (Planes::planesDeCarrera($programaId) as $p) {
            if (((int) $p['vigente'] === 1) === $vigente) {
                return $p;
            }
        }
        return null;
    }
}

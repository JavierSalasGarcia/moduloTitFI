<?php
declare(strict_types=1);

namespace App\Modules\Puestos;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\BuscadorPersonas;
use App\Core\Controller;
use App\Core\Database;
use DateTimeImmutable;
use Throwable;

/**
 * Registro de puestos de las dependencias (docs/PUESTOS.md). Solo administración.
 * Escribe en departamento_responsables, que ya leen Autoridades, Firmantes, el perfil y el grafo de la persona;
 * por ahora no concede permisos por sí mismo.
 */
final class PuestosController extends Controller
{
    /** Puestos que se registran, en el orden en que se ofrecen. */
    public const CARGOS = [
        'titular' => 'Titular',
        'asistente' => 'Asistente',
        'jefe' => 'Jefatura',
        'coordinador' => 'Coordinación',
        'encargado' => 'Encargo',
        'secretario' => 'Secretaría',
    ];
    /** De estos puestos hay uno solo a la vez: al asignarlo se cierra el anterior (relevo). */
    private const UNICOS = ['titular', 'jefe', 'coordinador', 'encargado', 'secretario'];

    public function index(): void
    {
        $vigencia = 'r.activo = 1 AND r.fecha_inicio <= CURDATE() AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE())';
        $deptos = Database::todas('SELECT d.id, d.clave, d.nombre, d.correo_puesto FROM departamentos d WHERE ' . \App\Modules\Directorio\DirectorioController::OCULTAS . ' ORDER BY d.nombre');
        $vigentes = [];
        foreach (Database::todas(
            "SELECT r.id, r.departamento_id, r.cargo, r.fecha_inicio, u.nombre, u.email
               FROM departamento_responsables r JOIN usuarios u ON u.id = r.usuario_id
              WHERE $vigencia ORDER BY FIELD(r.cargo, 'titular','asistente','jefe','coordinador','encargado','secretario'), u.nombre"
        ) as $f) {
            $vigentes[(int) $f['departamento_id']][] = $f;
        }
        $historial = [];
        foreach (Database::todas('SELECT departamento_id, COUNT(*) n FROM departamento_responsables r WHERE NOT (' . $vigencia . ') GROUP BY departamento_id') as $f) {
            $historial[(int) $f['departamento_id']] = (int) $f['n'];
        }
        // Lo que hoy dicen las cuentas («Titular» o «Asistente» en Usuarios): ayuda a ver qué falta registrar.
        $marcadas = [];
        foreach (Database::todas(
            "SELECT x.departamento_id, x.cargo, u.nombre, u.email FROM (
                SELECT id AS usuario_id, departamento_id, cargo FROM usuarios WHERE cargo IS NOT NULL AND departamento_id IS NOT NULL
                UNION SELECT usuario_id, departamento_id, cargo FROM usuario_roles WHERE cargo IS NOT NULL AND departamento_id IS NOT NULL) x
             JOIN usuarios u ON u.id = x.usuario_id AND u.activo = 1 ORDER BY u.nombre"
        ) as $f) {
            $marcadas[(int) $f['departamento_id']][] = $f;
        }
        $this->vista('index', [
            'titulo' => 'Puestos y relevos',
            'deptos' => array_values(array_filter($deptos, static fn(array $d): bool => !str_starts_with((string) $d['clave'], 'titular_de_')
                || isset($vigentes[(int) $d['id']]) || isset($marcadas[(int) $d['id']]))),
            'vigentes' => $vigentes,
            'historial' => $historial,
            'marcadas' => $marcadas,
            'pendientes' => Pendientes::porDependencia(),
            'cargos' => self::CARGOS,
        ]);
    }

    public function personas(): never
    {
        BuscadorPersonas::responder();
    }

    /** Vista previa del relevo: quién sale y qué deja pendiente a su nombre en la dependencia. */
    public function previa(): never
    {
        $depto = (int) ($_GET['departamento_id'] ?? 0);
        $cargo = (string) ($_GET['cargo'] ?? '');
        $salen = [];
        $pendientes = [];
        if ($depto > 0 && in_array($cargo, self::UNICOS, true)) {
            $salen = Database::todas(
                "SELECT r.usuario_id AS id, u.nombre FROM departamento_responsables r JOIN usuarios u ON u.id = r.usuario_id
                  WHERE r.departamento_id = ? AND r.cargo = ? AND r.activo = 1 AND r.fecha_inicio <= CURDATE() AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE())",
                [$depto, $cargo]
            );
            foreach ($salen as $s) {
                $pendientes[(int) $s['id']] = Relevo::pendientes($depto, (int) $s['id']);
            }
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['salen' => $salen, 'pendientes' => $pendientes], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function asignar(): void
    {
        $depto = (int) $this->post('departamento_id');
        $usuario = (int) $this->post('usuario_id');
        $cargo = $this->post('cargo');
        $inicio = $this->fecha($this->post('fecha_inicio', date('Y-m-d')));
        $persona = Database::una("SELECT id, nombre FROM usuarios WHERE id = ? AND activo = 1 AND rol <> 'alumno' AND COALESCE(egresado_externo, 0) = 0", [$usuario]);
        $nombreDepto = (string) Database::valor('SELECT nombre FROM departamentos WHERE id = ?', [$depto]);
        if ($nombreDepto === '' || !$persona || !isset(self::CARGOS[$cargo]) || !$inicio || $inicio < '2000-01-01' || $inicio > date('Y-m-d', strtotime('+90 days'))) {
            flash('error', 'Elige la dependencia, una persona con cuenta activa, el puesto y una fecha válida.');
            redirigir('ajustes/puestos');
        }
        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();
            $ya = Database::valor(
                'SELECT id FROM departamento_responsables WHERE departamento_id = ? AND usuario_id = ? AND cargo = ? AND activo = 1 AND (fecha_fin IS NULL OR fecha_fin >= CURDATE()) LIMIT 1',
                [$depto, $usuario, $cargo]
            );
            if ($ya) {
                $pdo->rollBack();
                flash('error', $persona['nombre'] . ' ya ocupa ese puesto.');
                redirigir('ajustes/puestos');
            }
            $cerrados = 0;
            $traspaso = [];
            if (in_array($cargo, self::UNICOS, true)) {
                $salen = Database::todas(
                    'SELECT DISTINCT usuario_id FROM departamento_responsables WHERE departamento_id = ? AND cargo = ? AND activo = 1 AND usuario_id <> ?',
                    [$depto, $cargo, $usuario]
                );
                $claves = array_values(array_intersect(array_keys(Relevo::FUENTES), array_map('strval', (array) ($_POST['traspasar'] ?? []))));
                foreach ($salen as $s) {
                    foreach (Relevo::traspasar($depto, (int) $s['usuario_id'], $usuario, $claves) as $k => $n) {
                        $traspaso[$k] = ($traspaso[$k] ?? 0) + $n;
                    }
                }
                $cierre = $pdo->prepare(
                    'UPDATE departamento_responsables SET activo = 0, fecha_fin = GREATEST(fecha_inicio, DATE_SUB(?, INTERVAL 1 DAY))
                      WHERE departamento_id = ? AND cargo = ? AND activo = 1 AND usuario_id <> ?'
                );
                $cierre->execute([$inicio, $depto, $cargo, $usuario]);
                $cerrados = $cierre->rowCount();
            }
            Database::ejecutar('INSERT INTO departamento_responsables (departamento_id, usuario_id, cargo, fecha_inicio) VALUES (?, ?, ?, ?)', [$depto, $usuario, $cargo, $inicio]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Puestos asignar: ' . $e->getMessage());
            flash('error', 'No fue posible guardar el puesto. Revisa que no esté ya registrado con esa fecha.');
            redirigir('ajustes/puestos');
        }
        Audit::record('puestos::asignar', 'correcto', "Dependencia $depto, cuenta $usuario, puesto $cargo desde $inicio" . ($cerrados ? ', relevo' : '') . ($traspaso ? ', traspaso ' . json_encode($traspaso) : ''));
        flash('exito', $persona['nombre'] . ' queda como ' . mb_strtolower(self::CARGOS[$cargo]) . ' de ' . $nombreDepto . '.' . ($cerrados ? ' Se cerró el nombramiento anterior y se conserva su historial.' : ''));
        redirigir('ajustes/puestos');
    }

    /** Anota un puesto para quien aún no tiene cuenta: se liga solo cuando verifique ese correo. */
    public function pendiente(): void
    {
        $depto = (int) $this->post('departamento_id');
        $cargo = $this->post('cargo');
        $correo = mb_strtolower(trim($this->post('correo')));
        $inicio = $this->fecha($this->post('fecha_inicio', date('Y-m-d')));
        $nombreDepto = (string) Database::valor('SELECT nombre FROM departamentos WHERE id = ?', [$depto]);
        if ($nombreDepto === '' || !isset(self::CARGOS[$cargo]) || !$inicio || $inicio < '2000-01-01' || $inicio > date('Y-m-d', strtotime('+90 days'))
            || mb_strlen($correo) > 160 || !preg_match('/^[a-z0-9._-]+@([a-z0-9-]+\.)*uaemex\.mx$/', $correo)) {
            flash('error', 'Elige la dependencia, el puesto, una fecha válida y un correo institucional (termina en uaemex.mx).');
            redirigir('ajustes/puestos');
        }
        $cuenta = Database::una("SELECT id, nombre FROM usuarios WHERE email = ? AND activo = 1", [$correo]);
        if ($cuenta) {
            flash('error', 'Ese correo ya tiene cuenta (' . $cuenta['nombre'] . '): asígnale el puesto directamente con «Persona».');
            redirigir('ajustes/puestos');
        }
        Pendientes::anotar($depto, $cargo, $correo, $inicio, (int) Auth::id());
        Audit::record('puestos::anotar', 'correcto', "Dependencia $depto, puesto $cargo desde $inicio (a la espera del registro)");
        flash('exito', 'Anotado: el puesto de ' . mb_strtolower(self::CARGOS[$cargo]) . ' de ' . $nombreDepto . ' se ligará cuando esa persona se registre y verifique su correo.');
        redirigir('ajustes/puestos');
    }

    public function cancelarPendiente(string $id): void
    {
        if (Pendientes::cancelar((int) $id)) {
            Audit::record('puestos::anotar', 'correcto', 'Se retiró la anotación ' . (int) $id);
            flash('exito', 'Anotación retirada.');
        } else {
            flash('error', 'Esa anotación ya no está pendiente.');
        }
        redirigir('ajustes/puestos');
    }

    public function terminar(string $id): void
    {
        $r = Database::una('SELECT id, departamento_id, usuario_id, cargo FROM departamento_responsables WHERE id = ? AND activo = 1', [(int) $id]);
        if (!$r) {
            flash('error', 'Ese nombramiento ya no está vigente.');
            redirigir('ajustes/puestos');
        }
        Database::ejecutar('UPDATE departamento_responsables SET activo = 0, fecha_fin = GREATEST(fecha_inicio, CURDATE()) WHERE id = ?', [$r['id']]);
        Audit::record('puestos::terminar', 'correcto', 'Nombramiento ' . $r['id'] . ' (dependencia ' . $r['departamento_id'] . ', cuenta ' . $r['usuario_id'] . ', ' . $r['cargo'] . ')');
        flash('exito', 'Nombramiento terminado; se conserva su historial.');
        redirigir('ajustes/puestos');
    }

    public function correo(string $id): void
    {
        $depto = (int) $id;
        $correo = mb_strtolower($this->post('correo_puesto'));
        if (!Database::valor('SELECT 1 FROM departamentos WHERE id = ?', [$depto])
            || ($correo !== '' && (mb_strlen($correo) > 120 || !preg_match('/^[a-z0-9._-]+@([a-z0-9-]+\.)*uaemex\.mx$/', $correo)))) {
            flash('error', 'Escribe un correo institucional válido (termina en uaemex.mx) o déjalo vacío.');
            redirigir('ajustes/puestos');
        }
        Database::ejecutar('UPDATE departamentos SET correo_puesto = ? WHERE id = ?', [$correo === '' ? null : $correo, $depto]);
        Audit::record('puestos::correo', 'correcto', "Dependencia $depto");
        flash('exito', 'Correo del puesto guardado.');
        redirigir('ajustes/puestos');
    }

    private function fecha(string $texto): ?string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
        return $d && $d->format('Y-m-d') === $texto ? $texto : null;
    }
}

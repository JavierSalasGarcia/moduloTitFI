<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Auth;
use App\Core\BuscadorPersonas;
use App\Core\Database;
use App\Core\Persona;
use App\Modules\Titulacion\Services\Autoridades;
use Throwable;

/**
 * Estructura: quién encabeza (encargado, uno por licenciatura) y quiénes integran la comisión que revisa los protocolos de cada
 * licenciatura (solo administración). Las personas se eligen con SelectorPersonas: deben tener cuenta activa; la comisión las
 * reconoce por su correo.
 */
final class EstructuraController extends TitulacionBase
{
    private function admin(): void
    {
        if (!Auth::tieneRol('admin')) {
            $this->prohibido('Estructura de titulación');
        }
        $this->privado();
    }

    public function index(): void
    {
        $this->admin();
        $por = [];
        foreach (RevisionRepository::todosLosMiembros() as $m) {
            $por[$m['carrera']][] = $m;
        }
        $cuentas = [];
        $correos = array_values(array_unique(array_map(static fn(array $m): string => strtolower((string) $m['email']), RevisionRepository::todosLosMiembros())));
        if ($correos) {
            foreach (Database::todas('SELECT id, email FROM usuarios WHERE email IN (' . implode(',', array_fill(0, count($correos), '?')) . ')', $correos) as $f) {
                $cuentas[strtolower((string) $f['email'])] = (int) $f['id'];
            }
        }
        $coordinadores = [];
        foreach (array_keys(Catalogo::carreras()) as $clave) {
            $coordinadores[$clave] = Autoridades::coordinadorDocencia($clave);
        }
        $this->vista('estructura', [
            'titulo' => 'Titulación · Estructura de comisiones',
            'carreras' => Catalogo::carreras(),
            'miembros' => $por,
            'cuentas' => $cuentas,
            'coordinadores' => $coordinadores,
            'dias' => (int) \ajuste('titulacion_dias_revision', '7'),
        ]);
    }

    public function personas(): never
    {
        $this->admin();
        BuscadorPersonas::responder();
    }

    /** @return array{id:int,nombre:string,email:string}|null cuenta activa que no es de alumnado */
    private function cuenta(mixed $id): ?array
    {
        $f = ctype_digit((string) $id) ? Database::una("SELECT id, nombre, grado, genero, email FROM usuarios WHERE id = ? AND activo = 1 AND rol <> 'alumno' AND COALESCE(egresado_externo, 0) = 0", [(int) $id]) : null;
        return $f ? ['id' => (int) $f['id'], 'nombre' => mb_substr(Persona::tratamiento($f), 0, 160), 'email' => strtolower((string) $f['email'])] : null;
    }

    private function carreraPost(): string
    {
        $carrera = $this->post('carrera');
        if (!isset(Catalogo::carreras()[$carrera])) {
            flash('error', 'Elige una licenciatura válida.');
            redirigir('titulacion/estructura');
        }
        return $carrera;
    }

    private function guardarMiembro(string $carrera, array $c, string $rol): void
    {
        Database::ejecutar(
            'INSERT INTO tit_comision_miembros (carrera, nombre, email, rol, creado_por) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), rol = VALUES(rol), activo = 1',
            [$carrera, $c['nombre'], $c['email'], $rol, Auth::id()]
        );
    }

    /** Una sola persona encabeza la comisión de cada licenciatura: quien lo era pasa a integrante. Sin persona, la comisión queda sin encargado. */
    public function encargado(): void
    {
        $this->admin();
        $carrera = $this->carreraPost();
        $elegida = $this->post('encargado');
        $c = $elegida === '' ? null : $this->cuenta($elegida);
        if ($elegida !== '' && !$c) {
            flash('error', 'Elige a una persona con cuenta activa.');
            redirigir('titulacion/estructura#c-' . $carrera);
        }
        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare("UPDATE tit_comision_miembros SET rol = 'miembro' WHERE carrera = ? AND rol = 'encargado' AND email <> ?");
            $s->execute([$carrera, $c['email'] ?? '']);
            if ($c) {
                $this->guardarMiembro($carrera, $c, 'encargado');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Estructura encargado: ' . $e->getMessage());
            flash('error', 'No fue posible guardar al encargado.');
            redirigir('titulacion/estructura#c-' . $carrera);
        }
        Configuracion::bitacora(Auth::id(), 'estructura', ($c ? 'Encargado ' . $c['email'] : 'Sin encargado') . ' en comisión ' . $carrera);
        flash('exito', $c ? $c['nombre'] . ' queda como encargado de la comisión.' : 'La comisión quedó sin encargado: no podrá recibir protocolos.');
        redirigir('titulacion/estructura#c-' . $carrera);
    }

    /** Fija la lista de integrantes (sin el encargado): suma a quien falte y retira a quien se quitó del cuadro. */
    public function integrantes(): void
    {
        $this->admin();
        $carrera = $this->carreraPost();
        $cuentas = [];
        foreach (array_slice(array_unique(array_map('strval', (array) ($_POST['integrantes'] ?? []))), 0, 40) as $id) {
            if ($c = $this->cuenta($id)) {
                $cuentas[$c['email']] = $c;
            }
        }
        $pdo = Database::pdo();
        $altas = 0;
        $bajas = 0;
        try {
            $pdo->beginTransaction();
            $actuales = Database::todas("SELECT id, email, rol FROM tit_comision_miembros WHERE carrera = ? AND activo = 1", [$carrera]);
            $encargados = array_column(array_filter($actuales, static fn(array $m): bool => $m['rol'] === 'encargado'), 'email');
            foreach ($cuentas as $email => $c) {
                if (in_array($email, $encargados, true)) {
                    continue;   // el encargado ya integra la comisión
                }
                if (!array_filter($actuales, static fn(array $m): bool => strtolower((string) $m['email']) === $email)) {
                    $altas++;
                }
                $this->guardarMiembro($carrera, $c, 'miembro');
            }
            foreach ($actuales as $m) {
                if ($m['rol'] === 'miembro' && !isset($cuentas[strtolower((string) $m['email'])])) {
                    $this->retirar((int) $m['id']);
                    $bajas++;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Estructura integrantes: ' . $e->getMessage());
            flash('error', 'No fue posible guardar a los integrantes.');
            redirigir('titulacion/estructura#c-' . $carrera);
        }
        Configuracion::bitacora(Auth::id(), 'estructura', "Integrantes de la comisión $carrera: $altas alta(s), $bajas baja(s)");
        flash('exito', 'Integrantes guardados' . ($altas || $bajas ? " ($altas alta(s), $bajas baja(s))" : '') . '.');
        redirigir('titulacion/estructura#c-' . $carrera);
    }

    /** Quien ya tiene revisiones registradas se da de baja; quien no, se elimina. */
    private function retirar(int $id): void
    {
        if ((int) Database::valor('SELECT COUNT(*) FROM tit_revision_asignaciones WHERE miembro_id = ?', [$id]) > 0) {
            Database::ejecutar('UPDATE tit_comision_miembros SET activo = 0 WHERE id = ?', [$id]);
        } else {
            Database::ejecutar('DELETE FROM tit_comision_miembros WHERE id = ?', [$id]);
        }
    }
}

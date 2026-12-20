<?php
declare(strict_types=1);

namespace App\Modules\Padron;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\PadronAlumnos;
use App\Core\View;
use App\Modules\Padron\Services\Detalle;
use App\Modules\Profesores\Services\CargaRrhh;
use App\Modules\Reinscripciones\Services\Citas;
use App\Modules\Titulacion\Services\SubdireccionFirma;

/**
 * Padrón de alumnos (SICDE) y validación de registros: la Subdirección Académica carga el padrón cada semestre, revisa los
 * números de cuenta que no coincidieron con él y confirma a quien se registró como profesor (docs/PADRON_ALUMNOS.md).
 */
final class PadronController extends Controller
{
    /** Subdirector Académico (sin suplantación) o la administración. */
    public static function puedeValidar(): bool
    {
        if (isset($_SESSION['impersonador'])) {
            return false;
        }
        if (Auth::tieneRol('admin')) {
            return true;
        }
        try {
            return SubdireccionFirma::esSubdirector();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Números de cuenta por revisar, para «Pendientes». Los profesores ya los avisa el módulo Profesores. */
    public static function pendientes(): array
    {
        if (!self::puedeValidar()) {
            return [];
        }
        $n = count(PadronAlumnos::pendientesDeRevision());
        $r = $n ? [[
            'tipo' => 'Validar',
            'texto' => $n === 1 ? 'Un número de cuenta de alumno por validar' : "$n números de cuenta de alumnos por validar",
            'enlace' => 'padron/validar',
            'fecha' => null,
        ]] : [];
        $revisiones = Citas::porAtender();
        if ($revisiones) {
            $n = count($revisiones);
            $r[] = ['tipo' => 'Revisar datos', 'texto' => $n === 1 ? 'Un alumno pide corregir sus datos de reinscripción' : "$n alumnos piden corregir sus datos de reinscripción",
                'enlace' => 'padron/validar', 'fecha' => $revisiones[0]['creado_en']];
        }
        return $r;
    }

    private function autorizar(): void
    {
        if (!self::puedeValidar()) {
            Audit::record('padron::acceso', 'denegado');
            http_response_code(403);
            View::render('errores/403', ['titulo' => 'Acceso restringido']);
            exit;
        }
    }

    public function index(): void
    {
        $this->autorizar();
        $porPrograma = [];
        try {
            $porPrograma = Database::todas(
                "SELECT programa_sicde, plan, COUNT(*) AS total,
                        SUM(periodo_termino = '' AND periodo_baja = '' AND fecha_baja IS NULL) AS vigentes
                   FROM alumnos_padron GROUP BY programa_sicde, plan ORDER BY programa_sicde, plan"
            );
        } catch (\Throwable) {
        }
        $this->vista('index', [
            'titulo' => 'Padrón de alumnos',
            'ultima' => PadronAlumnos::ultimaCarga(),
            'porPrograma' => $porPrograma,
            'resultado' => $_SESSION['_padron_resultado'] ?? null,
        ]);
        unset($_SESSION['_padron_resultado']);
    }

    public function cargar(): void
    {
        $this->autorizar();
        $f = $_FILES['archivo'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) $f['size'] > 8 * 1024 * 1024
            || strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'csv') {
            flash('error', 'Sube el archivo CSV del padrón (máximo 8 MB).');
            redirigir('padron');
        }
        @set_time_limit(300);
        try {
            $_SESSION['_padron_resultado'] = PadronAlumnos::cargarCsv((string) file_get_contents((string) $f['tmp_name']), Auth::id());
            flash('exito', 'El padrón quedó actualizado.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('padron');
    }

    public function validar(): void
    {
        $this->autorizar();
        $profesores = [];
        try {
            $profesores = CargaRrhh::cuentasPorEnlazar();
        } catch (\Throwable $e) {
            error_log('Padrón, profesores por enlazar: ' . $e->getMessage());
        }
        header('Cache-Control: no-store, private');
        $this->vista('validar', [
            'titulo' => 'Validar registros',
            'alumnos' => array_map(Detalle::completar(...), PadronAlumnos::pendientesDeRevision()),
            'revisiones' => Citas::porAtender(),
            'programas' => Database::todas('SELECT id, siglas, nombre FROM programas ORDER BY nivel, nombre'),
            'profesores' => $profesores,
            'hayPadron' => PadronAlumnos::cargado(),
        ]);
    }

    public function resolverAlumno(): void
    {
        $this->autorizar();
        $aceptar = $this->post('decision') === 'aceptar';
        $motivo = $this->post('motivo');
        if ($this->post('decision') === 'pasar') {
            try {
                PadronAlumnos::pasarNumero((int) $this->post('usuario_id'), (int) Auth::id());
                flash('exito', 'El número de cuenta quedó validado en esta cuenta y se retiró de la otra.');
            } catch (\InvalidArgumentException $e) {
                flash('error', $e->getMessage());
            }
            redirigir('padron/validar');
        }
        if (!$aceptar && $motivo === '') {
            flash('error', 'Escribe el motivo del rechazo: el alumno lo verá en su perfil.');
            redirigir('padron/validar');
        }
        try {
            PadronAlumnos::resolver((int) $this->post('usuario_id'), $aceptar, (int) Auth::id(), $motivo);
            flash('exito', $aceptar ? 'El número de cuenta quedó validado.' : 'El número de cuenta quedó rechazado.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('padron/validar');
    }

    /** Corrige nombre, correo y, en alumnos, número de cuenta de un registro por validar; luego se vuelve a comparar con el padrón. */
    public function corregir(): void
    {
        $this->autorizar();
        $id = (int) $this->post('usuario_id');
        // Solo los registros que aparecen en «Validar registros»; el número de cuenta, solo en los de alumnos.
        $pideRevision = in_array($id, array_map('intval', array_column(Citas::porAtender(), 'usuario_id')), true);
        $esAlumno = $pideRevision || in_array($id, array_map('intval', array_column(PadronAlumnos::pendientesDeRevision(), 'usuario_id')), true);
        if (!$esAlumno && !in_array($id, array_map('intval', array_column(CargaRrhh::cuentasPorEnlazar(), 'id')), true)) {
            flash('error', 'Ese registro ya no está por validar.');
            redirigir('padron/validar');
        }
        try {
            $estado = PadronAlumnos::corregirRegistro($id, $this->post('nombre'), $this->post('email'), $esAlumno ? $this->post('cuenta') : '',
                $pideRevision ? (int) $this->post('programa_id') : 0);
            flash('exito', $estado === 'validada' ? 'Datos corregidos: el número de cuenta coincidió con el padrón y quedó validado.' : ($estado === 'pendiente' ? 'Datos guardados, pero el caso sigue en revisión: mira el motivo.' : 'Datos corregidos.'));
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('padron/validar');
    }

    /** Marca como atendida la revisión de datos que pidió un alumno y le avisa. */
    public function atenderRevision(): void
    {
        $this->autorizar();
        try {
            Citas::atender((int) $this->post('id'), $this->post('respuesta'), (int) Auth::id());
            flash('exito', 'La solicitud quedó atendida y se avisó al alumno.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('padron/validar');
    }

    public function enlazarProfesor(): void
    {
        $this->autorizar();
        try {
            CargaRrhh::enlazar((int) $this->post('usuario_id'), (int) $this->post('profesor_id'));
            Audit::record('profesores::enlazar', 'correcto', 'Cuenta ' . (int) $this->post('usuario_id') . ' · profesor ' . (int) $this->post('profesor_id'));
            flash('exito', 'La cuenta quedó confirmada como profesor del directorio.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('padron/validar');
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Grupos;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\BuscadorPersonas;
use App\Core\Database;
use App\Modules\Grupos\Services\Acuerdos;
use App\Modules\Grupos\Services\Asistencias;
use App\Modules\Grupos\Services\Grupos;
use App\Modules\Grupos\Services\Justificantes;
use App\Modules\Profesores\Services\CargaRrhh;

/** «Documentos → Acuerdos de Evaluación»: grupos del profesor, carga por lote, alumnos y acuerdo (docs/ACUERDOS_DE_EVALUACION.md). */
final class GruposController extends Base
{
    private function personal(): void
    {
        if (!Grupos::esPersonal()) {
            $this->noEncontrado();
        }
    }

    private function administra(): void
    {
        if (!Grupos::administra()) {
            $this->noEncontrado();
        }
    }

    private function grupo(string $id): array
    {
        return Grupos::propio((int) $id) ?? $this->noEncontrado();
    }

    public function index(): void
    {
        $this->personal();
        $todos = Grupos::administra() && ($_GET['ver'] ?? '') === 'todos';
        $periodos = Grupos::periodos();
        $periodo = in_array($_GET['periodo'] ?? '', $periodos, true) ? (string) $_GET['periodo'] : '';
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
        $this->vista('index', ['titulo' => 'Acuerdos de Evaluación', 'todos' => $todos, 'administra' => Grupos::administra(), 'periodos' => $periodos, 'periodo' => $periodo, 'q' => $q,
            'grupos' => Grupos::lista($todos ? 0 : Auth::id(), $periodo, $todos ? $q : '')]);
    }

    public function nuevo(): void
    {
        $this->personal();
        $this->vista('grupo_nuevo', $this->enMisGrupos(['titulo' => 'Agregar grupo', 'asignaturas' => Grupos::asignaturasDePlanes(), 'periodos' => Grupos::periodosParaAlta(), 'profesor' => false,
            'accion' => 'acuerdos-evaluacion/nuevo', 'regreso' => 'herramientas/asistencias']));
    }

    /** El grupo siempre queda a nombre de la cuenta en sesión. Campos: asignatura, numero y periodo. */
    public function crear(): void
    {
        $this->personal();
        $id = $this->intentar(fn(): int => Grupos::crearDePlan(Auth::id(), (int) $this->post('asignatura'), (int) $this->post('numero'), $this->post('periodo')), 'acuerdos-evaluacion/nuevo');
        Audit::record('grupos::crear', 'correcto', 'Grupo #' . $id);
        flash('exito', 'Grupo agregado. Comparte su código con tus alumnos.');
        redirigir('herramientas/asistencias/' . $id);
    }

    /** Corregir los datos de un grupo: solo quien administra el catálogo; el profesor no escribe nombres de grupo. */
    public function editar(string $id): void
    {
        $this->administra();
        $g = $this->grupo($id);
        $this->vista('grupo_form', ['titulo' => 'Editar grupo', 'g' => $g, 'programas' => Grupos::programas(), 'periodos' => Grupos::periodos(), 'sugerido' => $g['periodo'], 'administra' => false]);
    }

    public function actualizar(string $id): void
    {
        $this->administra();
        $g = $this->grupo($id);
        $this->intentar(fn() => Grupos::editar($g, $_POST), 'acuerdos-evaluacion/' . $g['id'] . '/editar');
        Audit::record('grupos::editar', 'correcto', 'Grupo #' . $g['id']);
        flash('exito', 'Grupo actualizado.');
        redirigir('acuerdos-evaluacion/' . $g['id']);
    }

    /** El profesor (o la Subdirección) borra el grupo con todo lo que tiene; la pantalla lo advierte antes. */
    public function borrar(string $id): void
    {
        $g = $this->grupo($id);
        $c = Grupos::contenido((int) $g['id']);
        $this->intentar(fn() => Grupos::borrar($g), 'herramientas/asistencias/' . $g['id']);
        Audit::record('grupos::borrar', 'correcto', 'Grupo #' . $g['id'] . ' · ' . $g['materia'] . ' ' . $g['grupo'] . ' ' . $g['periodo'] . ' · ' . $c['alumnos'] . ' alumnos, ' . $c['sesiones'] . ' sesiones');
        flash('exito', 'El grupo «' . $g['materia'] . ', ' . $g['grupo'] . '» se borró con todo lo que tenía.');
        redirigir('herramientas/asistencias');
    }

    /** Archivar o reactivar; no borra nada. */
    public function archivar(string $id): void
    {
        $g = $this->grupo($id);
        $activo = $this->post('activo') === '1' ? 1 : 0;
        Database::ejecutar('UPDATE gru_grupos SET activo = ? WHERE id = ?', [$activo, $g['id']]);
        Audit::record('grupos::archivar', 'correcto', 'Grupo #' . $g['id'] . ($activo ? ' reactivado' : ' archivado'));
        flash('exito', $activo ? 'Grupo reactivado.' : 'Grupo archivado. Sus datos se conservan.');
        redirigir('acuerdos-evaluacion' . ($activo ? '/' . $g['id'] : ''));
    }

    /** Paso 1 del grupo: pasar asistencia, sesiones, alumnos, código para unirse y relación de asistencia. */
    public function ver(string $id): void
    {
        $this->pagina($id, 'alumnos', 'Asistencia y alumnos');
    }

    /** Paso 2 del grupo: el acuerdo publicado y quién lo ha firmado. */
    public function verAcuerdo(string $id): void
    {
        $this->pagina($id, 'acuerdo', 'Acuerdo de evaluación');
    }

    private function pagina(string $id, string $parte, string $titulo): void
    {
        $g = $this->grupo($id);
        header('Cache-Control: no-store, private');
        $this->vista('grupo', $this->enGrupo($g, ['titulo' => $titulo, 'parte' => $parte, 'g' => $g, 'alumnos' => Grupos::alumnos((int) $g['id']), 'pendientes' => Grupos::alumnos((int) $g['id'], 'pendiente'),
            'acuerdo' => Acuerdos::vigente((int) $g['id']), 'cuentas' => Asistencias::cuentas((int) $g['id']), 'sesiones' => Asistencias::sesiones((int) $g['id']), 'justificantes' => Justificantes::delGrupo($g),
            'riesgo' => \App\Modules\Grupos\Services\Riesgo::delGrupo($g), 'relacion' => \App\Modules\Grupos\Services\RelacionAsistencia::ultima($g),
            'enlace' => $this->enlaceUnirse($g), 'programa' => Grupos::programas()[$g['programa']]['nombre'] ?? $g['programa']]));
    }

    private function enlaceUnirse(array $g): string
    {
        return rtrim((string) \App\Core\App::config('app.url_publica', ''), '/') . url('acuerdos-evaluacion/unirse?codigo=' . $g['codigo']);
    }

    /** Página para proyectar o imprimir el código y el QR del grupo. */
    public function codigo(string $id): void
    {
        $g = $this->grupo($id);
        $this->vista('codigo', $this->enGrupo($g, ['titulo' => 'Código del grupo', 'g' => $g, 'enlace' => $this->enlaceUnirse($g)], [["acuerdos-evaluacion/{$g['id']}", 'Asistencia y alumnos']]));
    }

    public function abrir(string $id): void
    {
        $g = $this->grupo($id);
        $abierto = $this->post('abierto') === '1' ? 1 : 0;
        Database::ejecutar('UPDATE gru_grupos SET abierto = ? WHERE id = ?', [$abierto, $g['id']]);
        Audit::record('grupos::abrir', 'correcto', 'Grupo #' . $g['id'] . ($abierto ? ' abierto' : ' cerrado'));
        flash('exito', $abierto ? 'El grupo recibe solicitudes con su código.' : 'El grupo ya no recibe solicitudes.');
        redirigir('acuerdos-evaluacion/' . $g['id']);
    }

    /** Aceptar o rechazar a los marcados, o dar de baja a un alumno aceptado (rechazarlo). */
    public function resolver(string $id): void
    {
        $g = $this->grupo($id);
        $ids = (array) ($_POST['alumno'] ?? []);
        if (!$ids) {
            flash('error', 'Marca al menos un alumno.');
            redirigir('acuerdos-evaluacion/' . $g['id'] . '#alumnos');
        }
        $aceptar = $this->post('accion') === 'aceptar';
        $n = Grupos::resolver($g, $ids, $aceptar);
        Audit::record('grupos::resolver', 'correcto', 'Grupo #' . $g['id'] . ': ' . $n . ($aceptar ? ' aceptados' : ' rechazados'));
        flash('exito', $n . ($aceptar ? ($n === 1 ? ' alumno aceptado.' : ' alumnos aceptados.') : ($n === 1 ? ' alumno fuera del grupo.' : ' alumnos fuera del grupo.')));
        redirigir('acuerdos-evaluacion/' . $g['id'] . '#alumnos');
    }

    // ------------------------------------------------------------------ carga por lote (Subdirección Académica)

    public function cargar(): void
    {
        $this->administra();
        $errores = $_SESSION['grupos_errores'] ?? [];
        unset($_SESSION['grupos_errores']);
        $this->vista('cargar', ['titulo' => 'Cargar grupos', 'errores' => $errores, 'programas' => Grupos::programas(), 'sugerido' => Grupos::periodoSugerido()]);
    }

    public function plantilla(): void
    {
        $this->administra();
        $p = Grupos::periodoSugerido();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="plantilla_grupos.csv"');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");     // para que Excel lea bien los acentos
        fputcsv($f, Grupos::COLUMNAS, ',', '"', '');
        fputcsv($f, ['profesor.ejemplo@uaemex.mx', $p, 'ICO', 'LINC01', 'Programación Estructurada', 'CO-01', 'licenciatura'], ',', '"', '');
        fputcsv($f, ['profesor.ejemplo@uaemex.mx', $p, 'MCI', '', 'Métodos Numéricos', '01', 'posgrado'], ',', '"', '');
        fclose($f);
        exit;
    }

    public function importar(): void
    {
        $this->administra();
        $r = $this->intentar(function (): array {
            $a = $_FILES['archivo'] ?? null;
            $ext = strtolower(pathinfo((string) ($a['name'] ?? ''), PATHINFO_EXTENSION));
            if (!$a || $a['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($a['tmp_name']) || !in_array($ext, ['csv', 'xlsx'], true) || $a['size'] > 2097152) {
                throw new \InvalidArgumentException('Selecciona un archivo CSV o Excel de hasta 2 MB.');
            }
            return Grupos::importar(CargaRrhh::leer($a['tmp_name'], $a['name']));
        }, 'acuerdos-evaluacion/cargar');
        if ($r['errores']) {
            $_SESSION['grupos_errores'] = array_slice($r['errores'], 0, 60);
            flash('error', 'No se guardó ningún grupo: corrige el archivo y vuelve a subirlo.');
            redirigir('acuerdos-evaluacion/cargar');
        }
        Audit::record('grupos::importar', 'correcto', $r['nuevos'] . ' nuevos, ' . $r['existentes'] . ' ya existentes');
        flash('exito', $r['nuevos'] . ($r['nuevos'] === 1 ? ' grupo agregado' : ' grupos agregados') . ($r['existentes'] ? '; ' . $r['existentes'] . ($r['existentes'] === 1 ? ' ya existía.' : ' ya existían.') : '.'));
        redirigir('acuerdos-evaluacion?ver=todos');
    }

    public function personas(): void
    {
        $this->administra();
        BuscadorPersonas::responder(['profesor', 'titular', 'coordinador', 'operativo', 'admin']);
    }

    // ------------------------------------------------------------------ acuerdo

    public function acuerdo(string $id): void
    {
        $g = $this->grupo($id);
        $this->vista('acuerdo_form', $this->enGrupo($g, ['titulo' => 'Subir acuerdo de evaluación', 'g' => $g, 'acuerdo' => Acuerdos::vigente((int) $g['id']), 'nAlumnos' => count(Grupos::alumnos((int) $g['id'])), 'previo' => $_SESSION['acuerdo_previo'] ?? null], [["acuerdos-evaluacion/{$g['id']}/acuerdo/ver", 'Acuerdo de evaluación']]));
        unset($_SESSION['acuerdo_previo']);
    }

    public function guardarAcuerdo(string $id): void
    {
        $g = $this->grupo($id);
        $_SESSION['acuerdo_previo'] = array_intersect_key($_POST, array_flip(['modo', 'rubro', 'descripcion', 'valor', 'notas']));   // si algo falla no se pierde lo escrito
        $this->intentar(fn() => Acuerdos::guardar($g, $this->post('modo'), $_POST, $_FILES['archivo'] ?? null), 'acuerdos-evaluacion/' . $g['id'] . '/acuerdo');
        unset($_SESSION['acuerdo_previo']);
        Audit::record('grupos::acuerdo', 'correcto', 'Grupo #' . $g['id'] . ' · ' . $this->post('modo'));
        $a = Acuerdos::vigente((int) $g['id']);
        if (($a['solicitud_id'] ?? null) && (int) $g['profesor_id'] === Auth::id()) {
            flash('exito', 'Acuerdo enviado a firma. Tus alumnos ya recibieron el aviso y tienen 8 días. Falta tu firma: dibújala aquí.');
            redirigir('firmas/' . $a['solicitud_id']);
        }
        flash('exito', $this->post('modo') === 'libre' ? 'Acuerdo publicado para tus alumnos.' : 'Acuerdo enviado a firma del profesor y de sus alumnos. Tienen 8 días para firmarlo.');
        redirigir('acuerdos-evaluacion/' . $g['id'] . '/acuerdo/ver');
    }

    /** Archivo del acuerdo: el firmado hasta ahora, el que se subió o el que se armó. Lo ven el profesor y sus alumnos. */
    public function archivoAcuerdo(string $id): void
    {
        $g = Grupos::obtener((int) $id);
        if (!$g || (!Grupos::propio((int) $g['id']) && !Grupos::esDelGrupo((int) $g['id'], Auth::id()))) {
            $this->noEncontrado();
        }
        $a = Acuerdos::vigente((int) $g['id']);
        $ruta = $a['archivo'] ?? null;
        if ($a && $a['solicitud_id']) {
            $d = Database::una("SELECT archivo, archivo_firmado FROM firma_documentos WHERE solicitud_id = ? AND tipo = 'original' ORDER BY id LIMIT 1", [$a['solicitud_id']]);
            $ruta = $d ? ($d['archivo_firmado'] ?: $d['archivo']) : $ruta;
        }
        $ruta ? descargar_archivo((string) $ruta) : $this->noEncontrado();
    }

    // ------------------------------------------------------------------ alumno

    /** Página del código: el QR del grupo llega aquí. */
    public function unirse(): void
    {
        if (!Grupos::cursa()) {
            $this->noEncontrado();
        }
        $codigo = Grupos::limpiarCodigo((string) ($_GET['codigo'] ?? ''));
        $g = null;
        if ($codigo !== '') {
            if (AccessControl::limited('grupos_codigo:' . Auth::id(), 20, 600)) {
                flash('error', 'Demasiados intentos. Espera unos minutos.');
                redirigir('herramientas/mis-asistencias');
            }
            $g = Grupos::porCodigo($codigo);
        }
        $this->vista('unirse', $this->enMisAsistencias(['titulo' => 'Unirme a un grupo', 'codigo' => $codigo, 'g' => $g]));
    }

    public function pedirUnirse(): void
    {
        if (!Grupos::cursa()) {
            $this->noEncontrado();
        }
        AccessControl::exigirCorreoVerificado('unirte a un grupo');
        $this->intentar(function (): void {
            if (AccessControl::limited('grupos_unirse:' . Auth::id(), 20, 600)) {
                throw new \InvalidArgumentException('Demasiados intentos. Espera unos minutos.');
            }
            $g = Grupos::porCodigo($this->post('codigo')) ?? throw new \InvalidArgumentException('No hay ningún grupo con ese código. Revísalo con tu profesor.');
            flash('exito', Grupos::unirse($g, Auth::id()));
            Audit::record('grupos::unirse', 'correcto', 'Grupo #' . $g['id']);
        }, 'acuerdos-evaluacion/unirse');
        redirigir('herramientas/mis-asistencias');
    }

    /** Materia del alumno: acuerdo, rubros y sus asistencias. */
    public function materia(string $id): void
    {
        $g = Grupos::obtener((int) $id);
        if (!$g || !Grupos::esDelGrupo((int) $g['id'], Auth::id())) {
            $this->noEncontrado();
        }
        $a = Acuerdos::vigente((int) $g['id']);
        $mio = null;
        foreach ($a['firmantes'] ?? [] as $f) {
            $mio = (int) $f['usuario_id'] === Auth::id() ? $f : $mio;
        }
        $this->vista('materia', $this->enMisAsistencias(['titulo' => $g['materia'], 'g' => $g, 'acuerdo' => $a, 'mio' => $mio, 'cuenta' => Asistencias::cuentas((int) $g['id'], Auth::id())[Auth::id()] ?? null,
            'sesiones' => Asistencias::detalle((int) $g['id'], Auth::id())]));
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Grupos;

use App\Core\Audit;
use App\Modules\Grupos\Services\Clases;
use App\Modules\Grupos\Services\ClasesAdmin;
use App\Modules\Grupos\Services\Disponibilidad;
use App\Modules\Grupos\Services\Grupos;
use App\Modules\Grupos\Services\Riesgo;
use App\Modules\Profesores\Services\CargaRrhh;

/** Panel «Clases» de la Subdirección Académica y la administración (docs/MIS_CLASES.md). */
final class ClasesAdminController extends Base
{
    private function exigir(): void
    {
        if (!Grupos::administra()) {
            $this->noEncontrado();
        }
    }

    private function periodo(): string
    {
        $todos = ClasesAdmin::periodos();
        $p = (string) ($_GET['periodo'] ?? $_POST['periodo'] ?? '');
        return in_array($p, $todos, true) ? $p : \App\Core\CalendarioEscolar::vigente();
    }

    public function index(): void
    {
        $this->exigir();
        ClasesAdmin::vincularPorNombre();
        $periodo = $this->periodo();
        $grupos = ClasesAdmin::grupos($periodo);
        $programa = (string) ($_GET['programa'] ?? '');
        $materia = (string) ($_GET['materia'] ?? '');
        $delPrograma = $programa !== '' ? array_values(array_filter($grupos, static fn(array $g): bool => $g['programa'] === $programa)) : [];
        $deMateria = $materia !== '' ? array_values(array_filter($delPrograma, static fn(array $g): bool => $g['materia'] === $materia)) : [];
        $errores = $_SESSION['clases_errores'] ?? [];
        unset($_SESSION['clases_errores']);
        header('Cache-Control: no-store, private');
        $this->vista('clases_admin', ['titulo' => 'Clases', 'periodo' => $periodo, 'periodos' => ClasesAdmin::periodos(), 'ventana' => Disponibilidad::ventana(),
            'total' => ClasesAdmin::resumen($grupos, 'programa'), 'programa' => $delPrograma ? $programa : '', 'materia' => $deMateria ? $materia : '',
            'porMateria' => ClasesAdmin::resumen($delPrograma, 'materia'), 'detalle' => $deMateria, 'nGrupos' => count($grupos),
            'asignaturas' => ClasesAdmin::asignaturasConGrupo($periodo), 'examenes' => ClasesAdmin::examenes($periodo),
            'disponibilidades' => ClasesAdmin::disponibilidades(Disponibilidad::ventana()['periodo']), 'errores' => $errores, 'uso' => Riesgo::uso($periodo)]);
    }

    /** Abre o cierra el registro de disponibilidad de los profesores. */
    public function ventana(): void
    {
        $this->exigir();
        $this->intentar(fn() => Disponibilidad::fijarVentana(trim((string) $this->post('semestre')), (string) $this->post('desde'), (string) $this->post('hasta')), 'clases/administracion#disponibilidad');
        Audit::record('clases::ventana_disponibilidad', 'correcto', $this->post('semestre') . ': ' . $this->post('desde') . ' a ' . $this->post('hasta'));
        flash('exito', 'Periodo de disponibilidad guardado. Los profesores lo ven al final de «Mis grupos».');
        redirigir('clases/administracion#disponibilidad');
    }

    /** Captura a mano el examen de una asignatura: misma fecha y hora para todos sus grupos. */
    public function examen(): void
    {
        $this->exigir();
        $periodo = $this->periodo();
        $cambio = $this->intentar(fn() => Clases::fijarExamenAsignatura($periodo, (int) $this->post('asignatura_id'), (string) $this->post('tipo'), (string) $this->post('fecha'), (string) $this->post('hora'), (string) $this->post('salon')),
            'clases/administracion?periodo=' . $periodo . '#examenes');
        Audit::record('clases::examen_asignatura', 'correcto', $periodo . ' asignatura #' . (int) $this->post('asignatura_id') . ' ' . $this->post('tipo'));
        flash('exito', $cambio ? 'Examen guardado. Los alumnos y profesores de sus grupos ya recibieron el aviso en Traza.' : 'La fecha ya estaba así; no se envió ningún aviso.');
        redirigir('clases/administracion?periodo=' . $periodo . '#examenes');
    }

    public function plantillaExamenes(): void
    {
        $this->exigir();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="plantilla_examenes.csv"');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ClasesAdmin::COLUMNAS_EXAMENES, ',', '"', '');
        fputcsv($f, ['ICO', 'Álgebra lineal', 'ordinario', '08/06/2027', '09:00', 'A-12'], ',', '"', '');
        fputcsv($f, ['ICO', 'Álgebra lineal', 'extraordinario', '23/06/2027', '09:00', ''], ',', '"', '');
        fputcsv($f, ['ICO', 'Álgebra lineal', 'titulo', '06/07/2027', '09:00', ''], ',', '"', '');
        fclose($f);
        exit;
    }

    public function importarExamenes(): void
    {
        $this->exigir();
        $periodo = $this->periodo();
        $regreso = 'clases/administracion?periodo=' . $periodo . '#examenes';
        $r = $this->intentar(function () use ($periodo): array {
            $a = $_FILES['archivo'] ?? null;
            $ext = strtolower(pathinfo((string) ($a['name'] ?? ''), PATHINFO_EXTENSION));
            if (!$a || $a['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($a['tmp_name']) || !in_array($ext, ['csv', 'xlsx'], true) || $a['size'] > 2097152) {
                throw new \InvalidArgumentException('Selecciona un archivo CSV o Excel de hasta 2 MB.');
            }
            return ClasesAdmin::importarExamenes($periodo, CargaRrhh::leer($a['tmp_name'], $a['name']));
        }, $regreso);
        if ($r['errores']) {
            $_SESSION['clases_errores'] = array_slice($r['errores'], 0, 60);
            flash('error', 'No se guardó ningún examen: corrige el archivo y vuelve a subirlo.');
            redirigir($regreso);
        }
        Audit::record('clases::importar_examenes', 'correcto', $periodo . ': ' . $r['cambios'] . ' cambios, ' . $r['iguales'] . ' sin cambio');
        flash('exito', $r['cambios'] . ($r['cambios'] === 1 ? ' examen guardado y avisado' : ' exámenes guardados y avisados') . ($r['iguales'] ? '; ' . $r['iguales'] . ' ya estaban igual.' : '.'));
        redirigir($regreso);
    }

    /** Disponibilidad recibida, en una hoja para armar horarios. */
    public function exportarDisponibilidad(): void
    {
        $this->exigir();
        $periodo = $this->periodo();
        Audit::record('clases::exportar_disponibilidad', 'correcto', $periodo);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="disponibilidad_' . $periodo . '.csv"');
        header('Cache-Control: no-store, private');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['Profesor', 'Asignatura', 'Carrera', 'Definitividad', 'Horarios disponibles', 'Observaciones', 'Enviado'], ',', '"', '');
        foreach (ClasesAdmin::disponibilidades($periodo) as $d) {
            foreach ($d['asignaturas'] as $a) {
                fputcsv($f, csv_fila([$d['profesor'], $a['nombre'], $a['siglas'], (int) $a['definitividad'] ? 'Sí' : 'No', $d['horario'], $d['observaciones'], $d['enviado_en']]), ',', '"', '');
            }
        }
        fclose($f);
        exit;
    }

    /** CSV con BOM para Excel. @param string[] $titulos @param array<int,array> $filas */
    private function csv(string $nombre, array $titulos, array $filas): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Cache-Control: no-store, private');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, $titulos, ',', '"', '');
        foreach ($filas as $fila) {
            fputcsv($f, csv_fila($fila), ',', '"', '');
        }
        fclose($f);
        exit;
    }

    // ------------------------------------------------------------------ configuración de grupos

    /** Panel de grupos: aquí la Subdirección Académica o la administración abre un grupo a nombre de un profesor. */
    public function grupos(): void
    {
        $this->exigir();
        $this->vista('grupo_nuevo', ['titulo' => 'Configurar grupos', 'asignaturas' => Grupos::asignaturasDePlanes(), 'periodos' => Grupos::periodosParaAlta(), 'profesor' => true,
            'accion' => 'clases/administracion/grupos', 'regreso' => 'clases/administracion']);
    }

    /** Campos: profesor_id, asignatura, numero y periodo. */
    public function crearGrupo(): void
    {
        $this->exigir();
        $id = $this->intentar(function (): int {
            $p = \App\Core\Database::una("SELECT id FROM usuarios WHERE id = ? AND activo = 1 AND rol NOT IN ('alumno','bibliotecario')", [(int) $this->post('profesor_id')]);
            return Grupos::crearDePlan((int) ($p['id'] ?? throw new \InvalidArgumentException('Elige al profesor de la lista.')), (int) $this->post('asignatura'), (int) $this->post('numero'), $this->post('periodo'));
        }, 'clases/administracion/grupos');
        Audit::record('grupos::crear', 'correcto', 'Grupo #' . $id . ' para el profesor #' . (int) $this->post('profesor_id'));
        flash('exito', 'Grupo creado. El profesor ya lo ve en «Mis grupos».');
        redirigir('clases/administracion/grupos');
    }

    /** Alerta temprana para tutoría: baja asistencia cruzada con los parciales que anotó cada alumno. */
    public function alerta(): void
    {
        $this->exigir();
        $periodo = $this->periodo();
        $filas = Riesgo::alerta($periodo);
        Audit::record('clases::alerta_temprana', 'correcto', $periodo . ': ' . count($filas) . ' registros');
        if (($_GET['formato'] ?? '') === 'csv') {
            $this->csv('alerta_temprana_' . $periodo . '.csv', ['Alumno', 'Correo', 'Carrera', 'Asignatura', 'Grupo', 'Profesor', 'Asistencia %', 'Faltas', 'Sesiones', 'Primer parcial', 'Segundo parcial', 'Señales'],
                array_map(static fn(array $c): array => [$c['alumno'], $c['email'], $c['programa'], $c['materia'], $c['grupo'], $c['profesor'], $c['porcentaje'] ?? '', $c['faltas'], $c['sesiones'], $c['parcial1'], $c['parcial2'],
                    implode(' y ', array_filter([$c['baja_asistencia'] ? 'asistencia' : '', $c['reprobado'] ? 'parcial' : '']))], $filas));
        }
        header('Cache-Control: no-store, private');
        $this->vista('clases_alerta', ['titulo' => 'Alerta temprana', 'periodo' => $periodo, 'filas' => $filas]);
    }

    /** Uso del pase de lista: qué grupos lo llevan en Traza FI y cuándo fue la última vez. */
    public function uso(): void
    {
        $this->exigir();
        $periodo = $this->periodo();
        $uso = Riesgo::uso($periodo);
        if (($_GET['formato'] ?? '') === 'csv') {
            $this->csv('pase_de_lista_' . $periodo . '.csv', ['Carrera', 'Asignatura', 'Grupo', 'Profesor', 'Alumnos', 'Sesiones', 'Última sesión'],
                array_map(static fn(array $g): array => [$g['programa'], $g['materia'], $g['grupo'], $g['profesor'], $g['alumnos'], $g['sesiones'], (string) $g['ultima']], $uso['grupos']));
        }
        header('Cache-Control: no-store, private');
        $this->vista('clases_uso', ['titulo' => 'Pase de lista por grupo', 'periodo' => $periodo, 'uso' => $uso]);
    }

    /** Tutoría: calificaciones de parciales que anotaron los alumnos. */
    public function calificaciones(): void
    {
        $this->exigir();
        $periodo = $this->periodo();
        $filas = ClasesAdmin::calificaciones($periodo);
        Audit::record('clases::calificaciones_tutoria', 'correcto', $periodo . ': ' . count($filas) . ' registros');
        if (($_GET['formato'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="parciales_tutoria_' . $periodo . '.csv"');
            header('Cache-Control: no-store, private');
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Alumno', 'Correo', 'Carrera', 'Asignatura', 'Grupo', 'Profesor', 'Primer parcial', 'Segundo parcial'], ',', '"', '');
            foreach ($filas as $c) {
                fputcsv($f, csv_fila([$c['alumno'], $c['email'], $c['programa'], $c['materia'], $c['grupo'], $c['profesor'], $c['parcial1'], $c['parcial2']]), ',', '"', '');
            }
            fclose($f);
            exit;
        }
        header('Cache-Control: no-store, private');
        $this->vista('clases_tutoria', ['titulo' => 'Parciales para tutoría', 'periodo' => $periodo, 'filas' => $filas]);
    }
}

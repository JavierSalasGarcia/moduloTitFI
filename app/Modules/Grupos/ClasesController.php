<?php
declare(strict_types=1);

namespace App\Modules\Grupos;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Grupos\Services\Asistencias;
use App\Modules\Grupos\Services\Clases;
use App\Modules\Grupos\Services\Disponibilidad;
use App\Modules\Grupos\Services\Evidencias;
use App\Modules\Grupos\Services\Grupos;
use App\Modules\Grupos\Services\Riesgo;

/** «Mis clases»: asistencia, planeación didáctica, exámenes y tema visto de cada grupo del profesor (docs/MIS_CLASES.md). */
final class ClasesController extends Base
{
    private function grupo(string $id): array
    {
        return Grupos::propio((int) $id) ?? $this->noEncontrado();
    }

    /** Entrada del menú: solo los nombres de los grupos del profesor y la opción de agregar uno (docs/MIS_CLASES.md). */
    public function index(): void
    {
        if (!Grupos::esPersonal()) {
            $this->noEncontrado();
        }
        \App\Modules\Grupos\Services\ClasesAdmin::vincularPorNombre(Auth::id());
        $prog = Grupos::programas();
        $grupos = array_values(array_filter(Grupos::lista(Auth::id()), static fn(array $g): bool => (bool) $g['activo']));
        foreach ($grupos as &$g) {
            $g['carrera'] = $prog[$g['programa']]['nombre'] ?? (string) $g['programa'];
        }
        unset($g);
        $v = Disponibilidad::ventana();
        $this->vista('clases', ['titulo' => 'Mis grupos', 'grupos' => $grupos, 'ventana' => $v, 'mia' => Disponibilidad::de(Auth::id(), $v['periodo']), 'administra' => Grupos::administra()]);
    }

    /**
     * Página de un grupo: la ruta del curso, paso por paso, con lo que ya está y lo que falta. Primero la asistencia y después el
     * acuerdo de evaluación; siguen la planeación y las evidencias.
     */
    public function ver(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        $gid = (int) $g['id'];
        $fila = Database::una("SELECT (SELECT COUNT(*) FROM gru_alumnos a WHERE a.grupo_id = g.id AND a.estado = 'aceptado') AS aceptados,
                (SELECT COUNT(*) FROM gru_alumnos a WHERE a.grupo_id = g.id AND a.estado = 'pendiente') AS pendientes,
                (SELECT COUNT(*) FROM gru_sesiones s WHERE s.grupo_id = g.id) AS sesiones,
                (SELECT a.modo FROM gru_acuerdos a WHERE a.grupo_id = g.id AND a.vigente = 1 ORDER BY a.version DESC LIMIT 1) AS acuerdo
              FROM gru_grupos g WHERE g.id = ?", [$gid]);
        $alumnos = (int) $fila['aceptados'];
        $sesiones = (int) $fila['sesiones'];
        $pend = (int) $fila['pendientes'];
        $horario = Clases::horario($gid);
        $planeada = (int) ($g['asignatura_id'] ?? 0) > 0 && $horario;
        $riesgo = $sesiones >= Riesgo::MIN_SESIONES ? count(Riesgo::delGrupo($g)) : 0;
        $plural = static fn(int $n, string $uno, string $varios): string => $n === 1 ? '1 ' . $uno : $n . ' ' . $varios;
        $pasos = [
            'asistencia' => [
                'titulo' => 'Pasar asistencia', 'hecho' => $sesiones > 0, 'formulario' => $alumnos > 0,
                'texto' => !$alumnos ? 'Primero tus alumnos se unen al grupo con tu código' . ($pend ? ': hay ' . $plural($pend, 'solicitud', 'solicitudes') . ' por aceptar.' : '.')
                    : ($sesiones ? 'Llevas ' . $plural($sesiones, 'sesión', 'sesiones') . ' con ' . $plural($alumnos, 'alumno', 'alumnos') . '. Revisa la fecha y la hora, y pasa la de hoy.' : 'Tienes ' . $plural($alumnos, 'alumno', 'alumnos') . '. Revisa la fecha y la hora, y pasa la primera.')
                    . ($alumnos && $pend ? ' Hay ' . $plural($pend, 'solicitud', 'solicitudes') . ' por aceptar.' : ''),
                'enlaces' => [[!$alumnos ? 'Compartir el código del grupo' : ($pend ? 'Aceptar alumnos' : 'Alumnos, sesiones y código del grupo'), "acuerdos-evaluacion/$gid"]],
                'aviso' => $riesgo ? [$plural($riesgo, 'alumno', 'alumnos') . ' abajo de ' . (int) Riesgo::MINIMO . ' % de asistencia', "acuerdos-evaluacion/$gid#riesgo"] : null,
            ],
            'acuerdo' => [
                'titulo' => 'Acuerdo de evaluación', 'hecho' => (bool) $fila['acuerdo'], 'formulario' => false,
                'texto' => $fila['acuerdo'] ? 'Ya está publicado para tus alumnos.' : 'Sube tu acuerdo en PDF, con el formato que ya usas, o llénalo aquí. Es lo que firman tus alumnos al inicio del curso.',
                'enlaces' => $fila['acuerdo'] ? [['Ver el acuerdo y las firmas', "acuerdos-evaluacion/$gid/acuerdo/ver"]] : [['Subir acuerdo de evaluación', "acuerdos-evaluacion/$gid/acuerdo"]],
            ],
            'planeacion' => [
                'titulo' => 'Planeación didáctica', 'hecho' => (bool) $planeada, 'formulario' => false,
                'texto' => $planeada ? 'Tus temas ya tienen fecha. Horario: ' . Clases::horarioTexto($horario) . '.' : ((int) ($g['asignatura_id'] ?? 0) > 0 ? 'Falta tu horario para calcular las fechas de cada tema.' : 'Elige tu asignatura y aparecen los temas del programa de estudios, repartidos por semana.'),
                'enlaces' => [[$planeada ? 'Ver temas y fechas' : 'Empezar mi planeación', "clases/$gid/planeacion"]],
            ],
            'evidencias' => [
                'titulo' => 'Evidencias del curso', 'hecho' => Evidencias::entregadas(Evidencias::de($gid)), 'formulario' => false,
                'texto' => Evidencias::entregadas(Evidencias::de($gid)) ? 'Ya registraste evidencias. Puedes actualizarlas.' : 'Al terminar el curso: el «folder bolsa» que entregas en Servicios Escolares, pero en digital.',
                'enlaces' => [[Evidencias::entregadas(Evidencias::de($gid)) ? 'Ver mis evidencias' : 'Subir evidencias', "clases/$gid/evidencias"]],
            ],
        ];
        $this->vista('clase', $this->enGrupo($g, ['titulo' => (string) $g['materia'], 'g' => $g, 'pasos' => $pasos, 'carrera' => Grupos::programas()[$g['programa']]['nombre'] ?? (string) $g['programa']], [], true));
    }

    public function planeacion(string $id): void
    {
        $g = $this->grupo($id);
        header('Cache-Control: no-store, private');
        $aid = (int) ($g['asignatura_id'] ?? 0) ?: Clases::vincularPorNombre($g);
        $this->vista('planeacion', $this->enGrupo($g, ['titulo' => 'Planeación didáctica', 'g' => $g, 'asignatura' => Clases::asignatura($aid), 'temas' => Clases::temas($aid),
            'horario' => Clases::horario((int) $g['id']), 'programa' => Clases::programa($g), 'planes' => Clases::planes(),
            'reporte' => $aid ? Clases::reporte($g) : null]));
    }

    /** La planeación del grupo en PDF: semanas, fechas, temas y parciales. */
    public function planeacionPdf(string $id): void
    {
        $g = $this->grupo($id);
        $pdf = $this->intentar(fn(): string => \App\Modules\Grupos\Services\PlaneacionPdf::generar($g), "clases/{$g['id']}/planeacion");
        Audit::record('clases::planeacion_pdf', 'correcto', 'Grupo #' . $g['id']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="planeacion_didactica_grupo_' . (int) $g['id'] . '.pdf"');
        header('Cache-Control: no-store, private');
        echo $pdf;
        exit;
    }

    public function asignatura(string $id): void
    {
        $g = $this->grupo($id);
        $this->intentar(fn() => Clases::vincular($g, (int) $this->post('asignatura_id')), "clases/{$g['id']}/planeacion");
        Audit::record('clases::asignatura', 'correcto', 'Grupo #' . $g['id'] . ' → asignatura #' . (int) $this->post('asignatura_id'));
        flash('exito', 'Listo: ya están los temas del programa de estudios. Revisa la planeación.');
        redirigir("clases/{$g['id']}/planeacion");
    }

    public function horario(string $id): void
    {
        $g = $this->grupo($id);
        $filas = [];
        $salones = array_column(Clases::horario((int) $g['id']), 'salon', 'dia');   // el salón no se captura aquí: se conserva el de cada día
        foreach ((array) ($_POST['dia'] ?? []) as $i => $dia) {
            $filas[] = ['dia' => $dia, 'inicio' => $_POST['inicio'][$i] ?? '', 'fin' => $_POST['fin'][$i] ?? '', 'salon' => $salones[(int) $dia] ?? ''];
        }
        $this->intentar(fn() => Clases::guardarHorario($g, $filas), "clases/{$g['id']}/planeacion#horario");
        Audit::record('clases::horario', 'correcto', 'Grupo #' . $g['id']);
        flash('exito', 'Horario guardado. Las fechas de la planeación ya consideran tus días de clase.');
        redirigir("clases/{$g['id']}/planeacion");
    }

    /** Guarda la planeación del profesor del grupo; no cambia la de la Facultad ni la de otros profesores. */
    public function guardarPlaneacion(string $id): void
    {
        $g = $this->grupo($id);
        $this->intentar(fn() => Clases::guardarPlaneacion((int) $g['asignatura_id'], (int) $g['profesor_id'], $_POST), "clases/{$g['id']}/planeacion");
        Audit::record('clases::planeacion', 'correcto', 'Asignatura #' . (int) $g['asignatura_id'] . ' · profesor #' . (int) $g['profesor_id']);
        $movidos = 0;
        if (isset($_POST['parciales'])) {   // número de parciales y el día de cada uno, que se mueven en el mismo tablero
            $movidos = (int) $this->intentar(fn(): int => Clases::guardarParciales($g, (int) $_POST['parciales'], (array) ($_POST['examen'] ?? [])), "clases/{$g['id']}/planeacion");
            if ($movidos) {
                Audit::record('clases::examen', 'correcto', 'Grupo #' . $g['id'] . ' · ' . $movidos . ' parcial(es) con fecha nueva');
            }
        }
        flash('exito', 'Tu planeación quedó guardada.' . ($movidos ? ' Tus alumnos ya recibieron en Traza el aviso de ' . ($movidos === 1 ? 'la fecha del parcial que cambió.' : 'las fechas de los ' . $movidos . ' parciales que cambiaron.') : ''));
        redirigir("clases/{$g['id']}/planeacion");
    }

    public function restaurar(string $id): void
    {
        $g = $this->grupo($id);
        Clases::restaurar((int) $g['asignatura_id'], (int) $g['profesor_id']);
        Audit::record('clases::planeacion_restaurada', 'correcto', 'Asignatura #' . (int) $g['asignatura_id'] . ' · profesor #' . (int) $g['profesor_id']);
        flash('exito', 'Volviste a la planeación de la Facultad.');
        redirigir("clases/{$g['id']}/planeacion");
    }

    /** Parciales: el profesor elige la clase en que se aplican, dentro del periodo oficial. Los demás exámenes los carga la Subdirección por asignatura. */
    public function examen(string $id): void
    {
        $g = $this->grupo($id);
        $tipo = $this->post('tipo');
        [$fecha, $hora] = array_pad(explode('|', $this->post('clase'), 2), 2, '');
        $cambio = $this->intentar(fn(): bool => Clases::fijarParcial($g, $tipo, $fecha, $hora, (string) (Clases::examenes($g)[$tipo]['salon'] ?? '')), "clases/{$g['id']}/planeacion#examenes");
        if ($cambio) {
            Audit::record('clases::examen', 'correcto', 'Grupo #' . $g['id'] . ' · ' . $tipo . ' · ' . $fecha . ' ' . $hora);
        }
        flash('exito', $cambio ? 'Fecha guardada. Tus alumnos ya recibieron el aviso en Traza.' : 'La fecha ya estaba así; no se envió ningún aviso.');
        redirigir("clases/{$g['id']}/planeacion#examenes");
    }
    /** Al pasar lista: el profesor confirma el tema visto eligiéndolo de la lista del programa. */
    public function confirmarSesion(string $id): void
    {
        $s = Asistencias::sesion((int) $id);
        $g = $s ? Grupos::propio((int) $s['grupo_id']) : null;
        if (!$g) {
            $this->noEncontrado();
        }
        $this->intentar(fn() => Clases::confirmarSesion($g, $s, $this->post('actividad'), (array) ($_POST['temas'] ?? []), $this->post('nota')), 'herramientas/asistencia/' . (int) $s['id']);
        Audit::record('clases::tema_visto', 'correcto', 'Sesión #' . $s['id']);
        flash('exito', 'Quedó registrado lo que se vio en la sesión.');
        redirigir('herramientas/asistencia/' . (int) $s['id']);
    }

    /** Planeado contra ejecutado en CSV, para ajustar la planeación del siguiente semestre. */
    public function reporte(string $id): void
    {
        $g = $this->grupo($id);
        $r = Clases::reporte($g);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="planeado_vs_ejecutado_grupo_' . (int) $g['id'] . '.csv"');
        header('Cache-Control: no-store, private');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, csv_fila([$g['materia'], 'Grupo ' . $g['grupo'], $g['periodo'], $g['profesor']]), ',', '"', '');
        fputcsv($f, ['Unidad', 'Tema', 'Título', 'Semana planeada', 'Fechas planeadas', 'Fechas en que se vio', 'Sesiones', 'Resultado', 'Observaciones del profesor'], ',', '"', '');
        foreach ($r['temas'] as $t) {
            fputcsv($f, csv_fila([$t['unidad'], $t['clave'], $t['titulo'], $t['semana'] === null ? '' : ($t['semana'] === $t['hasta'] ? $t['semana'] : $t['semana'] . ' a ' . $t['hasta']),
                $t['planeado'], $t['visto'], $t['sesiones'], ucfirst($t['estado']), $t['nota']]), ',', '"', '');
        }
        fputcsv($f, [], ',', '"', '');
        $s = $r['sesiones'];
        fputcsv($f, ['Sesiones registradas', $s['total'], 'Clases', $s['clase'], 'Exámenes', $s['examen'], 'Revisiones', $s['revision'], 'Sin clase', $s['sin_clase'], 'Sin confirmar tema', $s['sin_confirmar']], ',', '"', '');
        fclose($f);
        Audit::record('clases::reporte', 'correcto', 'Grupo #' . $g['id']);
        exit;
    }

    // ------------------------------------------------------------------ evidencias del curso

    public function evidencias(string $id): void
    {
        $g = $this->grupo($id);
        header('Cache-Control: no-store, private');
        $this->vista('evidencias', $this->enGrupo($g, ['titulo' => 'Evidencias del curso', 'g' => $g, 'e' => Evidencias::de((int) $g['id'])]));
    }

    public function guardarEvidencias(string $id): void
    {
        $g = $this->grupo($id);
        $this->intentar(fn() => Evidencias::guardar($g, $_FILES['carpeta'] ?? null, $_POST), "clases/{$g['id']}/evidencias");
        Audit::record('clases::evidencias', 'correcto', 'Grupo #' . $g['id']);
        flash('exito', 'Evidencias guardadas. Puedes actualizarlas cuando quieras.');
        redirigir("clases/{$g['id']}/evidencias");
    }

    public function quitarEvidencias(string $id): void
    {
        $g = $this->grupo($id);
        Evidencias::quitarArchivo($g);
        Audit::record('clases::evidencias_quitadas', 'correcto', 'Grupo #' . $g['id']);
        flash('exito', 'Se quitó la carpeta ZIP.');
        redirigir("clases/{$g['id']}/evidencias");
    }

    /** Descarga de la carpeta ZIP: el profesor del grupo y la Subdirección Académica. */
    public function carpetaEvidencias(string $id): void
    {
        $g = $this->grupo($id);
        $e = Evidencias::de((int) $g['id']);
        $f = Evidencias::ruta($e) ?? $this->noEncontrado();
        Audit::record('clases::evidencias_descarga', 'correcto', 'Grupo #' . $g['id']);
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($f));
        header('Content-Disposition: attachment; filename="evidencias_grupo_' . (int) $g['id'] . '.zip"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        readfile($f);
        exit;
    }

    // ------------------------------------------------------------------ disponibilidad del próximo semestre

    public function disponibilidad(): void
    {
        if (!Grupos::esPersonal()) {
            $this->noEncontrado();
        }
        $v = Disponibilidad::ventana();
        header('Cache-Control: no-store, private');
        $this->vista('disponibilidad', $this->enMisGrupos(['titulo' => 'Disponibilidad próximo semestre', 'v' => $v, 'mia' => Disponibilidad::de(Auth::id(), $v['periodo']), 'catalogo' => Disponibilidad::catalogo()]));
    }

    public function guardarDisponibilidad(): void
    {
        $v = Disponibilidad::ventana();
        if (!Grupos::esPersonal() || !$v['abierta']) {
            $this->noEncontrado();
        }
        $this->intentar(fn() => Disponibilidad::guardar(Auth::id(), $v['periodo'], $_POST), 'clases/disponibilidad');
        Audit::record('clases::disponibilidad', 'correcto', 'Semestre ' . $v['periodo']);
        $mia = Disponibilidad::de(Auth::id(), $v['periodo']);
        flash(Disponibilidad::soloAltaDemanda($mia['bloques']) ? 'alerta' : 'exito', Disponibilidad::soloAltaDemanda($mia['bloques'])
            ? 'Guardamos tu disponibilidad. Solo marcaste horarios de 7 a 13 h, que son los de mayor demanda: te recomendamos agregar más horas para que sea más fácil asignarte grupos.'
            : 'Guardamos tu disponibilidad. Puedes cambiarla hasta el ' . date('d/m/Y', (int) strtotime($v['hasta'])) . '.');
        redirigir('clases/disponibilidad');
    }

    /** El alumno anota lo que sacó en un parcial para que tutoría pueda apoyarlo durante el semestre. */
    public function calificacion(string $id): void
    {
        $gid = (int) $id;
        if (!Grupos::cursa() || !Grupos::esDelGrupo($gid, Auth::id())) {
            $this->noEncontrado();
        }
        $this->intentar(fn() => Clases::registrarCalificacion($gid, Auth::id(), $this->post('tipo'), $this->post('calificacion')), "acuerdos-evaluacion/materia/$gid#examenes");
        Audit::record('clases::calificacion_parcial', 'correcto', 'Grupo #' . $gid . ' · ' . $this->post('tipo'));
        flash('exito', 'Guardamos tu calificación. Solo la ven tú y el área de tutoría.');
        redirigir("acuerdos-evaluacion/materia/$gid#examenes");
    }
}

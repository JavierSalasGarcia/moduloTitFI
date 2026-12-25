<?php
declare(strict_types=1);

namespace App\Modules\Grupos;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Grupos\Services\AsistenciaLote;
use App\Modules\Grupos\Services\Asistencias;
use App\Modules\Grupos\Services\Grupos;
use App\Modules\Grupos\Services\Justificantes;
use App\Modules\Grupos\Services\RelacionAsistencia;
use App\Modules\Grupos\Services\ReporteTeams;
use App\Modules\Grupos\Services\Riesgo;

/** Grupo «Mis clases» del menú: «Mis grupos» (lo que imparte: pasar asistencia) y «Mis asistencias» (lo que cursa). */
final class AsistenciasController extends Base
{
    /** @return array{0:array,1:array} grupo y sesión del profesor */
    private function sesion(string $id): array
    {
        $s = Asistencias::sesion((int) $id);
        $g = $s ? Grupos::propio((int) $s['grupo_id']) : null;
        return $g ? [$g, $s] : $this->noEncontrado();
    }

    // ------------------------------------------------------------------ profesor

    public function index(): void
    {
        if (!Grupos::esPersonal()) {
            $this->noEncontrado();
        }
        $this->vista('pasar', ['titulo' => 'Mis grupos', 'grupos' => array_values(array_filter(Grupos::lista(Auth::id()), static fn(array $g): bool => (bool) $g['activo']))]);
    }

    public function crearSesion(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        Riesgo::avisarSinFallar($g);   // las sesiones anteriores ya están completas (la lista con QR se cierra al abrir la siguiente)
        $s = $this->intentar(fn(): int => Asistencias::crearSesion($g, $this->post('fecha'), $this->post('hora'), $this->post('tema')), 'acuerdos-evaluacion/' . $g['id'] . '#asistencia');
        Audit::record('grupos::sesion', 'correcto', 'Sesión #' . $s . ' del grupo #' . $g['id']);
        redirigir('herramientas/asistencia/' . $s);
    }

    /** Lista de la sesión y lector de QR. Solo esta página puede pedir la cámara. */
    public function ver(string $id): void
    {
        [$g, $s] = $this->sesion($id);
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=(), usb=(), publickey-credentials-get=(self), publickey-credentials-create=(self)');
        header('Cache-Control: no-store, private');
        $this->vista('sesion', $this->enGrupo($g, ['titulo' => 'Asistencia', 'g' => $g, 's' => $s, 'alumnos' => Grupos::alumnos((int) $g['id']),
            'presentes' => array_column(Database::todas('SELECT usuario_id, metodo FROM gru_asistencias WHERE sesion_id = ?', [$s['id']]), 'metodo', 'usuario_id'),
            'justificados' => Asistencias::justificadosEl((int) $g['id'], (string) $s['fecha'])], [["acuerdos-evaluacion/{$g['id']}", 'Asistencia y alumnos']]));
    }

    public function escanear(string $id): void
    {
        [$g, $s] = $this->sesion($id);
        if (AccessControl::limited('grupos_escaner:' . Auth::id(), 400, 600)) {
            $this->json(['ok' => false, 'mensaje' => 'Demasiadas lecturas. Espera unos minutos.'], 429);
        }
        $r = Asistencias::escanear($g, $s, $this->post('codigo'));
        if ($r['nuevo']) {
            Audit::record('grupos::asistencia_qr', 'correcto', 'Sesión #' . $s['id']);
        }
        $this->json($r + ['total' => (int) Database::valor('SELECT COUNT(*) FROM gru_asistencias WHERE sesion_id = ?', [$s['id']])]);
    }

    public function lista(string $id): void
    {
        [$g, $s] = $this->sesion($id);
        Asistencias::lista($g, (int) $s['id'], (array) ($_POST['presente'] ?? []));
        Riesgo::avisarSinFallar($g);
        Audit::record('grupos::asistencia_manual', 'correcto', 'Sesión #' . $s['id']);
        if (($s['actividad'] ?? null) === null) {
            flash('exito', 'Lista guardada. Solo falta confirmar qué se vio en la sesión.');
            redirigir('herramientas/asistencia/' . (int) $s['id'] . '#tema');
        }
        flash('exito', 'Lista guardada.');
        redirigir('herramientas/asistencias#grupo-' . (int) $g['id']);
    }

    public function eliminar(string $id): void
    {
        [$g, $s] = $this->sesion($id);
        Database::ejecutar('DELETE FROM gru_sesiones WHERE id = ?', [$s['id']]);
        Audit::record('grupos::sesion_eliminada', 'correcto', 'Sesión del ' . $s['fecha'] . ' del grupo #' . $g['id']);
        flash('exito', 'Sesión eliminada con sus asistencias.');
        redirigir('acuerdos-evaluacion/' . $g['id'] . '#asistencia');
    }

    /** Vista previa del reporte de Teams: no guarda nada todavía. */
    public function teams(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        $r = $this->intentar(function (): array {
            $a = $_FILES['reporte'] ?? null;
            $ext = strtolower(pathinfo((string) ($a['name'] ?? ''), PATHINFO_EXTENSION));
            if (!$a || $a['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($a['tmp_name']) || !in_array($ext, ['csv', 'txt', 'tsv', 'xlsx'], true) || $a['size'] > 3145728) {
                throw new \InvalidArgumentException('Selecciona el reporte de asistencia que descargas de Teams (CSV o Excel, hasta 3 MB).');
            }
            $bytes = (string) file_get_contents($a['tmp_name']);
            return ['reporte' => ReporteTeams::leer($bytes, $ext === 'xlsx'), 'huella' => hash('sha256', $bytes)];
        }, 'acuerdos-evaluacion/' . $g['id'] . '#asistencia');
        $_SESSION['reporte_teams'] = ['grupo' => (int) $g['id'], 't' => time()] + $r;
        $this->vista('teams', $this->enGrupo($g, ['titulo' => 'Reporte de Teams', 'g' => $g, 'reporte' => $r['reporte'], 'cruce' => Asistencias::cruzarTeams($g, $r['reporte'])], [["acuerdos-evaluacion/{$g['id']}", 'Asistencia y alumnos']]));
    }

    public function guardarTeams(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        $r = $_SESSION['reporte_teams'] ?? null;
        unset($_SESSION['reporte_teams']);
        $s = $this->intentar(function () use ($g, $r): int {
            if (!$r || $r['grupo'] !== (int) $g['id'] || $r['t'] < time() - 3600) {
                throw new \InvalidArgumentException('Vuelve a subir el reporte de Teams.');
            }
            return Asistencias::importarTeams($g, $r['reporte'], $r['huella'], $this->post('fecha'), $this->post('hora'));
        }, 'acuerdos-evaluacion/' . $g['id'] . '#asistencia');
        Audit::record('grupos::asistencia_teams', 'correcto', 'Sesión #' . $s . ' del grupo #' . $g['id']);
        Riesgo::avisarSinFallar($g);
        flash('exito', 'Asistencias de Teams guardadas. Puedes corregirlas a mano.');
        redirigir('herramientas/asistencia/' . $s);
    }

    /**
     * Asistencia en bloque, vista previa (la usa el MCP; docs/MCP.md). No guarda nada en la base.
     * Campos: 'modo', 'fecha', 'hora', 'tema', 'sesion', 'personas', 'participantes' y 'promedio' (AsistenciaLote::preparar).
     */
    public function previa(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        unset($_SESSION['asistencia_lote']);
        $p = $this->intentar(fn(): array => AsistenciaLote::preparar($g, $_POST), 'acuerdos-evaluacion/' . $g['id'] . '#asistencia');
        $clave = $resumen = '';
        if (!$p['dudas']) {
            $resumen = $g['materia'] . ' ' . $g['grupo'] . ', ' . date('d/m/Y', (int) strtotime($p['fecha'])) . ' ' . substr($p['hora'], 0, 5) . ' (presentes: ' . count($p['presentes']) . '; sin asistencia: ' . count($p['ausentes']) . ')';
            $clave = bin2hex(random_bytes(6));
            $_SESSION['asistencia_lote'] = ['clave' => $clave, 'resumen' => $resumen, 't' => time(), 'plan' => $p];
        }
        header('Cache-Control: no-store, private');
        $this->vista('asistencia_previa', $this->enGrupo($g, ['titulo' => 'Asistencia por confirmar', 'g' => $g, 'p' => $p, 'clave' => $clave, 'resumen' => $resumen], [["acuerdos-evaluacion/{$g['id']}", 'Asistencia y alumnos']]));
    }

    /** Guarda exactamente lo que mostró la vista previa. «resumen» viaja en el envío para que se lea al confirmar y debe ser el mismo. */
    public function guardarLote(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        $l = $_SESSION['asistencia_lote'] ?? null;
        unset($_SESSION['asistencia_lote']);
        $s = $this->intentar(function () use ($g, $l): int {
            if (!$l || !hash_equals($l['clave'], $this->post('clave')) || $l['resumen'] !== $this->post('resumen') || $l['plan']['grupo'] !== (int) $g['id'] || $l['t'] < time() - 3600) {
                throw new \InvalidArgumentException('La vista previa ya no está vigente; no se guardó nada. Prepárala de nuevo.');
            }
            return AsistenciaLote::aplicar($g, $l['plan']);
        }, 'acuerdos-evaluacion/' . $g['id'] . '#asistencia');
        Audit::record('grupos::asistencia_lote', 'correcto', 'Sesión #' . $s . ' del grupo #' . $g['id'] . ' · ' . $l['plan']['modo']);
        Riesgo::avisarSinFallar($g);
        flash('exito', 'Asistencia guardada. Presentes: ' . count($l['plan']['presentes']) . '; sin asistencia: ' . count($l['plan']['ausentes']) . '. Puedes corregirla a mano.');
        redirigir('herramientas/asistencia/' . $s);
    }

    /** Concentrado de asistencia del grupo en CSV. */
    public function exportar(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        $cuentas = Asistencias::cuentas((int) $g['id']);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="asistencia_grupo_' . (int) $g['id'] . '.csv"');
        header('Cache-Control: no-store, private');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['Alumno', 'Correo', 'Asistencias', 'Justificadas', 'Faltas', 'Sesiones', 'Porcentaje'], ',', '"', '');
        foreach (Grupos::alumnos((int) $g['id']) as $a) {
            $c = $cuentas[(int) $a['usuario_id']];
            fputcsv($f, csv_fila([$a['nombre'], $a['email'], $c['presentes'], $c['justificadas'], $c['faltas'], $c['total'], $c['porcentaje'] ?? '']), ',', '"', '');
        }
        fclose($f);
        Audit::record('grupos::exportar', 'correcto', 'Grupo #' . $g['id']);
        exit;
    }

    /** Relación de asistencia del grupo en PDF, con lo registrado hasta hoy. */
    public function relacion(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        $pdf = $this->intentar(fn(): array => RelacionAsistencia::generar($g), 'acuerdos-evaluacion/' . $g['id'] . '#alumnos');
        Audit::record('grupos::relacion_asistencia', 'correcto', 'Grupo #' . $g['id']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="relacion_asistencia_grupo_' . (int) $g['id'] . '.pdf"');
        header('Cache-Control: no-store, private');
        echo $pdf['bytes'];
        exit;
    }

    /** Deja la relación de asistencia en «Por firmar» del profesor del grupo. No avisa a nadie. */
    public function firmarRelacion(string $id): void
    {
        $g = Grupos::propio((int) $id) ?? $this->noEncontrado();
        $s = $this->intentar(fn(): int => RelacionAsistencia::enviarAFirma($g), 'acuerdos-evaluacion/' . $g['id'] . '#alumnos');
        Audit::record('grupos::relacion_asistencia_firma', 'correcto', 'Grupo #' . $g['id'] . ' · solicitud de firma #' . $s);
        if ((int) $g['profesor_id'] === Auth::id()) {
            flash('exito', 'La relación de asistencia está lista. Revísala y fírmala.');
            redirigir('firmas/' . $s);
        }
        flash('exito', 'La relación quedó en «Por firmar» del profesor del grupo.');
        redirigir('acuerdos-evaluacion/' . $g['id'] . '#alumnos');
    }

    // ------------------------------------------------------------------ alumno

    private function alumno(): int
    {
        return Grupos::cursa() ? Auth::id() : $this->noEncontrado();
    }

    public function mias(): void
    {
        $id = $this->alumno();
        header('Cache-Control: no-store, private');
        $materias = Grupos::deAlumno($id, ['aceptado', 'pendiente']);
        foreach ($materias as &$m) {
            $m['cuenta'] = $m['mi_estado'] === 'aceptado' ? Asistencias::cuentas((int) $m['id'], $id)[$id] ?? null : null;
        }
        unset($m);
        $this->vista('mias', ['titulo' => 'Mis asistencias', 'materias' => $materias, 'justificantes' => Justificantes::deAlumno($id)]);
    }

    /** QR del semestre para imprimir o mostrar. */
    public function miQr(): void
    {
        $id = $this->alumno();
        AccessControl::exigirCorreoVerificado('obtener tu QR de asistencias');
        header('Cache-Control: no-store, private');
        $periodos = Asistencias::periodosQr();
        $periodo = in_array($_GET['semestre'] ?? '', $periodos, true) ? (string) $_GET['semestre'] : $periodos[0];
        $this->vista('mi_qr', $this->enMisAsistencias(['titulo' => 'Mi QR de asistencias', 'periodos' => $periodos, 'periodo' => $periodo, 'codigo' => Asistencias::qr($id, $periodo), 'nombre' => (string) (Auth::usuario()['nombre'] ?? '')]));
    }
}

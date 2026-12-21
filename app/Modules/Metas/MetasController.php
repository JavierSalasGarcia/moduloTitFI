<?php
declare(strict_types=1);

namespace App\Modules\Metas;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\View;
use App\Core\BuscadorPersonas;
use App\Modules\Metas\Services\Avisos;
use App\Modules\Metas\Services\Comisiones;
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;

/** Seguimiento de las metas del Plan de Desarrollo (docs/METAS_PLAN_DESARROLLO.md). */
final class MetasController extends Controller
{
    private function noEncontrado(): never
    {
        http_response_code(404);
        View::render('errores/403', ['titulo' => 'Página no encontrada']);
        exit;
    }

    /** Pendientes del menú (manifiesto `pendientes`): entregas del trimestre en curso o atrasadas; además dispara los avisos del día. */
    public static function pendientes(): array
    {
        Avisos::revisar();
        $mios = Puestos::mios();
        if (!$mios) {
            return [];
        }
        $r = [];
        $hoy = date('Y-m-d');
        $vistas = [];
        foreach (Metas::entregas($mios, ['tipo' => 'anio', 'valor' => date('Y')]) as $e) {
            if (isset($vistas[Metas::claveTarea($e)])) {
                continue;   // misma tarea para varias metas
            }
            $vistas[Metas::claveTarea($e)] = true;
            $enCurso = (int) $e['trimestre'] === Metas::trimestre();
            if (in_array($e['estado'], ['pendiente', 'observaciones'], true) && ($enCurso || $e['fecha_limite'] < $hoy)) {
                $r[] = ['tipo' => 'Meta del Plan de Desarrollo', 'texto' => $e['meta_id'] . ' (' . $e['anio'] . '-T' . $e['trimestre'] . '): '
                    . mb_strimwidth((string) $e['texto'], 0, 90, '…'), 'enlace' => 'metas/entrega/' . (int) $e['id'], 'fecha' => $e['fecha_limite'] . ' 00:00:00'];
            }
        }
        return $r;
    }

    /** Deja una entrega por tarea (las metas que comparten actividad y evidencia se revisan juntas). */
    private static function unaPorTarea(array $entregas): array
    {
        $r = [];
        foreach ($entregas as $e) {
            $r[Metas::claveTarea($e)] ??= $e;
        }
        return array_values($r);
    }

    /** Trimestres en que se repite cada tarea en su año: clave anual => [trimestre => estado]. */
    private static function anual(array $lista, array $entregas): array
    {
        $r = [];
        foreach (array_unique(array_map('intval', array_column($entregas, 'anio'))) as $anio) {
            foreach (Metas::entregas($lista, ['tipo' => 'anio', 'valor' => (string) $anio]) as $e) {
                $r[Metas::claveAnual($e)][(int) $e['trimestre']] = $e['estado'];
            }
        }
        return $r;
    }

    /** Vista del año de una tarea: qué implica, en cuántos trimestres se repite, la comisión y su paso por los Consejos. */
    public function tarea(string $id): void
    {
        $e = $this->entregaVisible($id);
        $c = Comisiones::de($e);
        $sol = [];
        foreach (['solicitud_asignacion_id' => 'asignacion', 'solicitud_cumplimiento_id' => 'cumplimiento'] as $col => $k) {
            if ($c && $c[$col]) {
                $sol[$k] = \App\Core\Database::una('SELECT id, folio, estado FROM consejos_solicitudes WHERE id = ?', [(int) $c[$col]]);
            }
        }
        $this->vista('tarea', [
            'titulo' => 'La tarea en ' . (int) $e['anio'],
            'e' => $e,
            'anio' => Metas::delAnio($e),
            'comision' => $c,
            'solicitudes' => $sol,
            'puedeComision' => self::formaComision($e),
        ]);
    }

    private static function formaComision(array $e): bool
    {
        return in_array($e['puesto'], Puestos::mios(), true) || Puestos::esAdmin() || Puestos::configura() || Puestos::revisa($e['puesto']);
    }

    public function comision(string $id): void
    {
        $e = $this->entregaVisible($id);
        if (!self::formaComision($e)) {
            $this->noEncontrado();
        }
        $ids = array_map('intval', (array) ($_POST['integrantes'] ?? []));
        try {
            $msg = Comisiones::guardar($e, $ids);
        } catch (\InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
            redirigir('metas/tarea/' . (int) $e['id']);
        }
        Audit::record('metas::comision', 'correcto', $e['puesto'] . ' ' . $e['anio'] . ' ' . $e['meta_id'] . ': ' . count($ids) . ' integrante(s)');
        flash('exito', $msg);
        redirigir('metas/tarea/' . (int) $e['id']);
    }

    /** Buscador de profesores para la comisión (SelectorPersonas). */
    public function personas(): never
    {
        if (!Puestos::disponible()) {
            $this->noEncontrado();
        }
        BuscadorPersonas::responder([]);
    }

    public function index(): void
    {
        if (!Puestos::disponible()) {
            $this->noEncontrado();
        }
        $periodo = Metas::periodo($_GET);
        $visibles = Puestos::visibles();
        $mios = Puestos::mios();
        $filtro = (string) ($_GET['puesto'] ?? '');
        if ($filtro !== '' && !in_array($filtro, $visibles, true)) {
            $filtro = '';
        }
        $lista = $filtro !== '' ? [$filtro] : ($mios ?: $visibles);
        $tableros = [];
        if ($filtro !== '') {
            // Con un área elegida solo se ve esa área, desglosada por meta.
            $tableros[] = ['titulo' => 'Avance de ' . Puestos::nombre($filtro), 'nota' => 'Por meta del plan.', 'filas' => Metas::porMeta($filtro, $periodo), 'porMeta' => true];
        } elseif (Puestos::veTodo()) {
            $tableros[] = ['titulo' => 'Todas las áreas', 'nota' => 'Todas las metas del plan, por puesto responsable.',
                'filas' => Metas::tablero(array_keys(Puestos::PUESTOS), $periodo)];
        }
        if ($filtro === '' && (in_array('SA', $mios, true) || Puestos::esAdmin())) {
            $tableros[] = ['titulo' => 'Coordinaciones de docencia', 'nota' => 'Avance de las seis coordinaciones solo en las metas de la Subdirección Académica.',
                'filas' => Metas::tablero(Puestos::DOCENCIA, $periodo, 'Subdirección Académica')];
        }
        $supervisados = [];
        foreach ($mios as $p) {
            foreach (Puestos::visibles() as $s) {
                if ($s !== $p && in_array($p, Puestos::cadena($s), true)) {
                    $supervisados[] = $s;
                }
            }
        }
        if ($filtro === '' && $mios) {
            foreach ($mios as $p) {
                $tableros[] = ['titulo' => 'Avance de ' . Puestos::nombre($p), 'nota' => 'Por meta del plan.', 'filas' => Metas::porMeta($p, $periodo), 'porMeta' => true];
            }
        }
        if ($filtro === '' && $supervisados && !Puestos::veTodo()) {
            $tableros[] = ['titulo' => 'Áreas que supervisas', 'nota' => 'Puestos cuyas evidencias revisas.', 'filas' => Metas::tablero(array_values(array_unique($supervisados)), $periodo)];
        }
        $this->vista('index', [
            'titulo' => 'Metas del Plan de Desarrollo',
            'periodo' => $periodo,
            'entregas' => $entregas = Metas::entregas($lista, $periodo),
            'anual' => self::anual($lista, $entregas),
            'comisiones' => Comisiones::nombres($lista, array_values(array_unique(array_map('intval', array_column($entregas, 'anio'))))),
            'lista' => $lista,
            'mios' => $mios,
            'visibles' => $visibles,
            'filtro' => $filtro,
            'tableros' => $tableros,
            'porRevisar' => self::unaPorTarea(array_filter(Metas::entregas(array_values(array_filter($filtro !== '' ? [$filtro] : $visibles, [Puestos::class, 'revisa'])), ['tipo' => 'todo', 'valor' => '']),
                static fn(array $e): bool => $e['estado'] === 'enviada')),
            'configura' => Puestos::configura(),
        ]);
    }

    private function entregaVisible(string $id): array
    {
        $e = Metas::entrega((int) $id);
        if (!$e || !in_array($e['puesto'], Puestos::visibles(), true)) {
            $this->noEncontrado();
        }
        return $e;
    }

    public function entrega(string $id): void
    {
        $e = $this->entregaVisible($id);
        $this->vista('entrega', [
            'titulo' => 'Meta ' . $e['meta_id'],
            'e' => $e,
            'participantes' => Metas::participantes($e['meta_id']),
            'hermanas' => Metas::hermanas($e),
            'programacion' => Metas::programacionDe((int) $e['asignacion_id']),
            'bitacora' => Metas::bitacora(null, (int) $e['id']),
            'puedeEnviar' => in_array($e['puesto'], Puestos::mios(), true) || Puestos::esAdmin(),
            'puedeRevisar' => Puestos::revisa($e['puesto']),
            'configura' => Puestos::configura(),
        ]);
    }

    public function enviar(string $id): void
    {
        $e = $this->entregaVisible($id);
        if (!in_array($e['puesto'], Puestos::mios(), true) && !Puestos::esAdmin()) {
            $this->noEncontrado();
        }
        try {
            Metas::enviar($e, $_FILES['evidencia'] ?? [], $_POST['logrado'] ?? null, $this->post('nota'));
        } catch (\InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
            redirigir('metas/entrega/' . (int) $e['id']);
        }
        Audit::record('metas::enviar', 'correcto', $e['meta_id'] . ' ' . $e['anio'] . '-T' . $e['trimestre'] . ' (' . $e['puesto'] . ')');
        $t = Puestos::supervisor($e['puesto']);
        if ($t && !empty($t['email'])) {
            \App\Modules\Notificaciones\Notificaciones::crear($t['email'], 'Evidencia por revisar: meta ' . $e['meta_id'],
                Puestos::nombre($e['puesto']) . ' envió la evidencia de ' . $e['anio'] . '-T' . $e['trimestre'] . '. Revísala y acéptala o regrésala con observaciones.',
                'metas/entrega/' . (int) $e['id'], 'metas');
        }
        unset($_SESSION['_pendientes']);
        flash('exito', 'Evidencia enviada. Quien supervisa tu área la revisará.');
        redirigir('metas/entrega/' . (int) $e['id']);
    }

    public function revisar(string $id): void
    {
        $e = $this->entregaVisible($id);
        if (!Puestos::revisa($e['puesto'])) {
            $this->noEncontrado();
        }
        $acepta = ($_POST['decision'] ?? '') === 'aceptar';
        try {
            Metas::revisar($e, $acepta, $this->post('observaciones'));
        } catch (\InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
            redirigir('metas/entrega/' . (int) $e['id']);
        }
        if ($acepta) {
            Comisiones::revisarCumplimiento($e);
        }
        Audit::record('metas::revisar', 'correcto', $e['meta_id'] . ' ' . $e['anio'] . '-T' . $e['trimestre'] . ': ' . ($acepta ? 'aceptada' : 'con observaciones'));
        $t = Puestos::titular($e['puesto']);
        if ($t && !empty($t['email'])) {
            \App\Modules\Notificaciones\Notificaciones::crear($t['email'],
                ($acepta ? 'Evidencia aceptada: meta ' : 'Evidencia con observaciones: meta ') . $e['meta_id'],
                $acepta ? 'Se aceptó la evidencia de ' . $e['anio'] . '-T' . $e['trimestre'] . '.'
                    : 'Se regresó la evidencia de ' . $e['anio'] . '-T' . $e['trimestre'] . " con estas observaciones:\n\n" . $this->post('observaciones'),
                'metas/entrega/' . (int) $e['id'], 'metas');
        }
        flash('exito', $acepta ? 'Evidencia aceptada.' : 'Evidencia regresada con observaciones.');
        redirigir('metas/entrega/' . (int) $e['id']);
    }

    public function evidencia(string $id): never
    {
        $e = $this->entregaVisible($id);
        $ruta = Metas::rutaEvidencia($e);
        if ($ruta === null) {
            $this->noEncontrado();
        }
        Audit::record('metas::descargar', 'correcto', $e['meta_id'] . ' ' . $e['anio'] . '-T' . $e['trimestre']);
        $nombre = preg_replace('/[^\w.\- ]+/u', '_', (string) ($e['evidencia_nombre'] ?: 'evidencias.zip'));
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    public function programacion(string $id): void
    {
        if (!Puestos::configura()) {
            $this->noEncontrado();
        }
        $a = Metas::asignacion((int) $id);
        if (!$a) {
            $this->noEncontrado();
        }
        $this->vista('programacion', [
            'titulo' => 'Programación de la meta ' . $a['meta_id'],
            'a' => $a,
            'filas' => Metas::programacionDe((int) $a['id']),
            'bitacora' => Metas::bitacora((int) $a['id']),
        ]);
    }

    public function reprogramar(string $id): void
    {
        if (!Puestos::configura()) {
            $this->noEncontrado();
        }
        $a = Metas::asignacion((int) $id);
        if (!$a) {
            $this->noEncontrado();
        }
        $filas = [];
        foreach ((array) ($_POST['fila'] ?? []) as $pid => $f) {
            if (is_array($f)) {
                $filas[(int) $pid] = ['cantidad' => (string) ($f['cantidad'] ?? ''), 'fecha_limite' => (string) ($f['fecha_limite'] ?? '')];
            }
        }
        try {
            $n = Metas::reprogramar($a, $this->post('puesto'), $filas);
        } catch (\InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
            redirigir('metas/programacion/' . (int) $a['id']);
        }
        Audit::record('metas::programacion', 'correcto', $a['meta_id'] . ' (' . $a['puesto'] . '): ' . $n . ' cambio(s)');
        flash('exito', $n ? 'Programación actualizada (' . $n . ' cambio(s) en la bitácora).' : 'No hubo cambios.');
        redirigir('metas/programacion/' . (int) $a['id']);
    }
}

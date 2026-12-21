<?php
declare(strict_types=1);

namespace App\Modules\Metas;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\View;
use App\Modules\Metas\Services\Avisos;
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

    public function index(): void
    {
        if (!Puestos::disponible()) {
            $this->noEncontrado();
        }
        $periodo = Metas::periodo($_GET);
        $visibles = Puestos::visibles();
        $mios = Puestos::mios();
        $filtro = (string) ($_GET['puesto'] ?? '');
        $lista = $filtro !== '' && in_array($filtro, $visibles, true) ? [$filtro] : ($mios ?: $visibles);
        $tableros = [];
        if (Puestos::veTodo()) {
            $tableros[] = ['titulo' => 'Todas las áreas', 'nota' => 'Todas las metas del plan, por puesto responsable.',
                'filas' => Metas::tablero(array_keys(Puestos::PUESTOS), $periodo)];
        }
        if (in_array('SA', $mios, true) || Puestos::esAdmin()) {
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
        if ($supervisados && !Puestos::veTodo()) {
            $tableros[] = ['titulo' => 'Áreas que supervisas', 'nota' => 'Puestos cuyas evidencias revisas.', 'filas' => Metas::tablero(array_values(array_unique($supervisados)), $periodo)];
        }
        $this->vista('index', [
            'titulo' => 'Metas del Plan de Desarrollo',
            'periodo' => $periodo,
            'entregas' => Metas::entregas($lista, $periodo),
            'lista' => $lista,
            'mios' => $mios,
            'visibles' => $visibles,
            'filtro' => $filtro,
            'tableros' => $tableros,
            'porRevisar' => self::unaPorTarea(array_filter(Metas::entregas(array_values(array_filter($visibles, [Puestos::class, 'revisa'])), ['tipo' => 'todo', 'valor' => '']),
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

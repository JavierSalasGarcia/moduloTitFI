<?php
declare(strict_types=1);

namespace App\Modules\Metas;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\View;
use App\Core\BuscadorPersonas;
use App\Modules\Metas\Services\Avisos;
use App\Modules\Metas\Services\Comisiones;
use App\Modules\Metas\Services\Fichas;
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;
use App\Modules\Metas\Services\Tablero;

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
        $r = [];
        $hoy = date('Y-m-d');
        foreach (Comisiones::mias() as $c) {
            if ($c['mi_estado'] === 'invitado' && $c['estado'] === 'abierta') {
                $r[] = ['tipo' => 'Invitación a una comisión', 'texto' => $c['metas'] . ' (' . $c['anio'] . '): ' . mb_strimwidth((string) $c['actividad'], 0, 90, '…'),
                    'enlace' => Fichas::rutaComision($c), 'fecha' => date('Y-m-d H:i:s')];
            } elseif ($c['mi_estado'] === 'aceptado' && $c['estado'] === 'aprobada' && ($e = Metas::entrega((int) $c['entrega_id']))) {
                foreach (Metas::delAnio($e) as $p) {
                    if (in_array($p['estado'], ['pendiente', 'observaciones'], true) && ((int) $p['trimestre'] === Metas::trimestre() || $p['fecha_limite'] < $hoy) && (int) $p['anio'] === (int) date('Y')) {
                        $r[] = ['tipo' => 'Tu comisión del Plan de Desarrollo', 'texto' => $p['meta_id'] . ' (' . $p['anio'] . '-T' . $p['trimestre'] . '): ' . mb_strimwidth((string) $c['actividad'], 0, 90, '…'),
                            'enlace' => 'metas/entrega/' . (int) $p['id'], 'fecha' => $p['fecha_limite'] . ' 00:00:00'];
                        break;
                    }
                }
            }
        }
        if (!$mios) {
            return $r;
        }
        $vistas = [];
        foreach (Metas::entregas($mios, ['tipo' => 'anio', 'valor' => date('Y')]) as $e) {
            if (isset($vistas[Metas::claveTarea($e)]) || Comisiones::aprobada($e)) {
                continue;   // misma tarea para varias metas, o la atiende una comisión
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
            'firmaConstancia' => empty($c['firma_constancia_id']) ? '' : (string) \App\Core\Database::valor('SELECT estado FROM firma_solicitudes WHERE id = ?', [(int) $c['firma_constancia_id']]),
            'propuestos' => Comisiones::propuestos($e),
            'solicitudes' => $sol,
            'administra' => self::administra($e),
            'apruebaSA' => self::apruebaSA(),
            'envioDesde' => Comisiones::envioDesde($e),
            'responsable' => Comisiones::esResponsable($e),
            'numeroFicha' => Fichas::identificador($e),
            'rutaFicha' => Fichas::ruta($e),
        ]);
    }

    /** Quien ocupa el puesto (o la administración) forma la comisión y la envía a los Consejos. */
    private static function administra(array $e): bool
    {
        return in_array($e['puesto'], Puestos::mios(), true) || Puestos::esAdmin();
    }

    /** El Subdirector Académico (Secretario de los HH. Consejos) aprueba las comisiones y emite las constancias. */
    private static function apruebaSA(): bool
    {
        return in_array('SA', Puestos::mios(), true) || Puestos::esAdmin();
    }

    public function comision(string $id): void
    {
        $e = $this->entregaVisible($id);
        $accion = (string) ($_POST['accion'] ?? '');
        $volver = 'metas/tarea/' . (int) $e['id'] . '#comision';
        try {
            if (in_array($accion, ['aprobar', 'constancia'], true)) {
                if (!self::apruebaSA()) {
                    $this->noEncontrado();
                }
                $msg = $accion === 'aprobar' ? Comisiones::aprobar($e) : Comisiones::emitirConstancia($e);
            } else {
                if (!self::administra($e)) {
                    $this->noEncontrado();
                }
                $msg = match ($accion) {
                    'invitar' => 'Invitación enviada a ' . Comisiones::invitar($e, array_map('intval', (array) ($_POST['integrantes'] ?? [])), (string) ($_POST['papel'] ?? 'colaborador')) . ' persona(s).',
                    'papel' => (function () use ($e): string { Comisiones::cambiarPapel($e, (int) ($_POST['usuario'] ?? 0), (string) ($_POST['papel'] ?? '')); return 'Papel actualizado.'; })(),
                    'cerrar' => Comisiones::cerrar($e),
                    'quitar' => (function () use ($e): string { Comisiones::quitar($e, (int) ($_POST['usuario'] ?? 0)); return 'Se quitó de la comisión.'; })(),
                    'enviar' => Comisiones::enviar($e),
                    default => throw new \InvalidArgumentException('Acción no válida.'),
                };
            }
        } catch (\InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
            redirigir($volver);
        }
        Audit::record('metas::comision', 'correcto', $accion . ' · ' . $e['puesto'] . ' ' . $e['anio'] . ' ' . $e['meta_id']);
        flash('exito', $msg);
        redirigir($volver);
    }

    /** Catálogo de comisiones: un PDF por área y, para quien las ve todas, las comisiones formadas. */
    public function catalogo(): void
    {
        $this->vista('catalogo', [
            'titulo' => 'Catálogo de comisiones ' . Fichas::ANIO,
            'areas' => Fichas::areas(),
            'comisiones' => Puestos::veComisiones() ? Comisiones::todas() : [],
            'mias' => Comisiones::mias(),
        ]);
    }

    public function catalogoPdf(string $puesto): never
    {
        if (!isset(Puestos::PUESTOS[$puesto]) || !Fichas::catalogo($puesto)) {
            $this->noEncontrado();
        }
        $pdf = Fichas::pdf($puesto);
        $nombre = 'Catalogo_comisiones_' . Fichas::ANIO . '_' . $puesto . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $nombre . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    /** Página del QR de la ficha: cualquier persona con cuenta se propone; la invitada acepta o rechaza. */
    public function proponer(string $codigo): void
    {
        $e = Fichas::porCodigo($codigo);
        if (!$e) {
            $this->noEncontrado();
        }
        $c = Comisiones::de($e);
        $uid = (int) \App\Core\Auth::id();
        $mi = null;
        foreach ($c['miembros'] ?? [] as $m) {
            if ((int) $m['id'] === $uid) {
                $mi = $m['estado'];
            }
        }
        $this->vista('proponer', [
            'titulo' => 'Comisión del Plan de Desarrollo',
            'e' => $e,
            'anio' => Metas::delAnio($e),
            'comision' => $c,
            'disponible' => Comisiones::disponible($c),
            'propuesto' => Comisiones::sePropuso($e, $uid),
            'mi' => $mi,
            'administra' => self::administra($e),
            'ruta' => Fichas::ruta($e),
            'codigo' => Fichas::codigo($e),
            'numero' => Fichas::numero($e),
        ]);
    }

    public function proponerAccion(string $codigo): void
    {
        $e = Fichas::porCodigo($codigo);
        if (!$e) {
            $this->noEncontrado();
        }
        $uid = (int) \App\Core\Auth::id();
        $accion = (string) ($_POST['accion'] ?? '');
        try {
            match ($accion) {
                'proponer' => Comisiones::proponer($e, $uid, false, (string) ($_POST['papel'] ?? 'colaborador')),
                'retirar' => Comisiones::proponer($e, $uid, true),
                'aceptar' => Comisiones::responder($e, $uid, true),
                'rechazar' => Comisiones::responder($e, $uid, false),
                default => throw new \InvalidArgumentException('Acción no válida.'),
            };
        } catch (\InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
            redirigir(Fichas::ruta($e));
        }
        Audit::record('metas::comision', 'correcto', $accion . ' · ' . $e['puesto'] . ' ' . $e['anio'] . ' ' . $e['meta_id']);
        unset($_SESSION['_pendientes']);
        flash('exito', ['proponer' => 'Listo, te postulaste. La coordinación verá tu postulación, decidirá tu papel y, si te elige, te llegará la invitación.',
            'retirar' => 'Retiraste tu postulación.', 'aceptar' => 'Aceptaste la invitación. Ya formas parte de la comisión.',
            'rechazar' => 'Rechazaste la invitación.'][$accion]);
        redirigir(Fichas::ruta($e));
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
        if (Puestos::soloComisiones()) {
            // Profesor sin puesto de área: solo los catálogos de comisiones y el seguimiento de las suyas.
            $this->vista('profesor', [
                'titulo' => 'Metas del Plan de Desarrollo',
                'areas' => Fichas::areas(),
                'mias' => Comisiones::delProfesor((int) \App\Core\Auth::id()),
            ]);
            return;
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
            'porRevisar' => self::unaPorTarea(array_filter(Metas::entregas($filtro !== '' ? [$filtro] : array_keys(Puestos::PUESTOS), ['tipo' => 'todo', 'valor' => '']),
                static fn(array $e): bool => $e['estado'] === 'enviada' && Puestos::revisaEntrega($e))),
            'misComisiones' => Comisiones::mias(),
            'configura' => Puestos::configura(),
        ]);
    }

    /** Tablero general: por eje y proyecto, por área o la lista de metas con filtros. */
    public function tablero(): void
    {
        if (!Puestos::veTablero()) {
            $this->noEncontrado();
        }
        $puesto = (string) ($_GET['area'] ?? '');
        $puesto = isset(Puestos::PUESTOS[$puesto]) ? $puesto : '';
        $color = (string) ($_GET['color'] ?? '');
        $color = isset(Tablero::COLORES[$color]) ? $color : '';
        $proyecto = ctype_digit((string) ($_GET['proyecto'] ?? '')) ? (int) $_GET['proyecto'] : 0;
        $vista = in_array($_GET['vista'] ?? '', ['ejes', 'areas', 'metas'], true) ? (string) $_GET['vista'] : 'ejes';
        $metas = Tablero::metas($puesto !== '' ? $puesto : null);
        if ($proyecto) {
            $metas = array_filter($metas, static fn(array $m): bool => (int) $m['proyecto'] === $proyecto);
        }
        $filtra = $puesto !== '' || $proyecto || $color !== '';
        $areas = [];
        if ($vista === 'areas' && !$filtra) {
            foreach (array_keys(Puestos::PUESTOS) as $p) {
                if ($suyas = Tablero::metas($p)) {
                    $areas[$p] = $suyas;
                }
            }
        }
        $this->vista('tablero', [
            'titulo' => 'Tablero del Plan de Desarrollo', 'modo' => $filtra ? 'metas' : $vista,
            'metas' => $metas, 'areas' => $areas, 'puesto' => $puesto, 'proyecto' => $proyecto, 'color' => $color,
        ]);
    }

    /** Una meta del tablero: avance por área y por trimestre, con sus entregas. */
    public function tableroMeta(string $meta): void
    {
        $m = Puestos::veTablero() ? (Tablero::metas()[strtoupper($meta)] ?? null) : null;
        if (!$m) {
            $this->noEncontrado();
        }
        $this->vista('tablero_meta', ['titulo' => 'Meta ' . $m['id'], 'm' => $m, 'trimestres' => Tablero::trimestres($m)]);
    }

    private function entregaVisible(string $id): array
    {
        $e = Metas::entrega((int) $id);
        if (!$e || !(in_array($e['puesto'], Puestos::visibles(), true) || Puestos::veComisiones() || Comisiones::esIntegrante($e) || Puestos::revisaEntrega($e))) {
            $this->noEncontrado();
        }
        return $e;
    }

    /** Sube la evidencia: con comisión aprobada, sus integrantes; sin ella, quien ocupa el puesto. */
    private static function sube(array $e): bool
    {
        if (Puestos::esAdmin()) {
            return true;
        }
        return Comisiones::aprobada($e) ? Comisiones::esIntegrante($e) : in_array($e['puesto'], Puestos::mios(), true);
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
            'puedeEnviar' => self::sube($e),
            'puedeRevisar' => Puestos::revisaEntrega($e),
            'comision' => Comisiones::de($e),
            'responsable' => Comisiones::esResponsable($e),
            'revisa' => Comisiones::aprobada($e) ? Puestos::nombre($e['puesto']) : Puestos::nombre(Puestos::validador($e['puesto'])),
            'configura' => Puestos::configura(),
        ]);
    }

    public function enviar(string $id): void
    {
        $e = $this->entregaVisible($id);
        if (!self::sube($e)) {
            $this->noEncontrado();
        }
        try {
            if (mb_strlen(trim($this->post('nota'))) < 10) {
                throw new \InvalidArgumentException('Describe qué contienen los archivos que subes; quien revisa lo verá junto a la evidencia.');
            }
            Metas::enviar($e, $_FILES['evidencia'] ?? [], $_POST['logrado'] ?? null, $this->post('nota'));
        } catch (\InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
            redirigir('metas/entrega/' . (int) $e['id']);
        }
        Audit::record('metas::enviar', 'correcto', $e['meta_id'] . ' ' . $e['anio'] . '-T' . $e['trimestre'] . ' (' . $e['puesto'] . ')');
        $t = Puestos::quienRevisa($e);
        if ($t && !empty($t['email'])) {
            \App\Modules\Notificaciones\Notificaciones::crear($t['email'], 'Evidencia por revisar: meta ' . $e['meta_id'],
                (Comisiones::aprobada($e) ? 'La comisión de ' : '') . Puestos::nombre($e['puesto']) . ' envió la evidencia de ' . $e['anio'] . '-T' . $e['trimestre'] . '. Revísala y acéptala o regrésala con observaciones.',
                'metas/entrega/' . (int) $e['id'], 'metas', null, true);
        }
        unset($_SESSION['_pendientes']);
        flash('exito', 'Evidencia enviada. ' . (Comisiones::aprobada($e) ? 'La coordinación la revisará.' : 'La ' . Puestos::nombre(Puestos::validador($e['puesto'])) . ' la revisará.'));
        redirigir('metas/entrega/' . (int) $e['id']);
    }

    public function revisar(string $id): void
    {
        $e = $this->entregaVisible($id);
        if (!Puestos::revisaEntrega($e)) {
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
        $avisar = [Puestos::titular($e['puesto'])];
        if (Comisiones::aprobada($e)) {
            $avisar = array_merge($avisar, Comisiones::de($e)['aceptados']);
        }
        foreach (array_filter($avisar) as $t) {
            if (empty($t['email']) || (int) $t['id'] === (int) \App\Core\Auth::id()) {
                continue;
            }
            \App\Modules\Notificaciones\Notificaciones::crear($t['email'],
                ($acepta ? 'Evidencia aceptada: meta ' : 'Evidencia con observaciones: meta ') . $e['meta_id'],
                $acepta ? 'Se aceptó la evidencia de ' . $e['anio'] . '-T' . $e['trimestre'] . '.'
                    : 'Se regresó la evidencia de ' . $e['anio'] . '-T' . $e['trimestre'] . " con estas observaciones:\n\n" . $this->post('observaciones'),
                'metas/entrega/' . (int) $e['id'], 'metas', null, true);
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

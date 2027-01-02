<?php
declare(strict_types=1);

namespace App\Modules\Reinscripciones;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\BuscadorPersonas;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;
use App\Modules\Firmas\Trazo;
use App\Modules\Padron\PadronController;
use App\Modules\Perfil\DatosRequeridos;
use App\Modules\Reinscripciones\Services\Citas;
use App\Modules\Reinscripciones\Services\Reinscripciones;
use App\Modules\Reinscripciones\Services\CargaHorarios;
use App\Modules\Reinscripciones\Services\Recomendacion;
use App\Modules\Reinscripciones\Services\Traslapes;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Movimientos de reinscripción: captura del alumno, bandeja del revisor (Coordinador de Docencia de la licenciatura, o quien se
 * designe para Inglés y Propedéuticas), configuración de la Subdirección Académica y verificación pública del formato.
 * Ver docs/REINSCRIPCIONES.md.
 */
final class ReinscripcionesController extends Controller
{
    // ------------------------------------------------------------------ condiciones del menú y proveedores

    public static function esRevisor(): bool
    {
        try {
            return Auth::id() > 0 && Reinscripciones::ambitosQueRevisa(Auth::id()) !== [];
        } catch (Throwable) {
            return false;
        }
    }

    public static function puedeConfigurar(): bool
    {
        return PadronController::puedeValidar();
    }

    public static function pendientes(): array
    {
        $r = [];
        try {
            if (self::esRevisor()) {
                $n = count(Reinscripciones::porRevisar(Auth::id()));
                if ($n) {
                    $r[] = ['tipo' => 'Reinscripción', 'texto' => $n === 1 ? 'Una solicitud de movimientos de reinscripción por revisar' : "$n solicitudes de movimientos de reinscripción por revisar",
                        'enlace' => 'reinscripciones/revision', 'fecha' => null];
                }
            }
            if (Auth::tieneRol('alumno')) {
                foreach (Database::todas("SELECT id, ambito, devuelta_en FROM reins_solicitudes WHERE usuario_id = ? AND estado = 'devuelta'", [Auth::id()]) as $s) {
                    $r[] = ['tipo' => 'Reinscripción', 'texto' => 'Tu solicitud de reinscripción (' . Reinscripciones::nombreAmbito((string) $s['ambito']) . ') volvió con observaciones: corrígela y reenvíala',
                        'enlace' => 'reinscripciones/solicitud/' . $s['ambito'], 'fecha' => $s['devuelta_en']];
                }
            }
        } catch (Throwable $e) {
            error_log('Reinscripciones, pendientes: ' . $e->getMessage());
        }
        return $r;
    }

    public static function porFirmar(): array
    {
        if (!self::esRevisor()) {
            return [];
        }
        $r = [];
        foreach (Reinscripciones::porRevisar(Auth::id()) as $s) {
            $r[] = ['tipo' => 'Reinscripción', 'texto' => 'Movimientos de reinscripción ' . $s['periodo'] . ' · ' . $s['alumno'] . ' (' . $s['ambito'] . ')',
                'enlace' => 'reinscripciones/revision/' . (int) $s['id'], 'fecha' => $s['enviada_en']];
        }
        return $r;
    }

    // ------------------------------------------------------------------ utilidades

    private function negar(string $detalle): never
    {
        Audit::record('reinscripciones::acceso', 'denegado', $detalle);
        http_response_code(403);
        View::render('errores/403', ['titulo' => 'Acceso restringido']);
        exit;
    }

    private function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function periodo(): array
    {
        $p = Reinscripciones::periodo();
        if ($p === null) {
            flash('alerta', 'Aún no hay un periodo de reinscripción configurado.');
            redirigir('');
        }
        return $p;
    }

    private function solicitudOVacio(string $id): array
    {
        $s = ctype_digit($id) ? Reinscripciones::solicitud((int) $id) : null;
        if ($s === null) {
            http_response_code(404);
            View::render('errores/403', ['titulo' => 'Página no encontrada']);
            exit;
        }
        return $s;
    }

    /** Alumno dueño, revisor del ámbito o Subdirección Académica. */
    private function puedeVer(array $s): bool
    {
        return (int) $s['usuario_id'] === Auth::id() || Reinscripciones::puedeRevisar($s, Auth::id()) || self::puedeConfigurar();
    }

    // ------------------------------------------------------------------ alumno

    public function index(): void
    {
        if (!Auth::tieneRol('alumno')) {
            if (self::esRevisor()) {
                redirigir('reinscripciones/revision');
            }
            if (self::puedeConfigurar()) {
                redirigir('reinscripciones/configuracion');
            }
            $this->negar('No es alumno');
        }
        $periodo = $this->periodo();
        $alumno = Reinscripciones::alumno(Auth::id());
        $this->vista('index', [
            'titulo' => 'Movimientos de reinscripción',
            'periodo' => $periodo,
            'alumno' => $alumno,
            'ambitos' => $alumno['ok'] ? Reinscripciones::ambitos($alumno) : [],
            'solicitudes' => $alumno['ok'] ? Reinscripciones::delAlumno((int) $periodo['id'], Auth::id()) : [],
        ]);
    }

    /** Datos del alumno para su fecha de reinscripción y formulario para pedir que se corrijan. */
    public function datos(): void
    {
        if (DatosRequeridos::tipo() !== 'alumno') {
            $this->negar('No es alumno');
        }
        $u = Auth::usuario() ?? [];
        $this->vista('datos', [
            'titulo' => 'Mis datos de reinscripción',
            'cita' => Citas::deAlumno(Auth::id(), (string) ($u['nombre'] ?? ''), $this->periodo()),
            'abierta' => Citas::abierta(Auth::id()),
            'atendida' => Citas::ultimaAtendida(Auth::id()),
            'programa' => (string) (Database::valor('SELECT nombre FROM programas WHERE id = ?', [(int) ($u['programa_id'] ?? 0)]) ?: ''),
        ]);
    }

    public function solicitarRevision(): void
    {
        if (DatosRequeridos::tipo() !== 'alumno') {
            $this->negar('No es alumno');
        }
        try {
            if (AccessControl::limited('reins_revision:' . Auth::id(), 10, 3600)) {
                throw new InvalidArgumentException('Espera un momento antes de volver a intentarlo.');
            }
            Citas::solicitar(Auth::id(), (array) ($_POST['datos'] ?? []), $this->post('mensaje'));
            \App\Core\PorHacer::avisar(\App\Core\PorHacer::subdireccion(), 'Datos de alumnos por corregir', 'Hay alumnos que piden corregir sus datos de reinscripción.', 'padron/validar', 'reinscripciones');
            flash('exito', 'Tu solicitud llegó a la Subdirección Académica. Te avisaremos aquí cuando se atienda.');
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('reinscripciones/datos');
    }

    public function editar(string $ambito): void
    {
        [$periodo, $alumno, $ambitos, $s] = $this->contextoAlumno($ambito);
        if (!Reinscripciones::editable($s, $periodo)) {
            if ($s) {
                redirigir('reinscripciones/solicitudes/' . (int) $s['id']);
            }
            flash('alerta', $periodo['antes'] ? 'La captura abre el ' . date('d/m/Y', strtotime((string) $periodo['inicio'])) . '.' : 'El periodo de captura ya cerró.');
            redirigir('reinscripciones');
        }
        $catalogo = Reinscripciones::catalogoDeAmbito($alumno, $ambito);
        $grupos = Traslapes::grupos((int) $periodo['id'], array_keys($catalogo));
        $propia = ['tipo' => (string) ($s['tipo'] ?? 'movimientos'), 'altas' => $s['altas'] ?? [], 'bajas' => $s['bajas'] ?? []];
        // Al corregir se vuelve a considerar todo: el dictamen anterior del revisor no quita movimientos de la semana.
        foreach (['altas', 'bajas'] as $k) {
            $propia[$k] = array_map(static fn(array $m): array => ['clave' => $m['clave'], 'nombre' => $m['nombre'], 'grupo' => $m['grupo']], $propia[$k]);
        }
        [$semana, $recomendacion] = self::guia($periodo, $alumno, $ambito, $propia);
        $this->vista('editar', [
            'grupos' => array_map(static fn(array $g): array => array_map(static fn(array $x): array => ['g' => $x['grupo'], 't' => $x['texto']], array_values($g)), $grupos),
            'inscritas' => array_column(Traslapes::horario((int) $periodo['id'], $alumno['cuenta'])['clases'] ?? [], 'grupo', 'clave'),
            'semana' => $semana,
            'recomendacion' => $recomendacion,
            'paraRevisor' => false,
            'titulo' => 'Solicitud de movimientos · ' . $ambitos[$ambito]['nombre'],
            'periodo' => $periodo,
            'alumno' => $alumno,
            'ambito' => $ambito,
            'ambitoNombre' => $ambitos[$ambito]['nombre'],
            'esCarrera' => $ambito === $alumno['siglas'],
            'catalogo' => $catalogo,
            's' => $s,
            'revisor' => Reinscripciones::revisor($ambito),
        ]);
    }

    /** @return array{0:array,1:array,2:array,3:?array} */
    private function contextoAlumno(string $ambito): array
    {
        if (!Auth::tieneRol('alumno')) {
            $this->negar('No es alumno');
        }
        $periodo = $this->periodo();
        $alumno = Reinscripciones::alumno(Auth::id());
        if (!$alumno['ok']) {
            redirigir('reinscripciones');
        }
        $ambitos = Reinscripciones::ambitos($alumno);
        $ambito = strtoupper($ambito);
        if (!isset($ambitos[$ambito])) {
            redirigir('reinscripciones');
        }
        $s = Reinscripciones::delAlumno((int) $periodo['id'], Auth::id())[$ambito] ?? null;
        return [$periodo, $alumno, $ambitos, $s];
    }

    /** Renglones de altas o bajas del formulario. @return array<int,array{clave:string,grupo:string}> */
    private static function leer(string $campo): array
    {
        $grupos = (array) ($_POST[$campo . '_grupo'] ?? []);
        $r = [];
        foreach (array_slice((array) ($_POST[$campo . '_clave'] ?? []), 0, 20) as $i => $c) {
            $g = $grupos[$i] ?? '';
            $r[] = ['clave' => is_string($c) ? $c : '', 'grupo' => is_string($g) ? $g : ''];
        }
        return $r;
    }

    /** La semana con lo que el alumno tiene en pantalla, sin guardar nada. */
    public function semana(string $ambito): void
    {
        [$periodo, $alumno] = $this->contextoAlumno($ambito);
        $ambito = strtoupper($ambito);
        if (AccessControl::limited('reins_semana:' . Auth::id(), 400, 600)) {
            $this->json(['ok' => false, 'error' => 'Espera un momento para volver a comprobar tu horario.'], 429);
        }
        $catalogo = Reinscripciones::catalogoDeAmbito($alumno, $ambito);
        $propia = ['tipo' => $this->post('tipo') === 'baja_temporal' ? 'baja_temporal' : 'movimientos'];
        foreach (['alta' => 'altas', 'baja' => 'bajas'] as $campo => $k) {
            $propia[$k] = [];
            foreach (self::leer($campo) as $m) {
                if (isset($catalogo[$m['clave']])) {
                    $propia[$k][] = ['clave' => $m['clave'], 'nombre' => (string) $catalogo[$m['clave']]['nombre'], 'grupo' => mb_substr(trim($m['grupo']), 0, 12)];
                }
            }
        }
        $this->responderSemana(self::guia($periodo, $alumno, $ambito, $propia), false);
    }

    /** Semana resultante y asignaturas sugeridas de lo que captura el alumno. @return array{0:?array,1:?array} */
    private static function guia(array $periodo, array $alumno, string $ambito, array $propia): array
    {
        $ambito = strtoupper($ambito);
        $otras = Traslapes::otras((int) $periodo['id'], Auth::id(), $ambito);
        $semana = Traslapes::semana((int) $periodo['id'], $alumno['plan_version'], $alumno['cuenta'], $propia, $otras);
        return [$semana, Recomendacion::para($periodo, $alumno['plan_version'], $alumno['cuenta'], $ambito, $propia, $otras, $semana)];
    }

    /** La semana según lo que el revisor va marcando: lo que no procede no cuenta. */
    public function semanaRevision(string $id): void
    {
        $s = $this->solicitudRevisor($id);
        if (AccessControl::limited('reins_semana:' . Auth::id(), 400, 600)) {
            $this->json(['ok' => false, 'error' => 'Espera un momento para volver a comprobar el horario.'], 429);
        }
        $mov = (array) ($_POST['mov'] ?? []);
        foreach (['altas', 'bajas'] as $k) {
            foreach ($s[$k] as &$m) {
                $d = $mov[(int) $m['id']]['dictamen'] ?? '';
                $m['dictamen'] = in_array($d, ['procede', 'no_procede'], true) ? $d : 'pendiente';
            }
            unset($m);
        }
        $semana = self::semanaDe($s, true);
        $this->responderSemana([$semana, self::recomendacionDe($s, $semana)], true);
    }

    /** Semana de una solicitud guardada, para quien la revisa o su alumno. */
    private static function semanaDe(array $s, bool $revision): ?array
    {
        $propia = $s;
        if ($s['tipo'] === 'baja_temporal' && ($_POST['global'] ?? '') === 'no_procede') {
            $propia = ['tipo' => 'movimientos', 'altas' => [], 'bajas' => []];
        }
        return Traslapes::semana((int) $s['periodo_id'], (string) $s['plan_version'], (string) $s['cuenta'], $propia,
            Traslapes::otras((int) $s['periodo_id'], (int) $s['usuario_id'], (string) $s['ambito']), $revision);
    }

    /** Asignaturas sugeridas para quien revisa una solicitud. */
    private static function recomendacionDe(array $s, ?array $semana): ?array
    {
        return Recomendacion::para(['id' => $s['periodo_id'], 'clave' => $s['periodo']], (string) $s['plan_version'], (string) $s['cuenta'], (string) $s['ambito'], $s,
            Traslapes::otras((int) $s['periodo_id'], (int) $s['usuario_id'], (string) $s['ambito']), $semana, true);
    }

    /** @param array{0:?array,1:?array} $guia semana y asignaturas sugeridas */
    private function responderSemana(array $guia, bool $paraRevisor): never
    {
        [$semana, $recomendacion] = $guia;
        ob_start();
        (static function (?array $semana): void { require __DIR__ . '/views/_semana.php'; })($semana);
        $html = (string) ob_get_clean();
        ob_start();
        (static function (?array $recomendacion, bool $paraRevisor): void { require __DIR__ . '/views/_recomendacion.php'; })($recomendacion, $paraRevisor);
        $this->json(['ok' => true, 'html' => $html, 'sugeridas' => (string) ob_get_clean(), 'bloquea' => (bool) ($semana['bloquea'] ?? false)]);
    }

    public function guardar(string $ambito): void
    {
        [$periodo, $alumno] = $this->contextoAlumno($ambito);
        $ambito = strtoupper($ambito);
        $enviar = $this->post('accion') === 'enviar';
        try {
            $id = Reinscripciones::guardar(Auth::id(), $alumno, $periodo, $ambito, $this->post('tipo'), $this->post('motivo'), self::leer('alta'), self::leer('baja'), $enviar);
            Audit::record('reinscripciones', 'correcto', ($enviar ? 'Envía' : 'Guarda') . ' solicitud #' . $id);
            if ($enviar) {
                \App\Core\PorHacer::avisar((int) (Reinscripciones::revisor($ambito)['id'] ?? 0), 'Solicitudes de reinscripción por revisar', 'Hay solicitudes de ' . Reinscripciones::nombreAmbito($ambito) . ' que esperan tu revisión.', 'reinscripciones/revision', 'reinscripciones');
            }
            flash('exito', $enviar ? 'Tu solicitud se envió a revisión. Te avisaremos en «Pendientes» si vuelve con observaciones.' : 'Tu solicitud quedó guardada como borrador.');
            redirigir($enviar ? 'reinscripciones/solicitudes/' . $id : 'reinscripciones/solicitud/' . $ambito);
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('reinscripciones/solicitud/' . $ambito);
        }
    }

    public function descartar(string $id): void
    {
        $s = $this->solicitudOVacio($id);
        if ((int) $s['usuario_id'] !== Auth::id()) {
            $this->negar('Descartar solicitud ajena');
        }
        Reinscripciones::descartar((int) $s['id'], Auth::id());
        flash('exito', 'Se descartó el borrador.');
        redirigir('reinscripciones');
    }

    public function ver(string $id): void
    {
        $s = $this->solicitudOVacio($id);
        if (!$this->puedeVer($s)) {
            $this->negar('Ver solicitud #' . (int) $s['id']);
        }
        // Con la solicitud ya enviada se muestra la semana hasta que se resuelve; después manda el formato.
        $this->vista('ver', ['semana' => in_array($s['estado'], ['enviada', 'reenviada'], true) ? self::semanaDe($s, (int) $s['usuario_id'] !== Auth::id()) : null,
            'titulo' => 'Solicitud de movimientos de reinscripción', 's' => $s, 'esAlumno' => (int) $s['usuario_id'] === Auth::id(),
            'esRevisor' => Reinscripciones::puedeRevisar($s, Auth::id())]);
    }

    public function pdf(string $id): void
    {
        $s = $this->solicitudOVacio($id);
        if (!$this->puedeVer($s)) {
            $this->negar('PDF solicitud #' . (int) $s['id']);
        }
        $f = $s['estado'] === 'autorizada' && $s['pdf'] ? Reinscripciones::carpeta() . '/' . basename((string) $s['pdf']) : '';
        if ($f === '' || !is_file($f)) {
            http_response_code(404);
            exit('El formato solo está disponible cuando la solicitud se autoriza.');
        }
        Audit::record('reinscripciones', 'correcto', 'Descarga formato #' . (int) $s['id']);
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="reinscripcion-' . $s['periodo'] . '-' . $s['ambito'] . '.pdf"');
        header('Content-Length: ' . filesize($f));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        readfile($f);
        exit;
    }

    // ------------------------------------------------------------------ revisor

    public function bandeja(): void
    {
        if (!self::esRevisor()) {
            $this->negar('Bandeja de reinscripciones');
        }
        $periodo = $this->periodo();
        $estado = (string) ($_GET['estado'] ?? '');
        $this->vista('bandeja', [
            'titulo' => 'Revisar movimientos de reinscripción',
            'periodo' => $periodo,
            'estado' => $estado,
            'filas' => Reinscripciones::bandeja(Auth::id(), (int) $periodo['id'], $estado),
            'ambitos' => array_map([Reinscripciones::class, 'nombreAmbito'], array_combine($a = Reinscripciones::ambitosQueRevisa(Auth::id()), $a)),
        ]);
    }

    private function solicitudRevisor(string $id): array
    {
        $s = $this->solicitudOVacio($id);
        if (!Reinscripciones::puedeRevisar($s, Auth::id())) {
            $this->negar('Revisar solicitud #' . (int) $s['id']);
        }
        return $s;
    }

    public function revisar(string $id): void
    {
        $s = $this->solicitudRevisor($id);
        if (!in_array($s['estado'], ['enviada', 'reenviada'], true)) {
            redirigir('reinscripciones/solicitudes/' . (int) $s['id']);
        }
        $semana = self::semanaDe($s, true);
        $this->vista('revisar', [
            'titulo' => 'Revisar solicitud de reinscripción',
            'semana' => $semana,
            'recomendacion' => self::recomendacionDe($s, $semana),
            'paraRevisor' => true,
            's' => $s,
            'catalogo' => Reinscripciones::catalogo((string) $s['plan_version']),
            'gsListo' => \App\Modules\Oficios\Services\Rasterizador::ejecutable() !== null,
        ]);
    }

    public function devolver(string $id): void
    {
        $s = $this->solicitudRevisor($id);
        try {
            Reinscripciones::devolver($s, Auth::id(), $this->post('observaciones'), (array) ($_POST['mov'] ?? []));
            Audit::record('reinscripciones', 'correcto', 'Devuelve solicitud #' . (int) $s['id']);
            flash('exito', 'La solicitud volvió al alumno con tus observaciones.');
            redirigir('reinscripciones/revision');
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('reinscripciones/revision/' . (int) $s['id']);
        }
    }

    public function resolver(string $id): void
    {
        $s = $this->solicitudRevisor($id);
        if (AccessControl::limited('reins_resolver:' . Auth::id(), 60, 600)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos.'], 429);
        }
        @set_time_limit(180);
        try {
            $trazo = (string) ($_POST['trazo_png'] ?? '');
            $png = $trazo !== '' ? Trazo::png($trazo) : null;
            $autorizada = Reinscripciones::resolver($s, Auth::id(), $this->post('observaciones'), (array) ($_POST['mov'] ?? []), $this->post('global'), $png);
            Audit::record('reinscripciones', 'correcto', ($autorizada ? 'Autoriza y firma' : 'No autoriza') . ' solicitud #' . (int) $s['id']);
            $this->json(['ok' => true, 'url' => url('reinscripciones/solicitudes/' . (int) $s['id'])]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Audit::record('reinscripciones', 'error', 'Resolver solicitud #' . (int) $s['id'] . ': ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    // ------------------------------------------------------------------ configuración (Subdirección Académica)

    private function autorizarConfig(): void
    {
        if (!self::puedeConfigurar()) {
            $this->negar('Configuración de reinscripciones');
        }
    }

    public function configuracion(): void
    {
        $this->autorizarConfig();
        $periodo = Reinscripciones::periodo();
        $designados = [];
        foreach (Reinscripciones::designados() as $d) {
            $designados[(string) $d['ambito']] = $d;
        }
        $licenciaturas = Database::todas("SELECT siglas, nombre FROM programas WHERE nivel = 'licenciatura' ORDER BY siglas");
        $resumen = $periodo ? Database::todas('SELECT ambito, estado, COUNT(*) AS n FROM reins_solicitudes WHERE periodo_id = ? GROUP BY ambito, estado', [(int) $periodo['id']]) : [];
        $this->vista('configuracion', [
            'titulo' => 'Reinscripciones: configuración',
            'periodo' => $periodo,
            'designados' => $designados,
            'licenciaturas' => $licenciaturas,
            'resumen' => $resumen,
            'citas' => Citas::resumen((int) ($periodo['id'] ?? 0)),
            'resultadoCitas' => $_SESSION['_citas_resultado'] ?? null,
            'maximos' => $periodo ? Traslapes::maximos((int) $periodo['id']) : [],
            'cargas' => ($periodo ? Traslapes::cargas((int) $periodo['id']) : []) + ['historial' => Recomendacion::resumen()],
            'resultadoCarga' => $_SESSION['_reins_carga'] ?? null,
        ]);
        unset($_SESSION['_citas_resultado'], $_SESSION['_reins_carga']);
    }

    /** Traslape máximo por carrera en el periodo vigente. */
    public function guardarTraslapes(): void
    {
        $this->autorizarConfig();
        $periodo = $this->periodo();
        Traslapes::guardarMaximos((int) $periodo['id'], (array) ($_POST['maximo'] ?? []), Auth::id());
        Audit::record('reinscripciones', 'correcto', 'Traslapes permitidos ' . $periodo['clave'] . ': ' . json_encode(Traslapes::maximos((int) $periodo['id'])));
        flash('exito', 'Los traslapes permitidos quedaron guardados.');
        redirigir('reinscripciones/configuracion#traslapes');
    }

    /** Sube los grupos ofertados (Excel), los horarios inscritos o el historial académico (CSV). No avisa a nadie ni cambia solicitudes. */
    public function cargarHorarios(): void
    {
        $this->autorizarConfig();
        $periodo = $this->periodo();
        $tipo = in_array($this->post('tipo'), ['grupos', 'historial'], true) ? $this->post('tipo') : 'horarios';
        $f = $_FILES['archivo'] ?? null;
        @set_time_limit(300);
        try {
            if (!$f || !is_string($f['name'] ?? null) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) $f['size'] > 80 * 1024 * 1024) {
                throw new InvalidArgumentException('Elige un archivo de hasta 80 MB.');
            }
            $r = $tipo === 'historial' ? CargaHorarios::historial((string) $f['tmp_name'], (string) $f['name'], $this->post('fecha'))
                : CargaHorarios::$tipo((string) $f['tmp_name'], (string) $f['name'], $this->post('fecha'), $periodo, Auth::id());
            $_SESSION['_reins_carga'] = ['tipo' => $tipo, 'total' => count($r['errores']), 'errores' => array_slice($r['errores'], 0, 20)] + $r;
            Audit::record('reinscripciones::horarios', 'correcto', 'Carga de ' . $tipo . ' ' . $periodo['clave'] . ': ' . ($r['grupos'] ?? $r['alumnos']) . ', con error ' . count($r['errores']));
            flash('exito', ['grupos' => 'Los grupos ofertados quedaron actualizados.', 'horarios' => 'Los horarios inscritos quedaron actualizados.', 'historial' => 'El historial académico quedó actualizado.'][$tipo]);
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('reinscripciones/configuracion#traslapes');
    }

    /** Sube el CSV con la fecha y hora de reinscripción de cada alumno (idempotente; vale lo más reciente). */
    public function cargarCitas(): void
    {
        $this->autorizarConfig();
        $periodo = $this->periodo();
        $f = $_FILES['archivo'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) $f['size'] > 4 * 1024 * 1024
            || strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'csv') {
            flash('error', 'Sube un archivo CSV con las columnas cuenta, fecha y hora (máximo 4 MB).');
            redirigir('reinscripciones/configuracion');
        }
        @set_time_limit(300);
        try {
            $_SESSION['_citas_resultado'] = Citas::cargarCsv((string) file_get_contents((string) $f['tmp_name']), $periodo);
            flash('exito', 'Las fechas de reinscripción quedaron actualizadas.');
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('reinscripciones/configuracion#citas');
    }

    public function guardarPeriodo(): void
    {
        $this->autorizarConfig();
        try {
            Reinscripciones::guardarPeriodo($this->post('clave'), $this->post('inicio'), $this->post('fin'));
            Audit::record('reinscripciones', 'correcto', 'Periodo ' . $this->post('clave') . ' ' . $this->post('inicio') . ' a ' . $this->post('fin'));
            flash('exito', 'El periodo quedó guardado.');
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('reinscripciones/configuracion');
    }

    public function guardarRevisor(): void
    {
        $this->autorizarConfig();
        $ambito = strtoupper($this->post('ambito'));
        $uid = (int) ($_POST['usuario'] ?? 0);
        try {
            Reinscripciones::designar($ambito, $uid > 0 ? $uid : null, Auth::id());
            Audit::record('reinscripciones', 'correcto', 'Revisor de ' . $ambito . ': ' . ($uid ?: 'el predeterminado'));
            flash('exito', 'El revisor quedó guardado.');
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('reinscripciones/configuracion');
    }

    public function personas(): void
    {
        $this->autorizarConfig();
        BuscadorPersonas::responder();
    }

    // ------------------------------------------------------------------ verificación pública

    /** Página para escribir el código impreso en el formato. */
    public function verificarInicio(): void
    {
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['codigo'] ?? '')) ?? '');
        if ($codigo !== '') {
            redirigir('reinscripciones/verificar/' . $codigo);
        }
        header('Cache-Control: no-store, private');
        $this->vista('verificar', ['titulo' => 'Verificación del formato de reinscripción', 's' => null, 'codigo' => ''], Auth::usuario() ? 'app' : 'publico');
    }

    public function verificar(string $codigo): void
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (AccessControl::limited('reins_verificar|' . $ip, 60, 600)) {
            http_response_code(429);
            exit('Demasiadas consultas. Intenta de nuevo en unos minutos.');
        }
        header('Cache-Control: no-store, private');
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
        $s = $codigo !== '' ? Reinscripciones::porCodigo($codigo) : null;
        if ($s === null) {
            http_response_code(404);
        }
        $this->vista('verificar', ['titulo' => 'Verificación del formato de reinscripción', 's' => $s, 'codigo' => $codigo], Auth::usuario() ? 'app' : 'publico');
    }
}

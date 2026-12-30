<?php
declare(strict_types=1);
namespace App\Modules\Reuniones;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Modules\Reuniones\Policies\ReunionPolicy;
use App\Modules\Reuniones\Repositories\ReunionRepository;
use App\Modules\Reuniones\Services\HostingerMailer;
use App\Modules\Reuniones\Services\ReunionBackupService;
use App\Modules\Reuniones\Services\CoordinadorService;
use App\Modules\Reuniones\Services\VisorReunionesService;
use App\Modules\Reuniones\Services\ConfirmacionNotifier;
use App\Modules\Reuniones\Services\IcsReunion;
use App\Modules\Reuniones\Services\ChatNotifier;
use App\Modules\Reuniones\Services\ConvocatoriaService;
use App\Modules\Reuniones\Services\TablaReuniones;
final class ReunionesController extends Controller
{
    public function __construct(string $modulo, private readonly ReunionRepository $repositorio = new ReunionRepository()) {
        parent::__construct($modulo);
    }
    public function index(): void
    {
        if (!ReunionPolicy::puedeAccederModulo()) {
            http_response_code(403);
            echo 'Acceso denegado.';
            return;
        }
        $this->vista('index', [
            'titulo' => 'Reuniones',
            'minutas'=>array_map([\App\Modules\Reuniones\Services\MinutasService::class,'contenido'],\App\Modules\Reuniones\Services\MinutasService::listar(Auth::id(),Auth::usuario()['email'])),
            'pendientesDisponibilidad' => (new VisorReunionesService())->pendientes(Auth::id()),
            'reuniones' => (new VisorReunionesService())->listar(Auth::id(), trim((string) ($_GET['q'] ?? '')), (int) ($_GET['categoria'] ?? 0)),
            'categorias' => (new VisorReunionesService())->categorias(Auth::id()),
            'busqueda' => trim((string) ($_GET['q'] ?? '')),
            'categoriaSeleccionada' => (int) ($_GET['categoria'] ?? 0),
            'puedePrecargar' => ReunionPolicy::puedePrecargar(),
            'borradores' => count($this->repositorio->borradoresPorConvocar(Auth::id())),
            'pestana' => $_GET['tab'] ?? 'convocar',
            'puedeTabla' => TablaReuniones::puede(Auth::id(), $this->repositorio),
        ]);
    }
    public function crearCategoria(): void
    {
        if (!ReunionPolicy::puedeAccederModulo()) { http_response_code(403); echo 'Acceso denegado.'; return; }
        $ok = (new VisorReunionesService())->crearCategoria(Auth::id(), trim($this->post('nombre')));
        flash($ok ? 'success' : 'danger', $ok ? 'Categoría creada.' : 'No se pudo crear la categoría.');
        redirigir('reuniones');
    }
    public function nueva(): void
    {
        if (!ReunionPolicy::puedeAccederModulo()) {
            http_response_code(403);
            echo 'Acceso denegado.';
            return;
        }
        $copia = ctype_digit((string) ($_GET['copiar'] ?? '')) ? $this->repositorio->datosParaCopiar((int) $_GET['copiar'], Auth::id()) : null;
        // Desde una comisión de Metas: su Responsable la convoca con los integrantes y el asunto de la ficha.
        if (!$copia && ctype_digit((string) ($_GET['comision'] ?? '')) && class_exists(\App\Modules\Metas\Services\Comisiones::class)) {
            $copia = \App\Modules\Metas\Services\Comisiones::datosReunion((int) $_GET['comision']);
        }
        $this->vista('nueva', [
            'titulo' => 'Convocar reuniones',
            'posgrados' => Auth::tieneRol('admin') ? $this->repositorio->posgrados() : $this->repositorio->posgradosDe(Auth::id()),
            'usuario' => $this->repositorio->usuarioActual(),
            'usuarios' => $this->repositorio->usuariosActivos(),
            'puedeDesignar' => $this->puedeDesignarPresidente(),
            'copia' => $copia,
        ]);
    }
    /** Quién puede poner de presidente a otra persona: administradores y coordinadores. Todos los demás presiden lo que convocan. */
    private function puedeDesignarPresidente(): bool
    {
        return Auth::tieneRol('admin', 'coordinador') || $this->repositorio->posgradosDe(Auth::id()) !== [];
    }
    public function coordinadores(): void
    {
        if (!ReunionPolicy::puedeAdministrarCoordinadores()) { http_response_code(403); echo 'Acceso denegado.'; return; }
        $this->vista('coordinadores', [
            'titulo' => 'Coordinadores de posgrado',
            'asignaciones' => (new CoordinadorService())->asignaciones(),
            'usuarios' => (new CoordinadorService())->usuarios(),
        ]);
    }
    public function asignarCoordinador(): void
    {
        if (!ReunionPolicy::puedeAdministrarCoordinadores()) { http_response_code(403); echo 'Acceso denegado.'; return; }
        $ok = (new CoordinadorService())->asignar((int) $this->post('posgrado_id'), (int) $this->post('usuario_id'));
        flash($ok ? 'success' : 'danger', $ok ? 'Coordinador asignado.' : 'La asignación no es válida.');
        redirigir('reuniones/coordinadores');
    }
    public function revocarCoordinador(string $id): void
    {
        if (!ReunionPolicy::puedeAdministrarCoordinadores()) { http_response_code(403); echo 'Acceso denegado.'; return; }
        flash((new CoordinadorService())->revocar((int) $id) ? 'success' : 'danger', 'Asignación actualizada.');
        redirigir('reuniones/coordinadores');
    }
    /** Crea de una vez de 1 a 20 reuniones con las mismas personas y un presidente (docs/REUNIONES_PRESIDENTE_Y_LOTES.md). */
    public function crear(): void
    {
        if (!ReunionPolicy::puedeAccederModulo()) {
            http_response_code(403);
            echo 'Acceso denegado.';
            return;
        }
        $u = Auth::usuario();
        $uid = (int) $u['id'];
        $falla = static function (string $mensaje): never { flash('danger', $mensaje); redirigir('reuniones/nueva'); };
        $items = json_decode((string) ($_POST['reuniones_json'] ?? '[]'), true);
        if (!is_array($items) || !$items || count($items) > 20) $falla('Agrega entre 1 y 20 reuniones.');
        $posgrado = (int) $this->post('posgrado_id', '0') ?: null;
        if ($posgrado && !Auth::tieneRol('admin') && !Database::una('SELECT id FROM reuniones_coordinadores WHERE usuario_id = ? AND posgrado_id = ? AND activo = 1', [$uid, $posgrado])) $falla('Solo puedes precargar reuniones de un posgrado que tengas asignado.');

        try { $guestIds = array_unique(array_merge((array) ($_POST['invitados'] ?? []), \App\Core\RecipientGroups::recipients('grupos_invitados'))); }
        catch (\InvalidArgumentException $ex) { $falla($ex->getMessage()); }
        $internos = [];   // id => fila (solo cuentas activas)
        foreach ($guestIds as $gid) {
            $invitado = Database::una('SELECT id, nombre, email FROM usuarios WHERE id = ? AND activo = 1', [(int) $gid]);
            // A un compañero se le invita con su correo completo; por número, solo si ya estuvo en una reunión de quien convoca (al copiarla).
            if ($invitado && \App\Core\BuscadorPersonas::soloAlumno() && Database::valor('SELECT rol FROM usuarios WHERE id = ?', [(int) $gid]) === 'alumno' && (int) $gid !== $uid
                && !Database::valor('SELECT 1 FROM reuniones_participantes p JOIN reuniones r ON r.id = p.reunion_id WHERE p.usuario_id = ? AND r.organizador_id = ? LIMIT 1', [(int) $gid, $uid])) $falla('Invita a tus compañeros escribiendo su correo completo.');
            if ($invitado) $internos[(int) $invitado['id']] = $invitado;
        }
        $externos = [];
        foreach (preg_split('/[,\s]+/', $this->post('invitados_externos'), -1, PREG_SPLIT_NO_EMPTY) as $correo) {
            if (filter_var($correo, FILTER_VALIDATE_EMAIL)) $externos[strtolower($correo)] = ['usuario_id' => null, 'nombre' => null, 'correo' => strtolower($correo)];
        }

        // Presidente: por omisión quien convoca; coordinadores y administradores pueden designar a otra persona, siempre entre las elegidas.
        $designa = $this->puedeDesignarPresidente();
        $presidenteDe = static function (int $pedido) use ($designa, $uid, $internos): ?int {
            if (!$designa || $pedido <= 0 || $pedido === $uid) return $uid;
            return isset($internos[$pedido]) ? $pedido : null;
        };
        $presidenteGlobal = $presidenteDe((int) $this->post('presidente_id', '0'));
        if ($presidenteGlobal === null) $falla('El presidente debe ser una de las personas invitadas.');

        $listas = [];
        foreach ($items as $n => $x) {
            $etq = 'Reunión ' . ($n + 1) . ': ';
            if (!is_array($x)) $falla($etq . 'datos no válidos.');
            $asunto = trim((string) ($x['asunto'] ?? ''));
            $inicio = (string) ($x['rango_inicio'] ?? '');
            $fin = (string) ($x['rango_fin'] ?? '');
            if ($asunto === '' || mb_strlen($asunto) > 180) $falla($etq . 'captura un asunto de hasta 180 caracteres.');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin) || $inicio > $fin) $falla($etq . 'el rango de fechas no es válido.');
            $horarios = [];
            foreach ((array) ($x['horarios'] ?? []) as $h) {
                if (!is_array($h) || !isset($h['inicio'], $h['fin'])) continue;
                try { $a = new \DateTimeImmutable((string) $h['inicio']); $b = new \DateTimeImmutable((string) $h['fin']); }
                catch (\Throwable) { continue; }
                if ($a->format('Y-m-d') >= $inicio && $b->format('Y-m-d') <= $fin && ($b->getTimestamp() - $a->getTimestamp()) === 3600) {
                    $horarios[$a->format('Y-m-d H:i:s')] = ['inicio' => $a->format('Y-m-d H:i:s'), 'fin' => $b->format('Y-m-d H:i:s')];
                }
            }
            if (!$horarios || count($horarios) > 120) $falla($etq . 'elige entre 1 y 120 franjas de una hora.');
            ksort($horarios);
            $pedido = (int) ($x['presidente_id'] ?? 0);
            $pres = $pedido > 0 ? ($presidenteDe($pedido) ?? $falla($etq . 'el presidente debe ser una de las personas invitadas.')) : $presidenteGlobal;
            $listas[] = ['asunto' => $asunto, 'descripcion' => mb_substr(trim((string) ($x['descripcion'] ?? '')), 0, 4000), 'inicio' => $inicio, 'fin' => $fin, 'horarios' => array_values($horarios), 'presidente' => $pres];
        }

        $creadas = [];
        foreach ($listas as $l) {
            $org = $l['presidente'] === $uid ? $u : $internos[$l['presidente']];
            $invitados = [];
            foreach ($internos as $iid => $i) {
                if ($iid !== (int) $org['id']) $invitados[$i['email']] = ['usuario_id' => $iid, 'nombre' => $i['nombre'], 'correo' => $i['email']];
            }
            foreach ($externos as $correo => $e) $invitados[$correo] = $e;
            unset($invitados[$org['email']]);
            try {
                $creadas[] = $this->repositorio->crear([
                    'asunto' => $l['asunto'], 'descripcion' => $l['descripcion'], 'creador_id' => $uid,
                    'organizador_id' => $org['id'], 'organizador_correo' => $org['email'], 'organizador_nombre' => $org['nombre'],
                    'posgrado_id' => $posgrado, 'estado' => Auth::tieneRol('coordinador') ? 'precargada' : 'borrador', 'rango_inicio' => $l['inicio'], 'rango_fin' => $l['fin'],
                    'hora_inicio' => '08:00:00', 'hora_fin' => '20:00:00', 'invitados' => array_values($invitados), 'horarios' => $l['horarios'],
                ]);
            } catch (\Throwable $e) {
                break;
            }
        }
        if (!$creadas) $falla('No se pudo crear la reunión.');
        if (count($creadas) < count($listas)) flash('warning', 'Se crearon ' . count($creadas) . ' de ' . count($listas) . ' reuniones; revisa y crea las que faltan.');
        elseif (count($creadas) === 1) flash('success', "Borrador de reunión #{$creadas[0]} creado.");
        else flash('success', count($creadas) . ' reuniones creadas como borrador. Revísalas y envía las convocatorias.');
        redirigir(count($creadas) === 1 ? 'reuniones/' . $creadas[0] : 'reuniones/lote?ids=' . implode(',', $creadas));
    }
    /** «Convocar varias reuniones en tabla»: solo coordinaciones de docencia y de posgrado (Services/TablaReuniones). */
    public function tabla(?string $previo = null, array $errores = []): void
    {
        if (!TablaReuniones::puede(Auth::id(), $this->repositorio)) { \App\Core\View::render('errores/403', ['titulo' => 'Página no encontrada']); return; }
        $this->vista('tabla', [
            'titulo' => 'Convocar varias reuniones en tabla',
            'usuarios' => $this->repositorio->usuariosActivos(),
            'previo' => $previo,
            'errores' => $errores,
        ]);
    }
    public function crearTabla(): void
    {
        if (!TablaReuniones::puede(Auth::id(), $this->repositorio)) { \App\Core\View::render('errores/403', ['titulo' => 'Página no encontrada']); return; }
        $json = (string) ($_POST['tabla_json'] ?? '');
        $servicio = new TablaReuniones();
        $lote = $servicio->validar(strlen($json) <= 200000 ? json_decode($json, true) : null);
        if ($lote['errores']) { $this->tabla($json, $lote['errores']); return; }
        try {
            $ids = $servicio->crear($lote, Auth::usuario(), $this->repositorio);
        } catch (\Throwable) {
            $this->tabla($json, ['No se pudieron crear las reuniones. Intenta de nuevo.']); return;
        }
        // Las convocatorias salen después de responder: cada persona recibe un solo correo con todas sus reuniones.
        $uid = Auth::id(); $repo = $this->repositorio;
        \App\Core\Despues::agregar(static function () use ($ids, $uid, $repo): void { (new ConvocatoriaService())->enviar($ids, $uid, $repo); });
        flash('success', count($ids) . ' reunión(es) creadas. Las convocatorias se están enviando: cada persona recibe un solo correo con todas sus reuniones y los externos un enlace para responder su disponibilidad.');
        redirigir('reuniones');
    }
    /** Revisión del bache recién creado (o de todos los borradores) y envío de convocatorias en un paso. */
    public function lote(): void
    {
        if (!ReunionPolicy::puedeAccederModulo()) { http_response_code(403); echo 'Acceso denegado.'; return; }
        $ids = array_filter(array_map('intval', explode(',', (string) ($_GET['ids'] ?? ''))));
        $this->vista('lote', ['titulo' => 'Convocar reuniones', 'reuniones' => $ids ? $this->repositorio->gestionables($ids, Auth::id()) : $this->repositorio->borradoresPorConvocar(Auth::id()), 'filtradas' => (bool) $ids]);
    }
    public function convocarLote(): void
    {
        if (!ReunionPolicy::puedeAccederModulo()) { http_response_code(403); echo 'Acceso denegado.'; return; }
        $ids = array_slice(array_map('intval', (array) ($_POST['ids'] ?? [])), 0, 50);
        $r = (new ConvocatoriaService())->enviar($ids, Auth::id(), $this->repositorio);
        if ($r['reuniones'] === 0) flash('danger', 'No hay reuniones por convocar en la selección.');
        else flash($r['enviados'] === $r['correos'] ? 'success' : 'warning', "Convocatorias de {$r['reuniones']} reunión(es) enviadas: {$r['enviados']} de {$r['correos']} correos (cada persona recibe uno solo).");
        redirigir('reuniones');
    }
    public function recordar(string $id): void
    {
        $r = (new ConvocatoriaService())->recordar((int) $id, Auth::id(), $this->repositorio);
        flash($r['ok'] ? 'success' : 'danger', $r['mensaje']);
        redirigir('reuniones/' . (int) $id);
    }
    public function detalle(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        if (!$reunion) { http_response_code(404); echo 'Reunión no encontrada.'; return; }
        $panel = ((int) $reunion['organizador_id'] === Auth::id() && in_array($reunion['estado'], ['convocada', 'en_respuesta'], true)) ? $this->repositorio->panelDecision((int) $id) : null;
        $this->vista('detalle', ['titulo' => 'Reunión #' . $reunion['id'], 'reunion' => $reunion, 'panel' => $panel, 'avance' => $this->repositorio->avance((int) $id), 'categorias' => (new VisorReunionesService())->categorias(Auth::id())]);
    }
    public function descargarIcs(string $id): never { $r = $this->repositorio->detalle((int) $id, Auth::id()); if (!$r || !$r['fecha_confirmada']) { http_response_code(404); exit('Calendario no disponible.'); } header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: attachment; filename=reunion-' . (int) $id . '.ics'); echo (new IcsReunion())->contenido($r); exit; }
    public function guardarDisponibilidad(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        if (!$reunion || !$reunion['participante_id'] || in_array($reunion['estado'], ['finalizada', 'cancelada'], true)) { http_response_code(403); echo 'No se puede modificar esta reunión.'; return; }
        $estado = $_POST['estado'] ?? '';
        if (!in_array($estado, ['disponible', 'no_disponible'], true)) { redirigir('reuniones/' . (int) $id); }
        $this->repositorio->guardarDisponibilidad((int) ($_POST['horario_id'] ?? 0), (int) $reunion['participante_id'], $estado, (int) $id);
        $datos = $this->repositorio->datosNotificacionDisponibilidad((int) $id, (int) $reunion['participante_id']);
        $ok = $datos ? (new HostingerMailer())->enviar($datos['organizador_correo'], 'Disponibilidad actualizada: ' . $datos['asunto'], "{$datos['nombre']} actualizó su disponibilidad en la reunión #{$datos['id']}.") : false;
        if ($datos) $this->repositorio->registrarNotificacion((int) $id, $datos['organizador_correo'], $ok ? 'enviado' : 'fallido', $ok ? null : 'No se pudo enviar la notificación.', 'disponibilidad');
        ConvocatoriaService::alResponder((int) $id);
        flash('success', 'Disponibilidad actualizada.');
        redirigir('reuniones/' . (int) $id);
    }
    /** Guarda de una vez todas las franjas marcadas (y desmarca el resto): un solo envío y un solo aviso al presidente. */
    public function guardarDisponibilidadMultiple(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        if (!$reunion || !$reunion['participante_id'] || in_array($reunion['estado'], ['finalizada', 'cancelada', 'fecha_confirmada'], true)) { http_response_code(403); echo 'No se puede modificar esta reunión.'; return; }
        $this->repositorio->guardarDisponibilidadMultiple((int) $id, (int) $reunion['participante_id'], (array) ($_POST['disponibles'] ?? []));
        $datos = $this->repositorio->datosNotificacionDisponibilidad((int) $id, (int) $reunion['participante_id']);
        $ok = $datos ? (new HostingerMailer())->enviar($datos['organizador_correo'], 'Disponibilidad actualizada: ' . $datos['asunto'], "{$datos['nombre']} indicó su disponibilidad en la reunión #{$datos['id']}.") : false;
        if ($datos) $this->repositorio->registrarNotificacion((int) $id, $datos['organizador_correo'], $ok ? 'enviado' : 'fallido', $ok ? null : 'No se pudo enviar la notificación.', 'disponibilidad');
        ConvocatoriaService::alResponder((int) $id);
        flash('success', 'Tu disponibilidad quedó guardada. Gracias.');
        redirigir('reuniones/' . (int) $id);
    }
    public function guardarDisponibilidadExternaMultiple(string $token): void
    {
        $base = $this->repositorio->invitacionExterna($token);
        if (!$base || in_array($base['estado'], ['finalizada', 'cancelada', 'fecha_confirmada'], true) || !$this->repositorio->guardarDisponibilidadMultiple((int) $base['id'], (int) $base['participante_id'], (array) ($_POST['disponibles'] ?? []))) { http_response_code(400); echo 'No se pudo guardar la disponibilidad.'; return; }
        $ok = (new HostingerMailer())->enviar($base['organizador_correo'], 'Disponibilidad actualizada: ' . $base['asunto'], "{$base['correo']} indicó su disponibilidad en la reunión #{$base['id']}.");
        ConvocatoriaService::alResponder((int) $base['id']);
        $this->repositorio->registrarNotificacion((int) $base['id'], $base['organizador_correo'], $ok ? 'enviado' : 'fallido', $ok ? null : 'No se pudo enviar la notificación.', 'disponibilidad');
        redirigir('reuniones/invitacion/' . rawurlencode($token));
    }
    public function asignarCategoria(string $id): void
    {
        if (!ReunionPolicy::puedeAccederModulo()) { http_response_code(403); echo 'Acceso denegado.'; return; }
        $ok = (new VisorReunionesService())->asignar(Auth::id(), (int) $id, (int) $this->post('categoria_id'));
        flash($ok ? 'success' : 'danger', $ok ? 'Reunión categorizada.' : 'No se pudo asignar la categoría.');
        redirigir('reuniones/' . (int) $id);
    }
    public function confirmarHorario(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        if (!$reunion || (int) $reunion['organizador_id'] !== Auth::id()) {
            http_response_code(404); echo 'Página no encontrada.'; return;
        }
        $ok = $this->repositorio->confirmarHorario((int) $id, Auth::id(), isset($_POST['horario_ids']) ? array_map('intval', (array) $_POST['horario_ids']) : (int) ($_POST['horario_id'] ?? 0));
        if ($ok) (new ConfirmacionNotifier())->enviar($reunion, (int) $id, $this->repositorio);
        flash($ok ? 'success' : 'danger', $ok ? 'Horario confirmado.' : 'El horario no es válido.');
        redirigir('reuniones/' . (int) $id);
    }
    public function enviarConvocatoria(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        if (!$reunion || ((int) $reunion['organizador_id'] !== Auth::id() && (int) $reunion['creador_id'] !== Auth::id())) { http_response_code(404); echo 'Página no encontrada.'; return; }
        $r = (new ConvocatoriaService())->enviar([(int) $id], Auth::id(), $this->repositorio);
        if ($r['reuniones'] === 0) flash('danger', 'Esta reunión ya fue convocada.');
        else flash($r['enviados'] === $r['correos'] ? 'success' : 'warning', "Convocatoria procesada: {$r['enviados']} de {$r['correos']} correos enviados.");
        redirigir('reuniones/' . (int) $id);
    }
    public function revocarInvitacionExterna(string $id, string $participanteId): void { $ok = $this->repositorio->revocarTokenExterno((int) $id, (int) $participanteId, Auth::id()); flash($ok ? 'success' : 'danger', $ok ? 'Invitación externa revocada.' : 'No se pudo revocar la invitación.'); redirigir('reuniones/' . (int) $id); }
    public function invitacionExterna(string $token): void
    {
        $invitacion = $this->repositorio->horariosExternos($token);
        if (!$invitacion) { http_response_code(404); echo 'La invitación no existe o expiró.'; return; }
        $invitacion['mensajes'] = $this->repositorio->mensajesExternos($token);
        $this->vista('externa', ['titulo' => 'Invitación a reunión', 'invitacion' => $invitacion, 'token' => $token], 'auth');
    }
    public function enviarMensajeExterno(string $token): void { $ok = $this->repositorio->guardarMensajeExterno($token, (string) ($_POST['contenido'] ?? ''), isset($_POST['urgente']) ? 'urgente' : 'normal'); if (!$ok) { http_response_code(400); exit('No se pudo guardar el mensaje.'); } redirigir('reuniones/invitacion/' . rawurlencode($token)); }
    public function guardarDisponibilidadExterna(string $token): void
    {
        $ok = $this->repositorio->guardarDisponibilidadExterna($token, (int) ($_POST['horario_id'] ?? 0), (string) ($_POST['estado'] ?? ''));
        if (!$ok) { http_response_code(400); echo 'No se pudo guardar la disponibilidad.'; return; }
        $datos = $this->repositorio->horariosExternos($token);
        if ($datos) ConvocatoriaService::alResponder((int) $datos['id']);
        $enviado = $datos ? (new HostingerMailer())->enviar($datos['organizador_correo'], 'Disponibilidad actualizada: ' . $datos['asunto'], "{$datos['correo']} actualizó su disponibilidad en la reunión #{$datos['id']}.") : false;
        if ($datos) $this->repositorio->registrarNotificacion((int) $datos['id'], $datos['organizador_correo'], $enviado ? 'enviado' : 'fallido', $enviado ? null : 'No se pudo enviar la notificación.', 'disponibilidad');
        redirigir('reuniones/invitacion/' . rawurlencode($token));
    }
    public function descargarIcsPublico(string $token): never { $r = $this->repositorio->horariosExternos($token); if (!$r || !$r['fecha_confirmada']) { http_response_code(404); exit('Calendario no disponible.'); } header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: attachment; filename=reunion-' . (int) $r['id'] . '.ics'); echo (new IcsReunion())->contenido($r); exit; }
    public function enviarMensaje(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        $contenido = $this->post('contenido');
        $tipo = $_POST['tipo'] ?? 'normal';
        if (!$reunion || !$reunion['participante_id'] || $contenido === '' || !in_array($tipo, ['normal', 'urgente'], true) || in_array($reunion['estado'], ['finalizada', 'cancelada'], true)) { http_response_code(400); echo 'Mensaje no válido.'; return; }
        $mensajeId = $this->repositorio->guardarMensaje((int) $id, (int) $reunion['participante_id'], $contenido, $tipo);
        (new ChatNotifier())->enviar((int) $id, Auth::id(), $reunion['asunto'], $contenido, $this->repositorio, $tipo);
        flash('success', 'Mensaje guardado' . ($tipo === 'urgente' ? ' y marcado como urgente.' : '.'));
        redirigir('reuniones/' . (int) $id);
    }
    public function subirArchivoComplementario(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        if (!$reunion || in_array($reunion['estado'], ['finalizada', 'cancelada'], true)) { http_response_code(403); echo 'No se pueden subir archivos.'; return; }
        $archivo = $_FILES['archivo'] ?? null;
        $permitidas = ['doc', 'docx', 'ppt', 'pptx', 'pdf'];
        $ext = strtolower(pathinfo((string) ($archivo['name'] ?? ''), PATHINFO_EXTENSION));
        $mime = $archivo && $archivo['error'] === UPLOAD_ERR_OK && is_file($archivo['tmp_name']) ? (new \finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']) : ''; $mimes = ['doc' => ['application/msword'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], 'ppt' => ['application/vnd.ms-powerpoint'], 'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'], 'pdf' => ['application/pdf']];
        if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 5 * 1024 * 1024 || !in_array($ext, $permitidas, true) || !in_array($mime, $mimes[$ext] ?? [], true)) { flash('danger', 'Archivo no válido.'); redirigir('reuniones/' . (int) $id); }
        $ruta = guardar_archivo_datos($archivo, 'reuniones/' . (int) $id, $permitidas);
        $this->repositorio->registrarArchivoComplementario((int) $id, Auth::id(), $archivo, $ruta);
        flash('success', 'Archivo añadido al expediente.');
        redirigir('reuniones/' . (int) $id);
    }
    public function finalizar(string $id): void
    {
        $reunion = $this->repositorio->detalle((int) $id, Auth::id());
        if (!$reunion || (int) $reunion['organizador_id'] !== Auth::id()) { http_response_code(404); echo 'Página no encontrada.'; return; }
        $storage = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\');
        $contenido = "Reunión #{$id}\nAsunto: {$reunion['asunto']}\n\nCHAT\n";
        foreach ($reunion['mensajes'] as $mensaje) $contenido .= '[' . $mensaje['creado_en'] . '] ' . ($mensaje['nombre'] ?: $mensaje['correo']) . ': ' . $mensaje['contenido'] . "\n";
        try {
            $respaldo = (new ReunionBackupService())->generar($storage, (int) $id, $reunion);
            $rutaRelativa = $respaldo['ruta'];
        } catch (\Throwable $e) {
            $this->repositorio->auditar((int) $id, Auth::id(), 'error_generacion_zip', ['error' => $e->getMessage()]);
            http_response_code(500); echo 'No se pudo generar el respaldo del expediente.'; return;
        }
        $this->repositorio->finalizarConRespaldo((int) $id, Auth::id(), $rutaRelativa, $respaldo['hash']);
        flash('success', 'Asunto finalizado y respaldo ZIP generado.');
        redirigir('reuniones/' . (int) $id);
    }
    public function descargarRespaldo(string $id): never { $ruta = $this->repositorio->puedeDescargarRespaldo((int) $id, Auth::id()); if (!$ruta) { http_response_code(404); exit('Respaldo no disponible.'); } $fisica = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . '/' . ltrim($ruta, '/\\'); $hash = $this->repositorio->hashRespaldo((int) $id); if (!$hash || !is_file($fisica) || !hash_equals($hash, (string) hash_file('sha256', $fisica))) { http_response_code(409); exit('El respaldo no supera la verificación de integridad.'); } descargar_archivo($ruta); }
    public function descargarArchivo(string $id, string $archivoId): never { $ruta = $this->repositorio->archivoDescargable((int) $id, (int) $archivoId, Auth::id()); if (!$ruta) { http_response_code(404); exit('Archivo no disponible.'); } descargar_archivo($ruta); }
}

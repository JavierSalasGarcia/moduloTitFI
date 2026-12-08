<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Auth;
use App\Modules\Titulacion\Services\Calendario;
use App\Modules\Titulacion\Services\RevisionProtocolo;
use InvalidArgumentException;
use RuntimeException;

/** Personal operativo de Titulación: recibe protocolos, los turna a la comisión y vigila los plazos. */
final class ProtocolosController extends TitulacionBase
{
    private function personal(): void
    {
        if (!TitulacionAccess::esPersonal()) {
            $this->prohibido('Protocolos recibidos');
        }
        $this->privado();
    }

    public function index(): void
    {
        $this->personal();
        $estado = (string) ($_GET['estado'] ?? 'activos');
        $filtros = match ($estado) {
            'recibida' => ['estados' => ['recibida'], 'sin_pausa' => true],
            'todos' => [],
            default => ['estados' => ['recibida', 'en_comision', 'en_evaluacion', 'por_dictaminar'], 'sin_pausa' => true],
        };
        $rondas = RevisionRepository::rondas($filtros);
        foreach ($rondas as &$r) {
            $r['asignaciones'] = $r['estado'] === 'en_evaluacion' || $r['estado'] === 'por_dictaminar'
                ? $this->decorarAsignaciones(RevisionRepository::asignaciones((int) $r['id'])) : [];
        }
        unset($r);
        $this->vista('protocolos', [
            'titulo' => 'Titulación · Protocolos recibidos',
            'rondas' => $rondas, 'estado' => $estado,
            'carreras' => Catalogo::carreras(), 'modalidades' => Catalogo::modalidades(),
            'comisiones' => array_map(static fn(string $c): bool => RevisionRepository::comisionConfigurada($c), array_keys(Catalogo::carreras())),
        ]);
    }

    public function enviar(string $id): void
    {
        $this->personal();
        $ronda = ctype_digit($id) ? RevisionRepository::ronda((int) $id) : null;
        if ($ronda === null) {
            $this->noEncontrado();
        }
        try {
            RevisionProtocolo::enviarAComision($ronda, Auth::id(), $this->post('carrera', (string) $ronda['carrera']));
            flash('exito', 'Protocolo turnado a la comisión; sus encargados recibieron el aviso.');
        } catch (InvalidArgumentException | RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('titulacion/protocolos');
    }

    public function recordatorio(string $id, string $asig): void
    {
        $this->personal();
        $a = ctype_digit($asig) ? RevisionRepository::asignacion((int) $asig) : null;
        $ronda = ctype_digit($id) ? RevisionRepository::ronda((int) $id) : null;
        if ($a === null || $ronda === null || (int) $a['revision_id'] !== (int) $ronda['id']) {
            $this->noEncontrado();
        }
        try {
            $ok = RevisionProtocolo::recordatorio($a, $ronda);
            flash($ok ? 'exito' : 'error', $ok ? 'Recordatorio enviado a ' . $a['miembro_nombre'] . '.' : 'No se pudo enviar el correo (servicio de correo no disponible).');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('titulacion/protocolos');
    }

    /** Todos los protocolos, en curso y registrados, de las carreras que la persona puede ver (solo lectura). */
    public function todos(): void
    {
        $carreras = TitulacionAccess::carrerasProtocolos();
        if ($carreras !== null && $carreras === []) {
            $this->prohibido('Protocolos en curso y registrados');
        }
        $this->privado();
        $vista = (string) ($_GET['ver'] ?? 'curso');
        $filtros = ['sin_pausa' => true];
        if ($carreras !== null) {
            $filtros['carreras'] = $carreras;
        }
        $todas = RevisionRepository::rondas($filtros);
        // Una fila por trámite: su vuelta más reciente.
        $porTramite = [];
        foreach ($todas as $r) {
            $t = (int) $r['tramite_id'];
            if (!isset($porTramite[$t]) || (int) $r['numero'] > (int) $porTramite[$t]['numero']) {
                $porTramite[$t] = $r;
            }
        }
        $curso = array_values(array_filter($porTramite, static fn(array $r): bool => !($r['estado'] === 'dictaminada' && $r['dictamen'] === 'aprobado') && $r['estado'] !== 'cancelada'));
        $registrados = array_values(array_filter($porTramite, static fn(array $r): bool => $r['estado'] === 'dictaminada' && $r['dictamen'] === 'aprobado'));
        $this->vista('protocolos_todos', [
            'titulo' => 'Titulación · Protocolos en curso y registrados',
            'vista' => $vista === 'registrados' ? 'registrados' : 'curso',
            'curso' => $curso, 'registrados' => $registrados, 'carreras' => Catalogo::carreras(), 'modalidades' => Catalogo::modalidades(),
        ]);
    }

    /** Protocolo registrado (con portada, nombres y firmas) para quien participa en el trámite. */
    public function registrado(string $id): void
    {
        $this->privado();
        $ronda = ctype_digit($id) && Auth::usuario() ? RevisionRepository::ronda((int) $id) : null;
        $tramite = $ronda !== null && !empty($ronda['registrado_ruta']) ? TitulacionRepository::obtener((int) $ronda['tramite_id']) : null;
        if ($tramite === null || !TitulacionAccess::participa($tramite)) {
            $this->noEncontrado();
        }
        $this->enviarArchivo((string) $ronda['registrado_ruta'], $ronda['folio'] . '_protocolo_registrado.pdf', true);
    }

    /** Enlace personal del correo para la asesoría, que puede no tener cuenta. */
    public function registradoToken(string $token): void
    {
        $this->privado();
        $ronda = preg_match('/^[A-Za-z0-9_-]{40,50}$/D', $token) ? RevisionRepository::rondaPorTokenRegistro($token) : null;
        if ($ronda === null) {
            \App\Core\Audit::record('titulacion::token', 'denegado', 'Enlace de protocolo registrado no válido');
            if (\App\Core\AccessControl::ready() && \App\Core\AccessControl::limited('tit_token_fallo:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 900)) {
                http_response_code(429);
                header('Retry-After: 900');
                exit('Demasiados intentos. Intenta de nuevo en unos minutos.');
            }
            $this->noEncontrado();
        }
        \App\Core\Audit::record('titulacion::protocolo_registrado_descarga', 'atendido', 'Ronda ' . (int) $ronda['id']);
        $folio = (string) \App\Core\Database::valor('SELECT folio FROM tit_tramites WHERE id = ?', [(int) $ronda['tramite_id']]);
        $this->enviarArchivo((string) $ronda['registrado_ruta'], $folio . '_protocolo_registrado.pdf', true);
    }

    public function documento(string $id): void
    {
        $ronda = ctype_digit($id) ? RevisionRepository::ronda((int) $id) : null;
        if ($ronda === null || empty($ronda['doc_ruta']) || !(($vis = TitulacionAccess::carrerasProtocolos()) === null || in_array($ronda['carrera'], $vis, true))) {
            $this->noEncontrado();
        }
        $this->enviarArchivo((string) $ronda['doc_ruta'], $ronda['folio'] . '_protocolo.pdf', true);
    }
}

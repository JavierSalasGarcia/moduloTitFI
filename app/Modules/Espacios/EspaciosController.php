<?php
declare(strict_types=1);

namespace App\Modules\Espacios;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/** Calendario semanal de cada auditorio o sala y registro de su ocupación por las personas autorizadas. */
final class EspaciosController extends Controller
{
    public function calendario(): void
    {
        $esAdmin = EspaciosAccess::esAdmin();
        $espacios = Agenda::espacios(!$esAdmin);
        $ids = array_map(static fn(array $e): int => (int) $e['id'], $espacios);
        $sel = (int) ($_GET['s'] ?? 0);
        if (!in_array($sel, $ids, true)) {
            $sel = $ids[0] ?? 0;
        }
        $pedida = (string) ($_GET['f'] ?? $_GET['semana'] ?? '');
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $pedida);
        if (!$dia || $dia->format('Y-m-d') !== $pedida) {
            $dia = new DateTimeImmutable('today');
        }
        $f = $dia->format('Y-m-d');
        $mes = $dia->modify('first day of this month');
        $delMes = $sel ? Agenda::reservasEntre($sel, $mes->format('Y-m-d'), $mes->modify('last day of this month')->format('Y-m-d'), Auth::id()) : [];
        $porDia = [];
        foreach ($delMes as $r) {
            $porDia[$r['fecha']][] = $r;
        }
        $puede = $sel > 0 && EspaciosAccess::puedeRegistrar($sel);
        $admin = null;
        if ($esAdmin) {
            $admin = [
                'autorizados' => $sel ? Database::todas('SELECT u.id, u.nombre, u.email FROM esp_autorizados a JOIN usuarios u ON u.id = a.usuario_id WHERE a.espacio_id = ? ORDER BY u.nombre', [$sel]) : [],
                'general' => EspaciosAccess::esAdminGeneral(),
                'administradores' => EspaciosAccess::esAdminGeneral() ? Database::todas('SELECT u.id, u.nombre, u.email FROM esp_administradores a JOIN usuarios u ON u.id = a.usuario_id ORDER BY u.nombre') : [],
            ];
        }
        $yo = Auth::usuario() ?? [];
        $this->vista('calendario', [
            'titulo' => 'Auditorios y salas',
            'espacios' => $espacios,
            'sel' => $sel,
            'espacio' => $sel ? Agenda::espacio($sel) : null,
            'dia' => $dia,
            'porDia' => $porDia,
            'delDia' => $porDia[$f] ?? [],
            'puedeRegistrar' => $puede,
            'admin' => $admin,
            // El alumnado ve la ocupación, pero no los datos del pasante en los exámenes apartados por Titulación.
            'reservaDatosExamen' => !$puede && Auth::tieneRol('alumno'),
            'programas' => $puede ? Database::todas("SELECT id, nombre, nivel FROM programas ORDER BY nivel, nombre") : [],
            'eventos' => $puede ? Database::todas('SELECT id, titulo, inicio FROM eventos WHERE COALESCE(fin, inicio) >= CURDATE() ORDER BY DATE(inicio) = ? DESC, inicio LIMIT 150', [$f]) : [],
            'yo' => ['id' => Auth::id(), 'nombre' => (string) ($yo['nombre'] ?? ''), 'email' => (string) ($yo['email'] ?? '')],
        ]);
    }

    public function registrar(): void
    {
        $espacioId = (int) $this->post('espacio');
        $fecha = $this->post('fecha');
        $volver = 'espacios?s=' . $espacioId . '&f=' . rawurlencode($fecha);
        if (!EspaciosAccess::puedeRegistrar($espacioId)) {
            Audit::record('espacios::registrar', 'denegado', 'Espacio ' . $espacioId);
            $this->noExiste();
        }
        // La persona responsable llega del SelectorPersonas: una cuenta (id) o un nombre escrito.
        $responsable = $this->post('responsable');
        $email = $this->post('responsable_email');
        if (ctype_digit($responsable)) {
            $u = Database::una('SELECT nombre, email FROM usuarios WHERE id = ? AND activo = 1', [(int) $responsable]);
            [$responsable, $email] = [(string) ($u['nombre'] ?? ''), (string) ($u['email'] ?? '')];
        }
        $datos = ['fecha' => $fecha, 'inicio' => $this->post('inicio'), 'fin' => $this->post('fin'), 'tipo' => $this->post('tipo'),
            'programa_id' => $this->post('programa_id'), 'evento_id' => $this->post('evento_id'),
            'descripcion' => $this->post('descripcion'), 'responsable' => $responsable, 'responsable_email' => $email];
        try {
            if ($this->post('repetir') === 'semanal' && EspaciosAccess::esAdmin()) {   // las series no tienen límite de anticipación
                if (!isset(Agenda::TIPOS[$datos['tipo']])) {
                    throw new RuntimeException('Elige el tipo de actividad.');
                }
                $dias = array_map('intval', (array) ($_POST['dias'] ?? []));
                $hasta = $this->post('hasta');
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $datos['inicio']) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $datos['fin']) || $datos['inicio'] >= $datos['fin']) {
                    throw new RuntimeException('Revisa la hora de inicio y de término.');
                }
                if (mb_strlen(trim($datos['descripcion'])) < 3 || mb_strlen(trim($datos['responsable'])) < 3) {
                    throw new RuntimeException('Describe el evento e indica a la persona responsable que lo solicitó.');
                }
                $fechas = array_values(array_filter(Agenda::fechasSerie($fecha, $hasta, $dias), static fn(string $f): bool => $f >= date('Y-m-d')));
                $choques = Agenda::choques($espacioId, $fechas, $datos['inicio'], $datos['fin']);
                if ($choques && $this->post('confirmar') !== '1') {
                    // Antes de guardar se muestran las fechas en conflicto; quien reserva decide.
                    $this->vista('confirmar', ['titulo' => 'Confirmar serie', 'espacio' => Agenda::espacio($espacioId), 'datos' => $datos,
                        'dias' => $dias, 'hasta' => $hasta, 'fechas' => $fechas, 'choques' => $choques, 'volver' => $volver]);
                    return;
                }
                $r = Agenda::reservarSerie($espacioId, $datos, $dias, $hasta, Auth::id());
                Audit::record('espacios::serie', 'correcto', 'Serie ' . $r['serie'] . ': ' . $r['creadas'] . ' sesiones');
                flash('exito', 'Serie registrada: ' . $r['creadas'] . ' sesiones.' . ($r['omitidas'] ? ' No se apartaron ' . count($r['omitidas']) . ' fechas por choque: ' . implode(', ', array_map(static fn(string $f): string => date('d/m', strtotime($f)), $r['omitidas'])) . '.' : ''));
            } else {
                $id = Agenda::reservar($espacioId, $datos, Auth::id());
                Audit::record('espacios::registrar', 'correcto', 'Reserva ' . $id);
                flash('exito', 'Ocupación registrada.');
            }
        } catch (RuntimeException $e) {
            $this->avisarError($e);
        } catch (Throwable $e) {
            error_log('Espacios: error al registrar: ' . $e->getMessage());
            flash('error', 'No se pudo registrar. Intenta de nuevo.');
        }
        redirigir($volver);
    }

    /** Los mensajes propios se muestran; un fallo de la base (PDOException también es RuntimeException) solo queda en el registro. */
    private function avisarError(RuntimeException $e): void
    {
        if ($e instanceof \PDOException) {
            error_log('Espacios: ' . $e->getMessage());
            flash('error', 'No se pudo guardar. Intenta de nuevo.');
            return;
        }
        flash('error', $e->getMessage());
    }

    private function noExiste(): never
    {
        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Página no encontrada']);
        exit;
    }

    /** La ocupación, si la persona puede modificarla: edita ese espacio y la registró (o administra el módulo). */
    private function editable(string $id): array
    {
        $r = ctype_digit($id) ? Agenda::reserva((int) $id) : null;
        if ($r === null || $r['estado'] !== 'activa' || !EspaciosAccess::puedeRegistrar((int) $r['espacio_id']) || !EspaciosAccess::puedeCancelar($r)
            || ($r['origen'] === 'titulacion' && !EspaciosAccess::esAdmin()) || $r['fecha'] < date('Y-m-d')) {
            $this->noExiste();
        }
        return $r;
    }

    /** Libera las horas señaladas con el dedo dentro de una ocupación. */
    public function liberar(string $id): void
    {
        $r = $this->editable($id);
        try {
            if ($r['origen'] === 'titulacion') {
                throw new RuntimeException('Un examen de titulación se libera completo, no por partes.');
            }
            Agenda::liberar((int) $r['id'], $this->post('desde'), $this->post('hasta'), Auth::id());
            Audit::record('espacios::liberar', 'correcto', 'Reserva ' . (int) $r['id'] . ' ' . $this->post('desde') . '-' . $this->post('hasta'));
            flash('exito', 'Horario liberado.');
        } catch (RuntimeException $e) {
            $this->avisarError($e);
        }
        redirigir('espacios?s=' . (int) $r['espacio_id'] . '&f=' . $r['fecha']);
    }

    /** Liga (o desliga) la ocupación con una publicación de Avisos y eventos. */
    public function ligarEvento(string $id): void
    {
        $r = $this->editable($id);
        $evento = (int) $this->post('evento_id');
        if ($evento > 0 && !Database::valor('SELECT 1 FROM eventos WHERE id = ?', [$evento])) {
            $evento = 0;
        }
        Database::ejecutar('UPDATE esp_reservas SET evento_id = ? WHERE id = ?', [$evento ?: null, (int) $r['id']]);
        Audit::record('espacios::evento', 'correcto', 'Reserva ' . (int) $r['id'] . ' · evento ' . $evento);
        flash('exito', $evento ? 'La ocupación quedó ligada con la publicación.' : 'Se quitó la publicación de la ocupación.');
        redirigir('espacios?s=' . (int) $r['espacio_id'] . '&f=' . $r['fecha']);
    }

    public function cancelar(string $id): void
    {
        $r = $this->editable($id);
        $alcance = in_array($this->post('alcance'), ['esta', 'siguientes', 'serie'], true) ? $this->post('alcance') : 'esta';
        $n = Agenda::cancelarAlcance($r, $alcance, Auth::id());
        Audit::record('espacios::cancelar', 'correcto', 'Reserva ' . (int) $r['id'] . ' (' . $alcance . ', ' . $n . ')');
        flash('exito', $n > 1 ? 'Se cancelaron ' . $n . ' sesiones; los horarios quedaron libres.' : 'Se canceló el registro; el horario quedó libre.');
        redirigir('espacios?s=' . (int) $r['espacio_id'] . '&f=' . $r['fecha']);
    }

    /** Buscador universal de personas: para quien edita alguna agenda (responsable) o administra el módulo (autorizados). */
    public function personas(): void
    {
        if (!EspaciosAccess::espaciosAutorizados()) {
            $this->noExiste();
        }
        if (\App\Core\AccessControl::limited('esp_personas:' . Auth::id(), 120, 300)) {
            $this->noExiste();
        }
        \App\Core\BuscadorPersonas::responder([], true);
    }
}

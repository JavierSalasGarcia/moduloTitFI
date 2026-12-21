<?php
declare(strict_types=1);

namespace App\Modules\Metas\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Modules\Consejos\Services\Solicitudes;

/**
 * Comisiones de hasta tres profesores que atienden en un año una tarea de las metas (docs/METAS_PLAN_DESARROLLO.md).
 * Al formarla, la plataforma envía a la cartera de los HH. Consejos Académico y de Gobierno la solicitud de asignación;
 * cuando todas las entregas del año de esa tarea quedan aceptadas, envía la de constancia de cumplimiento. Los profesores
 * se eligen con SelectorPersonas y viajan por id; se mencionan en el caso por su cuenta, nunca por el nombre.
 */
final class Comisiones
{
    public const MAX = 3;

    public static function clave(array $e): string
    {
        return sha1(Metas::claveAnual($e));
    }

    /** Comisión de la tarea anual de esta entrega, con sus integrantes. */
    public static function de(array $e): ?array
    {
        try {
            $c = Database::una('SELECT * FROM pdm_comisiones WHERE tarea = ?', [self::clave($e)]);
        } catch (\Throwable) {
            return null;
        }
        if ($c) {
            $c['miembros'] = Database::todas('SELECT u.id, u.nombre, u.email FROM pdm_comision_miembros m JOIN usuarios u ON u.id = m.usuario_id WHERE m.comision_id = ? ORDER BY u.nombre', [(int) $c['id']]);
        }
        return $c ?: null;
    }

    /** Integrantes por tarea anual, para varias entregas a la vez. @return array<string,string[]> sha1 => nombres */
    public static function nombres(array $puestos, array $anios): array
    {
        if (!$puestos || !$anios) {
            return [];
        }
        try {
            $filas = Database::todas('SELECT c.tarea, u.nombre FROM pdm_comisiones c JOIN pdm_comision_miembros m ON m.comision_id = c.id JOIN usuarios u ON u.id = m.usuario_id
                WHERE c.puesto IN (' . implode(',', array_fill(0, count($puestos), '?')) . ') AND c.anio IN (' . implode(',', array_map('intval', $anios)) . ') ORDER BY u.nombre', array_values($puestos));
        } catch (\Throwable) {
            return [];
        }
        $r = [];
        foreach ($filas as $f) {
            $r[$f['tarea']][] = (string) $f['nombre'];
        }
        return $r;
    }

    /**
     * Forma o cambia la comisión (0 integrantes la quita, si los Consejos aún no la tomaron).
     * @param int[] $ids @throws \InvalidArgumentException
     */
    public static function guardar(array $e, array $ids): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (count($ids) > self::MAX) {
            throw new \InvalidArgumentException('La comisión es de hasta tres profesores.');
        }
        $miembros = [];
        foreach ($ids as $id) {
            $u = Database::una("SELECT id, nombre, email FROM usuarios WHERE id = ? AND activo = 1 AND rol <> 'alumno'", [$id]);
            if (!$u) {
                throw new \InvalidArgumentException('Elige a los integrantes de la lista.');
            }
            $miembros[] = $u;
        }
        $anio = Metas::delAnio($e);
        $metas = implode(' · ', array_values(array_unique(array_column($anio, 'meta_id'))));
        $acts = json_decode((string) $e['actividades'], true) ?: [];
        $actividad = $acts ? implode('; ', array_map(static fn($a) => trim((string) ($a['descripcion'] ?? '')), $acts)) : (string) $e['texto'];
        $c = self::de($e);
        $sol = $c && $c['solicitud_asignacion_id'] ? Database::una('SELECT id, folio, estado FROM consejos_solicitudes WHERE id = ?', [(int) $c['solicitud_asignacion_id']]) : null;
        $enCartera = $sol && $sol['estado'] === 'visto_bueno';
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if (!$miembros) {
                if (!$c) {
                    $pdo->commit();
                    return 'No había comisión.';
                }
                if ($sol && !$enCartera && $sol['estado'] !== 'cancelada') {
                    throw new \InvalidArgumentException('Los Consejos ya tomaron la asignación de esta comisión; para cambiarla, forma la nueva comisión con sus integrantes.');
                }
                if ($enCartera) {
                    Database::ejecutar("UPDATE consejos_solicitudes SET estado = 'cancelada' WHERE id = ?", [(int) $sol['id']]);
                }
                Database::ejecutar('DELETE FROM pdm_comisiones WHERE id = ?', [(int) $c['id']]);
                Metas::registrar(null, (int) $e['id'], 'comision', 'Se quitó la comisión de ' . $metas . ' (' . $e['anio'] . ')');
                $pdo->commit();
                return 'Se quitó la comisión.';
            }
            if (!$c) {
                $cid = Database::ejecutar('INSERT INTO pdm_comisiones (puesto, anio, tarea, metas, actividad, creada_por) VALUES (?, ?, ?, ?, ?, ?)',
                    [$e['puesto'], (int) $e['anio'], self::clave($e), mb_substr($metas, 0, 200), mb_substr($actividad, 0, 1000), Auth::id() ?: null]);
            } else {
                $cid = (int) $c['id'];
                Database::ejecutar('UPDATE pdm_comisiones SET metas = ?, actividad = ? WHERE id = ?', [mb_substr($metas, 0, 200), mb_substr($actividad, 0, 1000), $cid]);
                Database::ejecutar('DELETE FROM pdm_comision_miembros WHERE comision_id = ?', [$cid]);
            }
            foreach ($miembros as $m) {
                Database::ejecutar('INSERT INTO pdm_comision_miembros (comision_id, usuario_id) VALUES (?, ?)', [$cid, (int) $m['id']]);
            }
            $nombres = implode(', ', array_column($miembros, 'nombre'));
            Metas::registrar(null, (int) $e['id'], 'comision', 'Comisión ' . $e['anio'] . ' de ' . $metas . ': ' . $nombres);
            // Solicitud de asignación a los Consejos: se actualiza mientras siga en la cartera; si ya la tomaron, va una nueva.
            $html = self::textoAsignacion($e, $miembros, $metas, $actividad, $anio);
            if ($enCartera) {
                Database::ejecutar('UPDATE consejos_solicitudes SET solicitud_html = ?, antecedentes_html = ?, profesores = ? WHERE id = ?',
                    [$html[0], $html[1], implode(',', array_column($miembros, 'id')), (int) $sol['id']]);
                $folio = (string) $sol['folio'];
            } else {
                [$sid, $folio] = self::aCartera('metas_comision', $e, $html, $miembros, 'Asignación de comisión');
                Database::ejecutar('UPDATE pdm_comisiones SET solicitud_asignacion_id = ? WHERE id = ?', [$sid, $cid]);
            }
            $pdo->commit();
        } catch (\Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return 'Comisión guardada: ' . $nombres . '. La solicitud de asignación (' . $folio . ') está en la cartera de los HH. Consejos.';
    }

    /** Si ya se aceptó todo lo del año de esta tarea y tiene comisión, pide a los Consejos la constancia de cumplimiento. */
    public static function revisarCumplimiento(array $e): void
    {
        try {
            $c = self::de($e);
            if (!$c || $c['solicitud_cumplimiento_id'] || !$c['miembros']) {
                return;
            }
            $anio = Metas::delAnio($e);
            foreach ($anio as $h) {
                if ($h['estado'] !== 'aceptada') {
                    return;
                }
            }
            $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            $puesto = Puestos::nombre($e['puesto']);
            $solicitud = '<p>' . $esc($puesto) . ' solicita a los H.H. Consejos Académico y de Gobierno la <b>constancia de cumplimiento</b> para '
                . $esc(implode(', ', array_column($c['miembros'], 'nombre'))) . ', integrantes de la comisión que atendió en ' . (int) $e['anio']
                . ' la actividad «' . $esc((string) $c['actividad']) . '» de las metas ' . $esc((string) $c['metas']) . ' del Plan de Desarrollo de la Facultad.</p>';
            $ante = '<ul><li>Todas las entregas de ' . (int) $e['anio'] . ' de esta actividad fueron aceptadas en Traza FI por quien supervisa el área:</li></ul>' . self::tabla($anio)
                . '<p><i>Solicitud generada por la plataforma desde Metas del Plan de Desarrollo.</i></p>';
            [$sid] = self::aCartera('metas_cumplimiento', $e, [$solicitud, $ante], $c['miembros'], 'Constancia de cumplimiento');
            Database::ejecutar('UPDATE pdm_comisiones SET solicitud_cumplimiento_id = ? WHERE id = ?', [$sid, (int) $c['id']]);
            Metas::registrar(null, (int) $e['id'], 'comision', 'Se pidió a los Consejos la constancia de cumplimiento de la comisión.');
        } catch (\Throwable $ex) {
            error_log('Metas: constancia de cumplimiento: ' . $ex->getMessage());
        }
    }

    private static function textoAsignacion(array $e, array $miembros, string $metas, string $actividad, array $anio): array
    {
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $solicitud = '<p>' . $esc(Puestos::nombre($e['puesto'])) . ' solicita a los H.H. Consejos Académico y de Gobierno el aval para <b>asignar la comisión</b> integrada por '
            . $esc(implode(', ', array_column($miembros, 'nombre'))) . ' para atender durante ' . (int) $e['anio'] . ' la actividad «' . $esc($actividad)
            . '», correspondiente a las metas ' . $esc($metas) . ' del Plan de Desarrollo de la Facultad.</p>';
        $ante = '<ul><li>Programación de la actividad en ' . (int) $e['anio'] . ' (se ejecuta y registra en los dos primeros meses de cada trimestre):</li></ul>' . self::tabla($anio)
            . '<p><i>Solicitud generada por la plataforma desde Metas del Plan de Desarrollo.</i></p>';
        return [$solicitud, $ante];
    }

    private static function tabla(array $anio): string
    {
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $h = '<table><tr><th>Trimestre</th><th>Meta</th><th>Programado</th><th>Fecha límite</th><th>Estado</th></tr>';
        foreach ($anio as $p) {
            $h .= '<tr><td>' . (int) $p['trimestre'] . '.º</td><td>' . $esc((string) $p['meta_id']) . '</td><td>' . $esc(Metas::cantidad($p)) . '</td><td>'
                . date('d/m/Y', strtotime((string) $p['fecha_limite'])) . '</td><td>' . $esc(Metas::ESTADOS[$p['estado']] ?? '') . '</td></tr>';
        }
        return $h . '</table>';
    }

    /** Crea la solicitud directo en la cartera de Consejos (la presenta el área responsable). @return array{0:int,1:string} */
    private static function aCartera(string $plantilla, array $e, array $html, array $miembros, string $tipo): array
    {
        $t = Puestos::titular($e['puesto']);
        $sid = Database::ejecutar(
            "INSERT INTO consejos_solicitudes (folio, solicitante_id, grupo, plantilla, solicitud_html, antecedentes_html, profesores, coordinador_id, coordinacion, estado, vobo_en, enviado_en, modo_solicitante)
             VALUES ('', ?, 'profesor', ?, ?, ?, ?, 0, ?, 'visto_bueno', NOW(), NOW(), 'interna')",
            [(int) ($t['id'] ?? Auth::id()), $plantilla, $html[0], $html[1], implode(',', array_column($miembros, 'id')), mb_substr('Metas del Plan de Desarrollo · ' . Puestos::nombre($e['puesto']), 0, 200)]
        );
        $folio = Solicitudes::folio((int) $sid);
        Database::ejecutar('UPDATE consejos_solicitudes SET folio = ? WHERE id = ?', [$folio, (int) $sid]);
        foreach (Solicitudes::destinatariosCartera() as $d) {
            Solicitudes::avisar((int) $d['id'], 'Nueva solicitud en cartera: ' . $folio,
                $tipo . ' de una comisión de las metas del Plan de Desarrollo (' . Puestos::nombre($e['puesto']) . ', ' . (int) $e['anio'] . '). Ya está en la cartera de casos para el Consejo.',
                'consejos/solicitudes/' . (int) $sid, 'Ver la solicitud');
        }
        return [(int) $sid, $folio];
    }
}

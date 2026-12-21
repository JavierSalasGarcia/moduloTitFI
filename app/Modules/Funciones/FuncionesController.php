<?php
declare(strict_types=1);

namespace App\Modules\Funciones;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;

final class FuncionesController extends Controller
{
    public function index(): void
    {
        $depto = Database::una(
            'SELECT d.*, a.nombre AS area FROM departamentos d JOIN areas a ON a.id = d.area_id WHERE d.id = ?',
            [Auth::departamentoId()]
        );

        $q = trim((string) ($_GET['q'] ?? ''));
        $sql = 'SELECT numero, descripcion FROM funciones WHERE departamento_id = ?';
        $params = [$depto['id']];
        if ($q !== '') {
            $sql .= ' AND descripcion LIKE ?';
            $params[] = "%{$q}%";
        }
        $funciones = Database::todas($sql . ' ORDER BY numero', $params);

        $todo = ($_GET['plan'] ?? '') === 'todo';
        $this->vista('index', [
            'titulo'    => 'Mis Funciones',
            'depto'     => $depto,
            'funciones' => $funciones,
            'q'         => $q,
            'plan'      => self::planDesarrollo($todo ? null : (int) $depto['id'], (int) $depto['area_id']),
            'planTodo'  => $todo,
        ]);
    }

    /**
     * Proyectos del Plan de Desarrollo (Anexo 1) con sus apartados y líneas. Con departamento, solo los asignados a esa área o
     * a ese departamento (si la asignación es de un apartado, solo ese apartado); sin departamento, todo el Anexo con las
     * áreas responsables de cada proyecto. Las tablas pd_* llegan con la migración 120; sin ellas no se muestra nada.
     * @return list<array{id:int,pilar:int,pilar_nombre:string,nombre:string,responsables:string,apartados:list<array{nombre:string,lineas:list<string>}>}>
     */
    private static function planDesarrollo(?int $deptoId, int $areaId): array
    {
        try {
            $asig = Database::todas(
                'SELECT s.proyecto_id, s.apartado_id, s.area_id, s.departamento_id, COALESCE(d.nombre, a.nombre) AS quien
                   FROM pd_asignaciones s LEFT JOIN areas a ON a.id = s.area_id LEFT JOIN departamentos d ON d.id = s.departamento_id'
            );
            $proyectos = Database::todas('SELECT id, pilar, pilar_nombre, nombre FROM pd_proyectos ORDER BY id');
            $apartados = Database::todas('SELECT id, proyecto_id, nombre FROM pd_apartados ORDER BY proyecto_id, orden');
            $lineas = Database::todas('SELECT apartado_id, texto FROM pd_lineas ORDER BY apartado_id, orden');
        } catch (\Throwable) {
            return [];
        }
        $porAp = [];
        foreach ($lineas as $l) {
            $porAp[(int) $l['apartado_id']][] = (string) $l['texto'];
        }
        $mios = [];      // proyecto => true (completo) | [apartado_id => true]
        $quienes = [];   // proyecto => [nombre => true]
        foreach ($asig as $s) {
            $p = (int) $s['proyecto_id'];
            $quienes[$p][(string) $s['quien']] = true;
            $toca = $s['departamento_id'] !== null ? (int) $s['departamento_id'] === $deptoId : (int) $s['area_id'] === $areaId;
            if ($deptoId !== null && $toca) {
                if ($s['apartado_id'] === null) {
                    $mios[$p] = true;
                } elseif (($mios[$p] ?? null) !== true) {
                    $mios[$p][(int) $s['apartado_id']] = true;
                }
            }
        }
        $salida = [];
        foreach ($proyectos as $pr) {
            $p = (int) $pr['id'];
            if ($deptoId !== null && !isset($mios[$p])) {
                continue;
            }
            $aps = [];
            foreach ($apartados as $ap) {
                if ((int) $ap['proyecto_id'] !== $p) {
                    continue;
                }
                if ($deptoId !== null && is_array($mios[$p]) && !isset($mios[$p][(int) $ap['id']])) {
                    continue;
                }
                $aps[] = ['nombre' => (string) $ap['nombre'], 'lineas' => $porAp[(int) $ap['id']] ?? []];
            }
            $salida[] = ['id' => $p, 'pilar' => (int) $pr['pilar'], 'pilar_nombre' => (string) $pr['pilar_nombre'], 'nombre' => (string) $pr['nombre'],
                'responsables' => implode(' · ', array_keys($quienes[$p] ?? [])), 'apartados' => $aps];
        }
        return $salida;
    }
}

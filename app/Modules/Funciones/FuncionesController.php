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
            'titulo'    => 'Funciones de mi área',
            'depto'     => $depto,
            'funciones' => $funciones,
            'q'         => $q,
            'plan'      => self::planDesarrollo($todo ? null : (int) $depto['id'], (int) $depto['area_id']),
            'planTodo'  => $todo,
        ]);
    }

    /**
     * Proyectos del Plan de Desarrollo (Anexo 1) con sus apartados y líneas. Con departamento, solo los asignados a su área o a
     * ese departamento, con el sustento de la asignación (funciones del manual; vacío = hueco). Sin departamento, todo el
     * Anexo con cada responsable y su sustento. Las tablas pd_* llegan con la migración 120; sin ellas no se muestra nada.
     * @return list<array{id:int,pilar:int,pilar_nombre:string,nombre:string,sustentos:list<string>,responsables:list<array{quien:string,sustento:string}>,apartados:list<array{nombre:string,lineas:list<string>}>}>
     */
    private static function planDesarrollo(?int $deptoId, int $areaId): array
    {
        try {
            $asig = Database::todas(
                'SELECT s.proyecto_id, s.area_id, s.departamento_id, s.sustento, COALESCE(d.nombre, a.nombre) AS quien
                   FROM pd_asignaciones s LEFT JOIN areas a ON a.id = s.area_id LEFT JOIN departamentos d ON d.id = s.departamento_id
                  ORDER BY s.id'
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
        $aps = [];
        foreach ($apartados as $ap) {
            $aps[(int) $ap['proyecto_id']][] = ['nombre' => (string) $ap['nombre'], 'lineas' => $porAp[(int) $ap['id']] ?? []];
        }
        $mios = [];          // proyecto => [sustento => true]
        $responsables = [];  // proyecto => [quien => sustento]
        foreach ($asig as $s) {
            $p = (int) $s['proyecto_id'];
            $responsables[$p][(string) $s['quien']] = (string) $s['sustento'];
            $toca = $s['departamento_id'] !== null ? (int) $s['departamento_id'] === $deptoId : (int) $s['area_id'] === $areaId;
            if ($deptoId !== null && $toca) {
                $mios[$p][(string) $s['sustento']] = true;
            }
        }
        $salida = [];
        foreach ($proyectos as $pr) {
            $p = (int) $pr['id'];
            if ($deptoId !== null && !isset($mios[$p])) {
                continue;
            }
            $resp = [];
            foreach ($responsables[$p] ?? [] as $quien => $sus) {
                $resp[] = ['quien' => $quien, 'sustento' => $sus];
            }
            $salida[] = ['id' => $p, 'pilar' => (int) $pr['pilar'], 'pilar_nombre' => (string) $pr['pilar_nombre'], 'nombre' => (string) $pr['nombre'],
                'sustentos' => array_keys($mios[$p] ?? []), 'responsables' => $resp, 'apartados' => $aps[$p] ?? []];
        }
        return $salida;
    }
}

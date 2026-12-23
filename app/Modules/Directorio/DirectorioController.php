<?php
declare(strict_types=1);

namespace App\Modules\Directorio;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;

final class DirectorioController extends Controller
{
    /**
     * Entradas del Manual de Organización que repiten a otra dependencia y no se listan: las «Titular de …» (funciones del puesto, ya
     * incluidas en la dependencia) y el genérico «Coordinadores de Docencia» (hay una Coordinación por licenciatura). Se usa en el
     * Directorio, en Puestos y relevos y en Accesos especiales para que cada persona o puesto aparezca una sola vez.
     */
    public const OCULTAS = "d.id > 0 AND d.id <> 16 AND d.nombre NOT LIKE 'Titular de %'";

    public function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $sql = 'SELECT d.id, d.nombre, d.origen_mo, a.id AS area_id, a.nombre AS area,
                       (SELECT COUNT(*) FROM funciones f WHERE f.departamento_id = d.id) AS num_funciones
                  FROM departamentos d JOIN areas a ON a.id = d.area_id WHERE ' . self::OCULTAS;
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (d.nombre LIKE ? OR EXISTS (SELECT 1 FROM usuarios u WHERE u.departamento_id=d.id AND u.activo=1 AND (u.nombre LIKE ? OR u.email LIKE ?)) OR EXISTS (SELECT 1 FROM funciones f WHERE f.departamento_id=d.id AND f.descripcion LIKE ?))';
            $params = array_fill(0,4,"%{$q}%");
        }
        $deptos = Database::todas($sql . ' ORDER BY a.orden, d.nombre', $params);

        // Agrupar por área para el organigrama
        $porArea = [];
        foreach ($deptos as $d) {
            $porArea[$d['area']][] = $d;
        }

        // Titulares vigentes (Puestos y relevos) y funciones de las dependencias listadas, en dos consultas.
        $titulares = $funciones = [];
        if ($deptos) {
            $ids = array_map(static fn(array $d): int => (int) $d['id'], $deptos);
            $in = implode(',', $ids);
            foreach (Database::todas("SELECT r.departamento_id, u.id AS uid, u.nombre, u.email, EXISTS (SELECT 1 FROM cuenta_verificacion v WHERE v.usuario_id = u.id AND v.verificado_en IS NULL) AS sin_verificar FROM departamento_responsables r JOIN usuarios u ON u.id = r.usuario_id AND u.activo = 1
                                       WHERE r.activo = 1 AND r.fecha_inicio <= CURDATE() AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE()) AND r.cargo IN ('titular','jefe','coordinador') AND r.departamento_id IN ($in) ORDER BY r.id") as $t) {
                $titulares[(int) $t['departamento_id']][] = $t;
            }
            foreach (Database::todas("SELECT u.departamento_id, u.id AS uid, u.nombre, u.email, EXISTS (SELECT 1 FROM cuenta_verificacion v WHERE v.usuario_id = u.id AND v.verificado_en IS NULL) AS sin_verificar FROM usuarios u WHERE u.activo = 1 AND u.rol IN ('titular','coordinador') AND u.departamento_id IN ($in)") as $t) {
                if (empty($titulares[(int) $t['departamento_id']])) {
                    $titulares[(int) $t['departamento_id']][] = $t;
                }
            }
            foreach (Database::todas("SELECT departamento_id, numero, descripcion FROM funciones WHERE departamento_id IN ($in) ORDER BY departamento_id, numero") as $f) {
                $funciones[(int) $f['departamento_id']][] = $f;
            }
        }

        // Para la administración: quién aún no tiene cuenta (puesto anotado) y los accesos vigentes de cada titular.
        $esAdmin = Auth::tieneRol('admin') && !isset($_SESSION['impersonador']);
        $pendientes = $accesos = $catalogo = $porRol = [];
        if ($esAdmin) {
            foreach (\App\Modules\Puestos\Pendientes::porDependencia() as $dep => $filas) {
                foreach ($filas as $f) {
                    if (in_array($f['cargo'], ['titular', 'jefe', 'coordinador'], true)) {
                        $pendientes[(int) $dep][] = (string) $f['correo'];
                    }
                }
            }
            foreach ($titulares as $ts) {
                foreach ($ts as $t) {
                    $porRol[(int) $t['uid']] ??= self::inherentes((int) $t['uid']);
                    $accesos[(int) $t['uid']] ??= array_values(array_unique(array_column(\App\Core\Acceso::vigentes((int) $t['uid']), 'funcion')));
                }
            }
            $catalogo = self::catalogoAdmin();
        }

        $this->vista('index', ['titulo' => 'Directorio', 'porArea' => $porArea, 'q' => $q, 'titulares' => $titulares, 'funciones' => $funciones,
            'esAdmin' => $esAdmin, 'pendientes' => $pendientes, 'accesos' => $accesos, 'catalogo' => $catalogo, 'porRol' => $porRol]);
    }

    /** Funciones que la administración puede habilitar desde el Directorio: módulos completos y las funciones sin recurso. @return array<string,string> */
    private static function catalogoAdmin(): array
    {
        $r = [];
        foreach (\App\Core\ModuleManager::descubrir() as $m) {
            if (!in_array($m['clave'], ['ajustes', 'seguridad', 'auth', 'concesiones'], true)) {
                $r['modulo.' . $m['clave']] = 'Módulo «' . ($m['nombre'] ?? \App\Core\InterfaceUi::NAMES[$m['clave']] ?? ucfirst((string) $m['clave'])) . '»';
            }
        }
        asort($r, SORT_NATURAL | SORT_FLAG_CASE);
        foreach (\App\Core\Acceso::CATALOGO as $clave => $c) {
            if (!isset($c['recurso'])) {
                $r[$clave] = $c['nombre'];
            }
        }
        return $r;
    }

    /** Módulos a los que la persona entra por su rol (y los de rol abierto a todos): inherentes a sus funciones, no se editan. @return string[] funciones «modulo.<clave>» */
    private static function inherentes(int $uid): array
    {
        $u = \App\Core\AccessControl::user($uid);
        if (!$u) {
            return [];
        }
        $roles = array_values(array_unique(array_filter(array_merge([(string) ($u['rol'] ?? '')], array_map(static fn(array $x): string => (string) $x['rol'], $u['roles_extra'] ?? [])))));
        $r = [];
        foreach (\App\Core\ModuleManager::descubrir() as $m) {
            if (!$m['roles'] || array_intersect($roles, $m['roles'])) {
                $r[] = 'modulo.' . $m['clave'];
            }
        }
        return $r;
    }

    /** Habilita o retira al instante un módulo o función a un titular (casilla del combo de «Módulos»). Solo administración. */
    public function modulos(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        $salida = static function (array $d, int $c = 200): never {
            http_response_code($c);
            echo json_encode($d, JSON_UNESCAPED_UNICODE);
            exit;
        };
        if (!Auth::tieneRol('admin') || isset($_SESSION['impersonador'])) {
            $salida(['ok' => false, 'error' => 'Solo la administración puede asignar módulos.'], 403);
        }
        $uid = (int) $this->post('usuario_id');
        $funcion = $this->post('funcion');
        $activo = $this->post('activo') === '1';
        $depto = (int) $this->post('departamento_id') ?: null;
        if (!isset(self::catalogoAdmin()[$funcion]) || !Database::valor('SELECT 1 FROM usuarios WHERE id = ? AND activo = 1', [$uid])) {
            $salida(['ok' => false, 'error' => 'Persona o módulo no válidos.'], 422);
        }
        if (in_array($funcion, self::inherentes($uid), true)) {
            $salida(['ok' => false, 'error' => 'Ese módulo es inherente a su rol y no se modifica.'], 422);
        }
        try {
            if ($activo) {
                if (!in_array($funcion, \App\Core\Acceso::funcionesVigentes($uid), true)) {
                    \App\Core\Acceso::conceder(Auth::id(), $uid, $funcion, date('Y-m-d', strtotime('+1 year')), null, $depto, 'usar', 'Habilitado desde el Directorio');
                }
            } else {
                foreach (\App\Core\Acceso::vigentes($uid) as $c) {
                    if ($c['funcion'] === $funcion) {
                        \App\Core\Acceso::revocar((int) $c['id'], Auth::id());
                    }
                }
            }
        } catch (\InvalidArgumentException | \DomainException $e) {
            $salida(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        $salida(['ok' => true, 'total' => count(array_filter(\App\Core\Acceso::vigentes($uid), static fn(array $c): bool => isset(self::catalogoAdmin()[$c['funcion']])))]);
    }

    public function detalle(string $id): void
    {
        $d = Database::una(
            'SELECT d.*, a.nombre AS area FROM departamentos d JOIN areas a ON a.id = d.area_id WHERE d.id = ?',
            [(int) $id]
        );
        if (!$d) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'No encontrado']);
            return;
        }

        $funciones = Database::todas(
            'SELECT numero, descripcion FROM funciones WHERE departamento_id = ? ORDER BY numero', [$d['id']]);
        $titulares = Database::todas(
            "SELECT nombre, email, rol FROM usuarios WHERE departamento_id = ? AND activo = 1" . \App\Core\BuscadorPersonas::sinCompaneros(), [$d['id']]);
        $canalesSalida = Database::todas(
            'SELECT r.descripcion, x.id, x.nombre FROM relaciones r JOIN departamentos x ON x.id = r.depto_destino_id
              WHERE r.depto_origen_id = ? AND r.activa = 1 ORDER BY x.nombre', [$d['id']]);
        $canalesEntrada = Database::todas(
            'SELECT r.descripcion, x.id, x.nombre FROM relaciones r JOIN departamentos x ON x.id = r.depto_origen_id
              WHERE r.depto_destino_id = ? AND r.activa = 1 ORDER BY x.nombre', [$d['id']]);
        $puedeSolicitar = (bool) Database::una(
            'SELECT 1 FROM relaciones WHERE depto_origen_id = ? AND depto_destino_id = ? AND activa = 1',
            [Auth::departamentoId(), $d['id']]);

        $this->vista('detalle', [
            'titulo'         => $d['nombre'],
            'depto'          => $d,
            'funciones'      => $funciones,
            'titulares'      => $titulares,
            'canalesSalida'  => $canalesSalida,
            'canalesEntrada' => $canalesEntrada,
            'puedeSolicitar' => $puedeSolicitar,
        ]);
    }
}

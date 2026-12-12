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
        $pendientes = $accesos = $catalogo = [];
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
                    $accesos[(int) $t['uid']] ??= array_map(static fn(array $c): array => ['id' => (int) $c['id'], 'etiqueta' => \App\Core\Acceso::etiqueta((string) $c['funcion']), 'hasta' => (string) $c['vigente_hasta']], \App\Core\Acceso::vigentes((int) $t['uid']));
                }
            }
            foreach (\App\Core\Acceso::CATALOGO as $clave => $c) {
                if (!isset($c['recurso'])) {   // las que piden programa, órgano o persona se conceden desde Accesos especiales
                    $catalogo[$clave] = $c['nombre'];
                }
            }
            foreach (\App\Core\ModuleManager::descubrir() as $m) {
                if (!in_array($m['clave'], ['ajustes', 'seguridad', 'auth', 'concesiones'], true)) {
                    $catalogo['modulo.' . $m['clave']] = 'Módulo «' . ($m['nombre'] ?? $m['clave']) . '» completo';
                }
            }
        }

        $this->vista('index', ['titulo' => 'Directorio', 'porArea' => $porArea, 'q' => $q, 'titulares' => $titulares, 'funciones' => $funciones,
            'esAdmin' => $esAdmin, 'pendientes' => $pendientes, 'accesos' => $accesos, 'catalogo' => $catalogo]);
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
            "SELECT nombre, email, rol FROM usuarios WHERE departamento_id = ? AND activo = 1", [$d['id']]);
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

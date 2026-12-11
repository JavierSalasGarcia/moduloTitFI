<?php
declare(strict_types=1);

namespace App\Modules\Libros;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Titulacion\TitulacionAccess;

/**
 * Quién hace qué con las listas de libros (docs/DONACION_LIBROS.md):
 *  - la Biblioteca (rol «Bibliotecario») registra las donaciones;
 *  - cada coordinación de licenciatura captura los libros de su carrera y Estudios Avanzados los de posgrado;
 *  - el egresado consulta la lista de su carrera o programa.
 * La administración puede todo.
 */
final class LibrosAccess
{
    private const ROLES_COORDINACION = ['titular', 'operativo', 'coordinador'];

    public static function esBiblioteca(): bool
    {
        return Auth::tieneRol('admin', 'bibliotecario');
    }

    /** Todos los programas con lista (licenciaturas y posgrados), indexados por id. @return array<int,array<string,mixed>> */
    public static function programas(): array
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach (Database::todas('SELECT id, siglas, nombre, nivel, depto_id FROM programas ORDER BY nivel, nombre') as $p) {
                $cache[(int) $p['id']] = $p;
            }
        }
        return $cache;
    }

    /** Programas cuya lista puede capturar la persona. @return int[] */
    public static function programasQueGestiona(): array
    {
        $u = Auth::usuario();
        if (!$u) {
            return [];
        }
        if (Auth::tieneRol('admin')) {
            return array_keys(self::programas());
        }
        // Adscripciones (principal y adicionales) con un rol de coordinación; el profesorado de la dependencia no cuenta.
        $deptos = [];
        $claves = [];
        $directos = [];
        $adscripciones = array_merge([$u], $u['roles_extra'] ?? []);
        foreach ($adscripciones as $a) {
            if (!in_array((string) ($a['rol'] ?? ''), self::ROLES_COORDINACION, true)) {
                continue;
            }
            $deptos[] = (int) ($a['departamento_id'] ?? 0);
            $claves[] = (string) ($a['depto_clave'] ?? '');
            if (($a['rol'] ?? '') === 'coordinador') {
                $directos[] = (int) ($a['programa_id'] ?? 0);
            }
        }
        try {
            $directos = array_merge($directos, array_map('intval', array_column(Database::todas(
                'SELECT programa_id FROM programa_responsables WHERE usuario_id = ? AND activo = 1 AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())',
                [(int) $u['id']]
            ), 'programa_id')));
        } catch (\Throwable) {
            // Sin la tabla de responsables, solo las adscripciones.
        }
        $avanzados = (bool) array_intersect($claves, (array) App::config('posgrado.departamentos', []));
        $r = [];
        foreach (self::programas() as $id => $p) {
            // Posgrado: solo la Coordinación de Estudios Avanzados. Licenciatura: la coordinación de esa carrera.
            if ($p['nivel'] === 'posgrado' ? $avanzados : (in_array($id, $directos, true) || in_array((int) $p['depto_id'], array_filter($deptos), true))) {
                $r[] = $id;
            }
        }
        return $r;
    }

    public static function gestiona(int $programaId): bool
    {
        return in_array($programaId, self::programasQueGestiona(), true);
    }

    /** Personal que consulta todas las listas. */
    public static function esPersonal(): bool
    {
        return self::esBiblioteca() || self::programasQueGestiona() !== [] || TitulacionAccess::esPersonal() || TitulacionAccess::esSupervision();
    }

    /** Condición de menú y de acceso: personal de las listas y egresados (o quienes ya pueden iniciar su titulación). */
    public static function puedeVer(): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        if (self::esPersonal()) {
            return true;
        }
        if (($u['rol'] ?? '') !== 'alumno') {
            return false;
        }
        return ($u['programa_nivel'] ?? '') === 'posgrado' || TitulacionAccess::veOpciones();
    }

    /** Listas que la persona puede abrir. El egresado ve la de su carrera o programa. @return int[] */
    public static function programasVisibles(): array
    {
        $todos = self::programas();
        if (self::esPersonal()) {
            return array_keys($todos);
        }
        $propios = [];
        $u = Auth::usuario();
        if (!empty($u['programa_id']) && isset($todos[(int) $u['programa_id']])) {
            $propios[] = (int) $u['programa_id'];
        }
        try {
            foreach (Database::todas("SELECT JSON_UNQUOTE(JSON_EXTRACT(datos, '$.datos.carrera')) AS carrera FROM tit_tramites WHERE alumno_id = ?", [Auth::id()]) as $t) {
                $id = self::programaDeCarrera((string) $t['carrera']);
                if ($id > 0) {
                    $propios[] = $id;
                }
            }
        } catch (\Throwable) {
            // Sin trámites legibles se usa el programa de la cuenta.
        }
        if ($propios) {
            return array_values(array_unique($propios));
        }
        // Cuenta sin programa registrado (p. ej. egresado externo antes de iniciar): puede elegir entre los de su nivel.
        $nivel = ($u['programa_nivel'] ?? '') === 'posgrado' ? 'posgrado' : 'licenciatura';
        return array_keys(array_filter($todos, static fn(array $p): bool => $p['nivel'] === $nivel));
    }

    /** Programa que corresponde a la clave de carrera de un trámite de licenciatura («civil», «computacion»…). */
    public static function programaDeCarrera(string $carrera): int
    {
        $siglas = \App\Modules\Titulacion\Catalogo::carreras()[$carrera]['siglas'] ?? [];
        foreach (self::programas() as $id => $p) {
            if (in_array($p['siglas'], $siglas, true)) {
                return $id;
            }
        }
        return 0;
    }
}

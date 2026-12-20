<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Puestos vigentes de una cuenta (tabla departamento_responsables, pantalla /ajustes/puestos) y su efecto en los permisos.
 * Ver docs/PUESTOS.md. Cada petición recarga la cuenta (AccessControl::user), así que un relevo surte efecto de inmediato.
 */
final class Puestos
{
    private const VIGENTE = 'r.activo = 1 AND r.fecha_inicio <= CURDATE() AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE())';
    /** Los puestos de asistente tienen el acceso de personal operativo de la dependencia, sin firmar; los demás, el de titular. */
    private const COMO_ROL = ['asistente' => Roles::OPERATIVO];
    /** Roles de la cuenta que un puesto sustituye como rol principal (el personal de otra dependencia ya no aplica). */
    private const SUSTITUIBLES = [Roles::PROFESOR, Roles::OPERATIVO, Roles::TITULAR];

    /** Nombramientos vigentes de la persona, el de titular primero. @return array<int,array<string,mixed>> */
    public static function vigentes(int $usuarioId): array
    {
        try {
            return Database::todas(
                "SELECT r.id, r.cargo, r.departamento_id, d.clave AS depto_clave, d.nombre AS departamento, a.nombre AS area
                   FROM departamento_responsables r
                   JOIN departamentos d ON d.id = r.departamento_id
                   LEFT JOIN areas a ON a.id = d.area_id
                  WHERE r.usuario_id = ? AND " . self::VIGENTE . "
                  ORDER BY FIELD(r.cargo, 'titular','jefe','coordinador','encargado','secretario','asistente'), r.id",
                [$usuarioId]
            );
        } catch (Throwable) {
            return [];   // sin la tabla (instalación sin migrar) todo sigue como antes
        }
    }

    public static function rolDe(string $cargo): string
    {
        return self::COMO_ROL[$cargo] ?? Roles::TITULAR;
    }

    /**
     * Aplica los puestos a la cuenta ya cargada. Con puesto vigente: ese puesto pasa a ser el rol y la dependencia principales
     * (el profesorado se conserva como rol adicional) y los demás puestos se suman como roles adicionales. Administración y
     * otros roles no se reemplazan: solo reciben los puestos como roles adicionales. Alumnado y egresados no se tocan.
     */
    public static function aplicar(array $u): array
    {
        $rolActual = (string) ($u['rol'] ?? '');
        if (empty($u['id']) || $rolActual === Roles::ALUMNO || !empty($u['egresado_externo'])) {
            return $u;
        }
        $puestos = self::vigentes((int) $u['id']);
        if (!$puestos) {
            return $u;
        }
        $extras = (array) ($u['roles_extra'] ?? []);
        $entrada = static fn(array $p): array => [
            'rol' => self::rolDe((string) $p['cargo']), 'departamento_id' => (int) $p['departamento_id'], 'programa_id' => null,
            'cargo' => (string) $p['cargo'], 'depto_clave' => (string) $p['depto_clave'], 'departamento' => (string) $p['departamento'], 'por_puesto' => true,
        ];
        if (in_array($rolActual, self::SUSTITUIBLES, true)) {
            $principal = array_shift($puestos);
            if ($rolActual === Roles::PROFESOR) {
                $extras[] = ['rol' => Roles::PROFESOR, 'departamento_id' => $u['departamento_id'] ?? null, 'programa_id' => null, 'cargo' => null,
                    'depto_clave' => $u['depto_clave'] ?? null, 'departamento' => $u['departamento'] ?? null];
            }
            $u['rol'] = self::rolDe((string) $principal['cargo']);
            $u['cargo'] = (string) $principal['cargo'];
            $u['departamento_id'] = (int) $principal['departamento_id'];
            $u['depto_clave'] = (string) $principal['depto_clave'];
            $u['departamento'] = (string) $principal['departamento'];
            $u['area'] = $principal['area'];
            $u['por_puesto'] = true;
        }
        $vistos = [];
        foreach ($puestos as $p) {
            $e = $entrada($p);
            $extras[] = $e;
        }
        // Sin repetir un mismo rol en la misma dependencia.
        $u['roles_extra'] = array_values(array_filter($extras, static function (array $e) use (&$vistos): bool {
            $k = ($e['rol'] ?? '') . '|' . ($e['departamento_id'] ?? '') . '|' . ($e['programa_id'] ?? '');
            return isset($vistos[$k]) ? false : ($vistos[$k] = true);
        }));
        return $u;
    }

    /**
     * Cuentas activas con puesto vigente en alguna de las dependencias (por clave), para avisos y correos.
     * @param string[] $claves @param string[]|null $cargos null: cualquier puesto
     * @return array<int,array{id:int,nombre:string,email:string}>
     */
    public static function cuentasDe(array $claves, ?array $cargos = null): array
    {
        $claves = array_values(array_filter($claves, 'strlen'));
        if (!$claves) {
            return [];
        }
        $sql = 'SELECT DISTINCT u.id, u.nombre, u.email FROM departamento_responsables r
                  JOIN usuarios u ON u.id = r.usuario_id AND u.activo = 1
                  JOIN departamentos d ON d.id = r.departamento_id
                 WHERE ' . self::VIGENTE . ' AND d.clave IN (' . implode(',', array_fill(0, count($claves), '?')) . ')';
        $params = $claves;
        if ($cargos) {
            $sql .= ' AND r.cargo IN (' . implode(',', array_fill(0, count($cargos), '?')) . ')';
            $params = array_merge($params, $cargos);
        }
        // Las condiciones de menú y de acceso la piden muchas veces por página: se consulta una vez por petición.
        return CacheSolicitud::recordar('puestos.cuentasDe|' . json_encode([$claves, $cargos]), static function () use ($sql, $params): array {
            try {
                return array_map(static fn(array $f): array => ['id' => (int) $f['id'], 'nombre' => (string) $f['nombre'], 'email' => (string) $f['email']], Database::todas($sql, $params));
            } catch (Throwable) {
                return [];
            }
        });
    }

    /** Dependencias en las que la persona ocupa un puesto de titular o equivalente (no el de asistente). @return int[] */
    public static function dependenciasATitular(int $usuarioId): array
    {
        return array_values(array_map(static fn(array $p): int => (int) $p['departamento_id'],
            array_filter(self::vigentes($usuarioId), static fn(array $p): bool => $p['cargo'] !== 'asistente')));
    }
}

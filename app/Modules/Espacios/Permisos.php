<?php
declare(strict_types=1);

namespace App\Modules\Espacios;

use App\Core\AccessControl;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\Roles;
use RuntimeException;
use Throwable;

/**
 * Permisos para apartar un espacio por función o por correo (tabla esp_permisos, docs/ESPACIOS.md).
 * Se resuelven en cada petición contra los puestos y coordinaciones vigentes: quien releva hereda el permiso y quien sale lo pierde.
 * El alumnado y los egresados nunca lo reciben.
 */
final class Permisos
{
    public const TIPOS = ['departamento' => 'Todo el personal de', 'titular' => 'Titular de', 'programa' => 'Coordinación de'];
    private const CONTEXTO = 'esp_permisos.correo';
    /** Solo el personal de la dependencia; el profesorado adscrito a ella no cuenta como personal. */
    private const PERSONAL = [Roles::ADMIN, Roles::TITULAR, Roles::OPERATIVO, Roles::COORDINADOR];

    private static function huella(string $correo): string
    {
        $correo = Identidad::normalizar($correo);
        return Cifrado::disponible() ? 'i:' . Cifrado::indiceCiego($correo, self::CONTEXTO) : 'h:' . hash('sha256', 'trazafi-espacios|' . $correo);
    }

    public static function excluida(array $u): bool
    {
        return empty($u['id']) || ($u['rol'] ?? '') === Roles::ALUMNO || !empty($u['egresado_externo']);
    }

    /**
     * Funciones que hoy ejerce la cuenta, como «tipo:referencia».
     * @param array $u cuenta como la entrega AccessControl::user() (o la sesión), con sus puestos aplicados
     * @return string[]
     */
    private static function funciones(array $u): array
    {
        if (self::excluida($u)) {
            return [];
        }
        $f = [];
        foreach ([$u, ...(array) ($u['roles_extra'] ?? [])] as $r) {
            $d = (int) ($r['departamento_id'] ?? 0);
            if ($d > 0 && in_array($r['rol'] ?? '', self::PERSONAL, true)) {
                $f[] = 'departamento:' . $d;
                if ($r['rol'] === Roles::TITULAR) {
                    $f[] = 'titular:' . $d;
                }
            }
        }
        foreach (Database::todas("SELECT programa_id FROM programa_responsables WHERE usuario_id = ? AND cargo = 'coordinador' AND activo = 1
                                     AND fecha_inicio <= CURDATE() AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())", [(int) $u['id']]) as $p) {
            $f[] = 'programa:' . (int) $p['programa_id'];
        }
        return array_values(array_unique($f));
    }

    /** Espacios que la cuenta puede apartar por función o por correo. @return int[] */
    public static function espaciosDe(array $u, bool $correoVerificado): array
    {
        try {
            $claves = self::funciones($u);
            if ($correoVerificado && !self::excluida($u) && (string) ($u['email'] ?? '') !== '') {
                $claves[] = 'correo:' . self::huella((string) $u['email']);
            }
            if (!$claves) {
                return [];
            }
            return array_map('intval', array_column(Database::todas(
                "SELECT DISTINCT espacio_id FROM esp_permisos WHERE CONCAT(tipo, ':', referencia) IN (" . implode(',', array_fill(0, count($claves), '?')) . ')',
                $claves
            ), 'espacio_id'));
        } catch (Throwable $e) {
            error_log('Espacios, permisos: ' . $e->getMessage());
            return [];
        }
    }

    /** Reglas de un espacio con su texto y, en las de función, quién la ejerce hoy. @return array<int,array{id:int,tipo:string,texto:string,personas:string[]}> */
    public static function deEspacio(int $espacioId): array
    {
        $salida = [];
        foreach (Database::todas(
            "SELECT p.id, p.tipo, p.referencia, p.correo_cifrado, COALESCE(d.nombre, g.nombre) AS nombre
               FROM esp_permisos p
               LEFT JOIN departamentos d ON p.tipo IN ('departamento','titular') AND d.id = CAST(p.referencia AS UNSIGNED)
               LEFT JOIN programas g ON p.tipo = 'programa' AND g.id = CAST(p.referencia AS UNSIGNED)
              WHERE p.espacio_id = ? ORDER BY FIELD(p.tipo, 'departamento','titular','programa','correo'), nombre", [$espacioId]) as $r) {
            if ($r['tipo'] === 'correo') {
                try {
                    $texto = (string) Cifrado::descifrar((string) $r['correo_cifrado'], self::CONTEXTO);
                } catch (Throwable) {
                    $texto = 'Correo no legible';
                }
                $con = Database::una('SELECT nombre FROM usuarios WHERE email = ? AND activo = 1', [$texto]);
                $personas = $con ? [(string) $con['nombre']] : [];
            } else {
                $texto = self::TIPOS[$r['tipo']] . ' ' . $r['nombre'];
                $personas = self::ejercen($r['tipo'], (int) $r['referencia']);
            }
            $salida[] = ['id' => (int) $r['id'], 'tipo' => (string) $r['tipo'], 'texto' => $texto, 'personas' => $personas];
        }
        return $salida;
    }

    /** Nombres de quienes hoy ejercen la función, con la misma regla que decide el permiso. @return string[] */
    private static function ejercen(string $tipo, int $ref): array
    {
        $candidatas = $tipo === 'programa'
            ? Database::todas('SELECT DISTINCT usuario_id AS id FROM programa_responsables WHERE programa_id = ? AND activo = 1', [$ref])
            : Database::todas('SELECT id FROM usuarios WHERE departamento_id = ? AND activo = 1
                               UNION SELECT usuario_id FROM departamento_responsables WHERE departamento_id = ? AND activo = 1
                               UNION SELECT usuario_id FROM usuario_roles WHERE departamento_id = ?', [$ref, $ref, $ref]);
        $nombres = [];
        foreach ($candidatas as $c) {
            $u = AccessControl::user((int) $c['id']);
            if ($u && in_array($tipo . ':' . $ref, self::funciones($u), true)) {
                $nombres[] = (string) $u['nombre'];
            }
        }
        sort($nombres);
        return $nombres;
    }

    /** @return array<string,array<string,string>> grupo => [«tipo:id» => nombre] para el selector de quien administra */
    public static function opciones(): array
    {
        $deptos = Database::todas("SELECT id, nombre FROM departamentos WHERE id > 0 AND clave NOT LIKE 'titular\\_de\\_%' ORDER BY nombre");
        $o = [];
        foreach (['departamento' => 'Todo el personal de una dependencia', 'titular' => 'Solo quien es titular'] as $t => $rotulo) {
            foreach ($deptos as $d) {
                $o[$rotulo][$t . ':' . (int) $d['id']] = self::TIPOS[$t] . ' ' . $d['nombre'];
            }
        }
        foreach (Database::todas('SELECT id, nombre FROM programas ORDER BY nivel, nombre') as $p) {
            $o['Coordinación de un programa']['programa:' . (int) $p['id']] = self::TIPOS['programa'] . ' ' . $p['nombre'];
        }
        return $o;
    }

    public static function agregarFuncion(int $espacioId, string $clave, ?int $actor): void
    {
        if (!preg_match('/^(departamento|titular|programa):([1-9]\d{0,5})$/D', $clave, $m)
            || !Database::valor('SELECT 1 FROM ' . ($m[1] === 'programa' ? 'programas' : 'departamentos') . ' WHERE id = ?', [(int) $m[2]])) {
            throw new RuntimeException('Elige una función de la lista.');
        }
        Database::ejecutar('INSERT IGNORE INTO esp_permisos (espacio_id, tipo, referencia, creado_por) VALUES (?, ?, ?, ?)', [$espacioId, $m[1], $m[2], $actor]);
    }

    /** Anota a quien aún no tiene cuenta: el permiso vale cuando entre con ese correo y lo verifique. */
    public static function agregarCorreo(int $espacioId, string $correo, ?int $actor): void
    {
        $correo = Identidad::normalizar($correo);
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || !preg_match('/@(profesor\.)?uaemex\.mx$/D', $correo)) {
            throw new RuntimeException('Escribe un correo institucional del personal (@uaemex.mx).');
        }
        Database::ejecutar('INSERT IGNORE INTO esp_permisos (espacio_id, tipo, referencia, correo_cifrado, creado_por) VALUES (?, \'correo\', ?, ?, ?)',
            [$espacioId, self::huella($correo), Cifrado::cifrar($correo, self::CONTEXTO), $actor]);
    }

    public static function quitar(int $espacioId, int $id): void
    {
        Database::ejecutar('DELETE FROM esp_permisos WHERE id = ? AND espacio_id = ?', [$id, $espacioId]);
    }
}

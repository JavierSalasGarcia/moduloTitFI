<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use RuntimeException;

/**
 * «Mis pagos de exámenes»: lo que ve cada profesor de sus propios pagos, y la confirmación de qué ficha del directorio es cada
 * nombre del reporte (docs/PAGOS_EXAMENES.md). El reporte solo trae el nombre, y por nombre nunca se vincula solo
 * (docs/VINCULACION_DE_CUENTAS.md): se propone la coincidencia y alguien autorizado la confirma.
 */
final class PagosProfesor
{
    public const CONTEXTO = 'pex_pagos.alumno';

    private const AJUSTE = 'pagos_examenes_profesores';

    /** ¿Ya se autorizó que el profesorado vea sus pagos? Sin el ajuste, no. */
    public static function autorizado(): bool
    {
        return (string) Database::valor('SELECT valor FROM ajustes WHERE clave = ?', [self::AJUSTE]) === '1';
    }

    /** Muestra u oculta «Mis pagos de exámenes» a todo el profesorado; lo decide PagosExamenes::puedeAutorizar(). */
    public static function autorizar(bool $si): void
    {
        Database::ejecutar('INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
            [self::AJUSTE, $si ? '1' : '0', 'El profesorado ve «Mis pagos de exámenes» (1) o no (0). Se cambia en la configuración de Pagos de exámenes.']);
    }

    /** ¿Está autorizado y la sesión es de un profesor con pagos ya confirmados como suyos? Condición del menú, de la página y de su guía. */
    public static function tiene(): bool
    {
        $id = (int) Auth::id();
        return $id > 0 && self::autorizado() && (bool) Database::valor(
            'SELECT 1 FROM profesores f JOIN pex_profesores x ON x.profesor_id = f.id JOIN pex_pagos p ON p.profesor = x.nombre WHERE f.usuario_id = ? LIMIT 1', [$id]);
    }

    /** Qué montos puede ver ya el profesorado, para anunciarlo fuera (sin sesión): «» mientras no se autorice o no haya profesores confirmados. */
    public static function anuncio(): string
    {
        if (!self::autorizado()) {
            return '';
        }
        $t = Database::una('SELECT (SELECT COUNT(*) FROM pex_profesores) AS fichas, (SELECT MAX(costo_unitario) FROM pex_periodos) AS extra, (SELECT MAX(costo_titulo) FROM pex_periodos) AS titulo') ?: [];
        if (!(int) ($t['fichas'] ?? 0) || (float) ($t['extra'] ?? 0) <= 0) {
            return '';
        }
        return 'exámenes extraordinarios' . ((float) ($t['titulo'] ?? 0) > 0 ? ' y a título de suficiencia' : '');
    }

    /**
     * Los pagos de la cuenta, del periodo más reciente al más antiguo; cada línea con los alumnos que pagaron.
     * @return array<string,array{examenes:int,importe:float,pendiente:bool,lineas:array<int,array<string,mixed>>}>
     */
    public static function de(int $usuarioId): array
    {
        $filas = Database::todas(
            'SELECT p.periodo, p.tipo, p.carrera, p.materia, p.fecha_pago, p.alumno FROM profesores f JOIN pex_profesores x ON x.profesor_id = f.id
             JOIN pex_pagos p ON p.profesor = x.nombre WHERE f.usuario_id = ? ORDER BY p.periodo DESC', [$usuarioId]);
        $clave = static fn(array $f): string => $f['tipo'] . '|' . $f['carrera'] . '|' . PagosExamenes::materiaCanonica((string) $f['materia']);
        $sumas = [];
        $alumnos = [];
        foreach ($filas as $f) {
            $sumas[$f['periodo']][] = ['tipo' => $f['tipo'], 'carrera' => $f['carrera'], 'profesor' => '', 'materia' => $f['materia'], 'cantidad' => 1];
            $alumnos[$f['periodo']][$clave($f)][] = ['nombre' => self::alumno($f['alumno']), 'fecha' => $f['fecha_pago']];
        }
        $comparar = PagosExamenes::comparador();
        $r = [];
        foreach ($sumas as $periodo => $s) {
            $per = PagosExamenes::periodo((string) $periodo) ?? [];
            $r[$periodo] = ['examenes' => 0, 'importe' => 0.0, 'pendiente' => false, 'lineas' => []];
            foreach (PagosExamenes::renglones($s) as $l) {
                $costo = (float) ($per[PagosExamenes::TIPOS[$l['tipo']][1]] ?? 0);
                $lista = $alumnos[$periodo][$clave($l)] ?? [];
                usort($lista, static fn(array $a, array $b): int => $comparar($a['nombre'], $b['nombre']) ?: strcmp((string) $a['fecha'], (string) $b['fecha']));
                $l += ['costo' => $costo, 'importe' => round($l['cantidad'] * $costo, 2), 'alumnos' => $lista];
                $r[$periodo]['examenes'] += $l['cantidad'];
                $r[$periodo]['importe'] = round($r[$periodo]['importe'] + $l['importe'], 2);
                $r[$periodo]['pendiente'] = $r[$periodo]['pendiente'] || $costo <= 0;
                $r[$periodo]['lineas'][] = $l;
            }
        }
        return $r;
    }

    /** Nombre del alumno descifrado; vacío si no se guardó o no se puede leer. */
    private static function alumno(?string $v): string
    {
        try {
            return (string) Cifrado::descifrar($v, self::CONTEXTO);
        } catch (RuntimeException $e) {
            error_log('Pagos de exámenes, alumno: ' . $e->getMessage());
            return '';
        }
    }

    // ------------------------------------------------------------------ qué ficha del directorio es cada nombre del reporte

    private static function normal(string $s): string
    {
        $s = strtr(mb_strtoupper($s), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        return trim(preg_replace('/[^A-Z]+/', ' ', $s) ?? '');
    }

    private static function nombreFicha(array $f): string
    {
        return trim($f['apellido1'] . ' ' . $f['apellido2'] . ' ' . $f['nombre']);
    }

    /**
     * @return array{coinciden:array<string,array{id:int,nombre:string}>,sin:string[],confirmados:array<int,array{nombre:string,ficha:string}>}
     *         `coinciden`: nombre del reporte => la única ficha con los mismos apellidos y nombre
     */
    public static function nombres(): array
    {
        $fichas = [];
        foreach (Database::todas('SELECT id, nombre, apellido1, apellido2 FROM profesores') as $f) {
            $fichas[self::normal(self::nombreFicha($f))][] = ['id' => (int) $f['id'], 'nombre' => self::nombreFicha($f)];
        }
        $r = ['coinciden' => [], 'sin' => [], 'confirmados' => []];
        foreach (Database::todas('SELECT DISTINCT p.profesor FROM pex_pagos p LEFT JOIN pex_profesores x ON x.nombre = p.profesor WHERE x.nombre IS NULL ORDER BY p.profesor') as $p) {
            $c = $fichas[self::normal((string) $p['profesor'])] ?? [];
            if (count($c) === 1) {
                $r['coinciden'][(string) $p['profesor']] = $c[0];
            } else {
                $r['sin'][] = (string) $p['profesor'];
            }
        }
        foreach (Database::todas('SELECT x.nombre AS reporte, f.nombre, f.apellido1, f.apellido2 FROM pex_profesores x JOIN profesores f ON f.id = x.profesor_id ORDER BY x.nombre') as $x) {
            $r['confirmados'][] = ['nombre' => (string) $x['reporte'], 'ficha' => self::nombreFicha($x)];
        }
        return $r;
    }

    /** Confirma las coincidencias que la persona vio y dejó marcadas («id|nombre del reporte»); lo que ya no coincida se omite. @param string[] $pares */
    public static function confirmar(array $pares, int $por): int
    {
        $coinciden = self::nombres()['coinciden'];
        $n = 0;
        foreach ($pares as $par) {
            [$id, $nombre] = explode('|', $par, 2) + ['', ''];
            if (isset($coinciden[$nombre]) && $coinciden[$nombre]['id'] === (int) $id) {
                Database::ejecutar('INSERT IGNORE INTO pex_profesores (nombre, profesor_id, confirmado_por) VALUES (?, ?, ?)', [$nombre, (int) $id, $por ?: null]);
                $n++;
            }
        }
        return $n;
    }

    /** Asigna a mano la ficha de un nombre del reporte que no coincidió. */
    public static function asignar(string $nombre, int $profesorId, int $por): void
    {
        if (!Database::valor('SELECT 1 FROM pex_pagos WHERE profesor = ? LIMIT 1', [$nombre])) {
            throw new RuntimeException('Ese nombre no está en los reportes cargados.');
        }
        if (!Database::valor('SELECT 1 FROM profesores WHERE id = ?', [$profesorId])) {
            throw new RuntimeException('Elige al profesor de la lista de coincidencias.');
        }
        Database::ejecutar('INSERT INTO pex_profesores (nombre, profesor_id, confirmado_por) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE profesor_id = VALUES(profesor_id), confirmado_por = VALUES(confirmado_por), confirmado_en = NOW()',
            [$nombre, $profesorId, $por ?: null]);
    }

    public static function quitar(string $nombre): void
    {
        Database::ejecutar('DELETE FROM pex_profesores WHERE nombre = ?', [$nombre]);
    }

    /** Fichas del directorio para el selector: cada palabra debe estar en el nombre. @return array<int,array{id:int,nombre:string,email:string}> */
    public static function buscar(string $q): array
    {
        $q = mb_substr(trim($q), 0, 60);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $donde = [];
        $v = [];
        foreach (array_slice(preg_split('/\s+/u', $q) ?: [], 0, 5) as $palabra) {
            $donde[] = "CONCAT_WS(' ', f.apellido1, f.apellido2, f.nombre) LIKE ?";
            $v[] = '%' . strtr($palabra, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
        }
        return array_map(static fn(array $f): array => ['id' => (int) $f['id'], 'nombre' => self::nombreFicha($f), 'email' => (string) $f['email']], Database::todas(
            'SELECT f.id, f.nombre, f.apellido1, f.apellido2, (SELECT c.email FROM profesor_correos c WHERE c.profesor_id = f.id ORDER BY c.principal DESC, c.id LIMIT 1) AS email
             FROM profesores f WHERE ' . implode(' AND ', $donde) . ' ORDER BY f.apellido1, f.apellido2, f.nombre LIMIT 15', $v));
    }
}

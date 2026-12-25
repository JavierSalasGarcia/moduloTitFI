<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\Database;
use InvalidArgumentException;

/**
 * Catálogo de grupos del semestre (docs/MIS_CLASES.md, «Catálogo de grupos»). El profesor elige su grupo de esta lista y nunca lo
 * escribe; la carga la Subdirección Académica con un archivo o de uno en uno.
 */
final class CatalogoGrupos
{
    public const COLUMNAS = ['periodo', 'programa', 'clave', 'materia', 'grupo'];

    /** Grupos del catálogo de esos semestres, por nombre de grupo. @param string[] $periodos */
    public static function opciones(array $periodos): array
    {
        if (!$periodos) {
            return [];
        }
        $filas = Database::todas('SELECT * FROM cls_grupos_catalogo WHERE periodo IN (' . implode(',', array_fill(0, count($periodos), '?')) . ') ORDER BY periodo DESC, grupo, materia', array_values($periodos));
        $prog = Grupos::programas();
        foreach ($filas as &$f) {
            $f['carrera'] = $prog[$f['programa']]['nombre'] ?? (string) $f['programa'];
        }
        return $filas;
    }

    public static function obtener(int $id): ?array
    {
        return Database::una('SELECT * FROM cls_grupos_catalogo WHERE id = ?', [$id]);
    }

    /** Grupos por semestre. @return array<string,int> */
    public static function resumen(): array
    {
        return array_column(Database::todas('SELECT periodo, COUNT(*) AS n FROM cls_grupos_catalogo GROUP BY periodo ORDER BY periodo DESC'), 'n', 'periodo');
    }

    /** Agrega un grupo ya validado (Grupos::validar); si ya estaba, no hace nada. */
    public static function registrar(array $v): void
    {
        Database::ejecutar('INSERT IGNORE INTO cls_grupos_catalogo (periodo, programa, clave, materia, grupo, creado_por) VALUES (?,?,?,?,?,?)',
            [$v['periodo'], $v['programa'], $v['clave'], $v['materia'], $v['grupo'], Auth::id() ?: null]);
    }

    /**
     * Carga por lote (CSV o Excel con las columnas de COLUMNAS). Si un renglón está mal no se guarda ninguno.
     * @param array<int,array<int,string>> $filas
     * @return array{nuevos:int,existentes:int,errores:string[]}
     */
    public static function importar(array $filas): array
    {
        $plano = static fn(string $s): string => trim(preg_replace('/[^a-z0-9]+/', '_', \App\Core\Profesores::base($s)) ?? '', '_');
        $alias = ['asignatura' => 'materia', 'semestre' => 'periodo', 'clave_materia' => 'clave', 'carrera' => 'programa'];
        $enc = [];
        foreach ((array) array_shift($filas) as $i => $c) {
            $k = $plano((string) $c);
            $enc[$alias[$k] ?? $k] = $i;
        }
        $faltan = array_diff(['periodo', 'programa', 'materia', 'grupo'], array_keys($enc));
        if ($faltan) {
            return ['nuevos' => 0, 'existentes' => 0, 'errores' => ['Faltan columnas en el primer renglón: ' . implode(', ', $faltan) . '. Descarga la plantilla y respeta sus encabezados.']];
        }
        if (count($filas) > Grupos::MAX_FILAS) {
            return ['nuevos' => 0, 'existentes' => 0, 'errores' => ['Máximo ' . Grupos::MAX_FILAS . ' grupos por archivo.']];
        }
        $listos = $errores = [];
        foreach ($filas as $n => $f) {
            $d = [];
            foreach (self::COLUMNAS as $c) {
                $d[$c] = isset($enc[$c]) ? trim((string) ($f[$enc[$c]] ?? '')) : '';
            }
            if (implode('', $d) === '') {
                continue;
            }
            try {
                $v = Grupos::validar($d);
                $listos[mb_strtolower($v['periodo'] . '|' . $v['programa'] . '|' . $v['materia'] . '|' . $v['grupo'])] = $v;
            } catch (InvalidArgumentException $e) {
                $errores[] = 'Renglón ' . ($n + 2) . ': ' . $e->getMessage();
            }
        }
        if ($errores || !$listos) {
            return ['nuevos' => 0, 'existentes' => 0, 'errores' => $errores ?: ['El archivo no trae grupos.']];
        }
        $antes = (int) Database::valor('SELECT COUNT(*) FROM cls_grupos_catalogo');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($listos as $v) {
                self::registrar($v);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $nuevos = (int) Database::valor('SELECT COUNT(*) FROM cls_grupos_catalogo') - $antes;
        return ['nuevos' => $nuevos, 'existentes' => count($listos) - $nuevos, 'errores' => []];
    }
}

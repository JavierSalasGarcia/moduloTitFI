<?php
declare(strict_types=1);

namespace App\Modules\Libros\Services;

use App\Core\Cifrado;
use App\Core\Database;

/** Consultas de las listas de libros y sus donaciones. */
final class Libros
{
    public const POR_PAGINA = 50;
    private const DONADOS = '(SELECT COUNT(*) FROM lib_donaciones d WHERE d.titulo_id = t.id AND d.anulado_en IS NULL)';

    /** Identifica el mismo libro dentro de una lista: ISBN y principio del título; sin ISBN, título, autor y edición. */
    public static function huella(string $isbn, string $titulo, string $autor, string $edicion): string
    {
        $n = static fn(string $s): string => preg_replace('/[^a-z0-9ñ]+/u', '', strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u'])) ?? '';
        $i = preg_replace('/[^0-9X]/', '', strtoupper($isbn)) ?? '';
        return hash('sha256', in_array(strlen($i), [10, 13], true) ? $i . '|' . mb_substr($n($titulo), 0, 12) : $n($titulo) . '|' . $n($autor) . '|' . $n($edicion));
    }

    /**
     * Carga las listas del JSON de tools/libros_a_json.py ({"SIGLAS": [libros]}). Repetible: solo agrega los libros que
     * faltan en cada programa; nunca cambia lo que ya capturaron las coordinaciones ni las donaciones.
     * @return array<string,mixed>
     */
    public static function importar(string $ruta): array
    {
        $datos = json_decode((string) @file_get_contents($ruta), true);
        if (!is_array($datos)) {
            throw new \RuntimeException('No se pudo leer el JSON de libros.');
        }
        $resumen = [];
        foreach ($datos as $siglas => $libros) {
            $programa = (int) Database::valor('SELECT id FROM programas WHERE siglas = ?', [$siglas]);
            if ($programa <= 0) {
                $resumen[$siglas] = 'sin programa en la base';
                continue;
            }
            $antes = (int) Database::valor('SELECT COUNT(*) FROM lib_titulos WHERE programa_id = ?', [$programa]);
            foreach ($libros as $l) {
                Database::ejecutar(
                    'INSERT IGNORE INTO lib_titulos (programa_id, titulo, autor, editorial, isbn, edicion, anio, clasificacion, unidades, tipo, precio, existencia, huella)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$programa, mb_substr($l['titulo'], 0, 500), mb_substr($l['autor'], 0, 300), mb_substr($l['editorial'], 0, 150), mb_substr($l['isbn'], 0, 60),
                     mb_substr($l['edicion'], 0, 30), $l['anio'], mb_substr($l['clasificacion'], 0, 300), mb_substr($l['unidades'], 0, 1000), $l['tipo'], $l['precio'],
                     (int) $l['existencia'], self::huella($l['isbn'], $l['titulo'], $l['autor'], $l['edicion'])]
                );
            }
            $total = (int) Database::valor('SELECT COUNT(*) FROM lib_titulos WHERE programa_id = ?', [$programa]);
            $resumen[$siglas] = ['agregados' => $total - $antes, 'total' => $total];
        }
        return $resumen;
    }

    /**
     * Lista de un programa. $filtro: 'faltan' (aún se pueden donar), 'sin' (la biblioteca no tiene ninguno) o 'todos'.
     * @return array{filas:array<int,array<string,mixed>>,total:int,pagina:int,paginas:int}
     */
    public static function lista(int $programaId, string $filtro, string $q, int $pagina, bool $conRetirados = false): array
    {
        $donde = ['t.programa_id = ?'];
        $p = [$programaId];
        if (!$conRetirados) {
            $donde[] = 't.activo = 1';
        }
        if ($filtro === 'faltan' || $filtro === 'sin') {
            $donde[] = 't.requeridos > ' . self::DONADOS;
        }
        if ($filtro === 'sin') {
            $donde[] = 't.existencia = 0 AND ' . self::DONADOS . ' = 0';
        }
        foreach (array_slice(preg_split('/\s+/u', mb_substr(trim($q), 0, 80)) ?: [], 0, 6) as $palabra) {
            if ($palabra === '') {
                continue;
            }
            $like = '%' . strtr($palabra, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $donde[] = '(t.titulo LIKE ? OR t.autor LIKE ? OR t.editorial LIKE ? OR t.isbn LIKE ? OR t.unidades LIKE ?)';
            array_push($p, $like, $like, $like, $like, $like);
        }
        $sql = ' FROM lib_titulos t WHERE ' . implode(' AND ', $donde);
        $total = (int) Database::valor('SELECT COUNT(*)' . $sql, $p);
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $pagina = max(1, min($pagina, $paginas));
        $filas = Database::todas(
            'SELECT t.*, ' . self::DONADOS . ' AS donados' . $sql
            . ' ORDER BY t.activo DESC, (t.existencia + ' . self::DONADOS . ') > 0, t.titulo LIMIT ' . self::POR_PAGINA . ' OFFSET ' . (($pagina - 1) * self::POR_PAGINA),
            $p
        );
        return ['filas' => $filas, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    public static function titulo(int $id): ?array
    {
        return Database::una('SELECT t.*, ' . self::DONADOS . ' AS donados FROM lib_titulos t WHERE t.id = ?', [$id]);
    }

    /**
     * Donaciones vigentes de una persona (las que registró la Biblioteca), con el programa para el que se hicieron.
     * $nivel 'licenciatura' | 'posgrado' deja solo las de ese nivel: la donación de licenciatura no cuenta para el grado.
     * @return array<int,array{fecha:string,titulo:string,autor:string,programa:string,siglas:string,nivel:string,cuenta:string,nombre:string}>
     */
    public static function deUsuario(int $usuarioId, ?string $nivel = null): array
    {
        if ($usuarioId <= 0) {
            return [];
        }
        $filas = Database::todas(
            'SELECT d.id, d.fecha, d.cuenta, d.nombre, t.titulo, t.autor, p.nombre AS programa, p.siglas, p.nivel
             FROM lib_donaciones d JOIN lib_titulos t ON t.id = d.titulo_id JOIN programas p ON p.id = COALESCE(d.programa_id, t.programa_id)
             WHERE d.usuario_id = ? AND d.anulado_en IS NULL' . ($nivel !== null ? ' AND p.nivel = ?' : '') . ' ORDER BY d.fecha DESC, d.id DESC',
            $nivel !== null ? [$usuarioId, $nivel] : [$usuarioId]
        );
        return array_map([self::class, 'descifrar'], $filas);
    }

    /** Número de cuenta y nombre registrados por la Biblioteca, descifrados (vacío si no se pueden leer). */
    public static function descifrar(array $d): array
    {
        foreach (['cuenta', 'nombre'] as $c) {
            try {
                $d[$c] = (string) (Cifrado::descifrar($d[$c] ?? null, 'lib_donaciones.' . $c) ?? '');
            } catch (\Throwable) {
                $d[$c] = '';
            }
        }
        return $d;
    }

    /** Registro de donaciones para la Biblioteca (las anuladas se conservan a la vista). */
    public static function donaciones(int $programaId = 0, int $tituloId = 0): array
    {
        $donde = ['1 = 1'];
        $p = [];
        if ($programaId > 0) {
            $donde[] = 'COALESCE(d.programa_id, t.programa_id) = ?';
            $p[] = $programaId;
        }
        if ($tituloId > 0) {
            $donde[] = 't.id = ?';
            $p[] = $tituloId;
        }
        $filas = Database::todas(
            'SELECT d.id, d.fecha, d.anulado_en, d.cuenta, d.nombre AS nombre_registrado, t.id AS titulo_id, t.titulo, pr.siglas, pr.nombre AS programa, u.nombre, u.email, r.nombre AS registro
             FROM lib_donaciones d JOIN lib_titulos t ON t.id = d.titulo_id JOIN programas pr ON pr.id = COALESCE(d.programa_id, t.programa_id)
             JOIN usuarios u ON u.id = d.usuario_id LEFT JOIN usuarios r ON r.id = d.registrado_por
             WHERE ' . implode(' AND ', $donde) . ' ORDER BY d.fecha DESC, d.id DESC LIMIT 1000',
            $p
        );
        // «nombre» es el de la cuenta; el que anotó la Biblioteca va en «nombre_registrado».
        return array_map(static function (array $d): array {
            $x = self::descifrar(['cuenta' => $d['cuenta'], 'nombre' => $d['nombre_registrado']]);
            return ['cuenta' => $x['cuenta'], 'nombre_registrado' => $x['nombre']] + $d;
        }, $filas);
    }
}

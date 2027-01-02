<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\AccessControl;
use App\Core\Cifrado;
use App\Core\Database;
use App\Modules\Consejos\Services\Html;

/**
 * Versiones de los oficios que se redactan entre varias personas (docs/OFICIOS.md, «Borradores»): quién cambió qué, qué cambió desde que cada
 * quien lo vio y quién lo tiene abierto. Las versiones nacen con el primer cambio: un oficio que nadie ha editado no tiene ninguna.
 */
final class Versiones
{
    private const CONTEXTO = 'ofs_versiones.contenido';
    /** Los guardados seguidos de una misma persona son una sola versión mientras no pasen estos minutos ni la haya visto alguien más. */
    public const MINUTOS = 15;
    private const PRESENTE_SEG = 40;

    public const CAMPOS = ['asunto' => 'Asunto', 'fecha' => 'Fecha del oficio', 'nombre' => 'Destinatario', 'cargo' => 'Cargo', 'correo' => 'Correo', 'cuerpo' => 'Texto', 'copias' => 'Con copia para', 'implicados' => 'Se entrega a', 'firman' => 'Firma y tipo', 'caso' => 'Acta y caso'];

    /** Lo que las personas editan de un oficio. @return array<string,mixed> */
    public static function contenido(array $o): array
    {
        $d = Destinatarios::paraFormulario($o['dest'][0] ?? []);
        $x = Borradores::extras($o);
        return ['asunto' => (string) $o['asunto'], 'nombre' => $d['nombre'], 'cargo' => $d['cargo'], 'correo' => $d['correo'], 'cuerpo' => (string) $o['cuerpo_html'],
            'copias' => array_map(static fn(array $c): array => ['nombre' => (string) $c['nombre'], 'cargo' => (string) ($c['cargo'] ?? '')], Destinatarios::copias($o['ccp'] ?? null)),
            'modo' => Firmas::elegible($o) ? Firmas::modo($o) : '', 'consejos' => !empty(Firmas::datos($o)['consejos']), 'tipo' => Firmas::tipo($o),
            'implicados' => Implicados::paraFormulario($o), 'fecha' => $x['fecha'], 'acta' => $x['acta'], 'caso' => $x['caso']];
    }

    /** Identifica el contenido que alguien tiene a la vista: cambia si otra persona lo edita o lo mueve de estado. */
    public static function token(array $o): string
    {
        return substr(hash('sha256', $o['estado'] . json_encode(self::contenido($o), JSON_UNESCAPED_UNICODE)), 0, 24);
    }

    /** Antes del primer cambio guarda cómo estaba, a nombre de quien lo redactó. */
    public static function inicial(array $o): void
    {
        if (!Database::valor('SELECT 1 FROM ofs_versiones WHERE oficio_id = ? LIMIT 1', [(int) $o['id']])) {
            self::insertar((int) $o['id'], (int) $o['creado_por'], self::contenido($o), (string) $o['creado_en']);
        }
    }

    /** Después de un cambio. No hace nada si el oficio todavía no tiene versiones (se está creando) o si nada cambió. */
    public static function registrar(int $id): void
    {
        $u = self::ultima($id);
        $o = $u ? OficiosSub::obtener($id) : null;
        if (!$o) {
            return;
        }
        $nuevo = self::contenido($o);
        if ($nuevo === self::leer($u['contenido'])) {
            return;
        }
        $yo = OficiosSub::actorId();
        $sigue = (int) $u['usuario_id'] === $yo
            && Database::valor('SELECT COUNT(*) FROM ofs_versiones WHERE oficio_id = ?', [$id]) > 1
            && Database::valor('SELECT 1 FROM ofs_versiones WHERE id = ? AND actualizado_en > NOW() - INTERVAL ' . self::MINUTOS . ' MINUTE', [$u['id']])
            && !Database::valor('SELECT 1 FROM ofs_vistas WHERE oficio_id = ? AND usuario_id <> ? AND version_id >= ? LIMIT 1', [$id, $yo, $u['id']]);
        if ($sigue) {
            Database::ejecutar('UPDATE ofs_versiones SET contenido = ?, actualizado_en = NOW() WHERE id = ?', [self::cifrar($nuevo), $u['id']]);
            return;
        }
        self::insertar($id, $yo, $nuevo);
    }

    private static function insertar(int $id, int $usuario, array $contenido, ?string $en = null): void
    {
        Database::ejecutar('INSERT INTO ofs_versiones (oficio_id, usuario_id, contenido, creado_en, actualizado_en) VALUES (?, ?, ?, COALESCE(?, NOW()), COALESCE(?, NOW()))',
            [$id, $usuario ?: null, self::cifrar($contenido), $en, $en]);
    }

    private static function cifrar(array $c): string
    {
        return (string) Cifrado::cifrar(json_encode($c, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::CONTEXTO);
    }

    private static function leer(string $c): array
    {
        return json_decode((string) Cifrado::descifrar($c, self::CONTEXTO), true) ?: [];
    }

    private static function ultima(int $id): ?array
    {
        return Database::una('SELECT * FROM ofs_versiones WHERE oficio_id = ? ORDER BY id DESC LIMIT 1', [$id]);
    }

    /** Contenido de una versión de ese oficio. */
    public static function de(int $oficio, int $version): ?array
    {
        $c = Database::valor('SELECT contenido FROM ofs_versiones WHERE id = ? AND oficio_id = ?', [$version, $oficio]);
        return is_string($c) ? self::leer($c) : null;
    }

    /** Cómo estaba antes del primer cambio. */
    public static function original(int $oficio): ?array
    {
        $c = Database::valor('SELECT contenido FROM ofs_versiones WHERE oficio_id = ? ORDER BY id LIMIT 1', [$oficio]);
        return is_string($c) ? self::leer($c) : null;
    }

    /** De la más reciente a la original. @return array<int,array{id:int,nombre:string,usuario_id:int,actualizado_en:string}> */
    public static function lista(int $id): array
    {
        return Database::todas('SELECT v.id, v.usuario_id, v.actualizado_en, u.nombre FROM ofs_versiones v LEFT JOIN usuarios u ON u.id = v.usuario_id WHERE v.oficio_id = ? ORDER BY v.id DESC LIMIT 100', [$id]);
    }

    /**
     * Última versión de cada oficio y si cambió desde que lo vio la persona en sesión.
     * @param int[] $ids @return array<int,array{nombre:string,en:string,nuevo:bool}>
     */
    public static function novedades(array $ids): array
    {
        $r = [];
        foreach (array_chunk(array_map('intval', $ids), 500) as $t) {
            $m = implode(',', array_fill(0, count($t), '?'));
            foreach (Database::todas("SELECT v.oficio_id, v.id, v.usuario_id, v.actualizado_en, u.nombre, COALESCE(w.version_id, 0) AS visto
                   FROM ofs_versiones v JOIN (SELECT oficio_id, MAX(id) AS id FROM ofs_versiones WHERE oficio_id IN ($m) GROUP BY oficio_id) x ON x.id = v.id
                   LEFT JOIN usuarios u ON u.id = v.usuario_id LEFT JOIN ofs_vistas w ON w.oficio_id = v.oficio_id AND w.usuario_id = ?", [...$t, OficiosSub::actorId()]) as $v) {
                $r[(int) $v['oficio_id']] = ['nombre' => (string) $v['nombre'], 'en' => (string) $v['actualizado_en'], 'nuevo' => (int) $v['usuario_id'] !== OficiosSub::actorId() && (int) $v['id'] > (int) $v['visto']];
            }
        }
        return $r;
    }

    /**
     * La persona abrió el oficio (o guardó en él): ya vio la versión actual.
     * @return array{antes:?int,ahora:int} la que había visto (null si nunca lo había abierto) y la que ve ahora
     */
    public static function visto(int $id): array
    {
        $yo = OficiosSub::actorId();
        $antes = Database::valor('SELECT version_id FROM ofs_vistas WHERE oficio_id = ? AND usuario_id = ?', [$id, $yo]);
        $ahora = (int) (self::ultima($id)['id'] ?? 0);
        AccessControl::internal(static fn() => Database::ejecutar('INSERT INTO ofs_vistas (oficio_id, usuario_id, version_id, visto_en, presente_en) VALUES (?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE version_id = VALUES(version_id), visto_en = NOW(), presente_en = NOW()', [$id, $yo, $ahora]));
        return ['antes' => $antes === false ? null : (int) $antes, 'ahora' => $ahora];
    }

    /** Anota que lo sigue teniendo abierto y dice quién más. @return string[] nombres */
    public static function presentes(int $id): array
    {
        $yo = OficiosSub::actorId();
        AccessControl::internal(static fn() => Database::ejecutar('UPDATE ofs_vistas SET presente_en = NOW() WHERE oficio_id = ? AND usuario_id = ?', [$id, $yo]));
        return array_column(Database::todas('SELECT u.nombre FROM ofs_vistas w JOIN usuarios u ON u.id = w.usuario_id WHERE w.oficio_id = ? AND w.usuario_id <> ? AND w.presente_en > NOW() - INTERVAL ' . self::PRESENTE_SEG . ' SECOND', [$id, $yo]), 'nombre');
    }

    // ------------------------------------------------------------------ comparación

    /** Lo que cambió entre dos contenidos, en HTML: lo agregado en <ins>, lo quitado en <del>. '' si no hay diferencia de texto. */
    public static function comparar(array $a, array $b): string
    {
        $h = '';
        foreach (self::CAMPOS as $k => $nombre) {
            [$x, $y] = [self::lineas($a, $k), self::lineas($b, $k)];
            if ($x !== $y) {
                $h .= '<h4>' . e($nombre) . '</h4>' . self::renglones($x, $y);
            } elseif ($k === 'cuerpo' && ($a['cuerpo'] ?? '') !== ($b['cuerpo'] ?? '')) {
                $h .= '<h4>Texto</h4><p class="ver-nota">Solo cambió el formato: negritas, cursivas o el acomodo de la tabla.</p>';
            }
        }
        return $h;
    }

    /** @return string[] */
    private static function lineas(array $c, string $k): array
    {
        $t = match ($k) {
            'cuerpo' => Html::texto(preg_replace('~</p>\s*</(td|th)>\s*<(td|th)~i', '</$1> | <$2', (string) ($c['cuerpo'] ?? '')) ?? ''),
            'copias' => implode("\n", array_map(static fn(array $x): string => trim($x['nombre'] . ' — ' . $x['cargo'], ' —'), (array) ($c['copias'] ?? []))),
            'implicados' => implode("\n", array_map(static fn(array $x): string => $x['nombre'] . ' — ' . ($x['correo'] ?: 'sin correo'), (array) ($c['implicados'] ?? []))),
            'firman' => ($c['modo'] ?? '') === '' ? '' : (Firmas::textos()[$c['modo']] ?? '') . (!empty($c['consejos']) ? ', como Secretario y Presidente de los H. H. Consejos' : '') . "\n" . ucfirst((string) ($c['tipo'] ?? 'oficio')),
            'fecha' => ($c['fecha'] ?? '') === '' ? 'La del envío a firma' : date('d/m/Y', strtotime((string) $c['fecha'])),
            'caso' => trim(($c['acta'] ?? '') . ' · ' . ($c['caso'] ?? ''), ' ·'),
            default => (string) ($c[$k] ?? ''),
        };
        return $t === '' ? [] : (preg_split('/\R/u', $t) ?: []);
    }

    private static function renglones(array $a, array $b): string
    {
        $h = '';
        $quita = $pone = [];
        $vaciar = static function () use (&$h, &$quita, &$pone): void {
            foreach ($quita as $i => $q) {   // un párrafo corregido se muestra palabra por palabra
                if (isset($pone[$i])) {
                    $p = '';
                    foreach (self::pasos(preg_split('/(?<=\s)/u', $q) ?: [], preg_split('/(?<=\s)/u', $pone[$i]) ?: []) as [$op, $t]) {
                        $p .= $op === '=' ? e($t) : ($op === '-' ? '<del>' : '<ins>') . e($t) . ($op === '-' ? '</del>' : '</ins>');
                    }
                    $h .= '<p>' . $p . '</p>';
                } else {
                    $h .= '<p><del>' . e($q) . '</del></p>';
                }
            }
            foreach (array_slice($pone, count($quita)) as $p) {
                $h .= '<p><ins>' . e($p) . '</ins></p>';
            }
            $quita = $pone = [];
        };
        $igual = 0;
        foreach (self::pasos($a, $b) as [$op, $t]) {
            if ($op === '=') {
                $vaciar();
                $igual++;
                continue;
            }
            if ($igual > 0) {
                $h .= '<p class="ver-nota">… ' . ($igual === 1 ? '1 renglón igual' : $igual . ' renglones iguales') . '</p>';
                $igual = 0;
            }
            if ($op === '-') {
                $quita[] = $t;
            } else {
                $pone[] = $t;
            }
        }
        $vaciar();
        return $h;
    }

    /** Diferencia mínima entre dos listas: [['='|'-'|'+', texto]…], con lo quitado antes que lo agregado. */
    private static function pasos(array $a, array $b): array
    {
        $ini = $fin = [];
        while ($a && $b && $a[0] === $b[0]) {
            $ini[] = ['=', array_shift($a)];
            array_shift($b);
        }
        while ($a && $b && end($a) === end($b)) {
            array_unshift($fin, ['=', array_pop($a)]);
            array_pop($b);
        }
        [$n, $m] = [count($a), count($b)];
        $r = [];
        if ($n * $m > 1_000_000) {   // demasiado distinto para compararlo palabra por palabra
            $r = [...array_map(static fn($t) => ['-', $t], $a), ...array_map(static fn($t) => ['+', $t], $b)];
        } else {
            $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
            for ($i = $n - 1; $i >= 0; $i--) {
                for ($j = $m - 1; $j >= 0; $j--) {
                    $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
                }
            }
            $i = $j = 0;
            while ($i < $n || $j < $m) {
                if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                    $r[] = ['=', $a[$i++]];
                    $j++;
                } elseif ($i < $n && ($j >= $m || $l[$i + 1][$j] >= $l[$i][$j + 1])) {
                    $r[] = ['-', $a[$i++]];
                } else {
                    $r[] = ['+', $b[$j++]];
                }
            }
        }
        return [...$ini, ...$r, ...$fin];
    }
}

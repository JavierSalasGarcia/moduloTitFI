<?php
declare(strict_types=1);

namespace App\Modules\Manual;

/**
 * Markdown mínimo y seguro para el manual (docs/MANUAL.md): todo el texto se escapa y solo se generan títulos, párrafos,
 * listas, notas (>), tablas, código, negritas, cursivas, enlaces e imágenes de capturas. Sin HTML libre.
 * Marcas propias: {{menu:ruta}} (dónde está esa función en el menú de quien lee) e imágenes «captura:nombre».
 */
final class Markdown
{
    /** @param callable(string):string $menu devuelve el camino en el menú de una ruta */
    public static function html(string $md, callable $menu): string
    {
        $lineas = preg_split('/\R/u', $md) ?: [];
        $html = '';
        $n = count($lineas);
        for ($i = 0; $i < $n; $i++) {
            $l = rtrim($lineas[$i]);
            if (trim($l) === '') {
                continue;
            }
            if (str_starts_with($l, '```')) {
                $codigo = [];
                for ($i++; $i < $n && !str_starts_with($lineas[$i], '```'); $i++) {
                    $codigo[] = $lineas[$i];
                }
                $html .= '<pre class="man-codigo"><code>' . e(implode("\n", $codigo)) . '</code></pre>';
                continue;
            }
            if (preg_match('/^(#{1,4})\s+(.*)$/u', $l, $m)) {
                $nivel = min(4, strlen($m[1]) + 1);
                $id = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtr(mb_strtolower($m[2]), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n'])), '-');
                $html .= '<h' . $nivel . ' id="' . e($id) . '">' . self::linea($m[2], $menu) . '</h' . $nivel . '>';
                continue;
            }
            if (preg_match('/^!\[(.*?)\]\((.+?)\)\s*$/u', $l, $m)) {
                $html .= self::figura($m[1], $m[2]);
                continue;
            }
            if (preg_match('/^\s*([-*]|\d+\.)\s+/u', $l)) {
                $ordenada = (bool) preg_match('/^\s*\d+\./', $l);
                $items = [];
                for (; $i < $n && preg_match('/^\s*([-*]|\d+\.)\s+(.*)$/u', rtrim($lineas[$i]), $m); $i++) {
                    $texto = $m[2];
                    while ($i + 1 < $n && preg_match('/^\s{2,}\S/', $lineas[$i + 1]) && !preg_match('/^\s*([-*]|\d+\.)\s+/', $lineas[$i + 1])) {
                        $texto .= ' ' . trim($lineas[++$i]);
                    }
                    $items[] = '<li>' . self::linea($texto, $menu) . '</li>';
                }
                $i--;
                $html .= ($ordenada ? '<ol>' : '<ul>') . implode('', $items) . ($ordenada ? '</ol>' : '</ul>');
                continue;
            }
            if (str_starts_with($l, '>')) {
                $nota = [];
                for (; $i < $n && str_starts_with(rtrim($lineas[$i]), '>'); $i++) {
                    $nota[] = ltrim(substr(rtrim($lineas[$i]), 1));
                }
                $i--;
                $html .= '<blockquote class="man-nota">' . self::linea(implode(' ', $nota), $menu) . '</blockquote>';
                continue;
            }
            if (str_starts_with($l, '|')) {
                $filas = [];
                for (; $i < $n && str_starts_with(rtrim($lineas[$i]), '|'); $i++) {
                    $filas[] = array_map('trim', explode('|', trim(rtrim($lineas[$i]), '|')));
                }
                $i--;
                $html .= '<div class="man-tabla"><table class="tabla">';
                foreach ($filas as $k => $celdas) {
                    if ($k === 1 && !array_filter($celdas, static fn(string $c): bool => !preg_match('/^:?-+:?$/', $c))) {
                        continue;
                    }
                    $t = $k === 0 ? 'th' : 'td';
                    $html .= '<tr>' . implode('', array_map(static fn(string $c): string => "<$t>" . self::linea($c, $menu) . "</$t>", $celdas)) . '</tr>';
                }
                $html .= '</table></div>';
                continue;
            }
            $parrafo = [$l];
            while ($i + 1 < $n && trim($lineas[$i + 1]) !== '' && !preg_match('/^(#{1,4}\s|>|\||```|!\[|\s*([-*]|\d+\.)\s)/u', $lineas[$i + 1])) {
                $parrafo[] = trim($lineas[++$i]);
            }
            $html .= '<p>' . self::linea(implode(' ', $parrafo), $menu) . '</p>';
        }
        return $html;
    }

    /** Figura de una captura: solo si el archivo existe en public/assets/manual/. */
    public static function figura(string $pie, string $origen): string
    {
        if (!preg_match('#^captura:([a-z0-9][a-z0-9_/-]{0,120})$#D', trim($origen), $m) || str_contains($m[1], '..')) {
            return '';
        }
        $archivo = dirname(APP_RAIZ) . '/public/assets/manual/' . $m[1] . '.jpg';
        if (!is_file($archivo)) {
            return '';
        }
        return '<figure class="man-captura"><img loading="lazy" src="' . e(url('assets/manual/' . $m[1] . '.jpg?v=' . filemtime($archivo))) . '" alt="' . e($pie) . '">'
            . ($pie !== '' ? '<figcaption>' . e($pie) . '</figcaption>' : '') . '</figure>';
    }

    private static function linea(string $t, callable $menu): string
    {
        $partes = preg_split('/(`[^`]+`)/u', $t, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$t];
        $html = '';
        foreach ($partes as $k => $p) {
            if ($k % 2 === 1) {
                $html .= '<code>' . e(substr($p, 1, -1)) . '</code>';
                continue;
            }
            $p = e($p);
            $p = preg_replace_callback('/\{\{menu:([a-z0-9][A-Za-z0-9_\/#-]*|)\}\}/u', static fn(array $m): string => '<span class="man-menu">' . e($menu($m[1])) . '</span>', $p) ?? $p;
            $p = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', static function (array $m): string {
                $destino = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
                if (preg_match('~^https?://~i', $destino)) {
                    return '<a class="enlace" href="' . url_externa($destino) . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
                }
                if (!preg_match('#^[a-z0-9][A-Za-z0-9_\-./?=&\#]*$#D', $destino) || str_contains($destino, '..')) {
                    return $m[1];
                }
                return '<a class="enlace" href="' . e(url($destino)) . '">' . $m[1] . '</a>';
            }, $p) ?? $p;
            $p = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $p) ?? $p;
            $p = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/u', '<em>$1</em>', $p) ?? $p;
            $html .= $p;
        }
        return $html;
    }
}

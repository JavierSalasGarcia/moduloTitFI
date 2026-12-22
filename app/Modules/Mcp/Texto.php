<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Convierte una página del sitio en texto compacto para un modelo: títulos, párrafos, tablas, enlaces con su ruta y
 * formularios con sus campos (nombre, tipo, valor y opciones). Solo toma el contenido principal, sin menú ni encabezado.
 */
final class Texto
{
    private const OMITIR = ['script', 'style', 'svg', 'noscript', 'template', 'head', 'canvas', 'iframe', 'object'];
    private const BLOQUES = ['p', 'div', 'section', 'article', 'ul', 'ol', 'table', 'thead', 'tbody', 'fieldset', 'details', 'summary',
        'header', 'footer', 'nav', 'dl', 'dt', 'dd', 'blockquote', 'pre', 'figure', 'dialog', 'main', 'aside', 'label', 'legend', 'caption'];

    public static function deHtml(string $html, string $base): string
    {
        if (trim($html) === '') {
            return '';
        }
        if (!class_exists(DOMDocument::class)) {
            return self::plano($html);
        }
        $doc = new DOMDocument();
        $previo = libxml_use_internal_errors(true);
        $ok = $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);
        if (!$ok) {
            return self::plano($html);
        }
        $xp = new DOMXPath($doc);
        $raiz = $xp->query('//main')->item(0) ?? $doc->getElementsByTagName('body')->item(0) ?? $doc->documentElement;
        if (!$raiz) {
            return self::plano($html);
        }
        $t = self::nodo($raiz, rtrim($base, '/'));
        $titulo = trim((string) ($doc->getElementsByTagName('title')->item(0)?->textContent ?? ''));
        $t = preg_replace('/[ \t\x{00A0}]+/u', ' ', $t) ?? $t;
        $t = preg_replace('/ *\n */', "\n", $t) ?? $t;
        $t = preg_replace('/\n{3,}/', "\n\n", $t) ?? $t;
        $t = preg_replace('/( \| )+\n/', "\n", $t) ?? $t;
        return trim(($titulo !== '' ? 'Página: ' . $titulo . "\n\n" : '') . trim($t));
    }

    private static function plano(string $html): string
    {
        $html = preg_replace('~<(script|style)\b.*?</\1>~is', '', $html) ?? $html;
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    private static function hijos(DOMNode $n, string $base): string
    {
        $t = '';
        foreach ($n->childNodes as $h) {
            $t .= self::nodo($h, $base);
        }
        return $t;
    }

    private static function nodo(DOMNode $n, string $base): string
    {
        if ($n->nodeType === XML_TEXT_NODE) {
            return preg_replace('/\s+/u', ' ', (string) $n->nodeValue) ?? '';
        }
        if (!$n instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($n->tagName);
        if (in_array($tag, self::OMITIR, true)) {
            return '';
        }
        switch ($tag) {
            case 'br':
                return "\n";
            case 'hr':
                return "\n---\n";
            case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                return "\n\n" . str_repeat('#', min(3, (int) $tag[1])) . ' ' . trim(self::hijos($n, $base)) . "\n";
            case 'li':
                return "\n- " . trim(self::hijos($n, $base));
            case 'tr':
                return "\n" . self::hijos($n, $base);
            case 'td': case 'th':
                return trim(self::hijos($n, $base)) . ' | ';
            case 'a':
                $texto = trim(self::hijos($n, $base));
                $href = self::ruta((string) $n->getAttribute('href'), $base);
                if ($texto === '') {
                    $texto = trim((string) ($n->getAttribute('title') ?: $n->getAttribute('aria-label')));
                }
                return $href === '' ? $texto : ' ' . $texto . ' [' . $href . '] ';
            case 'img':
                $alt = trim((string) $n->getAttribute('alt'));
                return $alt !== '' ? '(imagen: ' . $alt . ')' : '';
            case 'form':
                $metodo = strtoupper((string) ($n->getAttribute('method') ?: 'GET'));
                $accion = self::ruta((string) $n->getAttribute('action'), $base);
                $cab = '[FORMULARIO ' . $metodo . ' ' . ($accion !== '' ? $accion : '(esta misma página)');
                if (stripos((string) $n->getAttribute('enctype'), 'multipart') !== false) {
                    $cab .= ' · admite archivos (solo desde el navegador)';
                }
                if ($n->hasAttribute('data-confirm')) {
                    $cab .= ' · el sitio pide confirmar: «' . trim((string) $n->getAttribute('data-confirm')) . '»';
                }
                return "\n\n" . $cab . "]\n" . trim(self::hijos($n, $base)) . "\n[FIN DEL FORMULARIO]\n\n";
            case 'input':
                return self::entrada($n);
            case 'select':
                $ops = [];
                foreach ($n->getElementsByTagName('option') as $o) {
                    if (count($ops) >= 60) {
                        $ops[] = '…';
                        break;
                    }
                    $v = $o->hasAttribute('value') ? (string) $o->getAttribute('value') : trim($o->textContent);
                    $ops[] = ($o->hasAttribute('selected') ? '*' : '') . $v . (trim($o->textContent) !== $v ? '=' . trim($o->textContent) : '');
                }
                return ' ‹lista ' . self::nombre($n) . ($n->hasAttribute('multiple') ? ' (varias)' : '') . ': ' . implode(' ; ', $ops) . '› ';
            case 'textarea':
                return ' ‹texto largo ' . self::nombre($n) . ' = "' . trim($n->textContent) . '"› ';
            case 'button':
                $texto = trim(self::hijos($n, $base));
                $extra = $n->hasAttribute('name') ? ' ' . $n->getAttribute('name') . '=' . $n->getAttribute('value') : '';
                if ($n->hasAttribute('formaction')) {
                    $extra .= ' envía a ' . self::ruta((string) $n->getAttribute('formaction'), $base);
                }
                return ' ‹botón' . $extra . ': ' . $texto . '› ';
        }
        $t = self::hijos($n, $base);
        return in_array($tag, self::BLOQUES, true) ? "\n" . $t . "\n" : $t;
    }

    private static function nombre(DOMElement $n): string
    {
        return ($n->getAttribute('name') ?: '(sin nombre)') . ($n->hasAttribute('required') ? ' obligatorio' : '');
    }

    private static function entrada(DOMElement $n): string
    {
        $tipo = strtolower((string) ($n->getAttribute('type') ?: 'text'));
        $nombre = (string) $n->getAttribute('name');
        $valor = (string) $n->getAttribute('value');
        if ($nombre === '_csrf' || ($nombre === '' && !in_array($tipo, ['submit', 'button'], true))) {
            return '';
        }
        return match ($tipo) {
            'hidden' => ' ‹oculto ' . $nombre . '=' . $valor . '› ',
            'submit', 'button', 'image' => ' ‹botón' . ($nombre !== '' ? ' ' . $nombre . '=' . $valor : '') . ': ' . ($valor ?: 'Enviar') . '› ',
            'checkbox', 'radio' => ' ‹' . ($tipo === 'radio' ? 'opción' : 'casilla') . ' ' . $nombre . '=' . ($valor !== '' ? $valor : 'on')
                . ($n->hasAttribute('checked') ? ' (marcada)' : '') . '› ',
            'file' => ' ‹archivo ' . self::nombre($n) . ': solo desde el navegador› ',
            'password' => ' ‹contraseña ' . $nombre . ': solo desde el navegador› ',
            default => ' ‹campo ' . self::nombre($n) . ' (' . $tipo . ')' . ($valor !== '' ? ' = "' . $valor . '"' : '')
                . ($n->getAttribute('placeholder') !== '' ? ' ej. ' . $n->getAttribute('placeholder') : '') . '› ',
        };
    }

    /** Ruta interna sin la base del sitio; las externas se dejan completas; anclas y javascript: se omiten. */
    private static function ruta(string $href, string $base): string
    {
        $href = trim($href);
        if ($href === '' || $href[0] === '#' || preg_match('~^(javascript|data|mailto|tel):~i', $href)) {
            return preg_match('~^(mailto|tel):~i', $href) ? $href : '';
        }
        if (preg_match('~^https?://~i', $href)) {
            $publica = rtrim((string) \App\Core\App::config('app.url_publica', ''), '/');
            if ($publica !== '' && str_starts_with($href, $publica . '/')) {
                $href = substr($href, strlen($publica));
            } else {
                return $href;
            }
        }
        if ($base !== '' && str_starts_with($href, $base . '/')) {
            $href = substr($href, strlen($base));
        }
        return '/' . ltrim($href, '/');
    }
}

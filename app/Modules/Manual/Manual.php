<?php
declare(strict_types=1);

namespace App\Modules\Manual;

use App\Core\{Auth, InterfaceUi, ModuleManager};

/**
 * Datos del manual (docs/MANUAL.md). Tres fuentes, ninguna repite dónde está cada cosa en el menú:
 *  - el menú de quien lee (manifiestos + InterfaceUi), del que salen las funciones, su grupo y su descripción;
 *  - datos/guias.json, generado desde los guiones de los tutoriales (tools/manual_sitio/guias.py): el paso a paso;
 *  - contenido/*.md: temas escritos a mano (roles, actores de trámite, MCP) y notas por función (contenido/funciones/).
 */
final class Manual
{
    public const ROLES = ['alumno' => 'Alumnado', 'profesor' => 'Profesorado', 'coordinador' => 'Coordinaciones', 'operativo' => 'Personal operativo',
        'titular' => 'Titulares de área', 'bibliotecario' => 'Biblioteca', 'admin' => 'Administración de la plataforma'];

    private static ?array $guias = null;
    private static ?array $menu = null;

    /** Guías paso a paso que corresponden a alguno de estos roles (la administración ve todas). @return array<int,array> */
    public static function guias(array $roles): array
    {
        if (self::$guias === null) {
            $archivo = __DIR__ . '/datos/guias.json';
            $d = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
            self::$guias = is_array($d['guias'] ?? null) ? $d['guias'] : [];
        }
        $todo = in_array('admin', $roles, true);
        // Una guía con `condicion` trata de una función restringida: la ve quien puede entrar a ella, sea cual sea su rol.
        return array_values(array_filter(self::$guias, static fn(array $g): bool => $todo
            || (isset($g['condicion']) ? is_callable($g['condicion']) && (bool) call_user_func($g['condicion']) : (bool) array_intersect($roles, (array) ($g['roles'] ?? [])))));
    }

    public static function guia(string $numero, array $roles): ?array
    {
        foreach (self::guias($roles) as $g) {
            if ((string) $g['numero'] === $numero) {
                return $g;
            }
        }
        return null;
    }

    /** Menú de la persona con sesión: grupo => entradas (título, ruta, descripción, pestañas). */
    public static function menu(): array
    {
        if (self::$menu !== null) {
            return self::$menu;
        }
        $consulta = [];
        foreach (ModuleManager::consulta() as $c) {
            $consulta[(string) $c['ruta']] = (string) $c['descripcion'];
        }
        $r = [];
        foreach (InterfaceUi::menu(ModuleManager::menu(Auth::roles())) as $grupo => $g) {
            $etiqueta = (string) (InterfaceUi::GRUPOS[$grupo]['etiqueta'] ?? $grupo);
            foreach ($g['items'] as $i) {
                $ruta = (string) $i['ruta'];
                $base = explode('#', $ruta)[0];
                $r[$etiqueta]['frase'] = (string) (InterfaceUi::GRUPOS[$grupo]['frase'] ?? '');
                $r[$etiqueta]['items'][] = ['titulo' => (string) $i['titulo'], 'ruta' => $ruta, 'modulo' => (string) ($i['clave'] ?? ''),
                    'pestanas' => array_values(array_map('strval', (array) ($i['rutas_centro'] ?? []))),
                    'descripcion' => trim((string) ($consulta[$base] ?? $i['descripcion'] ?? '')), 'nota' => self::nota($base)];
            }
        }
        return self::$menu = $r;
    }

    /** «Menú → Grupo → Título» de una ruta en el menú de quien lee; si no la tiene, lo dice sin revelar más. */
    public static function camino(string $ruta): string
    {
        $ruta = explode('#', $ruta)[0];
        foreach (self::menu() as $grupo => $g) {
            foreach ($g['items'] as $i) {
                $propia = explode('#', $i['ruta'])[0] === $ruta;
                if ($propia || in_array($ruta, $i['pestanas'], true)) {
                    return ($grupo === 'Inicio' || $grupo === (string) $i['titulo'] ? 'Menú → ' : 'Menú → ' . $grupo . ' → ') . $i['titulo'] . ($propia ? '' : ' (una de sus pestañas)');
                }
            }
        }
        return 'una página a la que se llega desde otra de tu menú';
    }

    /** Nota escrita a mano para una función: contenido/funciones/<ruta con guiones>.md (opcional). */
    public static function nota(string $ruta): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ruta)), '-') ?: 'inicio';
        $archivo = __DIR__ . '/contenido/funciones/' . $slug . '.md';
        return is_file($archivo) ? self::bloques((string) file_get_contents($archivo), Auth::roles()) : '';
    }

    /** Quita los bloques «:::roles a,b … :::» que no son para estos roles (lo mismo que hace generar.py en los PDF). */
    public static function bloques(string $md, array $roles): string
    {
        return (string) preg_replace_callback('/^:::roles[ \t]+([a-z, ]+)\n(.*?)^:::[ \t]*(?:\n|\z)/ms',
            static fn(array $m): string => array_intersect(array_map('trim', explode(',', $m[1])), $roles) ? $m[2] : '', str_replace("\r\n", "\n", $md));
    }

    /** Temas escritos a mano que la persona puede leer. @return array<string,array{titulo:string,resumen:string,orden:int,cuerpo:string}> */
    public static function temas(array $roles, bool $mcp): array
    {
        $r = [];
        foreach (glob(__DIR__ . '/contenido/*.md') ?: [] as $archivo) {
            [$meta, $cuerpo] = self::leer($archivo);
            $para = array_filter(array_map('trim', explode(',', (string) ($meta['roles'] ?? ''))));
            $ok = in_array('admin', $roles, true) || !$para || array_intersect($roles, $para);
            // `condicion`: tema de una oficina, solo para quien pasa esa comprobación (igual que en las guías).
            if (isset($meta['condicion'])) {
                $ok = is_callable($meta['condicion']) && (bool) call_user_func($meta['condicion']);
            }
            if (($meta['requiere'] ?? '') === 'mcp') {
                $ok = $mcp;
            }
            if ($ok) {
                $r[basename($archivo, '.md')] = ['titulo' => (string) ($meta['titulo'] ?? basename($archivo, '.md')), 'resumen' => (string) ($meta['resumen'] ?? ''),
                    'orden' => (int) ($meta['orden'] ?? 50), 'cuerpo' => self::bloques($cuerpo, $roles)];
            }
        }
        uasort($r, static fn(array $a, array $b): int => [$a['orden'], $a['titulo']] <=> [$b['orden'], $b['titulo']]);
        return $r;
    }

    /** Encabezado «clave: valor» entre líneas «---» y el cuerpo en Markdown. @return array{0:array<string,string>,1:string} */
    public static function leer(string $archivo): array
    {
        $t = str_replace("\r\n", "\n", (string) file_get_contents($archivo));
        $meta = [];
        if (preg_match('/^---\n(.*?)\n---\n(.*)$/s', $t, $m)) {
            foreach (explode("\n", $m[1]) as $l) {
                if (preg_match('/^([a-z_]+):\s*(.*)$/', $l, $k)) {
                    $meta[$k[1]] = trim($k[2]);
                }
            }
            $t = $m[2];
        }
        return [$meta, $t];
    }

    /** PDF del manual por rol, si ya se generó y se subió (storage/manuales/sitio/<rol>.pdf). */
    public static function pdf(string $rol): ?string
    {
        if (!preg_match('/^[a-z][a-z-]{2,30}$/D', $rol)) {
            return null;
        }
        $archivo = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . '/manuales/sitio/' . $rol . '.pdf';
        return is_file($archivo) ? $archivo : null;
    }
}

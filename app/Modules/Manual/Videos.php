<?php
declare(strict_types=1);

namespace App\Modules\Manual;

use App\Core\Database;

/**
 * Enlaces a los videos de los tutoriales en YouTube, por indirección con token no adivinable
 * (docs/MANUAL.md, docs/AYUDA_VIDEOS.md).
 *
 * La ayuda, las páginas del sitio y el PDF enlazan a /ayuda/video/<token>, donde el token es una cadena alfanumérica
 * aleatoria (NO el número de guía), para que nadie abra el video de otra guía adivinando la dirección. La tabla
 * `ayuda_videos` guarda, por guía, su token fijo y dos URL reales de YouTube (horizontal y vertical), que pueden cambiar al re-subir el video sin
 * tocar ninguna página ni rehacer el PDF. Si no hay URL, la redirección muestra «video en preparación», de modo que el
 * enlace ya existe (incluso impreso en el PDF, «como si estuviera en YouTube») antes de subir el video.
 */
final class Videos
{
    /** Token fijo de la guía: el de la tabla, creándolo (aleatorio) la primera vez. null si la tabla aún no existe. */
    public static function token(string $guia): ?string
    {
        try {
            $t = Database::valor('SELECT token FROM ayuda_videos WHERE guia = ?', [$guia]);
            if (is_string($t) && $t !== '') {
                return $t;
            }
            $nuevo = bin2hex(random_bytes(8)); // 16 caracteres alfanuméricos (hex)
            Database::ejecutar(
                'INSERT INTO ayuda_videos (guia, token, titulo) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE token = token',
                [$guia, $nuevo, '']
            );
            $t = Database::valor('SELECT token FROM ayuda_videos WHERE guia = ?', [$guia]);
            return is_string($t) && $t !== '' ? $t : null;
        } catch (\Throwable) {
            return null; // Tolera que la tabla aún no exista (antes de aplicar la migración).
        }
    }

    /** La guía a la que pertenece un token, o null si el token no existe. */
    public static function guiaDeToken(string $token): ?string
    {
        try {
            $g = Database::valor('SELECT guia FROM ayuda_videos WHERE token = ?', [$token]);
        } catch (\Throwable) {
            return null;
        }
        return is_string($g) && $g !== '' ? $g : null;
    }

    /**
     * La URL de YouTube para ese token, en el formato pedido: vertical (celular) u horizontal (computadora). Si solo
     * existe el otro formato, se usa ese. null si no hay ninguna válida.
     */
    public static function urlDeToken(string $token, bool $vertical = false): ?string
    {
        try {
            $f = Database::una('SELECT url, url_vertical FROM ayuda_videos WHERE token = ?', [$token]);
        } catch (\Throwable) {
            return null;
        }
        $urls = [trim((string) ($f['url'] ?? '')), trim((string) ($f['url_vertical'] ?? ''))];
        foreach ($vertical ? array_reverse($urls) : $urls as $u) {
            if ($u !== '' && self::esYoutube($u)) {
                return $u;
            }
        }
        return null;
    }

    /** ¿Se está visitando desde un celular? Las tabletas cuentan como computadora: su pantalla aprovecha el horizontal. */
    public static function esCelular(): bool
    {
        if (($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? '') === '?1') {
            return true;
        }
        return preg_match('/iPhone|iPod|Windows Phone|Android.*Mobile|Mobile;.*Firefox/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) === 1;
    }

    /** Todas las filas por guía: guia => ['token'=>…, 'url'=>…, 'url_vertical'=>…, 'titulo'=>…, 'actualizado_en'=>…]. @return array<string,array> */
    public static function todos(): array
    {
        $r = [];
        try {
            $filas = Database::todas('SELECT guia, token, titulo, url, url_vertical, actualizado_en FROM ayuda_videos');
        } catch (\Throwable) {
            return [];
        }
        foreach ($filas as $f) {
            $r[(string) $f['guia']] = $f;
        }
        return $r;
    }

    /**
     * Guarda los enlaces de una guía, conservando su token: el horizontal (computadora) y el vertical (celular).
     * Vacío borra ese enlace; null lo deja como está. Rechaza lo que no sea YouTube.
     */
    public static function guardar(string $guia, ?string $url, string $titulo = '', ?string $vertical = null): bool
    {
        $campos = ['titulo = ?'];
        $valores = [$titulo];
        foreach (['url' => $url, 'url_vertical' => $vertical] as $columna => $valor) {
            if ($valor === null) {
                continue;
            }
            $valor = trim($valor);
            if ($valor !== '' && !self::esYoutube($valor)) {
                return false;
            }
            $campos[] = $columna . ' = ?';
            $valores[] = $valor !== '' ? $valor : null;
        }
        $valores[] = $guia;
        try {
            // Asegura que la guía tenga token (por si se guarda antes de que alguien haya abierto su enlace).
            if (self::token($guia) === null) {
                return false;
            }
            Database::ejecutar(
                'UPDATE ayuda_videos SET ' . implode(', ', $campos) . ', actualizado_en = NOW() WHERE guia = ?',
                $valores
            );
        } catch (\Throwable) {
            return false;
        }
        return true;
    }

    /** La dirección estable del sitio a la que apuntan la ayuda, las páginas y el PDF, o null si no hay token todavía. */
    public static function enlace(string $guia): ?string
    {
        $t = self::token($guia);
        return $t !== null ? url('ayuda/video/' . $t) : null;
    }

    /**
     * Mapa guía => token de TODAS las guías (creando los tokens que falten). Lo usa tools/manual_sitio/generar.py
     * para imprimir en el PDF el enlace con el token real. @return array<string,string>
     */
    public static function mapa(): array
    {
        $r = [];
        foreach (self::catalogo() as $g) {
            $t = self::token($g['numero']);
            if ($t !== null) {
                $r[$g['numero']] = $t;
            }
        }
        return $r;
    }

    /** Solo se aceptan y se redirige a direcciones de YouTube (evita redirección abierta a otros sitios). */
    public static function esYoutube(string $url): bool
    {
        if (!in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host === 'youtu.be'
            || $host === 'youtube.com' || str_ends_with($host, '.youtube.com')
            || $host === 'youtube-nocookie.com' || str_ends_with($host, '.youtube-nocookie.com');
    }

    /**
     * La guía (número y título) cuyo tutorial cubre esta ruta de página, para poner la etiqueta «Ver el video» en la
     * propia página. Elige la coincidencia más específica cuando varias guías tocan la misma zona.
     * @return array{numero:string,titulo:string}|null
     */
    public static function guiaDeRuta(string $rutaPagina): ?array
    {
        $rutaPagina = trim($rutaPagina, '/');
        if ($rutaPagina === '') {
            return null;
        }
        $mejor = null;
        $largo = -1;
        foreach (self::guiasCrudas() as $g) {
            foreach ((array) ($g['rutas'] ?? []) as $r) {
                $r = trim((string) $r, '/');
                if ($r !== '' && ($rutaPagina === $r || str_starts_with($rutaPagina, $r . '/')) && strlen($r) > $largo) {
                    $largo = strlen($r);
                    $mejor = ['numero' => (string) $g['numero'], 'titulo' => (string) $g['titulo']];
                }
            }
        }
        return $mejor;
    }

    /** Catálogo de todas las guías para la pantalla de administración: número, título y módulo. @return list<array{numero:string,titulo:string,modulo:string}> */
    public static function catalogo(): array
    {
        $r = [];
        foreach (self::guiasCrudas() as $g) {
            $r[] = ['numero' => (string) $g['numero'], 'titulo' => (string) $g['titulo'], 'modulo' => (string) ($g['modulo'] ?? '')];
        }
        return $r;
    }

    /** Lee datos/guias.json una sola vez (todas las guías, sin filtrar por rol: solo interesa si existe el tutorial). */
    private static function guiasCrudas(): array
    {
        static $cache = null;
        if ($cache === null) {
            $archivo = __DIR__ . '/datos/guias.json';
            $d = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
            $cache = is_array($d['guias'] ?? null) ? $d['guias'] : [];
        }
        return $cache;
    }
}

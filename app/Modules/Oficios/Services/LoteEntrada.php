<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Database;
use RuntimeException;

/**
 * Lee y comprueba lo que se pide para un lote de oficios a profesores (LoteController): los textos por situación, la fecha y la lista de
 * nombres, que se busca completa en el directorio de profesores. No guarda nada. Un nombre que coincide con varios no se resuelve por
 * parecido: se devuelve para que la persona elija. Quien no está en el directorio lleva el nombre de la lista y queda sin correo.
 */
final class LoteEntrada
{
    public const MAXIMO = 600;
    private const CARGO = 'DOCENTE DE LA FACULTAD DE INGENIERÍA';

    /** @return array{lote:string,serie:string,op:array,personas:array<int,array>,informe:array} */
    public static function leer(array $post): array
    {
        $t = static fn(string $k): string => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
        $lote = $t('lote');
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,39}$/D', $lote)) {
            throw new RuntimeException('La clave del lote solo lleva minúsculas, números y guiones (de 3 a 40).');
        }
        $serie = $t('serie') ?: Areas::SUBDIRECCION;
        if (!Areas::puedeRedactarEn($serie)) {
            throw new RuntimeException('Elige un área en la que puedas redactar oficios.');
        }
        $asunto = mb_substr(trim(preg_replace('/\s+/u', ' ', $t('asunto')) ?? ''), 0, 250);
        if ($asunto === '') {
            throw new RuntimeException('Falta el asunto del oficio.');
        }
        $fecha = $t('fecha');
        if (!Lote::fechaValida($fecha)) {
            throw new RuntimeException('Falta la fecha del oficio (AAAA-MM-DD).');
        }
        $entrega = $t('entrega');
        if (!in_array($entrega, ['externa', 'plataforma'], true)) {
            throw new RuntimeException('Di cómo se entregan: entrega «externa» (la persona los manda por su correo) o «plataforma» (Traza FI los manda al firmarse).');
        }
        $qr = null;
        if ($t('qr_url') !== '') {
            $url = $t('qr_url');
            if (!preg_match('#^https://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 200) {
                throw new RuntimeException('La dirección del QR debe empezar con https:// y tener hasta 200 caracteres.');
            }
            $qr = ['url' => $url, 'texto' => mb_substr($t('qr_texto'), 0, 300)];
        }
        $textos = [];
        foreach (self::lista($post['textos'] ?? null, 'textos') as $g => $html) {
            $html = is_string($html) ? OficiosSub::limpiarCuerpo($html) : '';
            if (trim(strip_tags($html)) === '') {
                throw new RuntimeException('El texto de «' . $g . '» está vacío.');
            }
            $textos[(string) $g] = $html;
        }
        $personas = self::personas(array_values(self::lista($post['personas'] ?? null, 'personas')), $textos, $lote, $serie);
        return ['lote' => $lote, 'serie' => $serie, 'personas' => $personas['personas'], 'informe' => $personas['informe'], 'op' => [
            'asunto' => $asunto, 'fecha' => $fecha, 'cargo' => mb_substr($t('cargo'), 0, 300) ?: self::CARGO, 'compacto' => $t('compacto') === '1',
            'entrega_externa' => $entrega === 'externa', 'qr' => $qr, 'confirmar' => $t('confirmar') === '1', 'avisar' => $t('avisar') === '1', 'actualizar' => $t('actualizar') === '1']];
    }

    /** Lista recibida como tal o como texto JSON. */
    private static function lista(mixed $v, string $que): array
    {
        if (is_string($v)) {
            $v = json_decode($v, true, 8);
        }
        if (!is_array($v) || !$v) {
            throw new RuntimeException('Falta «' . $que . '» o no tiene el formato correcto.');
        }
        return $v;
    }

    /** Palabras del nombre, sin acentos ni puntuación. @return string[] */
    public static function palabras(string $nombre): array
    {
        $s = strtr(mb_strtolower($nombre), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return array_values(array_filter(explode(' ', preg_replace('/[^a-z]+/', ' ', $s) ?? '')));
    }

    /** «M. EN A.P. JUAN PÉREZ» → ['M. en A.P.', 'Juan Pérez']: el grado son las palabras iniciales con punto (y los «en», «de», «la» entre ellas). */
    public static function separar(string $nombre): array
    {
        $p = preg_split('/\s+/u', trim($nombre)) ?: [];
        $corte = 0;
        foreach ($p as $i => $w) {
            if (str_contains($w, '.')) {
                $corte = $i + 1;
            } elseif (!in_array(mb_strtolower($w), ['en', 'de', 'la', 'del'], true)) {
                break;
            }
        }
        $menores = static fn(string $s): string => preg_replace_callback('/(?<= )(En|De|La|Las|Los|Del|Y)(?= )/u', static fn(array $m): string => mb_strtolower($m[1]), $s) ?? $s;
        $grado = array_map(static fn(string $w): string => in_array(mb_strtolower($w), ['en', 'de', 'la', 'del'], true) ? mb_strtolower($w)
            : (substr_count($w, '.') === 1 && str_ends_with($w, '.') ? mb_convert_case($w, MB_CASE_TITLE) : $w), array_slice($p, 0, $corte));
        return [implode(' ', $grado), $menores(mb_convert_case(implode(' ', array_slice($p, $corte)), MB_CASE_TITLE))];
    }

    /** Directorio de profesores con su nombre completo y su correo principal. @return array<int,array<string,mixed>> por id */
    public static function directorio(): array
    {
        $registro = [];
        foreach (Database::todas("SELECT p.id, p.usuario_id, p.nombre, p.apellido1, p.apellido2, p.grado, p.genero,
                (SELECT c.email FROM profesor_correos c WHERE c.profesor_id = p.id ORDER BY c.principal DESC, c.id LIMIT 1) AS correo FROM profesores p") as $r) {
            $r['completo'] = trim(preg_replace('/\s+/u', ' ', $r['nombre'] . ' ' . $r['apellido1'] . ' ' . $r['apellido2']) ?? '');
            $r['palabras'] = self::palabras($r['completo']);
            $registro[(int) $r['id']] = $r;
        }
        return $registro;
    }

    private static function personas(array $lista, array $textos, string $lote, string $serie): array
    {
        if (count($lista) > self::MAXIMO) {
            throw new RuntimeException('Un lote lleva hasta ' . self::MAXIMO . ' personas.');
        }
        $registro = self::directorio();
        $ya = Lote::claves($lote, $serie);
        $r = [];
        $inf = ['en_lista' => count($lista), 'grupos' => array_fill_keys(array_keys($textos), 0), 'ambiguos' => [], 'fuera_del_directorio' => [], 'sin_correo' => [], 'repetidos' => [], 'ya_en_el_lote' => 0];
        foreach ($lista as $n => $p) {
            $nombre = is_array($p) && is_string($p['nombre'] ?? null) ? mb_substr(trim($p['nombre']), 0, 160) : '';
            $grupo = is_array($p) && is_scalar($p['grupo'] ?? null) ? (string) $p['grupo'] : '';
            if (!is_array($p) || count(self::palabras($nombre)) < 2) {
                throw new RuntimeException('El renglón ' . ($n + 1) . ' de la lista no trae un nombre completo.');
            }
            if (!isset($textos[$grupo])) {
                throw new RuntimeException('No hay texto para la situación «' . $grupo . '» de ' . $nombre . '.');
            }
            $id = (int) (is_scalar($p['id'] ?? null) ? $p['id'] : 0);
            if ($id > 0) {
                if (!isset($registro[$id])) {
                    throw new RuntimeException('No hay ningún profesor con el id ' . $id . '.');
                }
                $hallados = [$registro[$id]];
            } else {
                $suyas = self::palabras($nombre);
                $hallados = array_values(array_filter($registro, static fn(array $x): bool => count($x['palabras']) >= 2 && !array_diff($x['palabras'], $suyas)));
            }
            if (count($hallados) > 1) {
                $inf['ambiguos'][] = ['nombre' => $nombre, 'opciones' => array_map(static fn(array $x): array => ['id' => (int) $x['id'], 'nombre' => $x['completo']], array_slice($hallados, 0, 6))];
                continue;
            }
            if ($hallados) {
                $h = $hallados[0];
                $persona = ['clave' => 'profesor-' . $h['id'], 'nombre' => $h['completo'], 'grado' => $h['grado'], 'genero' => $h['genero'], 'correo' => (string) $h['correo']];
            } else {
                [$grado, $limpio] = self::separar($nombre);
                $persona = ['clave' => 'lista-' . substr(hash('sha256', implode(' ', self::palabras($limpio))), 0, 16), 'nombre' => $limpio, 'tratamiento' => $grado, 'genero' => null, 'correo' => ''];
                $inf['fuera_del_directorio'][] = $nombre;
            }
            if (isset($r[$persona['clave']])) {
                $inf['repetidos'][] = $nombre;
                continue;
            }
            if ($persona['correo'] === '') {
                $inf['sin_correo'][] = $persona['nombre'];
            }
            $inf['ya_en_el_lote'] += (int) isset($ya[$persona['clave']]);
            $inf['grupos'][$grupo]++;
            $r[$persona['clave']] = $persona + ['grupo' => $grupo, 'cuerpo' => self::conValores($textos[$grupo], $p['valores'] ?? [], $nombre)];
        }
        $inf['oficios'] = count($r);
        return ['personas' => array_values($r), 'informe' => $inf];
    }

    /** Pone los datos de la persona en el texto; si queda un {dato} sin valor, no se arma el lote. */
    private static function conValores(string $cuerpo, mixed $valores, string $nombre): string
    {
        $s = [];
        foreach (is_array($valores) ? $valores : [] as $k => $v) {
            if (is_scalar($v) && preg_match('/^[a-z][a-z0-9_]{0,29}$/D', (string) $k)) {
                $s['{' . $k . '}'] = htmlspecialchars(str_replace(['{', '}'], '', mb_substr((string) $v, 0, 300)), ENT_QUOTES, 'UTF-8');
            }
        }
        $cuerpo = strtr($cuerpo, $s);
        if (preg_match('/\{(?!comisionado\})[^{}]{1,40}\}/u', $cuerpo, $m)) {
            throw new RuntimeException('Falta el dato ' . $m[0] . ' de ' . $nombre . '.');
        }
        return $cuerpo;
    }
}

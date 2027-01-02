<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Database;
use RuntimeException;

/**
 * Personas a las que les llega un oficio al quedar firmado, aparte del destinatario impreso (docs/OFICIOS.md, «Implicados»): una comisión dice
 * «A quien corresponda» y va a cada integrante. Se guardan en `ofs_oficios.datos.implicados`, con el correo cifrado, igual que un destinatario.
 * También busca los correos de una lista de nombres, sin elegir cuando hay duda.
 */
final class Implicados
{
    public const MAXIMO = 40;
    public const MAXIMO_BUSQUEDA = 100;

    /** @return array<int,array<string,mixed>> */
    public static function de(array $o): array
    {
        if (($o['plantilla'] ?? 'libre') !== 'libre') {
            return [];
        }
        $l = (json_decode((string) ($o['datos'] ?? ''), true) ?: [])['implicados'] ?? [];
        return array_values(array_filter(is_array($l) ? $l : [], 'is_array'));
    }

    /** @return array<int,array{nombre:string,correo:string,usuario:int,profesor:int}> */
    public static function paraFormulario(array $o): array
    {
        return array_map(static fn(array $d): array => ['nombre' => (string) ($d['nombre'] ?? ''), 'correo' => Destinatarios::correoDe($d), 'usuario' => (int) ($d['usuario_id'] ?? 0), 'profesor' => (int) ($d['profesor_id'] ?? 0)], self::de($o));
    }

    /** Lista recibida del formulario o de un asistente (también como texto JSON); los renglones vacíos no cuentan. @return array<int,array{nombre:string,correo:string,usuario:int,profesor:int}> */
    public static function leer(mixed $v): array
    {
        if (is_string($v)) {
            $v = trim($v) === '' ? [] : json_decode($v, true, 6);
        }
        if (!is_array($v)) {
            throw new RuntimeException('La lista de implicados no tiene el formato correcto.');
        }
        $r = [];
        foreach ($v as $p) {
            $t = static fn(string $k): string => is_array($p) && is_scalar($p[$k] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', (string) $p[$k])) : '';
            if ($t('nombre') === '' && $t('correo') === '') {
                continue;
            }
            $r[] = ['nombre' => mb_substr($t('nombre'), 0, 160), 'correo' => mb_strtolower($t('correo')), 'usuario' => (int) $t('usuario'), 'profesor' => (int) $t('profesor')];
        }
        if (count($r) > self::MAXIMO) {
            throw new RuntimeException('Un oficio se entrega hasta a ' . self::MAXIMO . ' personas.');
        }
        return $r;
    }

    /** Cómo se guarda cada persona. Con correo, la cuenta se reconoce por él; sin correo se toma el de la cuenta o el del directorio. @return array<int,array<string,mixed>> */
    private static function armar(array $lista): array
    {
        $r = [];
        foreach ($lista as $p) {
            if ($p['correo'] === '' && $p['usuario']) {
                $p['correo'] = (string) (Database::valor('SELECT email FROM usuarios WHERE id = ? AND activo = 1', [$p['usuario']]) ?: '');
            }
            if ($p['correo'] === '' && $p['profesor']) {
                $p['correo'] = (string) (Database::valor('SELECT email FROM profesor_correos WHERE profesor_id = ? ORDER BY principal DESC, id LIMIT 1', [$p['profesor']]) ?: '');
            }
            if (mb_strlen($p['nombre']) < 3) {
                throw new RuntimeException('Falta el nombre de una de las personas implicadas.');
            }
            try {
                $d = Destinatarios::desdeFormulario($p['nombre'], '', $p['correo']);
            } catch (RuntimeException) {
                throw new RuntimeException('El correo de ' . $p['nombre'] . ' no es válido.');
            }
            if ($p['correo'] === '') {   // sin correo en ningún lado, pero identificada: lo ve en su bandeja
                $d['profesor_id'] = $p['profesor'] && Database::valor('SELECT id FROM profesores WHERE id = ?', [$p['profesor']]) ? $p['profesor'] : null;
            }
            $r[$p['correo'] !== '' ? 'c:' . $p['correo'] : 'n:' . mb_strtolower($p['nombre'])] ??= $d;
        }
        return array_values($r);
    }

    /** @param ?array<int,array{nombre:string,correo:string,usuario:int,profesor:int}> $lista null deja la que tenía */
    public static function poner(int $id, ?array $lista): void
    {
        $o = $lista === null ? null : OficiosSub::obtener($id);
        if (!$o || $lista === self::paraFormulario($o)) {
            return;
        }
        if (($o['plantilla'] ?? 'libre') !== 'libre') {
            throw new RuntimeException('Este oficio no lleva lista de implicados.');
        }
        $d = json_decode((string) ($o['datos'] ?? ''), true) ?: [];
        unset($d['implicados']);
        if ($lista) {
            $d['implicados'] = self::armar($lista);
        }
        Database::ejecutar('UPDATE ofs_oficios SET datos = ? WHERE id = ?', [$d ? json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, $id]);
        Versiones::registrar($id);
    }

    /** Nombres de quienes no lo recibirían por correo: el destinatario, si no hay implicados, o los implicados sin correo. @return string[] */
    public static function sinCorreo(array $o): array
    {
        $quienes = self::de($o) ?: ($o['dest'] ?? []);
        return array_values(array_map(static fn(array $d): string => (string) ($d['nombre'] ?? ''), array_filter($quienes, static fn(array $d): bool => Destinatarios::correoDe($d) === '')));
    }

    // ------------------------------------------------------------------ correos de una lista de nombres

    /**
     * Busca cada nombre en el directorio de profesores, en las cuentas y entre las personas externas ya conocidas. Solo da por encontrada a una persona si todas las palabras de su nombre
     * coinciden y nadie más se llama igual; en otro caso devuelve las opciones para que alguien elija.
     * @param string[] $nombres
     * @return array<int,array{nombre:string,estado:string,opciones:array}> estado: encontrada | varias | por_confirmar | sin_resultado
     */
    public static function buscar(array $nombres): array
    {
        $gente = [];
        $cuentas = [];
        foreach (Database::todas('SELECT id, nombre, email, rol FROM usuarios WHERE activo = 1') as $u) {
            $cuentas[(int) $u['id']] = $u;
        }
        foreach (LoteEntrada::directorio() as $p) {
            $u = $cuentas[(int) $p['usuario_id']] ?? null;
            unset($cuentas[(int) $p['usuario_id']]);
            $gente[] = ['palabras' => self::nombre($p['completo']), 'nombre' => trim(Lote::tratamiento($p['grado'], $p['genero']) . ' ' . $p['completo']), 'correo' => (string) ($u['email'] ?? $p['correo'] ?? ''),
                'usuario' => (int) ($u['id'] ?? 0), 'profesor' => (int) $p['id'], 'origen' => $u ? 'profesor con cuenta' : 'directorio de profesores, sin cuenta'];
        }
        foreach ($cuentas as $u) {
            $gente[] = ['palabras' => self::nombre((string) $u['nombre']), 'nombre' => (string) $u['nombre'], 'correo' => (string) $u['email'], 'usuario' => (int) $u['id'], 'profesor' => 0, 'origen' => $u['rol'] === 'alumno' ? 'cuenta de alumno' : 'cuenta'];
        }
        $conocidos = array_flip(array_map('mb_strtolower', array_column($gente, 'correo')));
        foreach (Externos::catalogo() as $x) {      // personas sin cuenta a las que ya se les entregó algo
            if (!isset($conocidos[mb_strtolower($x['correo'])])) {
                $gente[] = ['palabras' => self::nombre(LoteEntrada::separar($x['nombre'])[1]), 'nombre' => $x['nombre'], 'correo' => $x['correo'], 'usuario' => 0, 'profesor' => 0, 'origen' => 'persona externa, sin cuenta'];
            }
        }
        $r = [];
        foreach ($nombres as $n) {
            $suyas = self::nombre(LoteEntrada::separar($n)[1]);
            $iniciales = array_filter($suyas, static fn(string $p): bool => mb_strlen($p) === 1);   // «Adriana H. Vilchis»: se busca sin la inicial, pero queda por confirmar
            $suyas = array_values(array_diff($suyas, $iniciales));
            $iguales = $parecidos = [];
            foreach (count($suyas) >= 2 ? $gente : [] as $g) {
                $faltan = count(array_diff($suyas, $g['palabras']));
                $sobran = count(array_diff($g['palabras'], $suyas));
                if (!$faltan && !$sobran && !$iniciales) {
                    $iguales[] = $g;
                } elseif (count($g['palabras']) >= 2 && (!$faltan || !$sobran)) {
                    $parecidos[] = $g;
                }
            }
            $op = $iguales ?: $parecidos;
            $r[] = ['nombre' => $n, 'estado' => count($iguales) === 1 ? 'encontrada' : ($iguales ? 'varias' : ($parecidos ? 'por_confirmar' : 'sin_resultado')),
                'opciones' => array_map(static fn(array $g): array => array_diff_key($g, ['palabras' => 0]), array_slice($op, 0, 8))];
        }
        return $r;
    }

    /** Palabras del nombre sin partículas, para comparar. @return string[] */
    private static function nombre(string $n): array
    {
        $p = array_diff(LoteEntrada::palabras($n), ['de', 'del', 'la', 'las', 'los', 'y']);
        sort($p);
        return array_values(array_unique($p));
    }
}

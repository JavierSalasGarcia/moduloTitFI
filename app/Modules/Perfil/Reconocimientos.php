<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\Cifrado;
use App\Core\Database;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Reconocimientos del profesorado: SNII y perfil deseable PRODEP, cada uno con «sí/no» y, cuando se tiene, la vigencia del
 * nombramiento (fecha inicial y final). Los carga el padrón de la Coordinación de Investigación y la persona completa lo
 * que falte una sola vez; lo ya capturado se corrige con una solicitud (`Cambios`). Se guardan cifrados.
 * Los campos «planos» (`snii_tiene`, `snii_inicio`…) son los que usan los formularios.
 */
final class Reconocimientos
{
    public const TIPOS = ['snii' => 'Sistema Nacional de Investigadoras e Investigadores (SNII)', 'prodep' => 'Perfil deseable PRODEP'];

    public const NIVELES = ['C' => 'Candidatura', '1' => 'Nivel 1', '2' => 'Nivel 2', '3' => 'Nivel 3', 'E' => 'Emérito'];

    private const VACIO = ['tiene' => '', 'nivel' => '', 'inicio' => '', 'fin' => '', 'renueva' => ''];

    private static function ficha(int $usuarioId): ?int
    {
        return ((int) Database::valor('SELECT id FROM profesores WHERE usuario_id = ?', [$usuarioId])) ?: null;
    }

    /** @return array{snii:array<string,string>,prodep:array<string,string>} */
    public static function de(int $usuarioId): array
    {
        $pid = self::ficha($usuarioId);
        $filas = Database::todas(
            'SELECT profesor_id, usuario_id, tipo, datos FROM profesor_reconocimientos WHERE usuario_id = ?' . ($pid ? ' OR profesor_id = ?' : ''),
            $pid ? [$usuarioId, $pid] : [$usuarioId]
        );
        usort($filas, static fn(array $a, array $b): int => ($a['profesor_id'] !== null) <=> ($b['profesor_id'] !== null));   // la ficha manda
        $r = ['snii' => self::VACIO, 'prodep' => self::VACIO];
        foreach ($filas as $f) {
            $contexto = self::contexto($f['profesor_id'] !== null ? (int) $f['profesor_id'] : null, (int) $f['usuario_id']);
            try {
                $d = json_decode((string) Cifrado::descifrar((string) $f['datos'], $contexto), true) ?: [];
            } catch (\Throwable $e) {
                error_log('Reconocimiento ilegible: ' . $e->getMessage());
                continue;
            }
            $r[$f['tipo']] = array_map('strval', array_intersect_key($d, self::VACIO)) + self::VACIO;
        }
        return $r;
    }

    /** @return array<string,string> snii_tiene, snii_nivel, snii_inicio, snii_fin, prodep_tiene, prodep_inicio, prodep_fin */
    public static function planos(int $usuarioId): array
    {
        $r = [];
        foreach (self::de($usuarioId) as $tipo => $d) {
            foreach (self::campos($tipo) as $c) {
                $r[$tipo . '_' . $c] = $d[$c];
            }
        }
        return $r;
    }

    /** @return string[] */
    public static function campos(string $tipo): array
    {
        return $tipo === 'snii' ? ['tiene', 'nivel', 'inicio', 'fin'] : ['tiene', 'inicio', 'fin'];
    }

    /** ¿Está contestado? «No», o «sí» con las dos fechas de la vigencia. */
    public static function completo(array $d): bool
    {
        return $d['tiene'] === 'no' || ($d['tiene'] === 'si' && $d['inicio'] !== '' && $d['fin'] !== '');
    }

    /** @return string[] tipos sin contestar: 'snii', 'prodep' */
    public static function faltantes(int $usuarioId): array
    {
        return array_keys(array_filter(self::de($usuarioId), static fn(array $d): bool => !self::completo($d)));
    }

    public static function validarCampo(string $campo, string $valor): bool
    {
        return match (substr($campo, strpos($campo, '_') + 1)) {
            'tiene' => in_array($valor, ['si', 'no'], true),
            'nivel' => isset(self::NIVELES[$valor]),
            'inicio', 'fin' => self::fecha($valor),
            default => false,
        };
    }

    private static function fecha(string $f): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $f);
        return $d !== false && $d->format('Y-m-d') === $f && $f >= '1984-01-01' && $f <= '2100-12-31';
    }

    /**
     * Mezcla lo vigente con lo que llega en campos planos y valida. Solo llena huecos (lo ya capturado no se reescribe).
     * No guarda: devuelve lo que hay que pasar a `guardar`. @throws InvalidArgumentException
     * @return array<string,array<string,string>>
     */
    public static function completar(int $usuarioId, array $in): array
    {
        $cambios = [];
        foreach (self::de($usuarioId) as $tipo => $d) {
            if (self::completo($d)) {
                continue;
            }
            $n = $d;
            foreach (self::campos($tipo) as $c) {
                $v = is_string($in[$tipo . '_' . $c] ?? null) ? trim($in[$tipo . '_' . $c]) : '';
                if ($n[$c] === '' && $v !== '') {
                    $n[$c] = $v;
                }
            }
            $cambios[$tipo] = self::validar($tipo, $n);
        }
        return $cambios;
    }

    /** @throws InvalidArgumentException */
    public static function validar(string $tipo, array $d): array
    {
        $nombre = $tipo === 'snii' ? 'SNII' : 'perfil deseable PRODEP';
        if (!in_array($d['tiene'], ['si', 'no'], true)) {
            throw new InvalidArgumentException('Indica si tienes ' . $nombre . '.');
        }
        if ($d['tiene'] === 'no') {
            return ['tiene' => 'no'] + self::VACIO;
        }
        if (!self::fecha($d['inicio']) || !self::fecha($d['fin']) || $d['fin'] <= $d['inicio']) {
            throw new InvalidArgumentException('Anota la fecha inicial y la fecha final de tu nombramiento de ' . $nombre . '.');
        }
        if ($d['nivel'] !== '' && !isset(self::NIVELES[$d['nivel']])) {
            throw new InvalidArgumentException('Revisa tu nivel del SNII.');
        }
        return $d;
    }

    /** Guarda (reemplaza) los reconocimientos de una cuenta. */
    public static function guardar(int $usuarioId, array $porTipo): void
    {
        $pid = self::ficha($usuarioId);
        foreach ($porTipo as $tipo => $datos) {
            self::escribir($pid, $pid ? null : $usuarioId, $tipo, $datos);
        }
    }

    /** Escribe por ficha del directorio (padrón) o por cuenta sin ficha. */
    public static function escribir(?int $profesorId, ?int $usuarioId, string $tipo, array $datos): void
    {
        if (!isset(self::TIPOS[$tipo])) {
            return;
        }
        $json = (string) json_encode(array_intersect_key($datos, self::VACIO) + self::VACIO);
        Database::ejecutar(
            'INSERT INTO profesor_reconocimientos (profesor_id, usuario_id, tipo, datos, actualizado_en) VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE datos = VALUES(datos), actualizado_en = NOW()',
            [$profesorId, $profesorId ? null : $usuarioId, $tipo, Cifrado::cifrar($json, self::contexto($profesorId, (int) $usuarioId))]
        );
    }

    private static function contexto(?int $profesorId, int $usuarioId): string
    {
        return 'profesor_reconocimientos.datos#' . ($profesorId ? 'p' . $profesorId : 'u' . $usuarioId);
    }
}

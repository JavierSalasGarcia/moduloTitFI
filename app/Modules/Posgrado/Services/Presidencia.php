<?php
declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Modules\Titulacion\Services\Autoridades;
use Throwable;

/**
 * Presidente y secretario del sínodo de evaluación de grado (Art. 65 del REA): preside el académico de mayor antigüedad en
 * la Universidad y es secretario el de menor; un externo al programa nunca es secretario; si el Director de la Facultad
 * integra el sínodo, preside. La antigüedad es la fecha de ingreso a la UAEMéx que cada sinodal declara en su visto bueno.
 * El Rector no se detecta: la plataforma no tiene su cuenta.
 */
final class Presidencia
{
    /** Sin relación con la Universidad (evaluador externo o marcado como externo): no tiene antigüedad en la UAEMéx. */
    public static function externoUaemex(array $m): bool
    {
        return !empty($m['externo']) || ($m['tipo'] ?? '') === 'externo';
    }

    public static function fechaValida(string $iso): bool
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
        return $f !== false && $f->format('Y-m-d') === $iso && $iso >= '1950-01-01' && $iso <= date('Y-m-d');
    }

    /**
     * @param array<int,array> $miembros sínodo propuesto @param array<int,string> $ingreso fecha de ingreso por posición
     * @param int[] $quienes posiciones de los cinco que integran el sínodo @return array{presidente?:int,secretario?:int}
     */
    public static function asignar(array $miembros, array $ingreso, array $quienes, ?string $correoDirector = null): array
    {
        $correoDirector ??= self::correoDirector();
        $quienes = array_values(array_filter($quienes, static fn(int $n): bool => trim((string) ($miembros[$n]['nombre'] ?? '')) !== ''));
        $presidente = null;
        foreach ($quienes as $n) {
            if ($correoDirector !== '' && strtolower(trim((string) ($miembros[$n]['correo'] ?? ''))) === $correoDirector) {
                $presidente = $n;
            }
        }
        $conFecha = array_values(array_filter($quienes, static fn(int $n): bool => !empty($ingreso[$n])));
        // Orden estable: con la misma fecha manda el orden del sínodo.
        usort($conFecha, static fn(int $a, int $b): int => [$ingreso[$a], $a] <=> [$ingreso[$b], $b]);
        $presidente ??= $conFecha[0] ?? null;
        $secretario = null;
        foreach (array_reverse($conFecha) as $n) {
            $externoAlPrograma = self::externoUaemex($miembros[$n]) || ($miembros[$n]['tipo'] ?? '') === 'profesor';
            if ($n !== $presidente && !$externoAlPrograma) {
                $secretario = $n;
                break;
            }
        }
        return array_filter(['presidente' => $presidente, 'secretario' => $secretario], static fn(?int $n): bool => $n !== null);
    }

    /** «Presidente: X. Secretario: Y.» para la bitácora y la ficha del personal. */
    public static function texto(array $miembros, array $cargos): string
    {
        $r = [];
        foreach (['presidente' => 'Presidente', 'secretario' => 'Secretario'] as $k => $puesto) {
            if (isset($cargos[$k], $miembros[(int) $cargos[$k]])) {
                $r[] = $puesto . ': ' . $miembros[(int) $cargos[$k]]['nombre'];
            }
        }
        return $r ? implode('. ', $r) . '.' : '';
    }

    private static function correoDirector(): string
    {
        try {
            return strtolower(trim((string) (Autoridades::director()['email'] ?? '')));
        } catch (Throwable) {
            return '';
        }
    }
}

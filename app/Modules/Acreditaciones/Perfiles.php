<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\{Auth, Database};

/**
 * Perfiles de organismos acreditadores y su asignación a las carreras.
 * Cada perfil es un archivo de perfiles/*.json que genera tools/acreditaciones/generar_perfiles.py
 * a partir de los documentos oficiales; aquí solo se leen.
 */
final class Perfiles
{
    /** Criterios orientadores transversales del SEAES, en el orden de su Marco General. */
    public const SEAES = [
        'CRS' => 'Compromiso con la responsabilidad social',
        'ESG' => 'Equidad social y de género',
        'INC' => 'Inclusión',
        'EXC' => 'Excelencia',
        'VAN' => 'Vanguardia',
        'INSO' => 'Innovación social',
        'INT' => 'Interculturalidad',
    ];

    /** @var array<string,array>|null */
    private static ?array $cache = null;

    /** @return array<string,array> */
    public static function todos(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (glob(__DIR__ . '/perfiles/*.json') ?: [] as $archivo) {
                $p = json_decode((string) file_get_contents($archivo), true);
                if (is_array($p) && !empty($p['clave'])) {
                    self::$cache[(string) $p['clave']] = $p;
                }
            }
            ksort(self::$cache);
        }
        return self::$cache;
    }

    public static function uno(string $clave): ?array
    {
        return self::todos()[$clave] ?? null;
    }

    /** Elementos evaluables del perfil (criterios o indicadores) y cuántos atienden cada criterio del SEAES. @return array{total:int,seaes:array<string,int>,sin:int} */
    public static function resumen(array $perfil): array
    {
        $r = ['total' => 0, 'seaes' => array_fill_keys(array_keys(self::SEAES), 0), 'sin' => 0];
        foreach ($perfil['estructura'] as $c) {
            foreach ($c['hijos'] as $h) {
                $r['total']++;
                if (empty($h['seaes'])) {
                    $r['sin']++;
                }
                foreach ($h['seaes'] as $s) {
                    if (isset($r['seaes'][$s])) {
                        $r['seaes'][$s]++;
                    }
                }
            }
        }
        return $r;
    }

    /** Carreras de licenciatura. @return list<array{id:int,siglas:string,nombre:string}> */
    public static function programas(): array
    {
        return array_map(
            static fn(array $p): array => ['id' => (int) $p['id'], 'siglas' => (string) $p['siglas'], 'nombre' => (string) $p['nombre']],
            Database::todas("SELECT id, siglas, nombre FROM programas WHERE nivel = 'licenciatura' ORDER BY nombre")
        );
    }

    /**
     * Organismo de cada carrera: el vigente, con su vencimiento, y los que tiene en preparación.
     * Se guarda en un ajuste por carrera (acreditacion_perfil_<id>) como «vigente|preparación,…|AAAA-MM».
     * @return array<int,array{vigente:string,preparacion:list<string>,vence:string}>
     */
    public static function asignaciones(): array
    {
        $r = [];
        foreach (Database::todas("SELECT clave, valor FROM ajustes WHERE clave LIKE 'acreditacion\\_perfil\\_%'") as $a) {
            $id = (int) substr((string) $a['clave'], strlen('acreditacion_perfil_'));
            [$vigente, $prep, $vence] = array_pad(explode('|', (string) $a['valor']), 3, '');
            $validos = array_keys(self::todos());
            $r[$id] = [
                'vigente' => in_array($vigente, $validos, true) ? $vigente : '',
                'preparacion' => array_values(array_intersect(array_filter(explode(',', $prep)), $validos)),
                'vence' => preg_match('/^\d{4}-\d{2}$/', $vence) ? $vence : '',
            ];
        }
        return $r;
    }

    public static function puedeAsignar(): bool
    {
        return Auth::tieneRol('admin');
    }

    /** @param list<string> $preparacion */
    public static function asignar(int $programaId, string $vigente, array $preparacion, string $vence): void
    {
        $validos = array_keys(self::todos());
        $vigente = in_array($vigente, $validos, true) ? $vigente : '';
        $preparacion = array_values(array_diff(array_intersect($preparacion, $validos), [$vigente]));
        $vence = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $vence) ? $vence : '';
        Database::ejecutar(
            'INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
            ['acreditacion_perfil_' . $programaId, $vigente . '|' . implode(',', $preparacion) . '|' . $vence, 'Organismo acreditador de la carrera']
        );
    }

    /** «2027-12» → «diciembre de 2027». */
    public static function mes(string $aaaamm): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $aaaamm, $m)) {
            return '';
        }
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return ($meses[(int) $m[2] - 1] ?? '') . ' de ' . $m[1];
    }
}

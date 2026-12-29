<?php
declare(strict_types=1);

namespace App\Modules\Registros\Services;

use App\Core\Database;
use DateTimeImmutable;
use Throwable;

/**
 * Cuenta los registros de alumnos y profesores por fecha (docs/REGISTROS.md).
 * Un registro es una cuenta activa que la persona creó o activó (fila en cuenta_verificacion); las que solo dio de alta la administración no
 * cuentan. Profesor: tiene ficha en el directorio, rol de profesor o declaró serlo, aunque hoy tenga otro cargo. Alumno: rol de alumno.
 */
final class Registros
{
    private const REGISTROS = "SELECT u.id, DATE(v.creado_en) AS dia, v.verificado_en IS NOT NULL AS verificado,
            CASE WHEN u.rol = 'profesor' OR EXISTS (SELECT 1 FROM profesores p WHERE p.usuario_id = u.id)
                   OR EXISTS (SELECT 1 FROM profesor_declaraciones d WHERE d.usuario_id = u.id) THEN 'profesor'
                 WHEN u.rol = 'alumno' THEN 'alumno' ELSE 'otro' END AS tipo
          FROM usuarios u JOIN cuenta_verificacion v ON v.usuario_id = u.id
         WHERE u.activo = 1 AND COALESCE(u.egresado_externo, 0) = 0";

    public static function fecha(string $t): ?DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $t);
        return $d && $d->format('Y-m-d') === $t ? $d : null;
    }

    public static function agrupacion(DateTimeImmutable $desde, DateTimeImmutable $hasta): string
    {
        $dias = $desde->diff($hasta)->days + 1;
        return $dias <= 45 ? 'dia' : ($dias <= 210 ? 'semana' : 'mes');
    }

    /** @return array<string,array{registrados:int,verificados:int,total:int,padron:int}> por tipo: en el intervalo, y acumulado hasta el último día */
    public static function resumen(DateTimeImmutable $desde, DateTimeImmutable $hasta): array
    {
        $r = [];
        foreach (['alumno', 'profesor'] as $t) {
            $r[$t] = ['registrados' => 0, 'verificados' => 0, 'total' => 0, 'padron' => 0];
        }
        foreach (Database::todas(
            'SELECT tipo, SUM(dia >= ?) AS registrados, SUM(dia >= ? AND verificado) AS verificados, COUNT(*) AS total FROM (' . self::REGISTROS . ") r
              WHERE dia <= ? AND tipo <> 'otro' GROUP BY tipo",
            [$desde->format('Y-m-d'), $desde->format('Y-m-d'), $hasta->format('Y-m-d')]
        ) as $f) {
            $r[$f['tipo']] = ['registrados' => (int) $f['registrados'], 'verificados' => (int) $f['verificados'], 'total' => (int) $f['total'], 'padron' => 0];
        }
        try {
            $r['alumno']['padron'] = (int) Database::valor("SELECT COUNT(DISTINCT cuenta_indice) FROM alumnos_padron WHERE periodo_termino = '' AND periodo_baja = '' AND fecha_baja IS NULL");
            $r['profesor']['padron'] = (int) Database::valor('SELECT COUNT(*) FROM profesores');
        } catch (Throwable) {
        }
        return $r;
    }

    /** @return array<string,array{alumno:int,profesor:int}> por día, con ceros */
    private static function porDia(DateTimeImmutable $desde, DateTimeImmutable $hasta): array
    {
        $dias = [];
        for ($d = $desde; $d <= $hasta; $d = $d->modify('+1 day')) {
            $dias[$d->format('Y-m-d')] = ['alumno' => 0, 'profesor' => 0];
        }
        foreach (Database::todas('SELECT dia, tipo, COUNT(*) AS n FROM (' . self::REGISTROS . ") r WHERE dia BETWEEN ? AND ? AND tipo <> 'otro' GROUP BY dia, tipo",
            [$desde->format('Y-m-d'), $hasta->format('Y-m-d')]) as $f) {
            $dias[$f['dia']][$f['tipo']] = (int) $f['n'];
        }
        return $dias;
    }

    /** @return array<int,array{desde:string,hasta:string,alumno:int,profesor:int}> */
    public static function serie(DateTimeImmutable $desde, DateTimeImmutable $hasta, string $agrupar): array
    {
        $r = [];
        foreach (self::porDia($desde, $hasta) as $dia => $n) {
            $d = new DateTimeImmutable($dia);
            $k = ['dia' => $dia, 'semana' => $d->format('o-W'), 'mes' => $d->format('Y-m')][$agrupar];
            $r[$k] ??= ['desde' => $dia, 'hasta' => $dia, 'alumno' => 0, 'profesor' => 0];
            $r[$k]['hasta'] = $dia;
            $r[$k]['alumno'] += $n['alumno'];
            $r[$k]['profesor'] += $n['profesor'];
        }
        return array_values($r);
    }
}

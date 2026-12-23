<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\CalendarioEscolar;
use App\Core\Database;
use InvalidArgumentException;

/**
 * «Disponibilidad próximo semestre» (docs/MIS_CLASES.md): cada profesor indica qué asignaturas del catálogo puede impartir,
 * en cuáles tiene definitividad y en qué bloques de dos horas está disponible. La administración abre y cierra el periodo en «Clases».
 */
final class Disponibilidad
{
    /** Hora en que empieza cada bloque de dos horas: de 7 a 9 … de 19 a 21. */
    public const HORAS = [7, 9, 11, 13, 15, 17, 19];
    /** El sábado el último bloque es de 13 a 15. */
    public const ULTIMA_SABADO = 13;
    /** Bloques de la mañana, los más solicitados. */
    public const ALTA_DEMANDA = [7, 9, 11];
    public const AJUSTE_DESDE = 'clases_disponibilidad_desde';
    public const AJUSTE_HASTA = 'clases_disponibilidad_hasta';
    public const AJUSTE_PERIODO = 'clases_disponibilidad_periodo';

    /** Semestre siguiente a uno dado: 2027-A → 2027-B → 2028-A. */
    public static function siguiente(string $periodo): string
    {
        return str_ends_with($periodo, 'A') ? substr($periodo, 0, 4) . '-B' : ((int) substr($periodo, 0, 4) + 1) . '-A';
    }

    /** Ventana que fijó la administración. @return array{periodo:string,desde:string,hasta:string,abierta:bool} */
    public static function ventana(): array
    {
        $desde = ajuste(self::AJUSTE_DESDE);
        $hasta = ajuste(self::AJUSTE_HASTA);
        $periodo = ajuste(self::AJUSTE_PERIODO) ?: self::siguiente(CalendarioEscolar::vigente());
        $hoy = date('Y-m-d');
        return ['periodo' => $periodo, 'desde' => $desde, 'hasta' => $hasta, 'abierta' => $desde !== '' && $hasta !== '' && $hoy >= $desde && $hoy <= $hasta];
    }

    /** La administración fija para qué semestre se pregunta y entre qué fechas. */
    public static function fijarVentana(string $periodo, string $desde, string $hasta): void
    {
        $f = static fn(string $s): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/D', $s) && checkdate((int) substr($s, 5, 2), (int) substr($s, 8, 2), (int) substr($s, 0, 4));
        if (!preg_match('/^20\d{2}-[AB]$/D', $periodo) || !$f($desde) || !$f($hasta) || $hasta < $desde) {
            throw new InvalidArgumentException('Indica el semestre (por ejemplo 2027-B) y las fechas de apertura y cierre; el cierre no puede ser anterior a la apertura.');
        }
        foreach ([self::AJUSTE_PERIODO => [$periodo, 'Semestre para el que se pide la disponibilidad de los profesores'], self::AJUSTE_DESDE => [$desde, 'Apertura de la disponibilidad de profesores'],
                     self::AJUSTE_HASTA => [$hasta, 'Cierre de la disponibilidad de profesores']] as $clave => [$valor, $desc]) {
            Database::ejecutar('INSERT INTO ajustes (clave, valor, descripcion) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$clave, $valor, $desc]);
        }
    }

    /** Bloques que se ofrecen: «día-hora» => [día, hora]. Lunes a sábado; el sábado hasta el bloque de 13 a 15. */
    public static function bloques(): array
    {
        $r = [];
        foreach (array_keys(Clases::DIAS) as $d) {
            foreach (self::HORAS as $h) {
                if ($d < 6 || $h <= self::ULTIMA_SABADO) {
                    $r[$d . '-' . sprintf('%02d', $h)] = [$d, $h];
                }
            }
        }
        return $r;
    }

    /** Asignaturas de los planes vigentes, para elegir cuáles puede impartir. */
    public static function catalogo(): array
    {
        return Database::todas('SELECT a.id, a.nombre, pr.siglas, p.anio FROM plan_asignaturas a JOIN plan_estudios p ON p.id = a.plan_id AND p.vigente = 1 JOIN programas pr ON pr.id = p.programa_id ORDER BY a.nombre, pr.siglas');
    }

    /** Lo que el profesor envió para ese semestre. @return array{bloques:string[],observaciones:string,enviado_en:?string,asignaturas:array<int,array>} */
    public static function de(int $profesorId, string $periodo): array
    {
        $d = Database::una('SELECT * FROM cls_disponibilidad WHERE periodo = ? AND profesor_id = ?', [$periodo, $profesorId]);
        if (!$d) {
            return ['bloques' => [], 'observaciones' => '', 'enviado_en' => null, 'asignaturas' => []];
        }
        return ['bloques' => array_values(array_filter(explode(',', (string) $d['bloques']))), 'observaciones' => (string) $d['observaciones'], 'enviado_en' => (string) $d['enviado_en'],
            'asignaturas' => Database::todas('SELECT a.id, a.nombre, pr.siglas, p.anio, da.definitividad FROM cls_disponibilidad_asignaturas da JOIN plan_asignaturas a ON a.id = da.asignatura_id
                JOIN plan_estudios p ON p.id = a.plan_id JOIN programas pr ON pr.id = p.programa_id WHERE da.disponibilidad_id = ? ORDER BY a.nombre', [$d['id']])];
    }

    /** ¿Solo marcó bloques de la mañana (7 a 13 h)? Son los de mayor demanda: conviene ofrecer más horas. */
    public static function soloAltaDemanda(array $bloques): bool
    {
        if (!$bloques) {
            return false;
        }
        foreach ($bloques as $b) {
            if (!in_array((int) substr((string) $b, 2), self::ALTA_DEMANDA, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Guarda la disponibilidad del profesor. $d: 'asignaturas'[] (ids), 'definitividad'[] (ids), 'bloques'[] («día-hora»), 'observaciones'.
     */
    public static function guardar(int $profesorId, string $periodo, array $d): void
    {
        $validas = array_map('intval', array_column(self::catalogo(), 'id'));
        $asig = array_values(array_intersect(array_unique(array_map('intval', (array) ($d['asignaturas'] ?? []))), $validas));
        $def = array_map('intval', (array) ($d['definitividad'] ?? []));
        $bloques = array_values(array_intersect(array_keys(self::bloques()), array_map('strval', (array) ($d['bloques'] ?? []))));
        if (!$asig) {
            throw new InvalidArgumentException('Agrega al menos una asignatura que puedas impartir.');
        }
        if (count($asig) > 40) {
            throw new InvalidArgumentException('Puedes registrar hasta 40 asignaturas.');
        }
        if (!$bloques) {
            throw new InvalidArgumentException('Marca al menos un horario en el que estés disponible.');
        }
        $obs = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($d['observaciones'] ?? '')) ?? ''), 0, 500);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::ejecutar('INSERT INTO cls_disponibilidad (periodo, profesor_id, bloques, observaciones) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE bloques = VALUES(bloques), observaciones = VALUES(observaciones), enviado_en = NOW()', [$periodo, $profesorId, implode(',', $bloques), $obs]);
            $id = (int) Database::valor('SELECT id FROM cls_disponibilidad WHERE periodo = ? AND profesor_id = ?', [$periodo, $profesorId]);
            Database::ejecutar('DELETE FROM cls_disponibilidad_asignaturas WHERE disponibilidad_id = ?', [$id]);
            foreach ($asig as $a) {
                Database::ejecutar('INSERT INTO cls_disponibilidad_asignaturas (disponibilidad_id, asignatura_id, definitividad) VALUES (?,?,?)', [$id, $a, in_array($a, $def, true) ? 1 : 0]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Puestos;

use App\Core\Database;
use App\Core\Persona;
use Throwable;

/**
 * Qué deja pendiente quien sale de un puesto y cómo pasa a quien entra (docs/PUESTOS.md, etapa 4).
 * Cada fuente cuenta lo que la dependencia tiene a nombre de la persona saliente y, si se pide, lo reasigna.
 * Solo se mueve lo que es de la dependencia y está vivo: lo ya firmado o cerrado conserva su autor.
 */
final class Relevo
{
    /** @var array<string,string> clave => etiqueta */
    public const FUENTES = [
        'constancias' => 'Constancias en espera de su firma',
        'ingesta' => 'Carpetas y documentos que ingresó para la dependencia',
    ];
    /** Solo se informan: siguen vigentes aunque cambie la persona porque las concedió la dependencia. */
    public const INFORMATIVAS = [
        'concesiones' => 'Accesos por persona que concedió para la dependencia (siguen vigentes hasta su fecha)',
    ];

    /** @return array<int,array{clave:string,etiqueta:string,n:int,mover:bool}> */
    public static function pendientes(int $departamentoId, int $salienteId): array
    {
        $r = [];
        try {
            $r[] = ['clave' => 'constancias', 'etiqueta' => self::FUENTES['constancias'], 'mover' => true, 'n' => (int) Database::valor(
                "SELECT COUNT(*) FROM cst_solicitudes WHERE departamento_id = ? AND firmante_id = ? AND estado = 'en_firma'", [$departamentoId, $salienteId])];
            $r[] = ['clave' => 'ingesta', 'etiqueta' => self::FUENTES['ingesta'], 'mover' => true, 'n' =>
                (int) Database::valor("SELECT COUNT(*) FROM ing_carpetas WHERE departamento_id = ? AND creado_por = ? AND alcance = 'departamento'", [$departamentoId, $salienteId])
                + (int) Database::valor("SELECT COUNT(*) FROM ing_documentos WHERE departamento_id = ? AND creado_por = ? AND alcance = 'departamento'", [$departamentoId, $salienteId])];
            $r[] = ['clave' => 'concesiones', 'etiqueta' => self::INFORMATIVAS['concesiones'], 'mover' => false, 'n' => (int) Database::valor(
                'SELECT COUNT(*) FROM acceso_concesiones WHERE departamento_id = ? AND otorgado_por = ? AND revocado_en IS NULL AND vigente_hasta >= CURDATE()', [$departamentoId, $salienteId])];
        } catch (Throwable $e) {
            error_log('Relevo pendientes: ' . $e->getMessage());
        }
        return $r;
    }

    /**
     * Pasa lo elegido de la persona saliente a la entrante. Debe llamarse dentro de la transacción del relevo.
     * @param string[] $claves @return array<string,int> cuántos registros pasó cada fuente
     */
    public static function traspasar(int $departamentoId, int $salienteId, int $entranteId, array $claves): array
    {
        $hecho = [];
        $pdo = Database::pdo();
        $mover = static function (string $sql, array $p) use ($pdo): int {
            $s = $pdo->prepare($sql);
            $s->execute($p);
            return $s->rowCount();
        };
        if (in_array('constancias', $claves, true)) {
            $f = Database::una('SELECT nombre, grado, genero FROM usuarios WHERE id = ?', [$entranteId]);
            if ($f) {
                $hecho['constancias'] = $mover(
                    "UPDATE cst_solicitudes SET firmante_id = ?, firmante_nombre = ? WHERE departamento_id = ? AND firmante_id = ? AND estado = 'en_firma'",
                    [$entranteId, mb_substr(Persona::tratamiento($f), 0, 160), $departamentoId, $salienteId]
                );
            }
        }
        if (in_array('ingesta', $claves, true)) {
            $hecho['ingesta'] = $mover("UPDATE ing_carpetas SET creado_por = ? WHERE departamento_id = ? AND creado_por = ? AND alcance = 'departamento'", [$entranteId, $departamentoId, $salienteId])
                + $mover("UPDATE ing_documentos SET creado_por = ? WHERE departamento_id = ? AND creado_por = ? AND alcance = 'departamento'", [$entranteId, $departamentoId, $salienteId]);
        }
        return $hecho;
    }
}

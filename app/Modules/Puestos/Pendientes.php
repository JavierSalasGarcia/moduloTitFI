<?php
declare(strict_types=1);

namespace App\Modules\Puestos;

use App\Core\Audit;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Identidad;
use Throwable;

/**
 * Puestos anotados para quien aún no tiene cuenta (docs/PUESTOS.md). Se ligan al verificar el correo (Identidad::vincularDatos),
 * nunca por nombre. El correo va cifrado y se busca por índice ciego.
 */
final class Pendientes
{
    private const CONTEXTO = 'puestos_pendientes.correo';

    public static function huella(string $correo): string
    {
        $correo = Identidad::normalizar($correo);
        return Cifrado::disponible() ? 'i:' . Cifrado::indiceCiego($correo, self::CONTEXTO) : 'h:' . hash('sha256', 'trazafi-puestos|' . $correo);
    }

    /** @return string[] */
    private static function huellas(array $correos): array
    {
        $r = [];
        foreach ($correos as $c) {
            $c = Identidad::normalizar((string) $c);
            if ($c === '') {
                continue;
            }
            $r[] = 'h:' . hash('sha256', 'trazafi-puestos|' . $c);
            if (Cifrado::disponible()) {
                $r[] = 'i:' . Cifrado::indiceCiego($c, self::CONTEXTO);
            }
        }
        return array_values(array_unique($r));
    }

    public static function anotar(int $departamentoId, string $cargo, string $correo, string $inicio, int $actor): void
    {
        $correo = Identidad::normalizar($correo);
        $cifrado = Cifrado::disponible() ? Cifrado::cifrar($correo, self::CONTEXTO) : $correo;
        Database::ejecutar(
            'INSERT INTO puestos_pendientes (departamento_id, cargo, correo_cifrado, correo_huella, fecha_inicio, creado_por) VALUES (?, ?, ?, ?, ?, ?)',
            [$departamentoId, $cargo, $cifrado, self::huella($correo), $inicio, $actor]
        );
    }

    /** Anotados sin aplicar, con el correo descifrado para mostrarlo a quien administra. @return array<int,array<int,array<string,mixed>>> por dependencia */
    public static function porDependencia(): array
    {
        $r = [];
        try {
            foreach (Database::todas('SELECT id, departamento_id, cargo, correo_cifrado, fecha_inicio FROM puestos_pendientes WHERE aplicado_en IS NULL AND cancelado_en IS NULL ORDER BY id') as $f) {
                $f['correo'] = (string) (Cifrado::estaCifrado((string) $f['correo_cifrado']) ? Cifrado::descifrar((string) $f['correo_cifrado'], self::CONTEXTO) : $f['correo_cifrado']);
                $r[(int) $f['departamento_id']][] = $f;
            }
        } catch (Throwable $e) {
            error_log('Puestos pendientes: ' . $e->getMessage());
        }
        return $r;
    }

    public static function cancelar(int $id): bool
    {
        $s = Database::pdo()->prepare('UPDATE puestos_pendientes SET cancelado_en = NOW() WHERE id = ? AND aplicado_en IS NULL AND cancelado_en IS NULL');
        $s->execute([$id]);
        return $s->rowCount() > 0;
    }

    /**
     * Gancho de Identidad::vincularDatos: crea los nombramientos anotados para los correos verificados de la cuenta.
     * @param string[] $correos
     */
    public static function vincular(int $usuarioId, array $correos, ?int $profesorId): int
    {
        $huellas = self::huellas($correos);
        if (!$huellas) {
            return 0;
        }
        $cuenta = Database::una("SELECT id FROM usuarios WHERE id = ? AND activo = 1 AND rol <> 'alumno' AND COALESCE(egresado_externo, 0) = 0", [$usuarioId]);
        if (!$cuenta) {
            return 0;
        }
        $hechos = 0;
        $pdo = Database::pdo();
        $unicos = ['titular', 'jefe', 'coordinador', 'encargado', 'secretario'];
        foreach (Database::todas(
            'SELECT id, departamento_id, cargo, fecha_inicio FROM puestos_pendientes WHERE aplicado_en IS NULL AND cancelado_en IS NULL AND correo_huella IN (' . implode(',', array_fill(0, count($huellas), '?')) . ')',
            $huellas
        ) as $p) {
            try {
                $pdo->beginTransaction();
                $marca = $pdo->prepare('UPDATE puestos_pendientes SET aplicado_en = NOW(), usuario_id = ? WHERE id = ? AND aplicado_en IS NULL AND cancelado_en IS NULL');
                $marca->execute([$usuarioId, $p['id']]);
                if ($marca->rowCount() === 1) {
                    if (in_array($p['cargo'], $unicos, true)) {
                        $pdo->prepare('UPDATE departamento_responsables SET activo = 0, fecha_fin = GREATEST(fecha_inicio, DATE_SUB(?, INTERVAL 1 DAY)) WHERE departamento_id = ? AND cargo = ? AND activo = 1 AND usuario_id <> ?')
                            ->execute([$p['fecha_inicio'], $p['departamento_id'], $p['cargo'], $usuarioId]);
                    }
                    if (!Database::valor('SELECT 1 FROM departamento_responsables WHERE departamento_id = ? AND usuario_id = ? AND cargo = ? AND activo = 1 AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())', [$p['departamento_id'], $usuarioId, $p['cargo']])) {
                        Database::ejecutar('INSERT INTO departamento_responsables (departamento_id, usuario_id, cargo, fecha_inicio, observaciones) VALUES (?, ?, ?, ?, ?)',
                            [$p['departamento_id'], $usuarioId, $p['cargo'], $p['fecha_inicio'], 'Ligado al verificar su correo']);
                    }
                    $hechos++;
                }
                $pdo->commit();
                Audit::record('puestos::ligado', 'correcto', 'Dependencia ' . $p['departamento_id'] . ', cuenta ' . $usuarioId . ', puesto ' . $p['cargo']);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Puestos pendientes vincular: ' . $e->getMessage());
            }
        }
        return $hechos;
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\Database;
use InvalidArgumentException;

/**
 * Programas y carreras donde participa un profesor: los edita la propia persona, sin validación. Al quitar uno se conserva
 * el historial. Las responsabilidades académicas asignadas por la Facultad no se quitan desde aquí.
 */
final class Adscripciones
{
    private const VIGENTE = 'activo = 1 AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())';

    /** @return array<int,bool> programa_id => es fijo (lo asignó la Facultad como responsable académico) */
    public static function vigentes(int $usuarioId): array
    {
        $r = [];
        foreach (Database::todas('SELECT programa_id, tipo_vinculo FROM programa_profesores WHERE usuario_id = ? AND ' . self::VIGENTE, [$usuarioId]) as $f) {
            $id = (int) $f['programa_id'];
            $r[$id] = ($r[$id] ?? false) || $f['tipo_vinculo'] === 'responsable_academico';
        }
        return $r;
    }

    /** Deja como vigentes los programas marcados. @throws InvalidArgumentException */
    public static function guardar(int $usuarioId, array $marcados): void
    {
        $validos = array_map('intval', array_column(Database::todas('SELECT id FROM programas'), 'id'));
        $marcados = array_values(array_intersect($validos, array_map('intval', $marcados)));
        $actuales = self::vigentes($usuarioId);
        $fijos = array_keys(array_filter($actuales));
        if (!$marcados && !$fijos) {
            throw new InvalidArgumentException('Marca al menos un programa en el que participas.');
        }
        foreach (array_diff(array_keys($actuales), $marcados, $fijos) as $pid) {
            Database::ejecutar('UPDATE programa_profesores SET activo = 0, fecha_fin = CURDATE() WHERE usuario_id = ? AND programa_id = ? AND activo = 1', [$usuarioId, $pid]);
        }
        foreach (array_diff($marcados, array_keys($actuales)) as $pid) {
            Database::ejecutar(
                "INSERT INTO programa_profesores (programa_id, usuario_id, tipo_vinculo, fecha_inicio, activo, observaciones)
                 VALUES (?, ?, 'docente', CURDATE(), 1, 'Declarado por el profesor en Mi perfil')
                 ON DUPLICATE KEY UPDATE activo = 1, fecha_fin = NULL",
                [$pid, $usuarioId]
            );
        }
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\Cifrado;
use App\Core\Database;

/**
 * Datos oficiales de los Cuerpos Académicos (padrón de la Coordinación de Investigación). El grupo es el de `firma_grupos`;
 * aquí viven su clave, grado, LGAC, vigencia, líder y los integrantes que aún no tienen cuenta.
 */
final class CuerposAcademicos
{
    public const GRADOS = ['en_formacion' => 'En formación', 'en_consolidacion' => 'En consolidación', 'consolidado' => 'Consolidado'];

    public static function datos(int $grupoId): ?array
    {
        try {
            return Database::una('SELECT * FROM ca_datos WHERE grupo_id = ?', [$grupoId]) ?: null;
        } catch (\Throwable) {
            return null;   // aún sin la migración 077
        }
    }

    public static function contextoNombre(int $grupoId): string
    {
        return 'ca_integrantes.nombre#' . $grupoId;
    }

    /**
     * Integrantes vigentes: quienes están en el grupo con su cuenta y quienes figuran en el padrón y todavía no se enlazan.
     * @return array<int,array{usuario_id:?int,nombre:string,lider:bool,participacion:string}>
     */
    public static function integrantes(int $grupoId): array
    {
        $filas = Database::todas(
            'SELECT u.id AS usuario_id, u.nombre, p.id AS profesor_id FROM firma_grupo_miembros gm JOIN usuarios u ON u.id = gm.usuario_id
             LEFT JOIN profesores p ON p.usuario_id = u.id WHERE gm.grupo_id = ?',
            [$grupoId]
        );
        try {
            $padron = Database::todas('SELECT i.*, p.usuario_id FROM ca_integrantes i LEFT JOIN profesores p ON p.id = i.profesor_id WHERE i.grupo_id = ?', [$grupoId]);
        } catch (\Throwable) {
            $padron = [];
        }
        $porFicha = array_column(array_filter($padron, static fn(array $i): bool => $i['profesor_id'] !== null), null, 'profesor_id');
        $r = [];
        foreach ($filas as $f) {
            $i = $f['profesor_id'] !== null ? ($porFicha[$f['profesor_id']] ?? null) : null;
            $r[] = ['usuario_id' => (int) $f['usuario_id'], 'nombre' => (string) $f['nombre'], 'lider' => (bool) ($i['lider'] ?? false), 'participacion' => (string) ($i['participacion'] ?? '')];
        }
        foreach ($padron as $i) {
            if ((int) $i['sincronizado'] === 1) {
                continue;   // ya se rige por la membresía de su cuenta
            }
            try {
                $nombre = (string) Cifrado::descifrar((string) $i['nombre'], self::contextoNombre($grupoId));
            } catch (\Throwable $e) {
                error_log('Integrante de CA ilegible: ' . $e->getMessage());
                continue;
            }
            $r[] = ['usuario_id' => null, 'nombre' => $nombre, 'lider' => (bool) $i['lider'], 'participacion' => (string) $i['participacion']];
        }
        usort($r, static fn(array $a, array $b): int => [$b['lider'], $a['nombre']] <=> [$a['lider'], $b['nombre']]);
        return $r;
    }

    /** Cuerpos Académicos de una cuenta, con sus datos oficiales y si es líder. */
    public static function deUsuario(int $usuarioId): array
    {
        $r = Database::todas("SELECT g.id, g.nombre FROM firma_grupo_miembros gm JOIN firma_grupos g ON g.id = gm.grupo_id WHERE gm.usuario_id = ? AND g.tipo = 'cuerpo_academico' ORDER BY g.nombre", [$usuarioId]);
        foreach ($r as &$g) {
            $g['datos'] = self::datos((int) $g['id']);
            $g['lider'] = false;
            foreach (self::integrantes((int) $g['id']) as $i) {
                if ($i['usuario_id'] === $usuarioId) {
                    $g['lider'] = $i['lider'];
                }
            }
        }
        return $r;
    }

    /** Proveedor `vinculacion`: al enlazar la cuenta con su ficha, entra a los grupos donde la tiene el padrón (una sola vez). */
    public static function vincular(int $usuarioId, array $correos, ?int $profesorId): int
    {
        if (!$profesorId) {
            return 0;
        }
        $filas = Database::todas('SELECT id, grupo_id FROM ca_integrantes WHERE profesor_id = ? AND sincronizado = 0', [$profesorId]);
        foreach ($filas as $f) {
            Database::ejecutar('INSERT IGNORE INTO firma_grupo_miembros (grupo_id, usuario_id) VALUES (?, ?)', [(int) $f['grupo_id'], $usuarioId]);
            Database::ejecutar('UPDATE ca_integrantes SET sincronizado = 1 WHERE id = ?', [(int) $f['id']]);
        }
        return count($filas);
    }
}

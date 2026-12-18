<?php
declare(strict_types=1);

namespace App\Modules\Planes;

use App\Core\Database;

/** Consulta de los planes de estudio vigentes, sus asignaturas y sus documentos (docs/PLANES_DE_ESTUDIO.md). */
final class Planes
{
    /** Tipos de documento, en el orden en que se muestran: nombre completo, nombre corto y trazo del icono (24 × 24). */
    public const TIPOS = [
        'plan' => ['Plan de estudios', 'Plan', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>'],
        'mapa' => ['Mapa curricular', 'Mapa', '<rect x="3" y="4" width="5" height="5" rx="1"/><rect x="3" y="15" width="5" height="5" rx="1"/><rect x="16" y="4" width="5" height="5" rx="1"/><rect x="16" y="15" width="5" height="5" rx="1"/><path d="M8 6.5h8M8 17.5h8M18.5 9v6"/>'],
        'programa' => ['Programa de estudios', 'Programa', '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5M8 7h8M8 11h6"/>'],
        'guia_evaluacion' => ['Guía de evaluación del aprendizaje', 'Evaluación', '<rect x="5" y="4" width="14" height="18" rx="2"/><rect x="9" y="2" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>'],
        'guia_pedagogica' => ['Guía pedagógica', 'Pedagógica', '<path d="M9 18h6M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7c.6.5 1 1.3 1 2.3h6c0-1 .4-1.8 1-2.3A7 7 0 0 0 12 2Z"/>'],
        'guion_instruccional' => ['Guion instruccional', 'Guion', '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="m10 8 5 2.5-5 2.5ZM8 21h8"/>'],
        'otro' => ['Otro documento', 'Otros', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/>'],
    ];

    public static function icono(string $tipo, int $tam = 22): string
    {
        return '<svg class="icono" width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . (self::TIPOS[$tipo] ?? self::TIPOS['otro'])[2] . '</svg>';
    }

    public static function lista(): bool
    {
        return (bool) Database::valor("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'plan_documentos'");
    }

    /** Planes vigentes con su carrera y cuántas asignaturas y documentos tienen. */
    public static function planes(): array
    {
        return Database::todas(
            'SELECT pl.id, pl.anio, pl.creditos, p.id AS programa_id, p.siglas, p.nombre,
                    (SELECT COUNT(*) FROM plan_asignaturas a WHERE a.plan_id = pl.id) AS asignaturas,
                    (SELECT COUNT(*) FROM plan_documentos d WHERE d.plan_id = pl.id) AS documentos
               FROM plan_estudios pl JOIN programas p ON p.id = pl.programa_id
              WHERE pl.vigente = 1 ORDER BY p.nombre, pl.anio DESC');
    }

    /** Planes de una carrera, el vigente primero y luego los anteriores del más reciente al más antiguo. */
    public static function planesDeCarrera(int $programaId): array
    {
        return Database::todas(
            'SELECT pl.id, pl.anio, pl.nombre, pl.creditos, pl.vigente, p.id AS programa_id, p.siglas, p.nombre AS carrera
               FROM plan_estudios pl JOIN programas p ON p.id = pl.programa_id
              WHERE pl.programa_id = ? AND (pl.vigente = 1 OR EXISTS (SELECT 1 FROM plan_documentos d WHERE d.plan_id = pl.id))
              ORDER BY pl.vigente DESC, pl.anio DESC', [$programaId]);
    }

    /** Etiqueta de un plan en el selector: «2019 · vigente» o el nombre del plan anterior. */
    public static function etiqueta(array $plan): string
    {
        return (int) $plan['vigente'] === 1 ? $plan['anio'] . ' · vigente' : (string) ($plan['nombre'] ?: 'Plan ' . $plan['anio']);
    }

    /** Asignaturas con sus documentos agrupados por tipo; sin $planId, las de todos los planes vigentes. */
    public static function asignaturas(?int $planId = null): array
    {
        // Un plan concreto puede ser anterior; sin plan, solo los vigentes (índice del buscador).
        $filtro = $planId === null ? ' AND pl.vigente = 1' : ' AND pl.id = ?';
        $par = $planId === null ? [] : [$planId];
        $asignaturas = [];
        foreach (Database::todas(
            'SELECT a.id, a.plan_id, a.nombre, a.periodo, a.optativa, a.linea
               FROM plan_asignaturas a JOIN plan_estudios pl ON pl.id = a.plan_id
              WHERE 1 = 1' . $filtro . ' ORDER BY a.plan_id, a.optativa, a.periodo, a.orden, a.nombre', $par) as $a) {
            $asignaturas[(int) $a['id']] = $a + ['docs' => []];
        }
        foreach (Database::todas(
            'SELECT d.id, d.asignatura_id, d.tipo, d.titulo, d.bytes, d.paginas
               FROM plan_documentos d JOIN plan_estudios pl ON pl.id = d.plan_id
              WHERE d.asignatura_id IS NOT NULL' . $filtro . ' ORDER BY d.titulo, d.id', $par) as $d) {
            if (isset($asignaturas[(int) $d['asignatura_id']])) {
                $asignaturas[(int) $d['asignatura_id']]['docs'][$d['tipo']][] = $d;
            }
        }
        return array_values($asignaturas);
    }

    /** Documentos del plan completo (plan de estudios primero, luego el mapa y lo demás). */
    public static function documentosDelPlan(int $planId): array
    {
        $docs = Database::todas('SELECT id, tipo, titulo, bytes, paginas FROM plan_documentos WHERE plan_id = ? AND asignatura_id IS NULL ORDER BY titulo, id', [$planId]);
        $orden = array_flip(array_keys(self::TIPOS));
        usort($docs, static fn(array $a, array $b): int => ($orden[$a['tipo']] ?? 99) <=> ($orden[$b['tipo']] ?? 99));
        return $docs;
    }

    /** Índice para el buscador del navegador: asignaturas de todas las carreras (o solo las de $planId) con sus documentos. */
    public static function indice(array $planes, ?int $planId = null): array
    {
        $salida = ['tipos' => [], 'carreras' => [], 'asignaturas' => []];
        foreach (self::TIPOS as $clave => $t) {
            $salida['tipos'][$clave] = ['nombre' => $t[0], 'corto' => $t[1], 'icono' => self::icono($clave)];
        }
        foreach ($planes as $p) {
            $salida['carreras'][(int) $p['id']] = ['siglas' => $p['siglas'], 'nombre' => $p['nombre'], 'url' => url('planes/' . strtolower($p['siglas']))];
        }
        foreach (self::asignaturas($planId) as $a) {
            $docs = [];
            foreach (self::TIPOS as $tipo => $t) {
                foreach ($a['docs'][$tipo] ?? [] as $d) {
                    $docs[] = [$tipo, (int) $d['id'], (string) $d['titulo']];
                }
            }
            $salida['asignaturas'][] = ['p' => (int) $a['plan_id'], 'n' => $a['nombre'], 's' => (int) $a['periodo'], 'o' => (int) $a['optativa'], 'd' => $docs];
        }
        return $salida;
    }

    public static function tamano(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }
}

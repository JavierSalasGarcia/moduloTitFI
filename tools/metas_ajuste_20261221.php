<?php
// Ajuste del 2026-12-21 a las metas del Plan de Desarrollo ya cargadas (docs/plan_desarrollo/desglose_metas.md):
// 1) los valores nunca bajan (PD03-05, PD20-05; PD07-01 y PD20-02 «4 cada año» también en 2030);
// 2) las tareas del Departamento de TIC pasan a la Subdirección Administrativa.
// Cambia solo entregas pendientes, deja cada cambio en pdm_bitacora y en auditoría. Repetible: si ya se aplicó, no cambia nada.
// Uso: python tools/subir/subir.py php tools/metas_ajuste_20261221.php
$db = \App\Core\Database::class;
$bit = static function (?int $asig, ?int $prog, string $acc, string $det) use ($db): void {
    $db::ejecutar('INSERT INTO pdm_bitacora (asignacion_id, programacion_id, usuario_id, accion, detalle) VALUES (?, ?, NULL, ?, ?)', [$asig, $prog, $acc, $det]);
};
$cambios = [];
$pdo = $db::pdo();
$pdo->beginTransaction();
try {
    // Metas: valores, revisar y nota.
    $metas = [
        'PD03-05' => ['valores' => ['2028' => '13.33%', '2029' => '13.33%'], 'revisar' => 0,
            'nota' => 'Los valores del PDF bajaban en 2028-2029 (12.50 %, 11.76 %); se dejó cada año al menos igual al anterior: 13.33 % hasta 2029 y 15 % en 2030.',
            'anual' => [2028 => 13.33, 2029 => 13.33]],
        'PD20-05' => ['valores' => ['2029' => '5.00%'], 'revisar' => 0,
            'nota' => 'El PDF no da valor 2027 (la programación empieza en 2028) y bajaba de 5.00 % (2028) a 4.76 % (2029); se dejó 2029 en 5.00 %.',
            'anual' => [2029 => 5.0]],
        'PD07-01' => ['valores' => ['ago_2030' => 4], 'revisar' => null,
            'nota' => 'El PDF daba 2 para enero-agosto de 2030; como la meta es anual, se dejó en 4 (6 con holgura, 2 por trimestre).', 'anual' => [2030 => 2], 'total' => 24, 'asignada' => ['2030' => 6]],
        'PD20-02' => ['valores' => ['ago_2030' => 4], 'revisar' => null,
            'nota' => 'El PDF daba 2 para enero-agosto de 2030; como la meta es anual, se dejó en 4 (6 con holgura, 2 por trimestre).', 'anual' => [2030 => 2], 'total' => 24, 'asignada' => ['2030' => 6]],
    ];
    foreach ($metas as $id => $c) {
        $m = $db::una('SELECT * FROM pdm_metas WHERE id = ?', [$id]);
        if (!$m) { throw new \RuntimeException("No existe la meta $id"); }
        $val = array_merge(json_decode((string) $m['valores'], true) ?: [], $c['valores']);
        $rev = $c['revisar'] ?? (int) $m['revisar'];
        $db::ejecutar('UPDATE pdm_metas SET valores = ?, revisar = ?, nota = ? WHERE id = ?', [json_encode($val, JSON_UNESCAPED_UNICODE), $rev, $c['nota'], $id]);
        foreach ($db::todas('SELECT * FROM pdm_asignaciones WHERE meta_id = ?', [$id]) as $a) {
            $asig = json_decode((string) $a['meta_asignada'], true) ?: [];
            foreach ($c['anual'] as $anio => $v) {
                if (!isset($c['asignada'])) { $asig[(string) $anio] = $v; }
            }
            if (isset($c['asignada'])) { $asig = array_merge($asig, $c['asignada']); }
            $db::ejecutar('UPDATE pdm_asignaciones SET meta_asignada = ?, cantidad_total = ? WHERE id = ?',
                [json_encode($asig), $c['total'] ?? $a['cantidad_total'], (int) $a['id']]);
            foreach ($db::todas("SELECT * FROM pdm_programacion WHERE asignacion_id = ? AND estado = 'pendiente'", [(int) $a['id']]) as $p) {
                $nuevo = $c['anual'][(int) $p['anio']] ?? null;
                if ($nuevo !== null && (float) $p['cantidad'] !== (float) $nuevo) {
                    $db::ejecutar('UPDATE pdm_programacion SET cantidad = ? WHERE id = ?', [$nuevo, (int) $p['id']]);
                    $bit((int) $a['id'], (int) $p['id'], 'programacion', $p['anio'] . '-T' . $p['trimestre'] . ': cantidad ' . (float) $p['cantidad'] . ' → ' . $nuevo . ' (los valores de la meta no bajan)');
                    $cambios[] = "$id {$p['anio']}-T{$p['trimestre']}: {$p['cantidad']} → $nuevo";
                }
            }
        }
    }
    // TIC → Subdirección Administrativa.
    foreach ($db::todas("SELECT * FROM pdm_asignaciones WHERE puesto = 'TIC'") as $a) {
        $db::ejecutar("UPDATE pdm_asignaciones SET puesto = 'SAD' WHERE id = ?", [(int) $a['id']]);
        $bit((int) $a['id'], null, 'responsable', 'Departamento de TIC → Subdirección Administrativa');
        $cambios[] = "{$a['meta_id']} ({$a['rol']}): TIC → SAD";
    }
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    return ['error' => $e->getMessage()];
}
\App\Core\Audit::record('metas::ajuste', 'correcto', 'Valores que no bajan y TIC → Subdirección Administrativa: ' . count($cambios) . ' cambio(s)');
return ['cambios' => $cambios, 'revisar' => array_column($db::todas('SELECT id FROM pdm_metas WHERE revisar = 1'), 'id'),
    'tic' => (int) $db::valor("SELECT COUNT(*) FROM pdm_asignaciones WHERE puesto = 'TIC'")];

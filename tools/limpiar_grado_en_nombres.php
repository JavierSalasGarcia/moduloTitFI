<?php
/**
 * Separa el grado que quedó escrito dentro del nombre de las cuentas (usuarios.nombre → usuarios.grado).
 * Regla del Subdirector Académico (2026-12-21): el grado nunca forma parte del nombre.
 *
 * Por omisión solo informa (simulación). Para aplicar, cambiar $aplicar a true, con el visto bueno del Subdirector, y
 * correr: python tools/subir/subir.py php tools/limpiar_grado_en_nombres.php
 * Al aplicar devuelve el respaldo (id, nombre y grado anteriores) para guardarlo fuera del repositorio, usa una
 * transacción y deja registro en auditoría. No toca pos_comite_miembros ni tit_constancias: ahí el nombre es el texto
 * tal como se imprime (con su grado) y no hay campo aparte.
 */
$aplicar = false;

$filas = \App\Core\Database::todas('SELECT id, nombre, grado FROM usuarios ORDER BY id');
$cambios = [];
foreach ($filas as $u) {
    [$g, $n] = \App\Core\Persona::separarGrado((string) $u['nombre']);
    if ($g === '' || $n === '') {
        continue;
    }
    $cambios[] = ['id' => (int) $u['id'], 'nombre_antes' => $u['nombre'], 'grado_antes' => $u['grado'], 'nombre' => $n,
        'grado' => trim((string) $u['grado']) !== '' ? $u['grado'] : $g];
}
if (!$aplicar) {
    return ['simulacion' => true, 'cuentas' => count($cambios), 'cambios' => array_map(static fn(array $c): string => $c['id'] . ': grado «' . $c['grado'] . '»', $cambios)];
}
$pdo = \App\Core\Database::pdo();
$pdo->beginTransaction();
try {
    foreach ($cambios as $c) {
        \App\Core\Database::ejecutar('UPDATE usuarios SET nombre = ?, grado = ? WHERE id = ?', [$c['nombre'], $c['grado'], $c['id']]);
    }
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    return 'ERROR, no se cambió nada: ' . $e->getMessage();
}
\App\Core\Audit::record('perfil::nombre', 'correcto', 'Grado separado del nombre en ' . count($cambios) . ' cuentas');
return ['aplicado' => count($cambios), 'respaldo' => $cambios];

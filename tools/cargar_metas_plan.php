<?php
// Carga el desglose de metas del Plan de Desarrollo (docs/plan_desarrollo/desglose_metas.json) en las tablas pdm_*
// (migración 121). En producción, primero se sube el JSON a storage y luego se ejecuta este archivo:
//   python tools/subir/subir.py storage docs/plan_desarrollo/desglose_metas.json plan_desarrollo/desglose_metas.json
//   python tools/subir/subir.py php tools/cargar_metas_plan.php
// Reemplaza metas, asignaciones y programación en una transacción. Se niega si ya hay entregas enviadas, revisadas o con
// evidencia, para no perder trabajo registrado. Registra en auditoría y devuelve el conteo de lo que había y de lo que quedó.

$archivo = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . '/plan_desarrollo/desglose_metas.json';
$datos = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
if (!is_array($datos) || empty($datos['metas'])) {
    return ['error' => 'No encuentro el desglose en storage/plan_desarrollo/desglose_metas.json'];
}

// Nombre del responsable en el desglose => puesto (App\Modules\Metas\Services\Puestos::PUESTOS).
$puestos = [
    'Coordinación de Ingeniería Civil' => 'ICI', 'Coordinación de Ingeniería Mecánica' => 'IME',
    'Coordinación de Ingeniería en Computación' => 'ICO', 'Coordinación de Ingeniería en Electrónica' => 'IEL',
    'Coordinación de Ingeniería en Sistemas Energéticos Sustentables' => 'ISES', 'Coordinación de Ingeniería en Inteligencia Artificial' => 'IIA',
    'Subdirección Académica' => 'SA', 'Subdirección Administrativa' => 'SAD', 'Coordinación de Difusión Cultural' => 'DIF',
    'Coordinación de Extensión y Vinculación' => 'EXT', 'Coordinación de Investigación' => 'INV', 'Coordinación de Estudios Avanzados' => 'CEA',
    'Departamento de Tutoría' => 'TUT', 'Departamento de Titulación y Grado (Evaluación Profesional)' => 'EPG', 'Departamento de TIC' => 'TIC',
    'Departamento de Educación Continua' => 'EC', 'Coordinación de Inglés (Lenguas)' => 'ING', 'Propedéuticas' => 'PROP',
    'Coordinación de Planeación' => 'PLA', 'Dirección' => 'DIR',
];

$db = \App\Core\Database::class;
try {
    $antes = ['metas' => (int) $db::valor('SELECT COUNT(*) FROM pdm_metas'), 'asignaciones' => (int) $db::valor('SELECT COUNT(*) FROM pdm_asignaciones'),
        'programacion' => (int) $db::valor('SELECT COUNT(*) FROM pdm_programacion')];
    $trabajo = (int) $db::valor("SELECT COUNT(*) FROM pdm_programacion WHERE estado <> 'pendiente' OR evidencia_archivo IS NOT NULL");
} catch (\Throwable $e) {
    return ['error' => 'Falta la migración 121: ' . $e->getMessage()];
}
if ($trabajo > 0) {
    return ['error' => "Ya hay {$trabajo} entregas con evidencia o revisión; no se recarga el desglose para no perderlas."];
}
$sinPuesto = [];
foreach ($datos['metas'] as $m) {
    foreach ($m['asignaciones'] as $a) {
        if (!isset($puestos[$a['responsable']])) {
            $sinPuesto[$a['responsable']] = true;
        }
    }
}
if ($sinPuesto) {
    return ['error' => 'Responsables sin puesto: ' . implode(', ', array_keys($sinPuesto))];
}

$json = static fn($v): string => json_encode($v, JSON_UNESCAPED_UNICODE);
$pdo = $db::pdo();
$pdo->beginTransaction();
try {
    $db::ejecutar('DELETE FROM pdm_programacion');
    $db::ejecutar('DELETE FROM pdm_asignaciones');
    $db::ejecutar('DELETE FROM pdm_metas');
    foreach ($datos['metas'] as $m) {
        $db::ejecutar(
            'INSERT INTO pdm_metas (id, proyecto, eje, objetivo, numero, texto, medicion, area_plan, tipo, valores, holgura, revisar, nota)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$m['id'], (int) substr($m['id'], 2, 2), $m['eje'], $m['objetivo'], (int) $m['numero_en_tabla'], $m['texto'], (string) $m['medicion'],
             (string) $m['area_plan'], (string) $m['tipo'], $json($m['valores']), (string) ($m['holgura'] ?? ''), !empty($m['revisar']) ? 1 : 0, (string) ($m['nota'] ?? '')]
        );
        foreach ($m['asignaciones'] as $a) {
            $asig = $db::ejecutar(
                'INSERT INTO pdm_asignaciones (meta_id, puesto, rol, cantidad_total, meta_asignada, actividades) VALUES (?, ?, ?, ?, ?, ?)',
                [$m['id'], $puestos[$a['responsable']], $a['rol'] === 'apoyo' ? 'apoyo' : 'principal', $a['cantidad_total'],
                 $json($a['meta_asignada'] ?? []), $json($a['actividades'] ?? [])]
            );
            foreach ($a['trimestres'] as $t) {
                $db::ejecutar(
                    'INSERT INTO pdm_programacion (asignacion_id, anio, trimestre, cantidad, unidad, registro, fecha_limite, semestre) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$asig, (int) $t['anio'], (int) $t['trimestre'], $t['cantidad'], (string) $t['unidad'], (string) $t['registro'], $t['fecha_limite'], (string) $t['semestre']]
                );
            }
        }
    }
    $db::ejecutar("INSERT INTO pdm_bitacora (usuario_id, accion, detalle) VALUES (NULL, 'carga', ?)",
        ['Carga del desglose de metas del Plan de Desarrollo (' . count($datos['metas']) . ' metas), generado ' . ($datos['generado'] ?? '')]);
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    return ['error' => $e->getMessage()];
}
\App\Core\Audit::record('metas::carga', 'correcto', 'Carga del desglose de metas del Plan de Desarrollo por indicación del Subdirector Académico');
return ['antes' => $antes, 'despues' => ['metas' => (int) $db::valor('SELECT COUNT(*) FROM pdm_metas'),
    'asignaciones' => (int) $db::valor('SELECT COUNT(*) FROM pdm_asignaciones'), 'programacion' => (int) $db::valor('SELECT COUNT(*) FROM pdm_programacion'),
    'por_puesto' => $db::todas('SELECT puesto, COUNT(*) n FROM pdm_asignaciones GROUP BY puesto ORDER BY puesto')]];

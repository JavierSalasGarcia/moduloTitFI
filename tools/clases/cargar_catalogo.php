<?php
// Carga el catálogo de planeaciones por defecto (temas de los programas de estudios repartidos por semana) en cls_temas y
// cls_planeaciones. Lee los JSON de storage/clases/catalogo/ (súbelos antes con `subir.py storage`). Repetible. docs/MIS_CLASES.md
$dir = \App\Modules\Grupos\Services\Acuerdos::storage() . '/clases/catalogo';
$total = ['asignaturas' => 0, 'temas' => 0, 'omitidas' => 0];
$archivos = glob($dir . '/catalogo_*.json') ?: [];
foreach ($archivos as $f) {
    $datos = json_decode((string) file_get_contents($f), true);
    if (!is_array($datos)) {
        return 'No se pudo leer ' . basename($f);
    }
    foreach (\App\Modules\Grupos\Services\ClasesAdmin::cargarCatalogo($datos) as $k => $v) {
        $total[$k] += $v;
    }
}
\App\Core\Audit::record('clases::catalogo', 'correcto', count($archivos) . ' archivos, ' . $total['asignaturas'] . ' asignaturas');
return ['archivos' => count($archivos)] + $total;

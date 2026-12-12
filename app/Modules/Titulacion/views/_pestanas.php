<?php
/**
 * Pestañas de las dos páginas de «Constancias y oficios».
 * @var string $hub    'consultar' | 'capturar'
 * @var string $actual ruta de la pestaña abierta
 */
$hubs = [
    'consultar' => [
        'titulacion/constancias/busqueda' => ['Constancias de un profesor', 'Busca a un profesor y descarga sus constancias de titulación, por año.'],
        'titulacion/constancias/registros' => ['Archivo histórico', 'Antecedentes de titulación de 2015 a 2026: solicitudes, protocolos recibidos, oficios, artículo 5 y aplazamientos. Solo consulta.'],
        'titulacion/oficios' => ['Oficios', 'Oficios de titulación con su número, destinatario y asunto.'],
    ],
    'capturar' => [
        'titulacion/constancias/captura' => ['Registrar a una persona', 'Busca a la persona y captura la etapa que falta de su expediente: protocolo, examen previo o examen definitivo.'],
        'titulacion/constancias/historial' => ['Expedientes capturados', 'Todos los expedientes: completa o corrige datos y genera las constancias de los profesores.'],
    ],
][$hub] ?? [];
?>
<style>
  .tit-pestanas{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 6px}
  .tit-pestanas a{padding:8px 16px;border:1px solid #cbd5e1;border-radius:999px;text-decoration:none;color:inherit;font-size:15px}
  .tit-pestanas a:hover{background:var(--verde-050,#EEF4EF)}
  .tit-pestanas a.activa{background:var(--verde-900,#2C5234);color:#fff;border-color:var(--verde-900,#2C5234);font-weight:650}
  .tit-pestanas-ayuda{margin:0 0 16px}
</style>
<nav class="tit-pestanas" aria-label="Secciones">
  <?php foreach ($hubs as $ruta => [$nombre, $ayuda]): ?>
    <a href="<?= e(url($ruta)) ?>" class="<?= $ruta === $actual ? 'activa' : '' ?>"<?= $ruta === $actual ? ' aria-current="page"' : '' ?>><?= e($nombre) ?></a>
  <?php endforeach; ?>
</nav>
<p class="texto-secundario tit-pestanas-ayuda"><?= e($hubs[$actual][1] ?? '') ?></p>

<?php
/** @var string $html */
require __DIR__ . '/_estilos.php';
?>
<p><a class="enlace" href="<?= e(url('manual')) ?>"><?= icono('flecha-izq', 14) ?> Manual de uso</a></p>
<div class="man-doc"><?= $html /* generado por Markdown::html, que escapa todo el texto */ ?></div>

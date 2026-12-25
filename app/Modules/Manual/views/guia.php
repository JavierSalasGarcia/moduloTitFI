<?php
/** @var array $g */
use App\Modules\Manual\{Manual, Markdown, Videos};
require __DIR__ . '/_estilos.php';
?>
<p><a class="enlace" href="<?= e(url('manual')) ?>"><?= icono('flecha-izq', 14) ?> Manual de uso</a></p>
<p class="man-intro"><?= e($g['resumen']) ?></p>
<p class="man-donde">Para: <?= e($g['para']) ?><?php foreach ($g['rutas'] as $ruta): ?> · <span class="man-menu"><?= e(Manual::camino($ruta)) ?></span><?php endforeach; ?></p>
<p><a class="man-video" href="<?= e(Videos::enlace((string) $g['numero'])) ?>" target="_blank" rel="noopener">&#9654;&#65039; Ver el video de este tutorial en YouTube</a></p>
<?php foreach ($g['tramos'] as $tramo): ?>
  <?php if ($tramo['titulo'] !== ''): ?><h2 class="man-tramo"><?= e($tramo['titulo']) ?></h2><?php endif; ?>
  <ol class="man-pasos">
    <?php foreach ($tramo['pasos'] as $p): ?>
    <li><p><?= e($p['texto']) ?></p><?= Markdown::figura('', 'captura:pasos/' . $p['clave']) /* <figure> ya escapado; vacío si no hay captura */ ?></li>
    <?php endforeach; ?>
  </ol>
<?php endforeach; ?>

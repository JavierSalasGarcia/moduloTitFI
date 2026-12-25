<?php
/** @var array $g */
use App\Modules\Manual\{Manual, Markdown, Videos};
require __DIR__ . '/_estilos.php';
?>
<p><a class="enlace" href="<?= e(url('manual')) ?>"><?= icono('flecha-izq', 14) ?> Manual de uso</a></p>
<p class="man-intro"><?= e($g['resumen']) ?></p>
<p class="man-donde">Para: <?= e($g['para']) ?><?php foreach ($g['rutas'] as $ruta): ?> · <span class="man-menu"><?= e(Manual::camino($ruta)) ?></span><?php endforeach; ?></p>
<?php if ($enlaceVideo = Videos::enlace((string) $g['numero'])): ?><p><a class="man-video" href="<?= e($enlaceVideo) ?>" target="_blank" rel="noopener"><svg class="man-video-ico" viewBox="0 0 28 20" aria-hidden="true"><rect width="28" height="20" rx="5" fill="#fff"></rect><path d="M11 5.5 19.5 10 11 14.5z" fill="#FF0000"></path></svg><span class="man-video-etq">Video</span>Ver el tutorial en YouTube</a></p><?php endif; ?>
<?php foreach ($g['tramos'] as $tramo): ?>
  <?php if ($tramo['titulo'] !== ''): ?><h2 class="man-tramo"><?= e($tramo['titulo']) ?></h2><?php endif; ?>
  <ol class="man-pasos">
    <?php foreach ($tramo['pasos'] as $p): ?>
    <li><p><?= e($p['texto']) ?></p><?= Markdown::figura('', 'captura:pasos/' . $p['clave']) /* <figure> ya escapado; vacío si no hay captura */ ?></li>
    <?php endforeach; ?>
  </ol>
<?php endforeach; ?>

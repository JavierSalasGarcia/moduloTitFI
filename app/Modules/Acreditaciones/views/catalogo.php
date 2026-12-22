<?php
/** @var array $filas @var int $anio */
require __DIR__ . '/_estilos.php';
?>
<p class="acr-intro">Una ficha por cada criterio del organismo acreditador: qué pide, qué información de entrada se necesita y quién la entrega, qué hace cada participante y qué se entrega en cada corte. Cada ficha trae un código para postularse a la comisión; cerrada la postulación, el mismo código muestra a los integrantes y a las comisiones relacionadas. Comisiones de febrero de <?= (int) $anio ?> a enero de <?= (int) $anio + 1 ?>.</p>
<div class="acr-rejilla">
<?php foreach ($filas as $x): ?>
  <?php if ($x['hay']): ?>
  <a class="acr-tarjeta" href="<?= e(url('acreditaciones/catalogo/' . $x['programa']['id'] . '/' . $x['perfil']['clave'])) ?>" target="_blank" rel="noopener"><strong><?= e($x['programa']['nombre']) ?></strong><small><?= e($x['perfil']['siglas']) ?> · Catálogo en PDF</small></a>
  <?php else: ?>
  <div class="acr-tarjeta"><strong><?= e($x['programa']['nombre']) ?></strong><small><?= e($x['perfil']['siglas']) ?> · Catálogo en preparación</small></div>
  <?php endif; ?>
<?php endforeach; ?>
</div>

<?php
/** @var array<string,array<string,array>> $grupos */
$firmado = true;
?>
<p style="margin:0 0 10px"><a href="<?= e(url('oficios/subdireccion')) ?>">← Oficios</a></p>
<?php if (!$grupos): ?>
<section class="card"><p class="texto-suave" style="margin:0">No falta entregar ningún documento.</p></section>
<?php else: ?>
<section class="card">
  <p style="margin:0">A estas personas no les ha llegado su documento firmado porque falta su correo. Escríbelo y Traza FI se lo envía con un enlace personal para descargarlo, sin que necesiten cuenta. O descarga el PDF, mándalo por otro medio y márcalo como entregado.</p>
</section>
<?php foreach ($grupos as $acta => $personas): ?>
<section class="card">
  <h2 style="margin:0 0 10px;font-size:16px"><?= e((string) $acta) ?></h2>
  <?php include __DIR__ . '/_sin_correo.php'; ?>
</section>
<?php endforeach; endif; ?>

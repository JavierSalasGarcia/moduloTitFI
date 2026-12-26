<?php
/** @var array<string,string> $pdfs categoría por clave de PDF @var array<string,string> $ver */
?>
<style>
.man-pdfs-tarjeta { max-width: 600px; padding: 10px 20px; }
.man-pdfs { list-style: none; margin: 0; padding: 0; }
.man-pdfs li { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid var(--gris-200, #e5e7eb); }
.man-pdfs li:last-child { border-bottom: 0; }
.man-pdfs .btn { flex: 0 0 auto; width: 44px; height: 44px; padding: 0; display: grid; place-items: center; }
</style>
<?php if ($pdfs): ?>
<section class="card man-pdfs-tarjeta">
  <ul class="man-pdfs">
    <?php foreach ($pdfs as $clave => $nombre): ?>
    <li><strong><?= e($nombre) ?></strong><a class="btn" href="<?= e(url('manual/pdf/' . $clave) . '?v=' . ($ver[$clave] ?? '')) ?>" download="manual-traza-fi-<?= e($clave) ?>.pdf" rel="noopener" aria-label="Descargar el manual: <?= e($nombre) ?>" title="Descargar"><?= icono('descargar', 20) ?></a></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php else: ?>
<p>El manual estará disponible pronto.</p>
<?php endif; ?>

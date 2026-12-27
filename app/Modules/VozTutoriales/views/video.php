<?php
$hechos = count(array_filter($estados, static fn(string $x): bool => $x === 'grabado'));
?>
<p><a class="btn btn-primario vt-regresar" href="<?= e(url('herramientas/voz-tutoriales')) ?>">← Regresar</a></p>
<div class="vt-avance tarjeta" id="vt-avance">
  <strong><span id="vt-hechos"><?= $hechos ?></span> de <?= count($video['parrafos']) ?> párrafos grabados</strong>
  <span class="texto-suave">Lee con calma y a tu ritmo; al presionar «Grabar» hay una cuenta de 3 segundos. Presiona «Detener» al terminar el párrafo.</span>
  <?php if (array_intersect_key($estudios, array_flip(array_column($video['parrafos'], 'clave')))): ?><span class="texto-suave">«Escuchar en estudio» reproduce la misma toma sin ruido, ecualizada y con más volumen. Tu grabación original no cambia.</span><?php endif; ?>
</div>
<?php include __DIR__ . '/_parrafos.php'; ?>
<p class="vt-nav">
  <?php if ($n > 0): ?><a class="btn" href="<?= e(url('herramientas/voz-tutoriales/video/' . ($n - 1))) ?>">← Video anterior</a><?php endif; ?>
  <?php if ($n < $total - 1): ?><a class="btn" href="<?= e(url('herramientas/voz-tutoriales/video/' . ($n + 1))) ?>">Video siguiente →</a><?php endif; ?>
</p>
<?php include __DIR__ . '/_grabadora.php'; ?>

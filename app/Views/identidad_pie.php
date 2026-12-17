<?php
/** Pie de identidad gráfica (filete con la flor rectora y marcas institucionales). Lo incluyen los layouts. */
$img = static fn(string $archivo): string => url('assets/img/identidad/' . $archivo);
?>
<footer class="identidad">
  <div class="identidad-filete" aria-hidden="true"></div>
  <ul class="identidad-marcas">
    <li><img class="marca-uaemex" src="<?= e($img('escudo-uaemex.png')) ?>" alt="Universidad Autónoma del Estado de México" width="283" height="180"></li>
    <li><img class="marca-fi" src="<?= e($img('escudo-fi.png')) ?>" alt="Facultad de Ingeniería" width="384" height="160"></li>
    <li><img class="marca-360" src="<?= e($img('fi360.png')) ?>" alt="FI 360: el cambio que se construye contigo" width="182" height="170"></li>
  </ul>
  <?php require __DIR__ . '/compartir.php'; ?>
</footer>

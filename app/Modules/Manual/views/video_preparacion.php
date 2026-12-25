<?php
/** @var string $clave @var bool $conSesion */
require __DIR__ . '/_estilos.php';
?>
<p class="man-intro">El video de este tutorial todavía no está publicado en YouTube. Este mismo enlace llevará directo al video en cuanto se suba, sin que haya que cambiar nada en la página ni en el PDF.</p>
<?php if (!empty($conSesion)): ?>
<p class="man-intro">Mientras tanto, puedes seguir la guía escrita, con la pantalla de cada paso:</p>
<p>
  <a class="btn" href="<?= e(url('manual/guia/' . rawurlencode($clave))) ?>">Ver la guía paso a paso</a>
  <a class="enlace" href="<?= e(url('manual')) ?>" style="margin-left:12px">Volver al manual de uso</a>
</p>
<?php else: ?>
<p class="man-intro">Para ver la guía escrita paso a paso, <a class="enlace" href="<?= e(url('')) ?>">entra a Traza FI</a>.</p>
<?php endif; ?>

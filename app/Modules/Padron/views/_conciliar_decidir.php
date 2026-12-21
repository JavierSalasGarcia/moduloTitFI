<?php
/** Botones de _conciliar.php: siempre dicen qué correo se conserva y cuál se deshabilita. @var array<string,mixed> $a @var string $ocultos */
?>
  <?php if (!empty($a['mismo'])):
      foreach ($a['conservar'] ? [$a['conservar']] : ['propia', 'otra'] as $k):
          $queda = $a[$k]; $baja = $a[$k === 'propia' ? 'otra' : 'propia']; ?>
    <?php if ($baja['registros']): ?>
    <p class="val-no" style="margin:0;flex:1 1 100%">No se puede deshabilitar <?= e($baja['email']) ?> todavía: tiene trámites o solicitudes, que hay que pasar antes a <?= e($queda['email']) ?>.</p>
    <?php else: ?>
    <form method="post" action="<?= url('padron/validar/alumno') ?>" data-confirm="Se conserva <?= e($queda['email']) ?>, con los datos de SICDE. Se deshabilita <?= e($baja['email']) ?>, que ya no podrá entrar. ¿Continuar?">
      <?= $ocultos ?><button class="btn val-boton<?= in_array($a['recomendada'], ['unificar', 'unificar_otra'], true) ? ' btn-primario' : '' ?>" type="submit" name="decision" value="<?= $k === 'propia' ? 'unificar' : 'unificar_otra' ?>">Conservar <?= e($queda['email']) ?><br>y deshabilitar <?= e($baja['email']) ?></button></form>
    <?php endif; endforeach; ?>
  <?php else: ?>
    <form method="post" action="<?= url('padron/validar/alumno') ?>" data-confirm="¿Pasar el número <?= e($numero) ?> a <?= e($a['propia']['email']) ?>? La cuenta de <?= e($a['otra']['email']) ?> se queda sin número validado.">
      <?= $ocultos ?><button class="btn val-boton" type="submit" name="decision" value="pasar">Pasar el número a <?= e($a['propia']['email']) ?></button></form>
  <?php endif; ?>

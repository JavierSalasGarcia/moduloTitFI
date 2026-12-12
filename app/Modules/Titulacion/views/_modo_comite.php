<?php
/**
 * Cómo se eligen los revisores de una licenciatura (se decide solo: sorteo si el comité tiene integrantes fijos, a mano si no).
 * Variables: $carreraClave, $modoInfo ['modo' => 'automatico'|'manual', 'grupo' => número de integrantes fijos].
 */
?>
<p class="texto-secundario" style="font-size:13px;margin:12px 0 0">
  <strong>Cómo se eligen los revisores de protocolos:</strong>
  <?php if ($modoInfo['modo'] === 'automatico'): ?>
    <strong>al azar</strong> entre los <?= (int) $modoInfo['grupo'] ?> integrante(s) fijo(s) del comité (sorteo equitativo que el responsable aprueba o ajusta; si ya no queda nadie disponible, completa a mano).
  <?php else: ?>
    <strong>a mano</strong>: el comité no tiene integrantes fijos de dónde escoger, así que el responsable elige a cada revisor con el buscador de personas.
  <?php endif; ?>
  Cambia solo: en cuanto haya integrantes fijos, se sortea; si se retiran todos, vuelve a ser a mano.
</p>

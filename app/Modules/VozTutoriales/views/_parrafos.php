<?php
/** Párrafos de un video listos para grabar. Recibe $video, $estados y, opcionales, $solo (índices que se muestran) y $estudios (clave => versión de estudio). */
$etiquetas = ['grabado' => 'Grabado', 'falta' => 'Falta', 'cambio' => 'El texto cambió: vuelve a grabarlo'];
?>
<ol class="vt-parrafos">
<?php foreach ($video['parrafos'] as $i => $p):
    if (isset($solo) && !in_array($i, $solo, true)) { continue; }
    $e = $estados[$i]; ?>
  <li class="tarjeta vt-p vt-<?= e($e) ?>" data-clave="<?= e($p['clave']) ?>" id="v<?= e($video['numero']) ?>-p<?= $i + 1 ?>">
    <div class="vt-cab">
      <span class="vt-n">Párrafo <?= $i + 1 ?><?= $p['tipo'] !== '' ? ' · ' . e($p['tipo']) : '' ?></span>
      <span class="vt-estado" data-estado><?= e($etiquetas[$e]) ?></span>
    </div>
    <p class="vt-texto"><?= e($p['texto']) ?></p>
    <div class="vt-acciones">
      <button type="button" class="btn vt-grabar" data-grabar><?= $e === 'grabado' ? 'Volver a grabar' : '● Grabar' ?></button>
      <button type="button" class="btn vt-escuchar" data-escuchar<?= $e === 'grabado' ? '' : ' hidden' ?>>▶ Escuchar</button>
      <button type="button" class="btn vt-estudio" data-estudio<?= $e === 'grabado' && isset($estudios[$p['clave']]) ? '' : ' hidden' ?>>▶ Escuchar en estudio</button>
      <span class="vt-nivel" hidden><span></span></span>
      <span class="vt-msg" aria-live="polite"></span>
    </div>
  </li>
<?php endforeach; ?>
</ol>

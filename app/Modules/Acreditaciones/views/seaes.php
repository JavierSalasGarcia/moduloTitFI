<?php
/** @var array $perfiles */
use App\Modules\Acreditaciones\Perfiles;
require __DIR__ . '/_estilos.php';
?>
<p class="acr-intro">El SEAES (Sistema de Evaluación y Acreditación de la Educación Superior) pide que siete criterios transversales estén presentes en toda evaluación. Los tres organismos ya relacionan sus marcos con esos criterios; esta tabla muestra con qué elementos de cada marco se atiende cada uno.</p>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th>Criterio del SEAES</th><?php foreach ($perfiles as $p): ?><th><?= e($p['siglas']) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
  <?php foreach (Perfiles::SEAES as $s => $nombre): ?>
    <tr>
      <td><strong><?= e($nombre) ?></strong></td>
      <?php foreach ($perfiles as $k => $p): ?>
      <td><?php foreach ($p['estructura'] as $c) { foreach ($c['hijos'] as $h) { if (in_array($s, $h['seaes'], true)) { ?><a class="acr-chip" href="<?= e(url('acreditaciones/marcos/' . $k)) ?>" title="<?= e($h['nombre']) ?>"><?= e($h['num']) ?></a><?php } } } ?></td>
      <?php endforeach; ?>
    </tr>
  <?php endforeach; ?>
  <tr>
    <td><strong>Sin criterio transversal</strong></td>
    <?php foreach ($perfiles as $p): $r = Perfiles::resumen($p); ?><td><?= (int) $r['sin'] ?> de <?= (int) $r['total'] ?></td><?php endforeach; ?>
  </tr>
  </tbody>
</table></div>
<p class="acr-intro">Los elementos sin criterio transversal también se evalúan; solo significa que el organismo no los relaciona con el SEAES. En el CACEI ocurre con soporte institucional y mejora continua, así que la evidencia de mejora se sostiene por sí misma.</p>

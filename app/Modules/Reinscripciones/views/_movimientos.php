<?php
/** @var array $s Solicitud completa (altas, bajas). Tabla de solo lectura con el dictamen de cada movimiento. */
$dict = ['pendiente' => '', 'procede' => '<span style="color:#15803d">Procede</span>', 'no_procede' => '<span style="color:#b91c1c">No procede</span>'];
?>
<?php foreach (['altas' => $s['tipo'] === 'baja_temporal' ? null : 'Altas', 'bajas' => $s['tipo'] === 'baja_temporal' ? 'Unidades de aprendizaje de la baja temporal' : 'Bajas'] as $k => $titulo): if ($titulo === null) continue; ?>
  <h3 style="margin:12px 0 6px;font-size:16px"><?= e($titulo) ?></h3>
  <?php if (!$s[$k]): ?><p class="texto-suave" style="margin:0">Ninguna.</p><?php else: ?>
  <table class="rei-tabla"><thead><tr><th>Clave</th><th>Unidad de aprendizaje</th><th>Grupo</th><th>Dictamen</th></tr></thead><tbody>
  <?php foreach ($s[$k] as $m): ?>
    <tr><td><?= e($m['clave']) ?></td><td><?= e($m['nombre']) ?></td><td><?= e($m['grupo']) ?></td>
      <td><?= $dict[$m['dictamen']] ?? '' ?><?= $m['nota'] !== '' ? '<br><small class="texto-suave">' . e($m['nota']) . '</small>' : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
<?php endforeach; ?>

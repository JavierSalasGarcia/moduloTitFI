<?php
/** Avance de los envíos de notificaciones push de los últimos 14 días. Espera: $lotes, $umbral. */
$fecha = static fn(?string $f): string => $f ? date('d/m/Y H:i', (int) strtotime($f)) : '—';
?>
<h1>Envíos de notificaciones</h1>
<p class="texto-secundario">Las notificaciones push de avisos, eventos y fechas de reinscripción se mandan en segundo plano, así que la página responde de inmediato al publicar.
  Si un envío llega a más de <?= (int) $umbral ?> personas, se manda por grupos según la inicial del apellido, con unos minutos entre grupos.
  Lo que falle por un problema temporal se reintenta hasta 5 veces. Recarga la página para ver el avance.</p>
<?php if (!$lotes): ?>
  <p>No hay envíos en los últimos 14 días.</p>
<?php else: ?>
<div class="tabla-contenedor"><table class="tabla" data-no-tools>
  <thead><tr><th>Notificación</th><th>Creado</th><th>Personas</th><th>Enviadas</th><th>Por enviar</th><th>Fallidas</th><th>Siguiente grupo</th></tr></thead>
  <tbody>
  <?php foreach ($lotes as $l): $total = max(1, (int) $l['total']); $hechos = (int) $l['enviados'] + (int) $l['fallidos'] + (int) $l['descartados']; ?>
    <tr>
      <td><?= e((string) $l['titulo']) ?><?= (int) $l['grupos'] > 1 ? '<br><small class="texto-secundario">Escalonado en ' . (int) $l['grupos'] . ' grupos por apellido</small>' : '' ?>
        <br><progress max="<?= $total ?>" value="<?= $hechos ?>" style="width:100%;max-width:220px" aria-label="Avance"></progress> <small><?= (int) round(100 * $hechos / $total) ?> %</small></td>
      <td><?= e($fecha($l['creado'])) ?></td>
      <td><?= (int) $l['personas'] ?> <small class="texto-secundario">(<?= (int) $l['total'] ?> dispositivos)</small></td>
      <td><?= (int) $l['enviados'] ?></td>
      <td><?= (int) $l['pendientes'] ?></td>
      <td><?= (int) $l['fallidos'] ?><?= (int) $l['descartados'] ? '<br><small class="texto-secundario">' . (int) $l['descartados'] . ' dados de baja por el navegador</small>' : '' ?></td>
      <td><?= (int) $l['pendientes'] ? e($fecha($l['siguiente'])) : 'Terminado' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

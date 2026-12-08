<?php /** Revisión y envío de convocatorias en lote. Variables: $reuniones, $filtradas. */ ?>
<div class="barra-acciones"><a class="btn btn-mini" href="<?= url('reuniones') ?>">← Reuniones</a> <a class="btn btn-mini" href="<?= url('reuniones/nueva') ?>">+ Crear más reuniones</a></div>
<div class="card" style="padding:24px;">
  <h2 style="margin-top:0;"><?= $filtradas ? 'Reuniones creadas' : 'Borradores por convocar' ?></h2>
  <?php if (!$reuniones): ?>
    <p class="ux-empty">No hay reuniones por convocar.</p>
  <?php else: ?>
    <p class="texto-secundario">Revisa y envía las convocatorias de una vez. Cada persona recibe <b>un solo correo</b> con todas sus reuniones, y el presidente recibe el aviso de que preside. Abre una reunión para ajustar sus horarios antes de enviar.</p>
    <form method="post" action="<?= url('reuniones/lote/convocar') ?>">
      <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
      <div class="tabla-contenedor"><table class="tabla">
        <thead><tr><th><input type="checkbox" id="lote-todas" checked aria-label="Marcar todas"></th><th>Reunión</th><th>Presidente</th><th>Periodo</th><th>Personas</th><th>Horas</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($reuniones as $r): $pendiente = in_array($r['estado'], ['borrador', 'precargada'], true); ?>
          <tr<?= $pendiente ? '' : ' class="reunion-inactiva"' ?>>
            <td><?php if ($pendiente): ?><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" checked aria-label="Convocar <?= e($r['asunto']) ?>"><?php endif; ?></td>
            <td><a href="<?= url('reuniones/' . (int) $r['id']) ?>"><strong><?= e($r['asunto']) ?></strong></a><br><small class="texto-secundario">ID <?= (int) $r['id'] ?></small></td>
            <td><?= e($r['presidente'] ?? '—') ?></td>
            <td><?= e($r['rango_inicio']) ?> a <?= e($r['rango_fin']) ?></td>
            <td><?= (int) $r['participantes'] ?></td><td><?= (int) $r['franjas'] ?></td>
            <td><span class="chip"><?= e(\App\Core\InterfaceUi::status($r['estado'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p><button class="btn btn-primario" type="submit" onclick="return confirm('¿Enviar las convocatorias de las reuniones marcadas?');">Enviar convocatorias seleccionadas</button></p>
    </form>
    <script>document.getElementById('lote-todas').addEventListener('change', e => document.querySelectorAll('input[name="ids[]"]').forEach(c => c.checked = e.target.checked));</script>
  <?php endif; ?>
</div>

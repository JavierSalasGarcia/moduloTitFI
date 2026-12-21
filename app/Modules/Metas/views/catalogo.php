<?php
use App\Modules\Metas\Services\Comisiones;
use App\Modules\Metas\Services\Fichas;
use App\Modules\Metas\Services\Puestos;
?>
<p><a href="<?= e(url('metas')) ?>">← Metas del Plan de Desarrollo</a></p>

<section class="tarjeta">
  <p style="margin-top:0">Cada ficha es una tarea del Plan de Desarrollo que puede atender durante <?= Fichas::ANIO ?> una comisión de hasta tres profesores:
    qué se hace, su vigencia, la evidencia y lo que se pide cada trimestre. Escanea el QR de la ficha (o ábrela aquí) para proponerte; la coordinación responsable
    elige a los integrantes y les envía la invitación. Cada catálogo de carrera y el de Posgrado incluyen también tareas de otras áreas relacionadas.</p>
  <table class="mt-tabla" style="width:100%;border-collapse:collapse;font-size:14px">
    <tbody>
    <?php foreach ($areas as $p => $n): ?>
      <tr style="border-bottom:1px solid #e3e8e3"><td style="padding:8px 4px"><strong><?= e(Fichas::nombreCatalogo($p)) ?></strong></td>
        <td style="padding:8px 4px;white-space:nowrap"><?= (int) $n ?> ficha<?= $n === 1 ? '' : 's' ?></td>
        <td style="padding:8px 4px;text-align:right"><a class="btn" href="<?= e(url('metas/catalogo/' . $p)) ?>" target="_blank" rel="noopener">PDF</a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php if ($mias): ?>
<section class="tarjeta" style="margin-top:16px">
  <h2 style="margin-top:0">Mis comisiones</h2>
  <?php foreach ($mias as $c): ?>
    <p><a href="<?= e(url('metas/proponer/' . (int) $c['entrega_id'])) ?>"><strong><?= e((string) $c['metas']) ?></strong></a> (<?= (int) $c['anio'] ?>):
      <?= e(mb_strimwidth((string) $c['actividad'], 0, 140, '…')) ?> · <?= e($c['mi_estado'] === 'invitado' ? 'invitación por responder' : (Comisiones::ESTADOS[$c['estado']] ?? '')) ?></p>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($comisiones): ?>
<section class="tarjeta" style="margin-top:16px">
  <h2 style="margin-top:0">Comisiones formadas (<?= count($comisiones) ?>)</h2>
  <?php foreach ($comisiones as $c): ?>
    <div style="padding:6px 0;border-bottom:1px dashed #eef1ee"><a href="<?= e(url('metas/tarea/' . (int) $c['entrega_id'])) ?>"><strong><?= e((string) $c['metas']) ?></strong></a>
      · <?= e(Puestos::nombre($c['puesto'])) ?> · <?= (int) $c['anio'] ?> · <?= e(Comisiones::ESTADOS[$c['estado']] ?? '') ?><br>
      <small class="texto-suave"><?= e(implode(', ', array_map(static fn($m) => $m['nombre'] . ($m['estado'] !== 'aceptado' ? ' (' . $m['estado'] . ')' : ''), $c['miembros']))) ?: 'Sin integrantes' ?></small></div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

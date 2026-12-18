<?php
/** Banner fijo con la fecha de reinscripción del alumno (Reinscripciones\Services\Citas::banner, docs/REINSCRIPCIONES.md). No se puede ocultar. */
$cita = \App\Modules\Reinscripciones\Services\Citas::banner();
if ($cita === null) return;
?>
<?php if ($cita['estado'] === 'validada'): ?>
<div class="cuenta-franja reins-banner" role="status">
  <span><strong>Fecha de reinscripción <?= e($cita['periodo']) ?></strong> de <strong><?= e($cita['cuenta']) ?> · <?= e($cita['nombre']) ?></strong><?= $cita['plan'] !== '' ? ' (' . e($cita['plan']) . ')' : '' ?>:
    <strong class="reins-valor<?= $cita['fecha'] ? ' lista' : '' ?>"><?= $cita['fecha'] ? e(\App\Modules\Reinscripciones\Services\Citas::texto((string) $cita['fecha'])) : 'Pendiente' ?></strong></span>
  <?php if (!$cita['fecha']): ?><span>Te avisaremos aquí la fecha y la hora.</span><?php endif; ?>
  <a class="btn btn-mini" href="<?= url('reinscripciones/datos') ?>"><?= $cita['abierta'] ? 'Revisión de datos en curso' : '¿Tus datos no son correctos?' ?></a>
</div>
<?php elseif ($cita['estado'] === 'en_revision'): ?>
<div class="cuenta-franja cuenta-plazo reins-banner" role="status">
  <span><strong>Fecha de reinscripción <?= e($cita['periodo']) ?></strong> de <strong><?= e($cita['cuenta']) ?> · <?= e($cita['nombre']) ?></strong>: <strong class="reins-valor">Pendiente</strong></span>
  <span>Tu número de cuenta está en revisión. En cuanto se valide podrás conocer aquí tu fecha y hora.</span>
  <a class="btn btn-mini" href="<?= url('reinscripciones/datos') ?>"><?= $cita['abierta'] ? 'Revisión de datos en curso' : '¿Tus datos no son correctos?' ?></a>
</div>
<?php else: ?>
<div class="cuenta-franja reins-banner reins-urgente" role="alert">
  <span><strong>Fecha de reinscripción <?= e($cita['periodo']) ?></strong> de <strong><?= e($cita['nombre']) ?></strong>: <strong class="reins-valor">Pendiente</strong></span>
  <span>Sin tu número de cuenta validado no podrás saber la fecha y hora de tu reinscripción.</span>
  <a class="btn btn-mini reins-boton" href="<?= url('perfil') ?>#numero-cuenta">Urgente: valida tu número de cuenta</a>
</div>
<?php endif; ?>

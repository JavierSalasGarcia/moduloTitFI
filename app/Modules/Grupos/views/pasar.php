<?php /** @var array $grupos */
use App\Core\Auth; ?>
<p class="texto-suave">Elige el grupo y escanea el QR de cada alumno con tu celular. También puedes marcar la lista a mano.</p>
<?php if (!$grupos): ?><section class="card" style="padding:24px;text-align:center"><p>Todavía no tienes grupos.</p><a class="btn btn-primario" href="<?= url('acuerdos-evaluacion/nuevo') ?>">Agregar un grupo</a></section><?php endif; ?>
<div class="rejilla-deptos">
<?php foreach ($grupos as $g): ?>
  <section class="card" style="padding:16px;margin:0">
    <strong><?= e($g['materia']) ?></strong><p class="texto-suave" style="margin:4px 0 12px">Grupo <?= e($g['grupo'] . ' · ' . $g['periodo']) ?> · <?= (int) $g['aceptados'] ?> alumnos</p>
    <?php if ((int) $g['aceptados']): ?>
    <form method="post" action="<?= url('acuerdos-evaluacion/' . (int) $g['id'] . '/sesion') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px"><label>Fecha<input type="date" name="fecha" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label><label>Hora<input type="time" class="campo-hora" name="hora" required value="<?= date('H:00') ?>"></label></div>
      <button class="btn btn-primario btn-bloque">Pasar asistencia</button></form>
    <?php else: ?><a class="btn btn-bloque" href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>">Compartir el código</a><?php endif; ?>
    <?php if ((int) $g['sesiones']): ?><p style="margin:10px 0 0"><a href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>#asistencia">Ver las <?= (int) $g['sesiones'] ?> sesiones</a></p><?php endif; ?>
  </section>
<?php endforeach; ?>
</div>

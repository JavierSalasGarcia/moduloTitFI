<?php /** @var array $grupos @var array $ventana @var array $mia @var bool $administra */ ?>
<style>
.mg-lista{display:flex;flex-direction:column;gap:10px;max-width:760px;margin:0 0 18px;padding:0;list-style:none}
.mg-grupo{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 18px;border:1px solid var(--gris-100);border-radius:12px;background:#fff;text-decoration:none;color:inherit}
.mg-grupo:hover,.mg-grupo:focus-visible{border-color:var(--verde-700);box-shadow:0 2px 10px rgba(0,0,0,.06)}
.mg-grupo strong{display:block;font-size:17px;color:var(--verde-900)}.mg-flecha{font-size:22px;color:var(--verde-700);flex:none}
</style>
<?php if (!$grupos): ?>
  <section class="card" style="padding:24px;max-width:760px"><p style="margin-top:0">Todavía no tienes grupos en este semestre. Agrega el primero: lo eliges de la lista de grupos de la Facultad.</p><a class="btn btn-primario" href="<?= url('acuerdos-evaluacion/nuevo') ?>">Agregar grupo</a></section>
<?php else: ?>
  <p class="texto-suave">Elige un grupo para pasar asistencia y ver lo que falta de ese curso.</p>
  <ul class="mg-lista">
  <?php foreach ($grupos as $g): ?>
    <li><a class="mg-grupo" id="grupo-<?= (int) $g['id'] ?>" href="<?= url('herramientas/asistencias/' . (int) $g['id']) ?>">
      <span><strong><?= e($g['materia']) ?></strong><span class="texto-suave">Grupo <?= e($g['grupo']) ?> · <?= e($g['carrera']) ?> · <?= e($g['periodo']) ?></span></span>
      <span class="mg-flecha" aria-hidden="true">›</span></a></li>
  <?php endforeach; ?>
  </ul>
  <p><a class="btn" href="<?= url('acuerdos-evaluacion/nuevo') ?>">Agregar grupo</a></p>
<?php endif; ?>
<?php if ($ventana['abierta'] || $mia['enviado_en']): ?>
  <p class="texto-suave" id="disponibilidad" style="margin-top:26px">Próximo semestre (<?= e($ventana['periodo']) ?>): <a href="<?= url('clases/disponibilidad') ?>"><?= !$ventana['abierta'] ? 'ver la disponibilidad que envié' : ($mia['enviado_en'] ? 'cambiar mi disponibilidad' : 'llenar mi disponibilidad') ?></a><?= $ventana['abierta'] ? ', hasta el ' . e(date('d/m/Y', (int) strtotime($ventana['hasta']))) : '' ?>.</p>
<?php endif; ?>
<?php if ($administra): ?><p class="texto-suave"><a href="<?= url('acuerdos-evaluacion?ver=todos') ?>">Grupos de todos los profesores</a></p><?php endif; ?>

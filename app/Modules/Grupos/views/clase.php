<?php /** @var array $g @var array $pasos @var string $carrera */
use App\Core\Auth;
$id = (int) $g['id'];
$sigue = null;
foreach ($pasos as $k => $p) { if (!$p['hecho']) { $sigue = $k; break; } }
$hechos = count(array_filter($pasos, static fn(array $p): bool => $p['hecho'])); ?>
<style>
.rt{list-style:none;margin:0;padding:0;max-width:760px}
.rt-paso{position:relative;display:grid;grid-template-columns:40px 1fr;gap:14px;padding:0 0 22px}
.rt-paso:not(:last-child)::before{content:"";position:absolute;left:19px;top:40px;bottom:0;width:2px;background:var(--gris-100)}
.rt-paso.hecho:not(:last-child)::before{background:var(--verde-700)}
.rt-num{width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;border:2px solid var(--gris-100);background:#fff;color:var(--gris-600,#555)}
.rt-paso.hecho .rt-num{background:var(--verde-700);border-color:var(--verde-700);color:#fff}
.rt-paso.sigue .rt-num{border-color:var(--oro,#b08d2e);color:var(--verde-900);box-shadow:0 0 0 4px rgba(176,141,46,.18)}
.rt-caja{border:1px solid var(--gris-100);border-radius:12px;padding:14px 16px;background:#fff;display:flex;flex-direction:column;gap:10px}
.rt-paso.sigue .rt-caja{border-color:var(--oro,#b08d2e)}
.rt-caja h2{margin:0;font-size:17px;display:flex;gap:8px;flex-wrap:wrap;align-items:center}.rt-caja p{margin:0}
.rt-acc{display:flex;gap:8px;flex-wrap:wrap;align-items:end}.rt-acc label{margin:0}
</style>
<p class="texto-suave" style="margin-bottom:6px">Grupo <?= e($g['grupo']) ?> · <?= e($carrera) ?> · <?= e($g['periodo']) ?><?= (int) $g['profesor_id'] !== Auth::id() ? ' · ' . e($g['profesor']) : '' ?></p>
<p role="status"><strong><?= $hechos ?> de <?= count($pasos) ?> pasos listos.</strong> <?= $sigue === null ? 'No falta nada de este curso.' : 'Sigue: ' . e(mb_strtolower($pasos[$sigue]['titulo'])) . '.' ?></p>
<ol class="rt">
<?php $n = 0; foreach ($pasos as $k => $p): $n++; ?>
  <li class="rt-paso<?= $p['hecho'] ? ' hecho' : ($k === $sigue ? ' sigue' : '') ?>" id="paso-<?= e($k) ?>">
    <span class="rt-num" aria-hidden="true"><?= $p['hecho'] ? '✓' : $n ?></span>
    <div class="rt-caja">
      <h2><?= e($p['titulo']) ?> <span class="chip <?= $p['hecho'] ? 'estado-resuelto' : ($k === $sigue ? 'estado-pendiente' : 'estado-cerrado') ?>"><?= $p['hecho'] ? 'Listo' : 'Falta' ?></span></h2>
      <p class="texto-suave"><?= e($p['texto']) ?></p>
      <?php if ($k === 'asistencia' && $p['formulario']): ?>
        <form class="rt-acc" method="post" action="<?= url("acuerdos-evaluacion/$id/sesion") ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
          <label>Fecha<input type="date" name="fecha" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
          <label>Hora<input type="time" class="campo-hora" name="hora" required value="<?= date('H:00') ?>"></label>
          <button class="btn btn-primario">Pasar asistencia</button></form>
      <?php endif; ?>
      <?php if ($p['enlaces']): ?><div class="rt-acc"><?php foreach ($p['enlaces'] as $i => [$texto, $ruta]): ?><a class="btn<?= $i === 0 && !$p['hecho'] && !($k === 'asistencia' && $p['formulario']) ? ' btn-primario' : '' ?>" href="<?= url($ruta) ?>"><?= e($texto) ?></a><?php endforeach; ?></div><?php endif; ?>
      <?php if (!empty($p['aviso'])): ?><p><a href="<?= url($p['aviso'][1]) ?>"><span class="chip estado-pendiente">En riesgo</span> <?= e($p['aviso'][0]) ?></a></p><?php endif; ?>
    </div>
  </li>
<?php endforeach; ?>
</ol>
<?php $pierde = \App\Modules\Grupos\Services\Grupos::contenido((int) $g['id']);
$lista = array_filter([$pierde['alumnos'] ? $pierde['alumnos'] . ($pierde['alumnos'] === 1 ? ' alumno inscrito' : ' alumnos inscritos') : '', $pierde['sesiones'] ? $pierde['sesiones'] . ($pierde['sesiones'] === 1 ? ' sesión con su asistencia' : ' sesiones con sus asistencias') : '',
    $pierde['acuerdo'] ? 'el acuerdo de evaluación' : '', $pierde['evidencias'] ? 'las evidencias' : '', 'el horario, los parciales y sus fechas']); ?>
<details class="card" style="padding:14px 16px;margin-top:22px" id="borrar">
  <summary style="cursor:pointer;font-weight:600">Borrar este grupo</summary>
  <p class="flash flash-alerta" role="note" style="margin:12px 0"><strong>Se pierde todo lo que tiene el grupo y no se puede recuperar:</strong> <?= e(implode(', ', $lista)) ?>. Tus alumnos dejan de verlo en «Mis asistencias». Tu planeación de la asignatura se conserva para otros grupos.</p>
  <form method="post" action="<?= url("acuerdos-evaluacion/$id/borrar") ?>" onsubmit="return confirm(<?= e(json_js('¿Borrar el grupo «' . $g['materia'] . ', ' . $g['grupo'] . '» con todo lo que tiene? No se puede deshacer.')) ?>)"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <button class="btn btn-peligro">Borrar el grupo y todo lo que tiene</button></form>
</details>

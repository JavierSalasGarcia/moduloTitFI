<?php /** @var array $grupos @var array $ventana @var array $mia */
use App\Core\Auth;
use App\Modules\Grupos\Services\Clases;
use App\Modules\Grupos\Services\Evidencias; ?>
<style>
.mc-grupo{padding:20px;margin:0 0 18px}.mc-cab{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:baseline;margin-bottom:14px}.mc-cab h2{margin:0;font-size:19px}
.mc-pasos{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}
.mc-paso{border:1px solid var(--gris-100);border-radius:12px;padding:16px;display:flex;flex-direction:column;gap:10px;background:#fff}
.mc-paso h3{margin:0;font-size:16px;display:flex;align-items:center;gap:8px}.mc-num{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;background:var(--verde-700);color:#fff;font-size:14px;flex:none}
.mc-paso p{margin:0}.mc-paso>.btn,.mc-paso>form{margin-top:auto}.mc-hoy{background:var(--gris-bg);border-radius:8px;padding:8px 10px;font-size:13px}
</style>
<p class="texto-suave">Todo lo de cada grupo, en el orden en que lo usas: <strong>1.</strong> pasar asistencia, <strong>2.</strong> planeación didáctica, <strong>3.</strong> acuerdo de evaluación y <strong>4.</strong> evidencias del curso. Al final de la página está tu disponibilidad para el próximo semestre.</p>
<?php if (!$grupos): ?>
  <section class="card" style="padding:24px;text-align:center"><p>Todavía no tienes grupos en este semestre.</p><a class="btn btn-primario" href="<?= url('acuerdos-evaluacion/nuevo') ?>">Agregar mi primer grupo</a></section>
<?php endif; ?>
<?php foreach ($grupos as $g): $id = (int) $g['id']; $sem = $g['esta_semana']; $ev = $g['evidencias']; ?>
<section class="card mc-grupo" id="grupo-<?= $id ?>">
  <div class="mc-cab">
    <h2><?= e($g['materia']) ?> <span class="texto-suave" style="font-weight:400">· Grupo <?= e($g['grupo']) ?></span></h2>
    <span class="texto-suave"><?= e($g['periodo']) ?> · <a href="<?= url("acuerdos-evaluacion/$id") ?>#alumnos"><?= (int) $g['aceptados'] ?> alumnos y código del grupo</a><?= $g['horario'] ? ' · ' . e(Clases::horarioTexto($g['horario'])) : '' ?></span>
  </div>
  <div class="mc-pasos">
    <div class="mc-paso">
      <h3><span class="mc-num">1</span> Pasar asistencia</h3>
      <?php if ((int) $g['aceptados']): ?>
        <form method="post" action="<?= url("acuerdos-evaluacion/$id/sesion") ?>" style="display:flex;flex-direction:column;gap:10px"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px"><label style="margin:0">Fecha<input type="date" name="fecha" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label><label style="margin:0">Hora<input type="time" class="campo-hora" name="hora" required value="<?= date('H:00') ?>"></label></div>
          <button class="btn btn-primario btn-bloque">Pasar asistencia</button></form>
        <?php if ((int) $g['sesiones']): ?><p><a href="<?= url("acuerdos-evaluacion/$id") ?>#asistencia">Ver las <?= (int) $g['sesiones'] ?> sesiones anteriores</a></p><?php endif; ?>
        <?php if ((int) $g['riesgo']): ?><p><a href="<?= url("acuerdos-evaluacion/$id") ?>#riesgo"><span class="chip estado-pendiente">En riesgo</span> <?= (int) $g['riesgo'] === 1 ? '1 alumno' : (int) $g['riesgo'] . ' alumnos' ?> abajo de <?= (int) \App\Modules\Grupos\Services\Riesgo::MINIMO ?> % de asistencia</a></p><?php endif; ?>
      <?php else: ?>
        <p class="texto-suave">Primero tus alumnos se unen al grupo con tu código.</p>
        <a class="btn btn-bloque" href="<?= url("acuerdos-evaluacion/$id") ?>">Compartir el código del grupo</a>
      <?php endif; ?>
    </div>
    <div class="mc-paso">
      <h3><span class="mc-num">2</span> Planeación didáctica</h3>
      <?php if (!(int) ($g['asignatura_id'] ?? 0)): ?>
        <p class="texto-suave">Elige tu asignatura y aparecen los temas del programa de estudios, ya repartidos por semana.</p>
        <a class="btn btn-primario btn-bloque" href="<?= url("clases/$id/planeacion") ?>">Empezar mi planeación</a>
      <?php else: ?>
        <?php if ($sem): ?><div class="mc-hoy"><strong>Esta semana (<?= e($sem['fechas']) ?>):</strong>
          <?= e(implode('; ', array_filter(array_merge([$sem['examen'] ? Clases::EXAMENES[$sem['examen']] : ''], array_map(static fn(array $t): string => $t['clave'] . ' ' . $t['titulo'], $sem['temas'])))) ?: 'sin tema planeado') ?></div>
        <?php else: ?><p class="texto-suave">Qué tema toca cada semana y en qué fecha.</p><?php endif; ?>
        <?php if (!$g['horario']): ?><p class="texto-suave">Falta tu horario para calcular las fechas exactas.</p><?php endif; ?>
        <a class="btn btn-bloque" href="<?= url("clases/$id/planeacion") ?>">Ver temas y fechas</a>
      <?php endif; ?>
    </div>
    <div class="mc-paso">
      <h3><span class="mc-num">3</span> Acuerdo de evaluación</h3>
      <p class="texto-suave"><?= $g['acuerdo'] ? 'Ya está publicado para que lo firmen tus alumnos.' : 'Todavía no lo publicas: es lo que firman tus alumnos al inicio del curso.' ?><?= (int) $g['pendientes'] ? ' Hay ' . (int) $g['pendientes'] . ((int) $g['pendientes'] === 1 ? ' alumno' : ' alumnos') . ' por aceptar en el grupo.' : '' ?></p>
      <a class="btn btn-bloque<?= $g['acuerdo'] ? '' : ' btn-primario' ?>" href="<?= url("acuerdos-evaluacion/$id") ?>#acuerdo"><?= $g['acuerdo'] ? 'Ver acuerdo y alumnos' : 'Hacer el acuerdo' ?></a>
    </div>
    <div class="mc-paso">
      <h3><span class="mc-num">4</span> Evidencias del curso</h3>
      <p class="texto-suave"><?= Evidencias::entregadas($ev) ? 'Ya registraste evidencias. Puedes actualizarlas.' : 'El «folder bolsa» que entregas en Servicios Escolares, pero en digital.' ?></p>
      <a class="btn btn-bloque" href="<?= url("clases/$id/evidencias") ?>"><?= Evidencias::entregadas($ev) ? 'Ver mis evidencias' : 'Subir evidencias' ?></a>
    </div>
  </div>
</section>
<?php endforeach; ?>
<?php if ($grupos): ?><p><a class="btn" href="<?= url('acuerdos-evaluacion/nuevo') ?>">Agregar otro grupo</a><?php if (\App\Modules\Grupos\Services\Grupos::administra()): ?> <a class="btn" href="<?= url('acuerdos-evaluacion') ?>">Grupos de todos los profesores</a><?php endif; ?></p><?php endif; ?>

<section class="card mc-grupo" id="disponibilidad" style="margin-top:26px">
  <div class="mc-cab"><h2>Disponibilidad próximo semestre</h2><span class="texto-suave">Semestre <?= e($ventana['periodo']) ?></span></div>
  <?php if ($ventana['abierta']): ?>
    <p><?= $mia['enviado_en'] ? 'Ya enviaste tu disponibilidad (' . count($mia['asignaturas']) . ' asignaturas y ' . count($mia['bloques']) . ' horarios). Puedes cambiarla' : 'Dinos qué asignaturas puedes impartir y en qué horarios. Tienes' ?> hasta el <strong><?= e(date('d/m/Y', (int) strtotime($ventana['hasta']))) ?></strong>.</p>
    <a class="btn <?= $mia['enviado_en'] ? '' : 'btn-primario' ?>" href="<?= url('clases/disponibilidad') ?>"><?= $mia['enviado_en'] ? 'Cambiar mi disponibilidad' : 'Llenar mi disponibilidad' ?></a>
  <?php elseif ($mia['enviado_en']): ?>
    <p class="texto-suave" style="margin:0 0 10px">El periodo para registrarla ya cerró. Esto fue lo que enviaste.</p><a class="btn" href="<?= url('clases/disponibilidad') ?>">Ver lo que envié</a>
  <?php else: ?>
    <p class="texto-suave" style="margin:0">Por ahora no está abierto el registro. Cuando la Subdirección Académica lo abra, aquí aparecerá el botón para llenarlo.</p>
  <?php endif; ?>
</section>

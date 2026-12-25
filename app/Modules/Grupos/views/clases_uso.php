<?php /** @var string $periodo @var array $uso */
$estados = ['reciente' => ['estado-resuelto', 'Al día'], 'sin_actividad' => ['estado-pendiente', 'Sin sesiones en 14 días'], 'nunca' => ['estado-cerrado', 'No ha pasado lista']]; ?>
<p><a href="<?= url('clases/administracion?periodo=' . rawurlencode($periodo)) ?>#pase-de-lista">← Clases</a></p>
<p>Qué grupos de <?= e($periodo) ?> llevan su asistencia en Traza FI. <strong><?= (int) $uso['con_lista'] ?> de <?= (int) $uso['total'] ?></strong> han pasado lista al menos una vez y <strong><?= (int) $uso['recientes'] ?></strong> lo hicieron en los últimos 14 días. Un grupo sin sesiones puede llevar su lista por otro medio: aquí solo se ve lo registrado en la plataforma.</p>
<?php if (!$uso['grupos']): ?><section class="card" style="padding:20px"><p style="margin:0">Todavía no hay grupos cargados en este semestre.</p></section>
<?php else: ?>
<p><a class="btn btn-mini" href="<?= url('clases/administracion/uso?formato=csv&periodo=' . rawurlencode($periodo)) ?>"><?= icono('descargar') ?> Descargar en Excel (CSV)</a></p>
<div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Carrera</th><th>Asignatura</th><th>Grupo</th><th>Profesor</th><th>Alumnos</th><th>Sesiones</th><th>Última sesión</th><th>Estado</th></tr></thead><tbody>
<?php foreach ($uso['grupos'] as $g): [$clase, $texto] = $estados[$g['estado']]; ?><tr><td><?= e($g['programa']) ?></td><td><a href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>#asistencia"><?= e($g['materia']) ?></a></td><td><?= e($g['grupo']) ?></td><td><?= e($g['profesor']) ?></td>
  <td style="text-align:center"><?= (int) $g['alumnos'] ?></td><td style="text-align:center"><?= (int) $g['sesiones'] ?></td><td><?= $g['ultima'] ? e(date('d/m/Y', (int) strtotime((string) $g['ultima']))) : '<span class="texto-suave">—</span>' ?></td>
  <td><span class="chip <?= $clase ?>"><?= $texto ?></span></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

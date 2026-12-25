<?php /** @var string $periodo @var array $filas */
use App\Modules\Grupos\Services\Riesgo;
$min = (int) Riesgo::MINIMO; ?>
<p><a href="<?= url('clases/administracion?periodo=' . rawurlencode($periodo)) ?>">← Clases</a></p>
<p>Alumnos de <?= e($periodo) ?> con alguna señal de riesgo en una materia: menos de <?= $min ?> % de asistencia (con <?= Riesgo::MIN_SESIONES ?> sesiones o más) o un parcial anotado por ellos abajo de <?= (int) Riesgo::PARCIAL_MINIMO ?>. Arriba aparecen quienes reúnen las dos. Sirve para ofrecer apoyo de tutoría durante el semestre; los parciales no son la calificación oficial.</p>
<?php if (!$filas): ?><section class="card" style="padding:20px"><p style="margin:0">Por ahora ningún alumno tiene señales de riesgo en este semestre.</p></section>
<?php else: ?>
<p><a class="btn btn-mini" href="<?= url('clases/administracion/alerta?formato=csv&periodo=' . rawurlencode($periodo)) ?>"><?= icono('descargar') ?> Descargar en Excel (CSV)</a></p>
<div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Alumno</th><th>Carrera</th><th>Asignatura</th><th>Grupo</th><th>Profesor</th><th>Asistencia</th><th>Primer parcial</th><th>Segundo parcial</th><th>Señales</th></tr></thead><tbody>
<?php foreach ($filas as $c): ?><tr><td><?= e($c['alumno']) ?><br><span class="texto-suave"><?= e($c['email']) ?></span></td><td><?= e($c['programa']) ?></td><td><?= e($c['materia']) ?></td><td><?= e($c['grupo']) ?></td><td><?= e($c['profesor']) ?></td>
  <td style="text-align:center"><?= $c['porcentaje'] === null ? '<span class="texto-suave">—</span>' : ($c['baja_asistencia'] ? '<span class="chip estado-pendiente">' . e((string) $c['porcentaje']) . ' %</span>' : e((string) $c['porcentaje']) . ' %') ?><?= $c['sesiones'] ? '<br><span class="texto-suave">' . (int) $c['faltas'] . ' faltas de ' . (int) $c['sesiones'] . '</span>' : '' ?></td>
  <?php foreach (['parcial1', 'parcial2'] as $t): ?><td style="text-align:center"><?= $c[$t] === '' ? '<span class="texto-suave">—</span>' : ((float) $c[$t] < Riesgo::PARCIAL_MINIMO ? '<span class="chip estado-pendiente">' . e($c[$t]) . '</span>' : e($c[$t])) ?></td><?php endforeach; ?>
  <td><?= $c['baja_asistencia'] && $c['reprobado'] ? '<span class="chip estado-cerrado">Asistencia y parcial</span>' : ($c['baja_asistencia'] ? 'Asistencia' : 'Parcial') ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

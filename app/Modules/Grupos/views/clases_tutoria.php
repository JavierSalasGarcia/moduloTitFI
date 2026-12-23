<?php /** @var string $periodo @var array $filas */ ?>
<p><a href="<?= url('clases/administracion?periodo=' . rawurlencode($periodo)) ?>">← Clases</a></p>
<p>Lo que cada alumno anotó de sus parciales en <?= e($periodo) ?>, de la calificación más baja a la más alta, para ofrecer apoyo durante el semestre y no esperar al final. Es información que el alumno registra por su cuenta: no es la calificación oficial.</p>
<?php if (!$filas): ?><section class="card" style="padding:20px"><p style="margin:0">Todavía ningún alumno ha anotado sus parciales en este semestre.</p></section>
<?php else: ?>
<p><a class="btn btn-mini" href="<?= url('clases/administracion/tutoria?formato=csv&periodo=' . rawurlencode($periodo)) ?>"><?= icono('descargar') ?> Descargar en Excel (CSV)</a></p>
<div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Alumno</th><th>Carrera</th><th>Asignatura</th><th>Grupo</th><th>Profesor</th><th>Primer parcial</th><th>Segundo parcial</th></tr></thead><tbody>
<?php foreach ($filas as $c): ?><tr><td><?= e($c['alumno']) ?><br><span class="texto-suave"><?= e($c['email']) ?></span></td><td><?= e($c['programa']) ?></td><td><?= e($c['materia']) ?></td><td><?= e($c['grupo']) ?></td><td><?= e($c['profesor']) ?></td>
  <?php foreach (['parcial1', 'parcial2'] as $t): ?><td style="text-align:center"><?= $c[$t] === '' ? '<span class="texto-suave">—</span>' : ((float) $c[$t] < 6 ? '<span class="chip estado-pendiente">' . e($c[$t]) . '</span>' : e($c[$t])) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

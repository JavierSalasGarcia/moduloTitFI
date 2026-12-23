<?php /** @var array $g @var array $p @var string $clave @var string $resumen */
use App\Core\Auth;
use App\Modules\Grupos\Services\Asistencias;
use App\Modules\Grupos\Services\AsistenciaLote;
$lista = static function (string $t, array $l): void { ?>
<section class="card" style="padding:18px;margin-bottom:14px"><h3 style="margin:0 0 8px"><?= e($t) ?> (<?= count($l) ?>)</h3>
<ul style="columns:2 260px;margin:0;padding-left:18px"><?php foreach ($l as $a): ?><li><?= e($a['nombre']) ?><?= $a['minutos'] !== null ? ' · ' . (int) $a['minutos'] . ' min' : '' ?><?= $a['justificado'] ? ' (tiene justificante)' : '' ?></li><?php endforeach; ?></ul></section>
<?php }; ?>
<p><a href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>#asistencia">← <?= e($g['materia'] . ' · ' . $g['grupo']) ?></a></p>
<section class="card" style="padding:18px;margin-bottom:14px">
  <h3 style="margin-top:0"><?= e($g['materia'] . ', grupo ' . $g['grupo'] . ' (' . $g['periodo'] . ')') ?></h3>
  <p><strong><?= e(date('d/m/Y', (int) strtotime($p['fecha'])) . ', ' . substr($p['hora'], 0, 5)) ?> h</strong> · <?= $p['sesion'] ? 'Corrige la sesión ' . (int) $p['sesion'] : 'Sesión nueva' ?> · <?= e(AsistenciaLote::MODOS[$p['modo']]) ?></p>
  <?php if ($p['promedio'] !== null): ?><p>Tiempo promedio conectado: <?= e(Asistencias::tiempo($p['promedio'])) ?><?= $p['calculado'] ? ' (calculado con los participantes)' : '' ?>. Cuenta como presente desde <?= e(Asistencias::tiempo($p['minimo'])) ?>.</p><?php endif; ?>
  <?php foreach ($p['otras'] as $o): ?><p class="flash flash-alerta">Ese día ya hay una sesión a las <?= e(substr($o['hora'], 0, 5)) ?> h con <?= (int) $o['presentes'] ?> presentes (sesión <?= (int) $o['id'] ?>). Si es la misma clase, corrige esa en lugar de crear otra.</p><?php endforeach; ?>
  <p class="flash flash-alerta">Todavía no se guarda nada.<?= $p['dudas'] ? ' Falta aclarar a quién te refieres.' : ' Revisa y confirma.' ?></p>
  <?php foreach ($p['dudas'] as $d): ?><p><strong>«<?= e($d['dicho']) ?>»</strong>: <?= $d['opciones'] ? 'coincide con ' . count($d['opciones']) . ' alumnos del grupo. ¿Cuál es?' : 'no coincide con ningún alumno aceptado del grupo.' ?></p>
    <?php if ($d['opciones']): ?><ul><?php foreach ($d['opciones'] as $o): ?><li><?= e($o['nombre'] . ' · ' . $o['correo']) ?></li><?php endforeach; ?></ul><?php endif; ?><?php endforeach; ?>
  <?php if (!$p['dudas']): ?><form method="post" action="<?= url('acuerdos-evaluacion/' . (int) $g['id'] . '/asistencia/guardar') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="clave" value="<?= e($clave) ?>"><input type="hidden" name="resumen" value="<?= e($resumen) ?>">
    <button class="btn btn-primario">Guardar <?= count($p['presentes']) ?> asistencia<?= count($p['presentes']) === 1 ? '' : 's' ?></button></form><?php endif; ?>
</section>
<?php if (!$p['dudas']) {
    $lista('Presentes', $p['presentes']);
    $lista('Sin asistencia', $p['ausentes']);
}
if ($p['ajenos']): ?><section class="card" style="padding:18px"><h3 style="margin:0">No están en el grupo (<?= count($p['ajenos']) ?>)</h3><p class="texto-suave">Su correo no corresponde a un alumno aceptado. No se registran.</p>
<ul><?php foreach ($p['ajenos'] as $a): ?><li><?= e($a['nombre'] . ($a['correo'] !== '' ? ' · ' . $a['correo'] : '')) ?></li><?php endforeach; ?></ul></section><?php endif; ?>

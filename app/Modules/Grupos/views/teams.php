<?php /** @var array $g @var array $reporte @var array $cruce */
use App\Core\Auth;
use App\Modules\Grupos\Services\Asistencias;
$bloque = static function (string $t, string $ayuda, array $l, bool $tiempo = true): void { if (!$l) return; ?>
<section class="card" style="padding:18px;margin-bottom:14px"><h3 style="margin:0"><?= e($t) ?> (<?= count($l) ?>)</h3><p class="texto-suave" style="margin:4px 0 8px"><?= e($ayuda) ?></p>
<ul style="columns:2 260px;margin:0;padding-left:18px"><?php foreach ($l as $p): ?><li><?= e($p['nombre']) ?><?= !empty($p['correo']) ? ' <small class="texto-suave">' . e($p['correo']) . '</small>' : '' ?><?= $tiempo ? ' <span class="texto-suave">· ' . e(Asistencias::tiempo($p['segundos'])) . '</span>' : '' ?></li><?php endforeach; ?></ul></section>
<?php }; ?>
<p><a href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>#asistencia">← <?= e($g['materia'] . ' · ' . $g['grupo']) ?></a></p>
<section class="card" style="padding:18px;margin-bottom:14px">
  <h3 style="margin-top:0"><?= e($reporte['titulo'] ?: 'Reunión de Teams') ?></h3>
  <p>Tiempo promedio conectado: <strong><?= e(Asistencias::tiempo((int) $reporte['promedio'])) ?></strong><?= $reporte['calculado'] ? ' (calculado con los participantes)' : '' ?>. Se cuenta como presente desde <strong><?= e(Asistencias::tiempo((int) ceil($reporte['minimo']))) ?></strong>.</p>
  <p class="flash flash-alerta">Todavía no se guarda nada. Revisa y confirma.</p>
  <form method="post" action="<?= url('acuerdos-evaluacion/' . (int) $g['id'] . '/teams/guardar') ?>" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <label>Fecha de la sesión<input type="date" name="fecha" required max="<?= date('Y-m-d') ?>" value="<?= e((string) $reporte['fecha']) ?>"></label><label>Hora<input type="time" class="campo-hora" name="hora" required value="<?= e(substr((string) $reporte['hora'], 0, 5)) ?>"></label>
    <button class="btn btn-primario">Guardar <?= count($cruce['presentes']) ?> asistencia<?= count($cruce['presentes']) === 1 ? '' : 's' ?></button></form>
</section>
<?php
$bloque('Presentes', 'Se registran con asistencia.', $cruce['presentes']);
$bloque('Estuvieron menos de la mitad del promedio', 'Quedan con falta; puedes marcarlos después a mano.', $cruce['insuficientes']);
$bloque('No aparecen en el reporte', 'Alumnos del grupo que quedan con falta.', $cruce['ausentes'], false);
$bloque('No están en el grupo', 'Personas del reporte cuyo correo no corresponde a un alumno aceptado. No se registran; si son tus alumnos, pídeles que se unan con el código.', $cruce['ajenos']);

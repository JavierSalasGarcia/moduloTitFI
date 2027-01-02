<?php
/** @var ?array $semana Resultado de Traslapes::semana. Semana que quedaría, con los cruces marcados. Sirve al alumno, a quien revisa y como respuesta al cambiar un movimiento. */
use App\Modules\Reinscripciones\Services\Traslapes;
if (!$semana) {
    return;
}
$detienen = array_filter($semana['cruces'], static fn($c) => $c['detiene']);
$otrosCruces = array_filter($semana['cruces'], static fn($c) => !$c['detiene']);
$hayClases = (bool) array_filter($semana['dias']);
$fechas = array_filter([
    $semana['fecha_horario'] ? 'Horario inscrito según SICDE al ' . date('d/m/Y', strtotime($semana['fecha_horario'])) : '',
    $semana['fecha_grupos'] ? 'grupos al ' . date('d/m/Y', strtotime($semana['fecha_grupos'])) : '',
]);
?>
<style>
.sem-dias{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;margin:10px 0 0}
.sem-dia h4{margin:0 0 6px;font-size:14px}
.sem-clase{border:1px solid var(--gris-100,#dfe6e0);border-left:4px solid var(--gris-300,#9ca3af);border-radius:8px;padding:6px 8px;margin:0 0 6px;font-size:13px;line-height:1.35;overflow-wrap:anywhere}
.sem-clase b{display:block}.sem-clase small{display:block}
.sem-alta{border-left-color:var(--verde-700,#2C5234)}
.sem-c1{border-color:#d97706;border-left-color:#d97706}.sem-c2{border-color:#b91c1c;border-left-color:#b91c1c}
.sem-c1 em,.sem-c2 em{font-style:normal;font-weight:600}.sem-c1 em{color:#b45309}.sem-c2 em{color:#b91c1c}
#rei-semana[aria-busy=true]{opacity:.6}
@media(max-width:820px){.sem-dias{grid-template-columns:1fr}.sem-vacio{display:none}}
</style>
<h3 style="margin:0 0 4px;font-size:16px">Así quedaría la semana</h3>
<p class="texto-suave" style="margin:0;font-size:14px"><?= $fechas ? e(ucfirst(implode('; ', $fechas))) . '. ' : '' ?><?= $semana['maximo'] ? 'Traslape permitido: hasta ' . e(Traslapes::duracion($semana['maximo'])) . ' por cruce.' : 'No se permiten traslapes.' ?></p>
<div role="status" aria-live="polite">
<?php if ($detienen): ?>
  <div data-detiene style="border-left:4px solid #b91c1c;padding:6px 12px;margin:10px 0 0"><strong style="color:#b91c1c">Traslape no permitido</strong>
    <ul style="margin:4px 0 0;padding-left:18px"><?php foreach ($detienen as $c): ?><li><?= e(Traslapes::frase($c)) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($otrosCruces): ?>
  <div style="border-left:4px solid #d97706;padding:6px 12px;margin:10px 0 0"><strong style="color:#b45309">Se traslapan</strong>
    <ul style="margin:4px 0 0;padding-left:18px"><?php foreach ($otrosCruces as $c): ?><li><?= e(Traslapes::frase($c)) ?><?= $c['previo'] ? ' (ya estaban inscritas así)' : ($c['excede'] ? ' (con otra solicitud en borrador)' : '') ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($semana['avisos']): ?>
  <ul class="texto-suave" style="margin:10px 0 0;padding-left:18px"><?php foreach ($semana['avisos'] as $a): ?><li><?= e($a) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if (!$semana['cruces'] && $hayClases && !$semana['avisos']): ?><p style="margin:10px 0 0;color:#15803d"><strong>Sin traslapes.</strong></p><?php endif; ?>
</div>
<?php if ($hayClases): ?>
<div class="sem-dias">
<?php foreach ($semana['dias'] as $d => $clases): ?>
  <div class="sem-dia<?= $clases ? '' : ' sem-vacio' ?>"><h4><?= e(Traslapes::DIAS[$d]) ?></h4>
  <?php foreach ($clases as $c): ?>
    <div class="sem-clase<?= $c['origen'] === 'alta' ? ' sem-alta' : '' ?><?= $c['cruce'] ? ' sem-c' . $c['cruce'] : '' ?>"><b><?= e(Traslapes::hora($c['inicio']) . '–' . Traslapes::hora($c['fin'])) ?></b><?= e($c['clave'] . ' ' . $c['nombre']) ?>
      <small class="texto-suave">Grupo <?= e($c['grupo']) ?><?= $c['origen'] === 'alta' ? ' · alta' . ($c['propia'] ? '' : ($c['borrador'] ? ' en otro borrador' : ' en otra solicitud')) : '' ?></small><?= $c['cruce'] ? '<em>Se traslapa</em>' : '' ?></div>
  <?php endforeach; ?></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($semana['quitadas']): ?><p class="texto-suave" style="margin:10px 0 0;font-size:14px">Salen de la semana: <?= e(implode(', ', array_map(static fn($c) => $c['clave'] . ' ' . $c['nombre'] . ' (grupo ' . $c['grupo'] . ')', $semana['quitadas']))) ?>.</p><?php endif; ?>

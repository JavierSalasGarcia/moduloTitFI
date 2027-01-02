<?php
/** @var ?array $recomendacion Resultado de Recomendacion::para. @var bool $paraRevisor Sirve al alumno al capturar, a quien revisa y como respuesta al cambiar un movimiento. */
if (!$recomendacion) {
    return;
}
$q = $recomendacion;
$o = $q['optativas'];
$tu = $paraRevisor ? 'su' : 'tu';
$motivo = static fn(array $c): string => $c['reprobada'] ? 'Reprobada' : ($c['orden'] === 2 ? 'Atrasada' : 'Sigue en ' . $tu . ' trayectoria');
$item = static function (array $c, string $etiqueta) use ($paraRevisor): void { ?>
  <li class="rec-ua"><div><strong><?= e($c['clave']) ?></strong> <?= e($c['nombre']) ?>
    <small class="texto-suave"><?= e(implode(' · ', array_filter([$etiqueta, $c['ideal'] ? 'periodo ' . $c['ideal'] : '']))) ?></small>
    <?php if ($c['grupos']): ?><small class="texto-suave">Cabe en <?= $paraRevisor ? 'su' : 'tu' ?> semana: <?= e(implode('; ', array_slice($c['grupos'], 0, 3))) ?><?= count($c['grupos']) > 3 ? ' y ' . (count($c['grupos']) - 3) . ' más' : '' ?></small><?php endif; ?>
    <?php if ($c['nota'] !== ''): ?><small style="color:#b45309"><?= e($c['nota']) ?></small><?php endif; ?></div>
    <?php if (!$paraRevisor): ?><button class="btn btn-mini" type="button" data-sugerida="<?= e($c['clave']) ?>" aria-label="Agregar <?= e($c['nombre']) ?> a tus altas">Agregar</button><?php endif; ?></li>
<?php };
$avisos = array_filter([
    $q['seriacion'] ? '' : 'La seriación de ' . $tu . ' plan no está completa aquí: ' . ($paraRevisor ? 'revísala antes de decidir.' : 'revisa la seriación con tu Coordinación.'),
    !$q['grupos'] ? 'No se comprobó el horario: aún no están cargados los grupos del periodo.'
        : (!$q['horario'] ? ucfirst($tu) . ' horario inscrito no está cargado: solo se comparó con las altas.' : ''),
    $q['sin_dato'] ? ($q['sin_dato'] === 1 ? 'Una asignatura del plan no viene' : $q['sin_dato'] . ' asignaturas del plan no vienen') . ' en el historial y no se ' . ($q['sin_dato'] === 1 ? 'considera.' : 'consideran.') : '',
]);
?>
<style>
.rec-lista{list-style:none;margin:10px 0 0;padding:0}.rec-ua{display:flex;gap:10px;justify-content:space-between;align-items:flex-start;padding:8px 0;border-bottom:1px solid var(--gris-100,#eee)}
.rec-ua>div{min-width:0;overflow-wrap:anywhere}.rec-ua small{display:block}.rec-ua .btn{flex:none}#rei-sugeridas[aria-busy=true]{opacity:.6}
</style>
<h3 style="margin:0 0 4px;font-size:16px">Asignaturas sugeridas</h3>
<p class="texto-suave" style="margin:0;font-size:14px">Según <?= $tu ?> historial de SICDE al <?= e(date('d/m/Y', strtotime($q['fecha']))) ?>. <?= $paraRevisor ? 'Es solo una guía.' : 'Es solo una guía: puedes pedir otras.' ?></p>
<?php if ($avisos): ?><ul class="texto-suave" style="margin:8px 0 0;padding-left:18px"><?php foreach ($avisos as $a): ?><li><?= e($a) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($q['sugeridas']): ?>
<ul class="rec-lista"><?php foreach (array_slice($q['sugeridas'], 0, 8) as $c) { $item($c, $motivo($c)); } ?></ul>
<?php if ($resto = array_slice($q['sugeridas'], 8)): ?><details style="margin-top:10px"><summary>Ver <?= count($resto) ?> más</summary><ul class="rec-lista"><?php foreach ($resto as $c) { $item($c, $motivo($c)); } ?></ul></details><?php endif; ?>
<?php else: ?><p style="margin:10px 0 0">Por ahora no hay otra asignatura obligatoria por sugerir.</p><?php endif; ?>
<?php if ($q['despues']): ?>
<details style="margin-top:10px"><summary>Todavía no se <?= count($q['despues']) === 1 ? 'puede' : 'pueden' ?> llevar (<?= count($q['despues']) ?>)</summary>
  <ul style="margin:6px 0 0;padding-left:18px"><?php foreach ($q['despues'] as $c): ?><li><strong><?= e($c['clave']) ?></strong> <?= e($c['nombre']) ?> <small class="texto-suave"><?= e($motivo($c) . '. ' . $c['impide']) ?>.</small></li><?php endforeach; ?></ul></details>
<?php endif; ?>
<?php if ($q['en_curso']): ?><p class="texto-suave" style="margin:10px 0 0;font-size:14px">En curso, sin resultado en esa fecha: <?= e(implode(', ', $q['en_curso'])) ?>.</p><?php endif; ?>
<?php if ($o): ?>
<h4 style="margin:14px 0 4px;font-size:14px">Optativas</h4>
<p class="texto-suave" style="margin:0;font-size:14px"><?= (int) $o['acreditadas'] ?> <?= $o['acreditadas'] === 1 ? 'acreditada' : 'acreditadas' ?><?= $o['en_curso'] ? ' y ' . (int) $o['en_curso'] . ' en curso' : '' ?>.<?= $o['faltan'] === null ? '' : ($o['faltan'] ? ' Por cubrir: ' . (int) $o['faltan'] . '.' : ' Con eso se completan las que pide el plan.') ?></p>
<?php if ($o['lista']): ?><details style="margin-top:6px"><summary>Optativas que <?= $paraRevisor ? 'puede' : 'puedes' ?> llevar (<?= count($o['lista']) ?>)</summary><ul class="rec-lista"><?php foreach ($o['lista'] as $c) { $item($c, $c['reprobada'] ? 'Reprobada' : ''); } ?></ul></details><?php endif; ?>
<?php endif; ?>

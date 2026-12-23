<?php
/** @var string $periodo @var array $carreras */
use App\Modules\Acreditaciones\{Perfiles, Seguimiento};
require __DIR__ . '/../../Metas/views/_tablero_estilos.php';
$actual = Seguimiento::periodo();
$opciones = array_values(array_unique([$actual, Seguimiento::anterior($actual), Seguimiento::anterior(Seguimiento::anterior($actual)), $periodo]));
$vencido = Seguimiento::vencido($periodo);
$nombres = ['verde' => 'validados', 'azul' => 'por validar', 'ambar' => 'en plazo', 'rojo' => 'vencidos u observados', 'gris' => 'sin responsable'];
$con = array_filter($carreras, static fn(array $c): bool => (bool) $c['perfiles']);
$sin = array_filter($carreras, static fn(array $c): bool => !$c['perfiles']);
?>
<style>.tb-azul{--c:#2563eb}.tb-ambar{--c:var(--a)}</style>
<div class="tb">
<nav class="tb-nav" aria-label="Periodo"><span>Periodo:</span>
  <?php foreach ($opciones as $o): ?><a class="btn<?= $o === $periodo ? ' btn-primario' : '' ?>" href="<?= e(url('acreditaciones/tablero?periodo=' . $o)) ?>"<?= $o === $periodo ? ' aria-current="page"' : '' ?>><?= e($o) ?></a><?php endforeach; ?>
  <a class="btn" href="<?= e(url('metas/tablero')) ?>">Plan de Desarrollo</a>
</nav>
<p class="tb-intro">Corte de <?= e(Seguimiento::nombrePeriodo($periodo)) ?>; <?= $vencido ? 'venció' : 'vence' ?> el <?= e(date('d/m/Y', strtotime(Seguimiento::vence($periodo)))) ?>. El avance son los criterios con el corte validado.
  <?= $vencido ? 'Verde, 90 % o más; amarillo, de 70 a 89 %; rojo, menos de 70 %.' : 'El semáforo se aplica cuando vence el corte.' ?></p>
<?php if ($con): ?>
<div class="tb-ejes">
  <?php foreach ($con as $c): ?>
  <section class="tb-panel">
    <h2 style="font-size:17px"><?= e($c['programa']['nombre']) ?></h2>
    <?php if ($c['vence'] !== ''): ?><p class="tb-dato" style="margin:0 0 6px">Acreditación vigente hasta <?= e(Perfiles::mes($c['vence'])) ?></p><?php endif; ?>
    <?php foreach ($c['perfiles'] as $f): $t = []; foreach ($nombres as $k => $n) { if ($f['colores'][$k]) { $t[] = $f['colores'][$k] . ' ' . $n; } } ?>
    <a class="tb-fila" href="<?= e(url('acreditaciones/programa/' . $c['programa']['id'] . '?perfil=' . $f['perfil']['clave'] . '&periodo=' . $periodo)) ?>">
      <span class="tb-cab"><strong><?= e($f['perfil']['siglas']) ?><?= $f['preparacion'] ? ' (en preparación)' : '' ?></strong><span class="tb-pct tb-<?= $f['color'] ?>"><i></i><?= $f['pct'] ?> %<?= $vencido ? '' : ' · en plazo' ?></span></span>
      <?= $reparto($f['colores']) ?>
      <small><?= $f['criterios'] ?> criterios: <?= e(implode(', ', $t)) ?></small><br>
      <small><?= $f['responsable'] ?> con responsable (<?= $f['pct_responsable'] ?> %) · <?= $f['validadas'] ?> de <?= $f['evidencias'] ?> evidencias validadas</small>
    </a>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($sin): ?><p class="tb-dato" style="margin-top:14px">Sin organismo asignado: <?= e(implode(', ', array_map(static fn(array $c): string => $c['programa']['nombre'], $sin))) ?>.<?= Perfiles::puedeAsignar() ? ' Se asigna en «Carreras y organismos».' : '' ?></p><?php endif; ?>
</div>

<?php
use App\Modules\Planes\Planes;
include __DIR__ . '/_estilos.php';
$grupos = [];
foreach ($asignaturas as $a) {
    // Los planes flexibles anteriores agrupan por área (periodo 0) en lugar de semestre.
    $grupos[$a['optativa'] ? 'Optativas' . ($a['linea'] ? ': ' . $a['linea'] : '') : ((int) $a['periodo'] === 0 ? ($a['linea'] ?: 'Asignaturas') : 'Semestre ' . (int) $a['periodo'])][] = $a;
}
?>
<?php if ($planes): /* el alumno solo ve su plan: sin selector */ ?>
<nav class="pln-selector" aria-label="Carrera">
  <?php foreach ($planes as $p): ?>
    <a href="<?= url('planes/' . strtolower($p['siglas'])) ?>" title="<?= e($p['nombre']) ?>"<?= (int) $p['programa_id'] === (int) $plan['programa_id'] ? ' aria-current="page"' : '' ?>><?= e($p['siglas']) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if (count($deCarrera) > 1): ?>
  <nav class="pln-selector pln-planes" aria-label="Plan de estudios">
    <?php foreach ($deCarrera as $c): ?>
      <a href="<?= url('planes/' . strtolower($plan['siglas'])) . ((int) $c['vigente'] === 1 ? '' : '?plan=' . (int) $c['anio']) ?>"<?= (int) $c['id'] === (int) $plan['id'] ? ' aria-current="page"' : '' ?>><?= e(Planes::etiqueta($c)) ?></a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>
<?php if ($planes && !(int) $plan['vigente']): ?>
  <p class="pln-aviso">Plan anterior: sus programas se conservan como consulta y no corresponden al plan vigente.</p>
<?php endif; ?>
<p class="pln-plan">
  <span><?= (int) $plan['vigente'] ? 'Plan ' . (int) $plan['anio'] : e(Planes::etiqueta(['nombre' => $plan['nombre_plan']] + $plan)) ?><?= $plan['creditos'] ? ' · ' . (int) $plan['creditos'] . ' créditos' : '' ?></span>
  <?php foreach ($documentos as $d): ?>
    <a class="pln-pdf" href="<?= url('planes/archivo/' . (int) $d['id']) . '?v=' . (int) $d['bytes'] ?>" target="_blank" rel="noopener" title="PDF · <?= (int) $d['paginas'] ?> páginas · <?= e(Planes::tamano((int) $d['bytes'])) ?>"><?= Planes::icono($d['tipo'], 16) ?><?= e($d['titulo']) ?> <small>PDF</small></a>
  <?php endforeach; ?>
</p>
<?php include __DIR__ . '/_buscador.php'; ?>
<div id="pln-contenido" class="pln-rejilla" data-plan="<?= (int) $plan['id'] ?>" data-vigente="<?= (int) $deCarrera[0]['id'] ?>">
  <?php foreach ($grupos as $nombre => $lista): ?>
    <details class="pln-periodo">
      <summary><span><?= e($nombre) ?></span><small><?= count($lista) ?> asignaturas</small></summary>
      <?php foreach ($lista as $a): ?>
        <div class="pln-fila">
          <div><span class="pln-nombre"><?= e($a['nombre']) ?></span><?php if ($a['optativa'] && (int) $a['periodo'] > 0): ?> <small>· Sem. <?= (int) $a['periodo'] ?></small><?php endif; ?></div>
          <?php include __DIR__ . '/_docs.php'; ?>
        </div>
      <?php endforeach; ?>
    </details>
  <?php endforeach; ?>
</div>

<?php
use App\Modules\Planes\Planes;
include __DIR__ . '/_estilos.php';
$grupos = [];
foreach ($asignaturas as $a) {
    $grupos[$a['optativa'] ? 'Optativas' . ($a['linea'] ? ': ' . $a['linea'] : '') : 'Semestre ' . (int) $a['periodo']][] = $a;
}
?>
<nav class="pln-selector" aria-label="Carrera">
  <?php foreach ($planes as $p): ?>
    <a href="<?= url('planes/' . strtolower($p['siglas'])) ?>" title="<?= e($p['nombre']) ?>"<?= (int) $p['id'] === (int) $plan['id'] ? ' aria-current="page"' : '' ?>><?= e($p['siglas']) ?></a>
  <?php endforeach; ?>
</nav>
<p class="pln-plan">
  <span>Plan <?= (int) $plan['anio'] ?><?= $plan['creditos'] ? ' · ' . (int) $plan['creditos'] . ' créditos' : '' ?></span>
  <?php foreach ($documentos as $d): ?>
    <a class="pln-pdf" href="<?= url('planes/archivo/' . (int) $d['id']) ?>" target="_blank" rel="noopener" title="PDF · <?= (int) $d['paginas'] ?> páginas · <?= e(Planes::tamano((int) $d['bytes'])) ?>"><?= Planes::icono($d['tipo'], 16) ?><?= e($d['titulo']) ?> <small>PDF</small></a>
  <?php endforeach; ?>
</p>
<?php include __DIR__ . '/_buscador.php'; ?>
<div id="pln-contenido" class="pln-rejilla" data-plan="<?= (int) $plan['id'] ?>">
  <?php foreach ($grupos as $nombre => $lista): ?>
    <details class="pln-periodo">
      <summary><span><?= e($nombre) ?></span><small><?= count($lista) ?> asignaturas</small></summary>
      <?php foreach ($lista as $a): ?>
        <div class="pln-fila">
          <div><span class="pln-nombre"><?= e($a['nombre']) ?></span><?php if ($a['optativa']): ?> <small>· Sem. <?= (int) $a['periodo'] ?></small><?php endif; ?></div>
          <?php include __DIR__ . '/_docs.php'; ?>
        </div>
      <?php endforeach; ?>
    </details>
  <?php endforeach; ?>
</div>

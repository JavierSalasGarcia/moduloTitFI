<?php
use App\Modules\Planes\Planes;
include __DIR__ . '/_estilos.php';
$grupos = [];
foreach ($asignaturas as $a) {
    $grupos[$a['optativa'] ? 'Optativas' . ($a['linea'] ? ': ' . $a['linea'] : '') : 'Semestre ' . (int) $a['periodo']][] = $a;
}
?>
<p class="pln-plan">
  <span>Plan <?= (int) $plan['anio'] ?><?= $plan['creditos'] ? ' · ' . (int) $plan['creditos'] . ' créditos' : '' ?></span>
  <?php foreach ($documentos as $d): ?>
    <a class="pln-pdf" href="<?= url('planes/archivo/' . (int) $d['id']) ?>" target="_blank" rel="noopener" title="PDF · <?= (int) $d['paginas'] ?> páginas · <?= e(Planes::tamano((int) $d['bytes'])) ?>"><?= Planes::icono($d['tipo'], 16) ?><?= e($d['titulo']) ?> <small>PDF</small></a>
  <?php endforeach; ?>
  <a href="<?= url('planes') ?>">Ver todas las carreras</a>
</p>
<?php include __DIR__ . '/_buscador.php'; ?>
<div id="pln-contenido" class="pln-rejilla">
  <?php foreach ($grupos as $nombre => $lista): ?>
    <section class="pln-periodo">
      <h2><?= e($nombre) ?></h2>
      <?php foreach ($lista as $a): ?>
        <div class="pln-fila">
          <div><?= e($a['nombre']) ?><?php if ($a['optativa']): ?> <small>· Sem. <?= (int) $a['periodo'] ?></small><?php endif; ?></div>
          <?php include __DIR__ . '/_docs.php'; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</div>

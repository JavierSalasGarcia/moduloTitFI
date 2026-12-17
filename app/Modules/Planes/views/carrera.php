<?php
use App\Modules\Planes\Planes;
include __DIR__ . '/_estilos.php';
$grupos = [];
foreach ($asignaturas as $a) {
    $grupos[$a['optativa'] ? 'Optativas' . ($a['linea'] ? ': ' . $a['linea'] : '') : 'Semestre ' . (int) $a['periodo']][] = $a;
}
?>
<p class="texto-secundario">Plan <?= (int) $plan['anio'] ?><?= $plan['creditos'] ? ' · ' . (int) $plan['creditos'] . ' créditos' : '' ?> · <a href="<?= url('planes') ?>">Ver todas las carreras</a></p>
<?php if ($documentos): ?>
<div class="pln-plan">
  <?php foreach ($documentos as $d): ?>
    <a href="<?= url('planes/archivo/' . (int) $d['id']) ?>" target="_blank" rel="noopener">
      <?= Planes::icono($d['tipo'], 24) ?>
      <span><b><?= e($d['titulo']) ?></b><small>PDF · <?= (int) $d['paginas'] ?> páginas · <?= e(Planes::tamano((int) $d['bytes'])) ?></small></span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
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

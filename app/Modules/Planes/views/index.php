<?php include __DIR__ . '/_estilos.php'; ?>
<?php if (!$planes): ?>
  <div class="ux-empty">Aún no hay planes de estudio publicados.</div>
<?php else: ?>
<?php include __DIR__ . '/_buscador.php'; ?>
<div id="pln-contenido">
  <p class="texto-secundario">O elige una carrera para ver su plan curricular y los documentos de cada asignatura.</p>
  <div class="pln-carreras">
    <?php foreach ($planes as $p): ?>
      <a class="pln-carrera" href="<?= url('planes/' . strtolower($p['siglas'])) ?>">
        <b><?= e($p['nombre']) ?></b>
        <span><?= (int) $p['programa_id'] === $mia ? 'Tu carrera · ' : '' ?>Plan <?= (int) $p['anio'] ?><?= $p['creditos'] ? ' · ' . (int) $p['creditos'] . ' créditos' : '' ?></span>
        <span><?= (int) $p['asignaturas'] ?> asignaturas · <?= (int) $p['documentos'] ?> documentos</span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

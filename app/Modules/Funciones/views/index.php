<section class="tarjeta">
  <header class="tarjeta-cabecera columna-movil">
    <div>
      <h2><?= e($depto['nombre']) ?></h2>
      <small class="texto-suave"><?= e($depto['area']) ?> · <?= e($depto['origen_mo']) ?></small>
    </div>
    <form method="get" action="<?= url('funciones') ?>" class="buscador">
      <?= icono('buscar', 16) ?>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Filtrar funciones...">
    </form>
  </header>

  <?php if (!$funciones): ?>
    <div class="ux-empty"><?php if ($q !== ''): ?>No encontramos funciones para «<?= e($q) ?>». <a href="<?= url('funciones') ?>">Quitar filtro</a><?php else: ?>Tu área aún no tiene funciones asignadas. <a href="<?= url('directorio') ?>">Consultar otras áreas</a><?php endif; ?></div>
  <?php else: ?>
    <ol class="lista-funciones">
      <?php foreach ($funciones as $f): ?>
        <li>
          <span class="num-funcion"><?= (int) $f['numero'] ?></span>
          <p><?= e($f['descripcion']) ?></p>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
</section>

<?php $romanos = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI']; $pilarActual = 0; ?>
<section class="tarjeta" style="margin-top:16px" id="plan-desarrollo">
  <header class="tarjeta-cabecera columna-movil">
    <div>
      <h2><?= $planTodo ? 'Plan de Desarrollo: pilares y proyectos' : 'Proyectos del Plan de Desarrollo que atiende tu área' ?></h2>
      <small class="texto-suave">Anexo 1, «Pilares y proyectos para la transformación universitaria»</small>
    </div>
    <a class="btn btn-mini" href="<?= e(url('funciones') . ($planTodo ? '' : '?plan=todo') . '#plan-desarrollo') ?>"><?= $planTodo ? 'Ver solo los de mi área' : 'Ver todos los proyectos' ?></a>
  </header>
  <?php if (!$plan): ?>
    <div class="ux-empty">Tu área no tiene proyectos del Plan de Desarrollo asignados.</div>
  <?php endif; ?>
  <?php foreach ($plan as $pr): ?>
    <?php if ($pr['pilar'] !== $pilarActual): $pilarActual = $pr['pilar']; ?>
      <h3 style="margin:18px 0 6px">Pilar <?= e($romanos[$pr['pilar']] ?? (string) $pr['pilar']) ?>. <?= e($pr['pilar_nombre']) ?></h3>
    <?php endif; ?>
    <details style="border:1px solid #dfe6df;border-radius:8px;padding:8px 12px;margin:6px 0;background:#fff">
      <summary style="cursor:pointer"><strong><?= (int) $pr['id'] ?>. <?= e($pr['nombre']) ?></strong></summary>
      <?php if ($planTodo): ?>
        <?php if (!$pr['responsables']): ?><p class="texto-suave" style="margin:8px 0">Sin área asignada.</p><?php endif; ?>
        <ul style="margin:8px 0 8px 18px">
          <?php foreach ($pr['responsables'] as $r): ?>
            <li><strong><?= e($r['quien']) ?></strong>: <?= $r['sustento'] !== '' ? 'funciones ' . e($r['sustento']) : '<em>hueco: el manual no le da una función clara</em>' ?></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <?php foreach ($pr['sustentos'] as $sus): ?>
          <p style="margin:8px 0;padding:6px 10px;border-radius:6px;background:<?= $sus !== '' ? '#eef4ef' : '#fdf3e2' ?>">
            <?= $sus !== '' ? 'Sustento en el manual: funciones ' . e($sus) : 'Hueco: el manual no da a tu área una función clara para este proyecto.' ?></p>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php foreach ($pr['apartados'] as $ap): ?>
        <?php if ($ap['nombre'] !== ''): ?><p style="margin:10px 0 4px"><strong><?= e($ap['nombre']) ?></strong></p><?php endif; ?>
        <?php if ($ap['lineas']): ?>
          <ul style="margin:0 0 6px 18px"><?php foreach ($ap['lineas'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
      <?php endforeach; ?>
    </details>
  <?php endforeach; ?>
</section>

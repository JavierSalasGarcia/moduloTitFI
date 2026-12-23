<?php /** @var array $grupos @var bool $todos @var bool $administra @var array $periodos @var string $periodo @var string $q */ ?>
<div class="barra-acciones">
  <p class="texto-suave">Tus grupos, el acuerdo de evaluación de cada uno y la asistencia. Los alumnos se unen con el código del grupo.</p>
  <span style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if ($administra): ?><a class="btn" href="<?= url('acuerdos-evaluacion/cargar') ?>"><?= icono('subir') ?> Cargar grupos</a><?php endif; ?>
    <a class="btn btn-primario" href="<?= url('acuerdos-evaluacion/nuevo') ?>"><?= icono('mas') ?> Agregar grupo</a>
  </span>
</div>
<?php if ($administra): ?>
<nav class="pestanas" style="margin-bottom:14px" aria-label="Qué grupos ver">
  <a class="pestana<?= $todos ? '' : ' activa' ?>" href="<?= url('acuerdos-evaluacion') ?>">Mis grupos</a>
  <a class="pestana<?= $todos ? ' activa' : '' ?>" href="<?= url('acuerdos-evaluacion?ver=todos') ?>">Todos los grupos</a>
</nav>
<?php endif; ?>
<form method="get" class="filtros" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:14px">
  <?php if ($todos): ?><input type="hidden" name="ver" value="todos">
    <label style="flex:1;min-width:200px">Buscar<input type="search" name="q" value="<?= e($q) ?>" maxlength="80" placeholder="Profesor, materia, grupo o programa"></label><?php endif; ?>
  <label>Semestre<select name="periodo" onchange="this.form.submit()"><option value="">Todos</option><?php foreach ($periodos as $p): ?><option<?= $p === $periodo ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></label>
  <?php if ($todos): ?><button class="btn">Buscar</button><?php endif; ?>
</form>
<?php if (!$grupos): ?>
  <section class="card" style="padding:26px;text-align:center"><p style="margin:0 0 6px"><strong>No hay grupos<?= $periodo || $q ? ' con ese filtro' : ' todavía' ?>.</strong></p>
    <p class="texto-suave" style="margin:0">Agrega un grupo y comparte su código o su QR con tus alumnos.</p></section>
<?php else: ?>
<div class="rejilla-deptos">
  <?php foreach ($grupos as $g): ?>
  <a class="card tarjeta-depto" style="padding:16px<?= $g['activo'] ? '' : ';opacity:.65' ?>" href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>">
    <strong><?= e($g['materia']) ?></strong>
    <span class="texto-suave"><?= e($g['programa'] . ' · Grupo ' . $g['grupo'] . ' · ' . $g['periodo']) ?><?= $g['activo'] ? '' : ' · Archivado' ?></span>
    <?php if ($todos): ?><span class="texto-suave"><?= e($g['profesor']) ?></span><?php endif; ?>
    <span style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px">
      <span class="chip"><?= (int) $g['aceptados'] ?> alumno<?= (int) $g['aceptados'] === 1 ? '' : 's' ?></span>
      <?php if ((int) $g['pendientes']): ?><span class="chip estado-pendiente"><?= (int) $g['pendientes'] ?> por aceptar</span><?php endif; ?>
      <span class="chip <?= $g['acuerdo'] ? 'estado-resuelto' : '' ?>"><?= $g['acuerdo'] ? 'Con acuerdo' : 'Sin acuerdo' ?></span>
    </span>
  </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

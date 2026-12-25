<?php /** @var array $errores @var string $periodo @var string $sugerido @var array $programas @var array $periodos @var array $resumen @var array $grupos */
use App\Core\Auth;
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">'; ?>
<p><a href="<?= url('clases/administracion') ?>">← Clases</a></p>
<p>De este catálogo elige cada profesor su grupo en «Mis grupos»; no puede escribirlo a mano. <?= $resumen ? 'Hay ' . e(implode(', ', array_map(static fn(string $p, int $n): string => $n . ' en ' . $p, array_keys($resumen), $resumen))) . '.' : 'Todavía está vacío.' ?></p>
<?php if ($errores): ?><section class="flash flash-error" role="alert"><p style="margin:0 0 6px">Corrige estos renglones:</p><ul style="margin:0;padding-left:18px;font-weight:400"><?php foreach ($errores as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
<section class="card" style="padding:20px;max-width:820px;margin-bottom:18px">
  <h2 style="margin-top:0;font-size:18px">Cargar con un archivo</h2>
  <p>Un renglón por grupo, con las columnas <strong>periodo, programa, clave, materia, grupo</strong>. Los que ya estaban no se duplican. <a class="btn btn-mini" href="<?= url('clases/administracion/catalogo/plantilla') ?>"><?= icono('descargar') ?> Descargar plantilla CSV</a></p>
  <form method="post" enctype="multipart/form-data" action="<?= url('clases/administracion/catalogo') ?>" class="formulario"><?= $csrf ?>
    <label>Archivo CSV o Excel<input type="file" name="archivo" data-max-mb="2" accept=".csv,.xlsx" required></label>
    <div class="acciones-formulario"><button class="btn btn-primario">Cargar grupos al catálogo</button></div></form>
</section>
<section class="card" style="padding:20px;max-width:820px;margin-bottom:18px">
  <h2 style="margin-top:0;font-size:18px">Agregar un solo grupo</h2>
  <form method="post" action="<?= url('clases/administracion/catalogo/grupo') ?>" class="formulario"><?= $csrf ?>
    <div class="rejilla-2col">
      <label>Semestre<select name="periodo" required><?php foreach ($periodos as $p): ?><option<?= $p === $sugerido ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></label>
      <label>Programa<select name="programa" required><option value="">Elige…</option><?php foreach ($programas as $s => $p): ?><option value="<?= e($s) ?>"><?= e($p['nombre'] . ' (' . $s . ')') ?></option><?php endforeach; ?></select></label>
      <label>Asignatura<input type="text" name="materia" required maxlength="160"></label>
      <label>Grupo<input type="text" name="grupo" required maxlength="20" placeholder="CO-01"></label>
      <label>Clave de la asignatura <small class="texto-suave">(opcional)</small><input type="text" name="clave" maxlength="20"></label>
    </div>
    <div class="acciones-formulario"><button class="btn">Agregar al catálogo</button></div></form>
</section>
<form method="get" action="<?= url('clases/administracion/catalogo') ?>" style="margin-bottom:10px;display:flex;gap:8px;align-items:end;flex-wrap:wrap"><label style="max-width:240px;margin:0">Ver el semestre<select name="periodo"><?php foreach ($periodos as $p): ?><option<?= $p === $periodo ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></label><button class="btn">Ver</button></form>
<?php if (!$grupos): ?><p class="texto-suave">No hay grupos de <?= e($periodo) ?> en el catálogo.</p>
<?php else: ?><div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Grupo</th><th>Asignatura</th><th>Programa</th><th>Clave</th></tr></thead><tbody>
<?php foreach ($grupos as $c): ?><tr><td><?= e($c['grupo']) ?></td><td><?= e($c['materia']) ?></td><td><?= e($c['carrera']) ?></td><td><?= e($c['clave']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>

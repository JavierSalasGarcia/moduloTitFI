<?php
use App\Core\Auth;

$base = 'titulacion/libros';
$enlace = static fn(array $extra): string => url($base . '?' . http_build_query($extra + ['programa' => $programa, 'ver' => $filtro, 'q' => $q]));
?>
<p class="aviso-libros"><?php include __DIR__ . '/_consejo.php'; ?>
  La Biblioteca registra tu donación y te entrega un documento en papel: escanéalo y súbelo a tu trámite.</p>

<?php foreach ($misDonaciones as $d): ?>
  <p class="aviso-libros ok">La Biblioteca registró tu donación de «<?= e($d['titulo']) ?>» el <?= e(fecha_corta($d['fecha'])) ?>. El registro no caduca: te sirve para cuando te titules u obtengas el grado.</p>
<?php endforeach; ?>

<section class="tarjeta">
  <div class="tarjeta-cuerpo">
    <form method="get" action="<?= url($base) ?>" class="formulario filtros-libros">
      <label>Licenciatura o posgrado
        <select name="programa" data-sin-filtro onchange="this.form.submit()">
          <?php foreach ($programas as $id => $p): ?><option value="<?= (int) $id ?>"<?= $id === $programa ? ' selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?>
        </select></label>
      <label>Mostrar
        <select name="ver" data-sin-filtro onchange="this.form.submit()">
          <?php foreach (['faltan' => 'Los que aún se pueden donar', 'sin' => 'Solo los que la biblioteca no tiene', 'todos' => 'Toda la lista'] as $k => $v): ?><option value="<?= $k ?>"<?= $k === $filtro ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></label>
      <label>Buscar<input type="search" name="q" value="<?= e($q) ?>" placeholder="Título, autor, ISBN o materia" maxlength="80"></label>
      <button class="btn btn-primario" type="submit">Buscar</button>
      <?php if ($biblioteca): ?><a class="btn" href="<?= url($base . '/donaciones') ?>">Donaciones registradas</a><?php endif; ?>
    </form>
    <p class="texto-secundario" aria-live="polite"><?= (int) $lista['total'] ?> <?= (int) $lista['total'] === 1 ? 'libro' : 'libros' ?><?= $biblioteca ? ' · Para registrar una donación, abre el libro.' : '' ?></p>
  </div>
  <div class="tabla-contenedor">
    <table class="tabla" data-no-tools>
      <thead><tr><th>Libro</th><th>En la biblioteca</th><th>Requeridos</th><th>Donados</th><th>Faltan</th></tr></thead>
      <tbody>
      <?php foreach ($lista['filas'] as $l): $donados = (int) $l['donados']; $faltan = max(0, (int) $l['requeridos'] - $donados); ?>
        <tr>
          <td>
            <?php if ($biblioteca || $edita): ?><a href="<?= url($base . '/' . (int) $l['id']) ?>"><strong><?= e($l['titulo']) ?></strong></a><?php else: ?><strong><?= e($l['titulo']) ?></strong><?php endif; ?>
            <?php if (!$l['activo']): ?> <span class="chip">Retirado</span><?php endif; ?>
            <?php if ($l['importacion']): ?> <span class="chip">De importación</span><?php endif; ?>
            <br><span class="texto-secundario"><?= e(implode(' · ', array_filter([$l['autor'], $l['editorial'], $l['edicion'] !== '' ? 'ed. ' . $l['edicion'] : '', (string) $l['anio'], $l['isbn'] !== '' ? 'ISBN ' . $l['isbn'] : '']))) ?></span>
            <?php if ($l['unidades'] !== ''): ?><br><span class="texto-secundario"><?= e($l['unidades']) ?></span><?php endif; ?>
          </td>
          <td><?= (int) $l['existencia'] + $donados ?></td>
          <td><?= (int) $l['requeridos'] ?></td>
          <td><?= $donados ?></td>
          <td><strong><?= $faltan ?></strong></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$lista['filas']): ?>
        <tr><td colspan="5">No hay libros que mostrar<?= $q === '' ? ' en esta lista todavía' : ' con esa búsqueda' ?>.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($lista['paginas'] > 1): ?>
    <nav class="tarjeta-cuerpo" aria-label="Páginas de la lista">
      <?php if ($lista['pagina'] > 1): ?><a class="btn btn-mini" href="<?= $enlace(['p' => $lista['pagina'] - 1]) ?>">← Anterior</a><?php endif; ?>
      <span class="texto-secundario">Página <?= (int) $lista['pagina'] ?> de <?= (int) $lista['paginas'] ?></span>
      <?php if ($lista['pagina'] < $lista['paginas']): ?><a class="btn btn-mini" href="<?= $enlace(['p' => $lista['pagina'] + 1]) ?>">Siguiente →</a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>

<?php if ($edita): ?>
<section class="tarjeta" style="margin-top:20px">
  <div class="tarjeta-cuerpo">
    <details>
      <summary><strong>Agregar un libro a la lista de <?= e($programas[$programa]['nombre']) ?></strong></summary>
      <form method="post" action="<?= url($base) ?>" class="formulario" data-draft>
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="programa" value="<?= (int) $programa ?>">
        <?php $l = []; include __DIR__ . '/_campos.php'; ?>
        <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Agregar libro</button></div>
      </form>
    </details>
  </div>
</section>
<?php endif; ?>
<style>
.aviso-libros{background:var(--oro-050);border-left:4px solid var(--oro);padding:10px 12px;border-radius:4px;margin:0 0 14px}
.aviso-libros.ok{background:#F0FDF4;border-left-color:var(--ok)}
.filtros-libros{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
</style>

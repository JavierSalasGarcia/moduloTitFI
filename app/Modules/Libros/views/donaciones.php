<?php $base = 'titulacion/libros'; ?>
<p><a href="<?= url($base) ?>">← Libros para donación</a></p>
<section class="tarjeta">
  <div class="tarjeta-cuerpo">
    <form method="get" action="<?= url($base . '/donaciones') ?>" class="formulario">
      <label>Licenciatura o posgrado
        <select name="programa" data-sin-filtro onchange="this.form.submit()">
          <option value="0">Todos</option>
          <?php foreach ($programas as $id => $p): ?><option value="<?= (int) $id ?>"<?= $id === $programa ? ' selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?>
        </select></label>
    </form>
  </div>
  <div class="tabla-contenedor">
    <table class="tabla">
      <thead><tr><th>Fecha</th><th>Quién donó</th><th>Número de cuenta</th><th>Libro</th><th>Programa</th><th>Estado</th></tr></thead>
      <tbody>
      <?php foreach ($donaciones as $d): ?>
        <tr>
          <td><?= e(fecha_corta($d['fecha'])) ?></td>
          <td><?= e($d['nombre_registrado'] !== '' ? $d['nombre_registrado'] : $d['nombre']) ?><br><span class="texto-secundario"><?= e($d['email']) ?></span></td>
          <td><?= $d['cuenta'] !== '' ? e($d['cuenta']) : '—' ?></td>
          <td><a href="<?= url($base . '/' . (int) $d['titulo_id']) ?>"><?= e($d['titulo']) ?></a></td>
          <td title="<?= e($d['programa']) ?>"><?= e($d['siglas']) ?></td>
          <td><?= $d['anulado_en'] ? 'Anulada' : 'Registrada' ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$donaciones): ?><tr><td colspan="6">Todavía no hay donaciones registradas.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

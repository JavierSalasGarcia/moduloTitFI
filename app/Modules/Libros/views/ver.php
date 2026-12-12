<?php
use App\Core\Auth;

$base = 'titulacion/libros';
$donados = (int) $libro['donados'];
?>
<p><a href="<?= url($base . '?programa=' . (int) $libro['programa_id']) ?>">← Lista de <?= e($programa['nombre']) ?></a></p>

<section class="tarjeta">
  <div class="tarjeta-cuerpo">
    <h2><?= e($libro['titulo']) ?></h2>
    <p class="texto-secundario"><?= e(implode(' · ', array_filter([$libro['autor'], $libro['editorial'], $libro['edicion'] !== '' ? 'ed. ' . $libro['edicion'] : '', (string) $libro['anio'], $libro['isbn'] !== '' ? 'ISBN ' . $libro['isbn'] : '']))) ?></p>
    <p>En la biblioteca: <strong><?= (int) $libro['existencia'] + $donados ?></strong> · Requeridos: <strong><?= (int) $libro['requeridos'] ?></strong> · Donados: <strong><?= $donados ?></strong> · Faltan: <strong><?= max(0, (int) $libro['requeridos'] - $donados) ?></strong></p>
  </div>
</section>

<?php if ($biblioteca): ?>
<section class="tarjeta" style="margin-top:20px">
  <div class="tarjeta-cuerpo">
    <h2>Registrar una donación</h2>
    <form method="post" action="<?= url($base . '/' . (int) $libro['id'] . '/donacion') ?>" class="formulario">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <div>
        <span>Quién donó el ejemplar</span>
        <?php
        $campo = 'donante'; $url = url($base . '/personas'); $seleccion = []; $id = 'donante'; $max = 1; $libre = false; $valor = 'id';
        $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Quién donó el ejemplar';
        include dirname(__DIR__, 3) . '/Views/selector_personas.php';
        ?>
      </div>
      <label>Número de cuenta del estudiante<input type="text" name="cuenta" inputmode="numeric" maxlength="12" pattern="[0-9 ]{5,14}" required autocomplete="off"></label>
      <label>Nombre del estudiante<input type="text" name="nombre" maxlength="200" autocomplete="off"><small>Como aparece en su credencial. Si lo dejas vacío se toma el de su cuenta.</small></label>
      <label>Programa de estudios para el que dona
        <select name="programa" required>
          <?php foreach ($programas as $pid => $p): ?><option value="<?= (int) $pid ?>"<?= (int) $pid === (int) $libro['programa_id'] ? ' selected' : '' ?>><?= e($p['nombre']) ?> (<?= e($p['nivel']) ?>)</option><?php endforeach; ?>
        </select>
        <small>Quien ya donó en su licenciatura dona otro libro para obtener su grado de posgrado: cada donación cuenta solo para su programa.</small></label>
      <label>Fecha de la donación<input type="date" name="fecha" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
      <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Registrar donación</button></div>
    </form>
  </div>
  <?php if ($donaciones): ?>
  <div class="tabla-contenedor">
    <table class="tabla" data-no-tools>
      <thead><tr><th>Quién donó</th><th>Programa</th><th>Fecha</th><th>Registró</th><th>Estado</th></tr></thead>
      <tbody>
      <?php foreach ($donaciones as $d): ?>
        <tr>
          <td><?= e($d['nombre_registrado'] !== '' ? $d['nombre_registrado'] : $d['nombre']) ?><br><span class="texto-secundario"><?= $d['cuenta'] !== '' ? 'Cuenta ' . e($d['cuenta']) . ' · ' : '' ?><?= e($d['email']) ?></span></td>
          <td><?= e($d['siglas']) ?></td>
          <td><?= e(fecha_corta($d['fecha'])) ?></td>
          <td><?= e((string) $d['registro']) ?></td>
          <td>
            <?php if ($d['anulado_en']): ?>Anulada<?php else: ?>
              <form method="post" action="<?= url($base . '/donaciones/' . (int) $d['id'] . '/anular') ?>" onsubmit="return confirm('¿Anular este registro de donación?')">
                <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                <button class="btn btn-mini" type="submit">Anular</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($edita): ?>
<section class="tarjeta" style="margin-top:20px">
  <div class="tarjeta-cuerpo">
    <h2>Datos del libro y ejemplares requeridos</h2>
    <form method="post" action="<?= url($base . '/' . (int) $libro['id']) ?>" class="formulario">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <?php $l = $libro; include __DIR__ . '/_campos.php'; ?>
      <label><input type="checkbox" name="retirado" value="1"<?= $libro['activo'] ? '' : ' checked' ?>> Retirar de la lista (ya no se pide)</label>
      <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Guardar cambios</button></div>
    </form>
  </div>
</section>
<?php endif; ?>

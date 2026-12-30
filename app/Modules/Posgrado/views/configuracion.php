<?php
use App\Core\Auth;
use App\Modules\Posgrado\Configuracion;

include __DIR__ . '/_estilos.php';
$opera = \App\Modules\Posgrado\PosgradoAccess::esPersonalOperativo();
?>
<section class="tarjeta">
  <h2>Quién firma, enlaces de firma y datos de contacto</h2>
  <p class="texto-secundario">Estos datos van en los oficios y constancias que emite la plataforma. Los cambios aplican a los documentos que se emitan desde ahora; los ya emitidos no cambian.</p>
  <form class="formulario" method="post" action="<?= url('posgrado/configuracion') ?>">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <fieldset class="pos-fieldset" style="border:0;padding:0" <?= $opera ? '' : 'disabled' ?>>
    <div class="pos-campos">
      <?php foreach (Configuracion::CAMPOS as $clave => [$etiqueta, $omision, $ayuda]): ?>
        <label class="ancho"><?= e($etiqueta) ?>
          <input type="text" name="a[<?= e($clave) ?>]" maxlength="255" value="<?= e($valores[$clave]) ?>" <?= in_array($clave, ['posgrado_coordinador_nombre', 'posgrado_coordinador_cargo'], true) ? 'required' : '' ?>>
          <small><?= e($ayuda) ?></small></label>
      <?php endforeach; ?>
    </div>
    </fieldset>
    <?php if ($opera): ?><div class="acciones-formulario"><button class="btn btn-primario" type="submit">Guardar</button></div>
    <?php else: ?><p class="texto-secundario">Consulta: solo la Auxiliar de Estudios Avanzados cambia estos datos.</p><?php endif; ?>
  </form>
</section>

<section class="tarjeta" id="sinodo" style="margin-top:16px">
  <h2>Comité de tesis en el sínodo, por programa</h2>
  <p class="texto-secundario">Cada plan de estudios permite o no que el director, el codirector y el tutor del egresado formen parte del sínodo del examen previo y del examen definitivo. Marca quién sí puede y, si el plan limita cuántos del comité caben, el máximo (vacío: sin tope). Lo externo sigue el Art. 65 del REA: a lo más un propietario externo al programa.</p>
  <form class="formulario" method="post" action="<?= url('posgrado/configuracion/sinodo') ?>">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <fieldset class="pos-fieldset" style="border:0;padding:0" <?= $opera ? '' : 'disabled' ?>>
    <?php foreach ($sinodo as $fila): $pid = (int) $fila['programa']['id']; ?>
      <div style="border-top:1px dashed var(--gris-100);padding:10px 0">
        <strong><?= e($fila['programa']['nombre']) ?></strong>
        <label class="pos-check" style="display:block;margin-top:4px"><input type="checkbox" name="p[<?= $pid ?>][solo_uno_director]" value="1"<?= !empty($fila['solo_uno']) ? ' checked' : '' ?>> Regla de su plan curricular: como propietarios solo puede estar el director o el codirector, no ambos</label>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:10px;margin-top:6px">
          <?php foreach (['previo' => 'Examen previo', 'definitivo' => 'Examen definitivo'] as $e => $titulo): ?>
            <div><span style="font-size:14px;font-weight:600"><?= e($titulo) ?>: pueden estar en el sínodo</span><br>
              <?php foreach (\App\Modules\Posgrado\Services\Comites::ROLES as $rol => $etiqueta): ?>
                <label class="pos-check"><input type="checkbox" name="p[<?= $pid ?>][<?= $e ?>_<?= $rol ?>]" value="1"<?= !empty($fila[$e][$rol]) ? ' checked' : '' ?>> <?= e($etiqueta) ?></label><br>
              <?php endforeach; ?>
              <label style="font-size:14px">Máximo del comité en el sínodo<input type="number" min="0" max="7" name="p[<?= $pid ?>][<?= $e ?>_max]" value="<?= $fila[$e . '_max'] !== null ? (int) $fila[$e . '_max'] : '' ?>" style="width:90px"></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
    </fieldset>
    <?php if ($opera): ?><div class="acciones-formulario"><button class="btn btn-primario" type="submit">Guardar comité en el sínodo</button></div><?php endif; ?>
  </form>
</section>

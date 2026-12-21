<?php
/** Renderiza un campo de captura. Variables: $campo (definición), $valor (guardado), $nombre (atributo name). */
$k = $campo['k'];
$id = ($prefijoId ?? 'c') . '-' . $k;
$tipo = $campo['tipo'] ?? 'texto';
$ancho = in_array($tipo, ['area', 'cronograma'], true) ? ' ancho' : '';
$req = !empty($campo['req']);
?>
<div class="tit-campo<?= $ancho ?>">
<?php if ($tipo === 'cronograma'): ?>
  <?php $filas = is_array($valor) && $valor ? array_values($valor) : [['a' => '', 'b' => []]]; while (count($filas) < 8) { $filas[] = ['a' => '', 'b' => []]; } ?>
  <strong><?= e($campo['label']) ?><?= $req ? ' <span class="req">*</span>' : '' ?></strong>
  <?php if (!empty($campo['ayuda'])): ?><span class="ayuda-form"><?= e($campo['ayuda']) ?></span><?php endif; ?>
  <div class="tabla-contenedor">
  <table class="tit-crono">
    <thead><tr><th>Actividad</th><?php for ($b = 1; $b <= 12; $b++): ?><th><?= $b ?></th><?php endfor; ?></tr></thead>
    <tbody>
    <?php foreach (array_slice($filas, 0, 8) as $i => $fila): ?>
      <tr>
        <td><input type="text" name="crono_a[<?= $i ?>]" maxlength="120" value="<?= e((string) ($fila['a'] ?? '')) ?>" aria-label="Actividad <?= $i + 1 ?>"></td>
        <?php for ($b = 1; $b <= 12; $b++): ?>
          <td><input type="checkbox" name="crono_b[<?= $i ?>][]" value="<?= $b ?>" aria-label="Bimestre <?= $b ?>, actividad <?= $i + 1 ?>" <?= in_array($b, (array) ($fila['b'] ?? []), true) ? 'checked' : '' ?>></td>
        <?php endfor; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php else: ?>
  <label for="<?= e($id) ?>"><?= e($campo['label']) ?><?= $req ? ' <span class="req">*</span>' : ' <span class="opcional">(opcional)</span>' ?></label>
  <?php if ($tipo === 'area'): ?>
    <textarea id="<?= e($id) ?>" name="<?= e($nombre) ?>" rows="<?= (int) ($campo['filas'] ?? 4) ?>" maxlength="<?= (int) ($campo['max'] ?? 1500) ?>" <?= $req ? 'required' : '' ?>><?= e((string) $valor) ?></textarea>
  <?php elseif ($tipo === 'select'): ?>
    <select id="<?= e($id) ?>" name="<?= e($nombre) ?>" <?= $req ? 'required' : '' ?> <?= !empty($campo['prof_genero']) ? 'data-prof-genero="' . e($campo['prof_genero']) . '"' : '' ?><?= !empty($campo['filtrar_por']) ? ' data-filtrar-por="' . e(($prefijoId ?? 'c') . '-' . $campo['filtrar_por']) . '"' : '' ?>>
      <option value="">Elige…</option>
      <?php foreach ($campo['opciones'] as $v => $et): ?>
        <option value="<?= e((string) $v) ?>" <?= isset($campo['grupos'][$v]) ? 'data-grupo="' . e($campo['grupos'][$v]) . '"' : '' ?> <?= (string) $valor === (string) $v ? 'selected' : '' ?>><?= e($et) ?></option>
      <?php endforeach; ?>
    </select>
    <?php if (!empty($campo['filtrar_por']) && empty($GLOBALS['_filtro_select'])): $GLOBALS['_filtro_select'] = true; ?>
    <script>
    // Solo se muestran las opciones del grupo elegido en el campo del que dependen (p. ej. los planes de la licenciatura elegida).
    document.querySelectorAll('select[data-filtrar-por]').forEach(function (sel) {
      var origen = document.getElementById(sel.dataset.filtrarPor);
      if (!origen) { return; }
      function filtrar() {
        var g = origen.value, visibles = [];
        Array.prototype.forEach.call(sel.options, function (o) {
          if (!o.value) { return; }
          var ok = !g || o.dataset.grupo === g; o.hidden = !ok; o.disabled = !ok; if (ok) { visibles.push(o); }
        });
        if (sel.selectedOptions[0] && sel.selectedOptions[0].disabled) { sel.value = ''; }
        if (!sel.value && visibles.length === 1) { sel.value = visibles[0].value; }
      }
      origen.addEventListener('change', filtrar); filtrar();
    });
    </script>
    <?php endif; ?>
  <?php else: ?>
    <?php $htmlTipo = ['fecha' => 'date', 'hora' => 'time', 'email' => 'email', 'tel' => 'tel'][$tipo] ?? 'text'; ?>
    <input id="<?= e($id) ?>" type="<?= $htmlTipo ?>" name="<?= e($nombre) ?>" value="<?= e((string) $valor) ?>"
      <?= !empty($campo['prof']) ? 'data-prof="' . e($campo['prof']) . '" list="dl-prof-' . e($campo['prof']) . '" autocomplete="off"' : '' ?>
      <?= !empty($campo['prof_grado']) ? 'data-prof-grado="' . e($campo['prof_grado']) . '" list="grados-lista"' : '' ?>
      <?= !empty($campo['prof_correo']) ? 'data-prof-correo="' . e($campo['prof_correo']) . '" list="dl-prof-' . e($campo['prof_correo']) . '-c" autocomplete="off"' : '' ?>
      <?= isset($campo['max']) ? 'maxlength="' . (int) $campo['max'] . '"' : '' ?>
      <?= !empty($campo['patron']) ? 'pattern="' . e((string) $campo['patron']) . '"' : '' ?> <?= $req ? 'required' : '' ?>>
  <?php endif; ?>
  <?php if (!empty($campo['prof'])): ?><datalist id="dl-prof-<?= e($campo['prof']) ?>"></datalist><?php endif; ?>
  <?php if (!empty($campo['prof_correo'])): ?><datalist id="dl-prof-<?= e($campo['prof_correo']) ?>-c"></datalist><?php endif; ?>
  <?php if (!empty($campo['ayuda'])): ?><span class="ayuda-form"><?= e($campo['ayuda']) ?></span><?php endif; ?>
<?php endif; ?>
</div>
<?php if (!empty($campo['prof_grado']) && empty($GLOBALS['_grados_lista'])): $GLOBALS['_grados_lista'] = true; ?><datalist id="grados-lista"><?php foreach (\App\Core\Persona::GRADOS as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist><?php endif; ?>

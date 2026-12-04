<?php
/**
 * Campos de SNII y PRODEP. Variables: $recon (de Reconocimientos::de), $bloqueado (lo capturado no se edita),
 * $exigir (contestar es obligatorio). Con «Sí» se piden la fecha inicial y final del nombramiento.
 */
use App\Modules\Perfil\Reconocimientos;

foreach (Reconocimientos::TIPOS as $rt => $rtitulo):
    $rd = $recon[$rt];
    $rlisto = Reconocimientos::completo($rd);
    $rno = static fn(string $c): string => $bloqueado && $rd[$c] !== '' ? 'disabled' : '';
?>
<fieldset data-reconocimiento>
  <legend><?= e($rtitulo) ?></legend>
  <label>¿Lo tienes?<select name="<?= $rt ?>_tiene" data-sin-filtro <?= $rno('tiene') ?> <?= $exigir && !$rlisto ? 'required' : '' ?>>
    <option value="">Elige…</option><option value="si" <?= $rd['tiene'] === 'si' ? 'selected' : '' ?>>Sí</option><option value="no" <?= $rd['tiene'] === 'no' ? 'selected' : '' ?>>No</option>
  </select></label>
  <div data-si>
    <?php if ($rt === 'snii'): ?>
    <label>Nivel<select name="snii_nivel" data-sin-filtro <?= $rno('nivel') ?>><option value="">Sin indicar</option>
      <?php foreach (Reconocimientos::NIVELES as $k => $n): ?><option value="<?= e((string) $k) ?>" <?= $rd['nivel'] === (string) $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label>Vigencia del nombramiento: fecha inicial<input type="date" name="<?= $rt ?>_inicio" min="1984-01-01" max="2100-12-31" value="<?= e($rd['inicio']) ?>" <?= $rno('inicio') ?>></label>
    <label>Vigencia del nombramiento: fecha final<input type="date" name="<?= $rt ?>_fin" min="1984-01-01" max="2100-12-31" value="<?= e($rd['fin']) ?>" <?= $rno('fin') ?>></label>
    <?php if ($rd['fin'] !== '' && $rd['fin'] < date('Y-m-d')): ?><p class="flash flash-alerta">La vigencia registrada ya venció. Si lo renovaste, pide el cambio en «Mis datos».</p><?php endif; ?>
    <?php if ($rd['fin'] === '' && $rd['renueva'] !== ''): ?><p class="ayuda-form">El padrón indica renovación en <?= e($rd['renueva']) ?>.</p><?php endif; ?>
  </div>
</fieldset>
<?php endforeach; ?>
<script>
document.querySelectorAll('fieldset[data-reconocimiento]').forEach(function (f) {
  if (f.dataset.listo) return; f.dataset.listo = '1';
  var s = f.querySelector('select'), c = f.querySelector('[data-si]');
  function ver() { var si = s.value === 'si'; c.hidden = !si; c.querySelectorAll('input[type=date]').forEach(function (i) { i.required = si; }); }
  s.addEventListener('change', ver); ver();
});
</script>

<?php
/** @var array $periodo @var array $alumno @var string $ambito @var string $ambitoNombre @var bool $esCarrera @var array $catalogo @var ?array $s @var ?array $revisor */
use App\Core\Auth;
use App\Modules\Reinscripciones\Services\Reinscripciones;
$tipo = $s['tipo'] ?? 'movimientos';
$filas = ['alta' => $s['altas'] ?? [], 'baja' => $s['bajas'] ?? []];
$notas = array_filter(array_merge($filas['alta'], $filas['baja']), static fn(array $m): bool => $m['dictamen'] !== 'pendiente' || $m['nota'] !== '');
$opciones = static function (string $elegida) use ($catalogo): string {
    $h = '<option value="">—</option>';
    foreach ($catalogo as $c) {
        $etq = $c['clave'] . ' · ' . $c['nombre'] . ($c['periodo_ideal'] !== '' ? ' (periodo ' . $c['periodo_ideal'] . ')' : '') . ($c['caracter'] === 'OPT' ? ' · optativa' : '');
        $h .= '<option value="' . e($c['clave']) . '"' . ($c['clave'] === $elegida ? ' selected' : '') . '>' . e($etq) . '</option>';
    }
    return $h;
};
?>
<p style="margin:0 0 10px"><a href="<?= e(url('reinscripciones')) ?>">← Movimientos de reinscripción</a></p>
<style>.rei-tabla{width:100%;border-collapse:collapse}.rei-tabla td,.rei-tabla th{padding:5px 6px;border-bottom:1px solid var(--gris-100,#eee);text-align:left}.rei-tabla select{width:100%}.rei-tabla input{width:90px}</style>

<?php if ($s && $s['estado'] === 'devuelta'): ?>
<section class="card" style="padding:18px;margin-bottom:18px;border-left:4px solid #d97706">
  <h3 style="margin:0 0 6px;font-size:17px">Tu solicitud volvió con observaciones</h3>
  <p style="margin:0 0 8px;white-space:pre-line"><?= e($s['observaciones']) ?></p>
  <?php if ($notas): ?><ul style="margin:0 0 8px;padding-left:18px">
    <?php foreach ($notas as $m): ?><li><strong><?= e($m['clave']) ?></strong> <?= e($m['nombre']) ?>: <?= $m['dictamen'] === 'no_procede' ? '<span style="color:#b91c1c">no procede</span>' : ($m['dictamen'] === 'procede' ? 'procede' : '') ?><?= $m['nota'] !== '' ? ' · ' . e($m['nota']) : '' ?></li><?php endforeach; ?>
  </ul><?php endif; ?>
  <p class="texto-suave" style="margin:0">Puedes modificar toda la solicitud. Esta es tu única corrección: al reenviarla, la Coordinación emitirá la decisión final.</p>
</section>
<?php endif; ?>

<form method="post" action="<?= e(url('reinscripciones/solicitud/' . $ambito)) ?>" class="card" style="padding:20px;display:grid;gap:16px">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <div>
    <h2 style="margin:0 0 4px;font-size:20px"><?= e($ambitoNombre) ?> · <?= e($periodo['clave']) ?></h2>
    <p class="texto-suave" style="margin:0">Cuenta <?= e($alumno['cuenta']) ?> · Plan <?= e($alumno['plan_version']) ?><?= $revisor ? ' · Revisa: ' . e(trim($revisor['grado'] . ' ' . $revisor['nombre'])) : '' ?></p>
    <?php if (!$revisor): ?><p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:8px 10px;margin:8px 0 0">Aún no hay revisor designado para esta solicitud. Puedes guardarla como borrador y enviarla cuando se designe.</p><?php endif; ?>
  </div>

  <?php if ($esCarrera): ?>
  <fieldset style="border:0;padding:0;margin:0;display:flex;gap:18px;flex-wrap:wrap">
    <legend style="font-weight:600;margin-bottom:6px">Tipo de solicitud</legend>
    <label style="font-weight:400"><input type="radio" name="tipo" value="movimientos"<?= $tipo === 'movimientos' ? ' checked' : '' ?>> Altas y bajas de unidades de aprendizaje</label>
    <label style="font-weight:400"><input type="radio" name="tipo" value="baja_temporal"<?= $tipo === 'baja_temporal' ? ' checked' : '' ?>> Baja temporal</label>
  </fieldset>
  <?php else: ?><input type="hidden" name="tipo" value="movimientos"><?php endif; ?>

  <?php foreach (['alta' => 'Alta de unidades de aprendizaje', 'baja' => 'Baja de unidades de aprendizaje'] as $t => $titulo): ?>
  <div id="bloque-<?= $t ?>">
    <h3 style="margin:0 0 6px;font-size:16px" data-titulo-<?= $t ?>><?= e($titulo) ?></h3>
    <table class="rei-tabla"><thead><tr><th style="width:28px">#</th><th>Unidad de aprendizaje</th><th style="width:110px">Grupo</th></tr></thead><tbody>
    <?php for ($i = 0; $i < Reinscripciones::MAX; $i++): $m = $filas[$t][$i] ?? null; ?>
      <tr><td><?= $i + 1 ?></td>
        <td><select name="<?= $t ?>_clave[]" aria-label="<?= e(ucfirst($t) . ' ' . ($i + 1)) ?>"><?= $opciones((string) ($m['clave'] ?? '')) ?></select></td>
        <td><input type="text" name="<?= $t ?>_grupo[]" maxlength="12" value="<?= e((string) ($m['grupo'] ?? '')) ?>" aria-label="Grupo <?= $i + 1 ?>"></td></tr>
    <?php endfor; ?>
    </tbody></table>
  </div>
  <?php endforeach; ?>

  <label><span id="etq-motivo">Comentario para la Coordinación (opcional)</span>
    <textarea name="motivo" rows="3" maxlength="600"><?= e((string) ($s['motivo'] ?? '')) ?></textarea></label>

  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <button class="btn" type="submit" name="accion" value="guardar">Guardar borrador</button>
    <button class="btn btn-primario" type="submit" name="accion" value="enviar"><?= ($s['estado'] ?? '') === 'devuelta' ? 'Reenviar para decisión final' : 'Enviar a revisión' ?></button>
    <small class="texto-suave">Al enviarla ya no podrás modificarla, salvo que te la devuelvan con observaciones.</small>
  </div>
</form>

<?php if ($s && $s['estado'] === 'borrador'): ?>
<form method="post" action="<?= e(url('reinscripciones/solicitudes/' . (int) $s['id'] . '/descartar')) ?>" style="margin-top:10px">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <button class="btn btn-mini" type="submit">Descartar borrador</button>
</form>
<?php endif; ?>

<script>
(function () {
  var radios = document.querySelectorAll('input[name=tipo][type=radio]');
  function aplicar() {
    var r = document.querySelector('input[name=tipo]:checked'), baja = r && r.value === 'baja_temporal';
    document.getElementById('bloque-alta').hidden = baja;
    document.querySelector('[data-titulo-baja]').textContent = baja ? 'Unidades de aprendizaje que dejarás (opcional)' : 'Baja de unidades de aprendizaje';
    document.getElementById('etq-motivo').textContent = baja ? 'Motivo de la baja temporal (obligatorio)' : 'Comentario para la Coordinación (opcional)';
  }
  radios.forEach(function (r) { r.addEventListener('change', aplicar); });
  if (radios.length) aplicar();
})();
</script>

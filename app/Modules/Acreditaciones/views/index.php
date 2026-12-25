<?php
/** @var array $programas @var array $asignaciones @var array $perfiles @var bool $puede @var int[] $visibles */
use App\Core\Auth;
use App\Modules\Acreditaciones\Perfiles;
require __DIR__ . '/_estilos.php';
?>
<p class="acr-intro">Cada carrera se evalúa con el marco de un organismo acreditador. Aquí se ve cuál tiene vigente, cuándo vence y con cuál se está preparando; una carrera puede prepararse con más de un organismo a la vez.</p>
<p><a class="btn" href="<?= e(url('acreditaciones/mis')) ?>">Me toca</a> <a class="btn" href="<?= e(url('acreditaciones/catalogo')) ?>">Catálogo de comisiones</a> <a class="btn" href="<?= e(url('acreditaciones/marcos')) ?>">Marcos de referencia</a> <a class="btn" href="<?= e(url('acreditaciones/seaes')) ?>">Alineación con el SEAES</a></p>

<div class="acr-rejilla">
<?php foreach ($programas as $pr): $a = $asignaciones[$pr['id']] ?? ['vigente' => '', 'preparacion' => [], 'vence' => '']; ?>
  <div class="acr-tarjeta">
    <strong><?= e($pr['nombre']) ?></strong>
    <small>
      <?php if ($a['vigente'] !== ''): $v = $perfiles[$a['vigente']]; ?>
        Vigente: <a class="enlace" href="<?= e(url('acreditaciones/marcos/' . $a['vigente'])) ?>"><?= e($v['siglas']) ?></a><?= $a['vence'] !== '' ? ' · vence en ' . e(Perfiles::mes($a['vence'])) : '' ?>
      <?php else: ?>
        Sin organismo vigente
      <?php endif; ?>
    </small>
    <?php if ($a['preparacion']): ?>
    <small>En preparación:
      <?php foreach ($a['preparacion'] as $k): ?><a class="acr-chip prep" href="<?= e(url('acreditaciones/marcos/' . $k)) ?>"><?= e($perfiles[$k]['siglas']) ?></a><?php endforeach; ?>
    </small>
    <?php endif; ?>
    <?php if (in_array($pr['id'], $visibles, true)): ?><small><a class="enlace" href="<?= e(url('acreditaciones/programa/' . $pr['id'])) ?>">Ver tablero de criterios</a></small><?php endif; ?>
    <?php if ($puede): ?>
    <details style="margin-top:8px">
      <summary>Cambiar</summary>
      <form class="acr-form" method="post" action="<?= e(url('acreditaciones/asignar')) ?>">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="programa_id" value="<?= (int) $pr['id'] ?>">
        <div><label for="vig-<?= (int) $pr['id'] ?>">Organismo vigente</label>
          <select id="vig-<?= (int) $pr['id'] ?>" name="vigente">
            <option value="">Ninguno</option>
            <?php foreach ($perfiles as $k => $p): ?><option value="<?= e($k) ?>"<?= $a['vigente'] === $k ? ' selected' : '' ?>><?= e($p['siglas']) ?></option><?php endforeach; ?>
          </select></div>
        <div><label for="ven-<?= (int) $pr['id'] ?>">Vence (mes)</label>
          <input id="ven-<?= (int) $pr['id'] ?>" type="month" name="vence" value="<?= e($a['vence']) ?>"></div>
        <div><span style="display:block;font-size:12px;color:#4b5563">En preparación</span>
          <?php foreach ($perfiles as $k => $p): ?><label style="display:inline;font-size:14px;color:inherit;margin-right:10px"><input type="checkbox" name="preparacion[]" value="<?= e($k) ?>"<?= in_array($k, $a['preparacion'], true) ? ' checked' : '' ?>> <?= e($p['siglas']) ?></label><?php endforeach; ?></div>
        <button class="btn" type="submit">Guardar</button>
      </form>
    </details>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>

<?php if ($puede): ?>
<div class="acr-nota">En cada carrera: el catálogo de comisiones con postulación por código, los encargados por criterio, las evidencias y los cortes semestrales; la comisión anual que entra a los HH. Consejos en un solo oficio por carrera, su constancia de cumplimiento, las cédulas capturadas como registros y el consolidado anual y de ciclo en PDF.</div>
<?php endif; ?>

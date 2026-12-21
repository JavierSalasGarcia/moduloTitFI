<?php
use App\Core\Auth;
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;
?>
<p><a href="<?= e(url('metas')) ?>">← Metas del Plan de Desarrollo</a></p>

<section class="tarjeta">
  <h2 style="margin-top:0"><?= e($a['meta_id']) ?>. <?= e($a['texto']) ?></h2>
  <?php if ($a['revisar']): ?><p style="padding:8px 12px;border-radius:6px;background:#fdf0dc;color:#5c3a00"><strong>Meta por confirmar.</strong> <?= e((string) $a['nota']) ?></p><?php endif; ?>
  <p class="texto-suave">Cambia el puesto responsable, las cantidades o las fechas límite. Cada cambio queda en la bitácora con tu nombre.
    Las entregas ya aceptadas no se modifican.</p>
  <form method="post" action="<?= e(url('metas/programacion/' . (int) $a['id'])) ?>">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <label>Puesto responsable (<?= $a['rol'] === 'apoyo' ? 'apoyo' : 'principal' ?>)
      <select name="puesto" data-sin-filtro>
        <?php foreach (Puestos::PUESTOS as $clave => $d): ?><option value="<?= e($clave) ?>"<?= $clave === $a['puesto'] ? ' selected' : '' ?>><?= e($d['nombre']) ?></option><?php endforeach; ?>
      </select></label>
    <div style="overflow-x:auto;margin-top:12px"><table class="tabla"><thead><tr><th>Trimestre</th><th>Registro</th><th>Cantidad (<?= e($filas[0]['unidad'] ?? '') ?>)</th><th>Fecha límite</th><th>Estado</th></tr></thead><tbody>
    <?php foreach ($filas as $p): $fija = $p['estado'] === 'aceptada'; ?>
      <tr><td><?= (int) $p['anio'] ?>-T<?= (int) $p['trimestre'] ?></td><td><?= e($p['registro']) ?></td>
        <td><?php if ($fija): ?><?= e(Metas::cantidad($p)) ?><?php else: ?><input type="text" inputmode="decimal" name="fila[<?= (int) $p['id'] ?>][cantidad]" value="<?= $p['cantidad'] !== null ? e(rtrim(rtrim((string) $p['cantidad'], '0'), '.')) : '' ?>" style="width:90px"><?php endif; ?></td>
        <td><?php if ($fija): ?><?= e(date('d/m/Y', strtotime($p['fecha_limite']))) ?><?php else: ?><input type="date" name="fila[<?= (int) $p['id'] ?>][fecha_limite]" value="<?= e($p['fecha_limite']) ?>"><?php endif; ?></td>
        <td><?= e(Metas::ESTADOS[$p['estado']]) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <p><button class="btn btn-primario">Guardar cambios</button></p>
  </form>
</section>

<section class="tarjeta" style="margin-top:16px">
  <h2>Bitácora de cambios</h2>
  <?php if (!$bitacora): ?><div class="ux-empty">Sin cambios desde la carga del desglose.</div><?php else: ?>
  <ul><?php foreach ($bitacora as $b): ?>
    <li><small class="texto-suave"><?= e(date('d/m/Y H:i', strtotime($b['creado_en']))) ?> · <?= e((string) ($b['nombre'] ?? 'Sistema')) ?></small> — <?= e($b['accion']) ?><?= $b['detalle'] !== '' ? ': ' . e($b['detalle']) : '' ?></li>
  <?php endforeach; ?></ul>
  <?php endif; ?>
</section>

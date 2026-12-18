<?php
/** @var array $periodo @var string $estado @var array $filas @var array $ambitos */
use App\Modules\Reinscripciones\Services\Reinscripciones;
?>
<style>.rei-tabla{width:100%;border-collapse:collapse}.rei-tabla td,.rei-tabla th{padding:8px;border-bottom:1px solid var(--gris-100,#eee);text-align:left;vertical-align:top}</style>
<section class="card" style="padding:20px">
  <h2 style="margin:0 0 4px;font-size:20px">Movimientos de reinscripción <?= e($periodo['clave']) ?></h2>
  <p class="texto-suave" style="margin:0 0 12px">Revisas: <?= e(implode(', ', $ambitos)) ?>. Marca si procede cada movimiento; puedes devolver cada solicitud una sola vez con observaciones. La decisión final se firma y el alumno descarga su formato con QR.</p>
  <form method="get" action="<?= e(url('reinscripciones/revision')) ?>" style="display:flex;gap:8px;align-items:center;margin:0 0 12px;flex-wrap:wrap">
    <label for="f-estado" style="margin:0">Mostrar</label>
    <select id="f-estado" name="estado">
      <option value="">Todas</option>
      <?php foreach (Reinscripciones::ESTADOS as $k => $v): if ($k === 'borrador') continue; ?><option value="<?= e($k) ?>"<?= $estado === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-mini" type="submit">Filtrar</button>
  </form>
  <?php if (!$filas): ?><p class="texto-suave" style="margin:0">No hay solicitudes<?= $estado !== '' ? ' en ese estado' : '' ?>.</p><?php else: ?>
  <table class="rei-tabla"><thead><tr><th>Alumno</th><th>Solicitud</th><th>Movimientos</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php foreach ($filas as $f): $pendiente = in_array($f['estado'], ['enviada', 'reenviada'], true); ?>
    <tr>
      <td><?= e($f['alumno']) ?><br><small class="texto-suave"><?= e($f['plan_version']) ?></small></td>
      <td><?= e($ambitos[$f['ambito']] ?? $f['ambito']) ?><?= $f['tipo'] === 'baja_temporal' ? '<br><small>Baja temporal</small>' : '' ?></td>
      <td><?= (int) $f['altas'] ?> altas · <?= (int) $f['bajas'] ?> bajas</td>
      <td><?= e(Reinscripciones::ESTADOS[$f['estado']] ?? $f['estado']) ?><?= $f['consecutivo'] ? '<br><small class="texto-suave">Consecutivo ' . (int) $f['consecutivo'] . '</small>' : '' ?><br><small class="texto-suave"><?= e(date('d/m/Y H:i', strtotime((string) ($f['resuelta_en'] ?: $f['enviada_en'])) ?: 0)) ?></small></td>
      <td><a class="btn<?= $pendiente ? ' btn-primario' : '' ?> btn-mini" href="<?= e(url(($pendiente ? 'reinscripciones/revision/' : 'reinscripciones/solicitudes/') . (int) $f['id'])) ?>"><?= $pendiente ? 'Revisar' : 'Ver' ?></a></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</section>

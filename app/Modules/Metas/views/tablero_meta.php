<?php
/** @var array $m @var array $trimestres */
use App\Modules\Metas\Services\{Metas, Puestos, Tablero};
require __DIR__ . '/_tablero_estilos.php';
$valores = json_decode((string) $m['valores'], true) ?: [];
$max = max(array_merge([0.01], array_map(static fn(array $t): float => max((float) $t['programado'], (float) $t['logrado']), $trimestres)));
?>
<div class="tb">
<p class="tb-ruta"><a class="enlace" href="<?= e(url('metas/tablero')) ?>">Tablero</a> › <?= e(preg_replace('/^([IVX]+)\..*$/u', 'Eje $1', (string) $m['eje'])) ?> › <a class="enlace" href="<?= e(url('metas/tablero?proyecto=' . (int) $m['proyecto'])) ?>">Proyecto <?= (int) $m['proyecto'] ?></a> › <?= e($m['id']) ?></p>
<h2 style="margin:0 0 12px;max-width:1000px"><?= e($m['id']) ?>. <?= e($m['texto']) ?></h2>
<div class="tb-dos">
  <section class="tb-panel">
    <h3>Programado y logrado por trimestre</h3>
    <p class="tb-ley"><i class="tb-prog"></i>Programado<i class="tb-logr"></i>Logrado (aceptado)</p>
    <div class="tb-graf" role="img" aria-label="Programado y logrado en cada trimestre; los valores están en la tabla de entregas">
      <?php foreach ($trimestres as $t): ?><div title="<?= e($t['etiqueta'] . ': programado ' . Tablero::numero($t['programado'], $m['tipo']) . ', logrado ' . Tablero::numero($t['logrado'], $m['tipo'])) ?>"><span class="tb-prog" style="height:<?= round(100 * (float) $t['programado'] / $max, 1) ?>%"></span><span class="<?= $t['logrado'] === null ? '' : 'tb-logr' ?>" style="height:<?= round(100 * (float) $t['logrado'] / $max, 1) ?>%"></span></div><?php endforeach; ?>
    </div>
    <div class="tb-ejex" aria-hidden="true"><?php foreach ($trimestres as $t): ?><span><?= e(substr($t['etiqueta'], 5)) ?><br><?= e(substr($t['etiqueta'], 0, 4)) ?></span><?php endforeach; ?></div>
  </section>
  <section class="tb-panel">
    <h3>Avance al <?= e(date('d/m/Y')) ?></h3>
    <div class="tb-grande"><?= $m['pct'] === null ? '—' : $m['pct'] . ' %' ?></div>
    <p style="margin:0 0 8px"><span class="tb-pct tb-<?= $m['color'] ?>"><i></i><?= e(Tablero::COLORES[$m['color']]['nombre']) ?></span></p>
    <p style="margin:0 0 8px">Programado a hoy: <strong><?= e(Tablero::numero($m['programado'], $m['tipo'])) ?></strong> · Logrado: <strong><?= e(Tablero::numero($m['logrado'], $m['tipo'])) ?></strong></p>
    <p class="tb-dato" style="margin:0 0 8px"><?= $m['acumula'] ? 'Se suma lo aceptado de todos los trimestres.' : 'Cuenta el último valor aceptado.' ?><?= $m['reducir'] ? ' En esta meta, menos es mejor.' : '' ?><?= $m['supuestas'] ? ' En ' . $m['supuestas'] . ' ' . ($m['supuestas'] === 1 ? 'entrega aceptada no se escribió la cantidad: se tomó lo programado.' : 'entregas aceptadas no se escribió la cantidad: se tomó lo programado.') : '' ?></p>
    <p class="tb-dato" style="margin:0">Valores del plan: <?= e(implode(' · ', array_map(static fn($k, $v) => str_replace(['ref_', 'ago_'], ['Ref. ', 'ago. '], (string) $k) . ': ' . (is_scalar($v) ? $v : '—'), array_keys($valores), $valores))) ?></p>
    <?php if ($m['proxima']): ?><p class="tb-dato" style="margin:8px 0 0">Próxima fecha límite: <?= e(date('d/m/Y', strtotime($m['proxima']))) ?></p><?php endif; ?>
  </section>
</div>

<section class="tb-panel">
  <h3>Entregas y evidencias por área</h3>
  <?php foreach ($m['asignaciones'] as $a): ?>
  <details class="tb-det"<?= count($m['asignaciones']) === 1 ? ' open' : '' ?>>
    <summary><strong><?= e(Puestos::nombre($a['puesto'])) ?></strong><?= $a['rol'] === 'apoyo' ? ' (apoyo; no suma al avance)' : '' ?> <?= $pct($a['pct'], Tablero::color($a['pct'])) ?></summary>
    <table class="tb-tabla" style="margin-top:8px">
      <thead><tr><th>Trimestre</th><th class="n">Programado</th><th class="n">Logrado</th><th>Fecha límite</th><th>Estado</th><th>Evidencia</th></tr></thead>
      <tbody>
      <?php foreach ($a['entregas'] as $p): $tarde = $p['fecha_limite'] < date('Y-m-d') && in_array($p['estado'], ['pendiente', 'observaciones'], true); ?>
        <tr><td><a href="<?= e(url('metas/entrega/' . (int) $p['id'])) ?>"><?= (int) $p['anio'] ?>-T<?= (int) $p['trimestre'] ?></a></td>
          <td class="n" data-t="Programado"><?= e(Tablero::numero($p['cantidad'] === null ? null : (float) $p['cantidad'], $m['tipo'])) ?></td>
          <td class="n" data-t="Logrado"><?= e(Tablero::numero($p['logrado'] === null ? null : (float) $p['logrado'], $m['tipo'])) ?></td>
          <td data-t="Fecha límite"><?= e(date('d/m/Y', strtotime($p['fecha_limite']))) ?><?= $tarde ? ' <strong style="color:#a33">vencida</strong>' : '' ?></td>
          <td data-t="Estado"><span class="tb-estado <?= e($p['estado']) ?>"><?= e(Metas::ESTADOS[$p['estado']]) ?></span></td>
          <td data-t="Evidencia"><?php if ($p['evidencia_archivo']): ?><a href="<?= e(url('metas/entrega/' . (int) $p['id'] . '/evidencia')) ?>"><?= e((string) $p['evidencia_nombre']) ?></a><?php else: ?>—<?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </details>
  <?php endforeach; ?>
</section>
</div>

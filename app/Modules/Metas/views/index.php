<?php
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;

$colores = ['pendiente' => '#f4f4f0', 'enviada' => '#e6eefb', 'aceptada' => '#e5f3e8', 'observaciones' => '#fdf0dc'];
$hoy = date('Y-m-d');
// «Proyecto 2. Estudios profesionales…» → «Proyecto 2 · Estudios profesionales…»
$proyecto = static fn(array $e): string => mb_strimwidth((string) preg_replace('/^Proyecto\s+(\d+)\.\s*/u', 'Proyecto $1 · ', (string) $e['objetivo']), 0, 80, '…');
$q = static fn(array $extra): string => url('metas') . '?' . http_build_query(array_filter(array_merge(
    ['periodo' => $periodo['tipo'], 'semestre' => $periodo['tipo'] === 'semestre' ? $periodo['valor'] : null,
     'anio' => $periodo['tipo'] === 'anio' ? $periodo['valor'] : null, 'puesto' => $filtro ?: null], $extra), static fn($v) => $v !== null && $v !== ''));
?>
<style>
.mt-filtros{display:flex;flex-wrap:wrap;gap:8px;align-items:end}
.mt-filtros label{display:flex;flex-direction:column;font-size:13px;gap:4px}
.mt-tabla{width:100%;border-collapse:collapse;font-size:14px}
.mt-tabla th,.mt-tabla td{padding:6px 8px;border-bottom:1px solid #e3e8e3;text-align:left;vertical-align:top}
.mt-tabla td.n,.mt-tabla th.n{text-align:right;white-space:nowrap}
.mt-estado{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;white-space:nowrap}
.mt-revisar{display:inline-block;padding:1px 6px;border-radius:6px;background:#fdf0dc;color:#7a4b00;font-size:12px;margin-left:4px}
.mt-barra{height:8px;background:#e8ece8;border-radius:4px;overflow:hidden;min-width:80px}
.mt-barra span{display:block;height:100%;background:#2f6b3a}
.mt-proy{display:block;font-size:12px;color:#5a6b5d;margin:1px 0 3px}
@media (max-width:700px){
  .mt-envoltura{overflow-x:visible!important}
  .mt-tabla thead{display:none}
  .mt-tabla,.mt-tabla tbody,.mt-tabla tr,.mt-tabla td{display:block;width:auto}
  .mt-tabla tr{border:1px solid #e3e8e3;border-radius:10px;padding:10px 12px;margin:0 0 10px;background:#fff}
  .mt-tabla td,.mt-tabla td.n{border:0;padding:3px 0;text-align:left;white-space:normal}
  .mt-tabla td[data-l]:not(.mt-principal)::before{content:attr(data-l) ": ";color:#5a6b5d;font-size:13px}
  .mt-tabla td.mt-principal{font-size:15px;padding-bottom:6px}
}
</style>

<section class="tarjeta">
  <p class="texto-suave" style="margin-top:0">La administración arranca en enero de 2027 (2026 fue de diagnóstico y planeación). Cada entrega se <strong>ejecuta y registra en los dos primeros meses del trimestre</strong>: la fecha límite es el último día
    del 2.º mes. Sube las evidencias en un solo <strong>.zip</strong> (hasta 50 MB); quien supervisa tu área las acepta o te las regresa con observaciones.
    <br><strong>Claves:</strong> «PD02-04» = Plan de Desarrollo, proyecto 2, meta 4 (el número de la meta en la tabla de ese proyecto).
    <?php if ($mios): ?>Tu puesto: <strong><?= e(implode(' · ', array_map([Puestos::class, 'nombre'], $mios))) ?></strong>.<?php endif; ?></p>
  <form method="get" action="<?= e(url('metas')) ?>" class="mt-filtros">
    <label>Periodo
      <select name="periodo" onchange="this.form.submit()">
        <option value="semestre"<?= $periodo['tipo'] === 'semestre' ? ' selected' : '' ?>>Semestre</option>
        <option value="anio"<?= $periodo['tipo'] === 'anio' ? ' selected' : '' ?>>Año</option>
        <option value="todo"<?= $periodo['tipo'] === 'todo' ? ' selected' : '' ?>>Toda la administración 2027-2030</option>
      </select></label>
    <?php if ($periodo['tipo'] === 'semestre'): ?>
      <label>Semestre <select name="semestre" onchange="this.form.submit()">
        <?php foreach (Metas::semestres() as $s): ?><option<?= $s === $periodo['valor'] ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select></label>
    <?php elseif ($periodo['tipo'] === 'anio'): ?>
      <label>Año <select name="anio" onchange="this.form.submit()">
        <?php for ($a = Metas::INICIO; $a <= Metas::FIN; $a++): ?><option<?= (string) $a === $periodo['valor'] ? ' selected' : '' ?>><?= $a ?></option><?php endfor; ?>
      </select></label>
    <?php endif; ?>
    <?php if (count($visibles) > 1): ?>
      <label>Área <select name="puesto" onchange="this.form.submit()">
        <option value=""><?= $mios ? 'Las de mi puesto' : 'Todas' ?></option>
        <?php foreach ($visibles as $p): ?><option value="<?= e($p) ?>"<?= $p === $filtro ? ' selected' : '' ?>><?= e(Puestos::nombre($p)) ?></option><?php endforeach; ?>
      </select></label>
    <?php endif; ?>
    <noscript><button class="btn">Ver</button></noscript>
  </form>
</section>

<?php if ($porRevisar): ?>
<section class="tarjeta" style="margin-top:16px">
  <h2>Evidencias por revisar (<?= count($porRevisar) ?>)</h2>
  <table class="mt-tabla"><thead><tr><th>Meta</th><th>Área</th><th>Trimestre</th><th>Enviada</th></tr></thead><tbody>
  <?php foreach ($porRevisar as $e): ?>
    <tr><td class="mt-principal"><a href="<?= e(url('metas/entrega/' . (int) $e['id'])) ?>"><strong><?= e($e['meta_id']) ?></strong></a><span class="mt-proy"><?= e($proyecto($e)) ?></span><?= e(mb_strimwidth((string) $e['texto'], 0, 90, '…')) ?></td>
      <td><?= e(Puestos::nombre($e['puesto'])) ?></td><td><?= (int) $e['anio'] ?>-T<?= (int) $e['trimestre'] ?></td>
      <td><?= $e['enviada_en'] ? e(date('d/m/Y', strtotime($e['enviada_en']))) : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>

<?php foreach ($tableros as $t): ?>
<section class="tarjeta" style="margin-top:16px">
  <h2><?= e($t['titulo']) ?></h2>
  <p class="texto-suave" style="margin-top:0"><?= e($t['nota']) ?> Avance = aceptadas entre las que ya vencieron en el periodo.</p>
  <?php if (!$t['filas']): ?><div class="ux-empty">Nada programado en este periodo.</div><?php else: ?>
  <div class="mt-envoltura" style="overflow-x:auto"><table class="mt-tabla"><thead><tr><th>Área</th><th class="n">Programadas</th><th class="n">Vencidas</th><th class="n">Aceptadas</th>
    <th class="n">Por revisar</th><th class="n">Con observaciones</th><th class="n">Atrasadas</th><th>Avance</th></tr></thead><tbody>
  <?php foreach ($t['filas'] as $f): $av = $f['vencidas'] ? (int) round(100 * $f['aceptada'] / $f['vencidas']) : null; ?>
    <tr><td class="mt-principal"><a href="<?= e($q(['puesto' => $f['puesto']])) ?>"><?= e(Puestos::nombre($f['puesto'])) ?></a></td>
      <td class="n"><?= $f['total'] ?></td><td class="n"><?= $f['vencidas'] ?></td><td class="n"><?= $f['aceptada'] ?></td><td class="n"><?= $f['enviada'] ?></td>
      <td class="n"><?= $f['observaciones'] ?></td><td class="n"<?= $f['atrasadas'] ? ' style="color:#a33;font-weight:600"' : '' ?>><?= $f['atrasadas'] ?></td>
      <td><?php if ($av === null): ?><small class="texto-suave">Aún no vence nada</small><?php else: ?><div class="mt-barra" title="<?= $av ?> %"><span style="width:<?= $av ?>%"></span></div><small><?= $av ?> %</small><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
<?php endforeach; ?>

<section class="tarjeta" style="margin-top:16px">
  <h2><?= $filtro !== '' ? e(Puestos::nombre($filtro)) : ($mios ? 'Lo que le toca a tu área' : 'Entregas programadas') ?>
    <small class="texto-suave">· <?= $periodo['tipo'] === 'todo' ? '2027-2030' : e($periodo['valor']) ?></small></h2>
  <?php if (!$entregas): ?>
    <div class="ux-empty">No hay entregas programadas en este periodo. La programación empieza en el primer trimestre de <?= Metas::INICIO ?>.</div>
  <?php else: ?>
  <div class="mt-envoltura" style="overflow-x:auto"><table class="mt-tabla"><thead><tr><th>Trimestre</th><th>Meta</th><?php if (count($lista) > 1): ?><th>Área</th><?php endif; ?>
    <th class="n">Programado</th><th>Fecha límite</th><th>Estado</th></tr></thead><tbody>
  <?php foreach ($entregas as $e): $atraso = $e['fecha_limite'] < $hoy && in_array($e['estado'], ['pendiente', 'observaciones'], true); ?>
    <tr>
      <td><?= (int) $e['anio'] ?>-T<?= (int) $e['trimestre'] ?><br><small class="texto-suave"><?= e($e['registro']) ?></small></td>
      <td class="mt-principal"><a href="<?= e(url('metas/entrega/' . (int) $e['id'])) ?>"><strong><?= e($e['meta_id']) ?></strong></a>
        <?php if ($e['revisar']): ?><span class="mt-revisar" title="<?= e((string) $e['nota']) ?>">por confirmar</span><?php endif; ?>
        <?php if ($e['rol'] === 'apoyo'): ?><span class="mt-revisar" style="background:#eef1f6;color:#334">apoyo</span><?php endif; ?>
        <span class="mt-proy"><?= e($proyecto($e)) ?></span><?= e(mb_strimwidth((string) $e['texto'], 0, 160, '…')) ?></td>
      <?php if (count($lista) > 1): ?><td><?= e(Puestos::nombre($e['puesto'])) ?></td><?php endif; ?>
      <td class="n"><?= e(Metas::cantidad($e)) ?></td>
      <td<?= $atraso ? ' style="color:#a33;font-weight:600"' : '' ?>><?= e(date('d/m/Y', strtotime($e['fecha_limite']))) ?><?= $atraso ? '<br><small>atrasada</small>' : '' ?></td>
      <td><span class="mt-estado" style="background:<?= $colores[$e['estado']] ?>"><?= e(Metas::ESTADOS[$e['estado']]) ?></span>
        <?php if ($configura): ?><br><a href="<?= e(url('metas/programacion/' . (int) $e['asignacion_id'])) ?>"><small>Programación</small></a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
<script>
// En pantallas angostas cada fila se ve como tarjeta: cada celda lleva el nombre de su columna.
document.querySelectorAll('.mt-tabla').forEach(function (t) {
  var th = Array.prototype.map.call(t.querySelectorAll('thead th'), function (h) { return h.textContent.trim(); });
  t.querySelectorAll('tbody tr').forEach(function (tr) {
    Array.prototype.forEach.call(tr.children, function (td, i) { if (th[i]) { td.setAttribute('data-l', th[i]); } });
  });
});
</script>

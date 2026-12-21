<?php
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;

$colores = ['pendiente' => '#f4f4f0', 'enviada' => '#e6eefb', 'aceptada' => '#e5f3e8', 'observaciones' => '#fdf0dc'];
$hoy = date('Y-m-d');
// «Proyecto 2. Estudios profesionales…» → «Proyecto 2 · Estudios profesionales…»
$proyecto = static fn(array $e): string => mb_strimwidth((string) preg_replace('/^Proyecto\s+(\d+)\.\s*/u', 'Proyecto $1 · ', (string) $e['objetivo']), 0, 80, '…');
$q = static fn(array $extra): string => url('metas') . '?' . http_build_query(array_filter(array_merge(
    ['ver' => $periodo['valor'] === '' ? 'todo' : $periodo['valor'], 'puesto' => $filtro ?: null], $extra), static fn($v) => $v !== null && $v !== ''));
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
.mt-tri{margin:18px 0 8px;font-size:16px}.mt-tri small{font-weight:400;color:#5a6b5d}
.mt-carta{background:#fff;border:1px solid #e3e8e3;border-radius:10px;padding:12px 14px;margin:0 0 10px}
.mt-carta-cab{display:flex;justify-content:space-between;gap:8px;align-items:flex-start}
.mt-hacer{margin:8px 0 4px}.mt-acts{margin:0 0 6px;padding-left:20px}.mt-acts li{margin:2px 0}.mt-acts small{color:#5a6b5d}
.mt-meta{margin:4px 0;font-size:13px;color:#5a6b5d}
.mt-pie{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-top:6px;font-size:14px}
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
  <p class="texto-suave" style="margin-top:0">Cada tarea se hace y se registra en los <strong>dos primeros meses del trimestre</strong>, subiendo
    sus evidencias en un .zip; quien supervisa tu área la acepta o te la regresa con observaciones.
    «PD02-04» = Plan de Desarrollo, proyecto 2, meta 4.
    <?php if ($mios): ?>Tu puesto: <strong><?= e(implode(' · ', array_map([Puestos::class, 'nombre'], $mios))) ?></strong>.<?php endif; ?></p>
  <form method="get" action="<?= e(url('metas')) ?>" class="mt-filtros">
    <label>Ver
      <select name="ver" onchange="this.form.submit()">
        <?php foreach (Metas::opcionesVer() as $grupo => $ops): ?><optgroup label="<?= e($grupo) ?>">
          <?php foreach ($ops as $valor => $texto): ?><option value="<?= e($valor) ?>"<?= $valor === ($periodo['valor'] === '' ? 'todo' : $periodo['valor']) ? ' selected' : '' ?>><?= e($texto) ?></option><?php endforeach; ?>
        </optgroup><?php endforeach; ?>
      </select></label>
    <?php if (count($visibles) > 1): ?>
      <label>Área <select name="puesto" onchange="this.form.submit()">
        <option value=""><?= $mios ? 'La mía' : 'Todas' ?></option>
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


<?php
// Entregas agrupadas por trimestre.
$porTri = [];
foreach ($entregas as $e) {
    $porTri[$e['anio'] . '-T' . $e['trimestre']][] = $e;
}
$queHacer = static function (array $e): string {
    $c = Metas::cantidad($e);
    if (str_contains((string) $e['registro'], 'ejecuci')) {
        return 'Realizar en este trimestre: ' . $c;
    }
    return (str_contains((string) $e['registro'], 'cierre') ? 'Reportar el cierre del año' : 'Reportar el avance') . ' hacia la meta anual de ' . $c;
};
?>
<h2 style="margin:20px 0 4px"><?= $filtro !== '' ? e(Puestos::nombre($filtro)) : ($mios ? 'Lo que le toca a tu área' : 'Entregas programadas') ?></h2>
<p class="texto-suave" style="margin:0 0 8px"><?= e(Metas::nombrePeriodo($periodo)) ?> · <?= count($entregas) ?> entrega(s)</p>
<?php if (!$entregas): ?>
  <section class="tarjeta"><div class="ux-empty">No hay nada programado en este periodo.</div></section>
<?php endif; ?>
<?php foreach ($porTri as $clave => $grupo): $a0 = (int) $grupo[0]['anio']; $t0 = (int) $grupo[0]['trimestre']; ?>
  <h3 class="mt-tri"><?= e(Metas::nombreTrimestre($a0, $t0)) ?>
    <small>· ejecutar y registrar a más tardar el <?= e(date('d/m/Y', strtotime($grupo[0]['fecha_limite']))) ?></small></h3>
  <?php foreach ($grupo as $e): $atraso = $e['fecha_limite'] < $hoy && in_array($e['estado'], ['pendiente', 'observaciones'], true);
      $acts = json_decode((string) $e['actividades'], true) ?: []; ?>
  <article class="mt-carta">
    <div class="mt-carta-cab">
      <div><a href="<?= e(url('metas/entrega/' . (int) $e['id'])) ?>"><strong><?= e($e['meta_id']) ?></strong></a>
        <?php if ($e['revisar']): ?><span class="mt-revisar" title="<?= e((string) $e['nota']) ?>">por confirmar</span><?php endif; ?>
        <?php if ($e['rol'] === 'apoyo'): ?><span class="mt-revisar" style="background:#eef1f6;color:#334">apoyo</span><?php endif; ?>
        <span class="mt-proy"><?= e($proyecto($e)) ?><?= count($lista) > 1 ? ' · ' . e(Puestos::nombre($e['puesto'])) : '' ?></span></div>
      <span class="mt-estado" style="background:<?= $colores[$e['estado']] ?>"><?= e(Metas::ESTADOS[$e['estado']]) ?></span>
    </div>
    <p class="mt-hacer"><strong><?= e($queHacer($e)) ?></strong></p>
    <?php if ($acts): ?>
      <ul class="mt-acts">
        <?php foreach ($acts as $ac): ?><li><?= e((string) ($ac['descripcion'] ?? '')) ?><?php if (!empty($ac['evidencia'])): ?><br><small>Evidencia: <?= e((string) $ac['evidencia']) ?></small><?php endif; ?></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p class="mt-meta">Meta del plan: <?= e((string) $e['texto']) ?></p>
    <div class="mt-pie">
      <span<?= $atraso ? ' style="color:#a33;font-weight:600"' : '' ?>>Fecha límite: <?= e(date('d/m/Y', strtotime($e['fecha_limite']))) ?><?= $atraso ? ' (atrasada)' : '' ?></span>
      <span>
        <?php if ($configura): ?><a href="<?= e(url('metas/programacion/' . (int) $e['asignacion_id'])) ?>">Programación</a> · <?php endif; ?>
        <a class="btn btn-mini<?= in_array($e['estado'], ['pendiente', 'observaciones'], true) && in_array($e['puesto'], $mios, true) ? ' btn-primario' : '' ?>" href="<?= e(url('metas/entrega/' . (int) $e['id'])) ?>"><?= in_array($e['estado'], ['pendiente', 'observaciones'], true) && in_array($e['puesto'], $mios, true) ? 'Subir evidencia' : 'Abrir' ?></a>
      </span>
    </div>
  </article>
  <?php endforeach; ?>
<?php endforeach; ?>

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
<script>
// En pantallas angostas cada fila se ve como tarjeta: cada celda lleva el nombre de su columna.
document.querySelectorAll('.mt-tabla').forEach(function (t) {
  var th = Array.prototype.map.call(t.querySelectorAll('thead th'), function (h) { return h.textContent.trim(); });
  t.querySelectorAll('tbody tr').forEach(function (tr) {
    Array.prototype.forEach.call(tr.children, function (td, i) { if (th[i]) { td.setAttribute('data-l', th[i]); } });
  });
});
</script>

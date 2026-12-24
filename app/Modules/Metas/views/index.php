<?php
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;

$colores = ['pendiente' => '#f4f4f0', 'enviada' => '#e6eefb', 'aceptada' => '#e5f3e8', 'observaciones' => '#fdf0dc'];
$hoy = date('Y-m-d');
// «Proyecto 2. Estudios profesionales…» → «Proyecto 2 · Estudios profesionales…»
$proyecto = static fn(array $e): string => preg_match('/^Proyecto\s+(\d+)/u', (string) $e['objetivo'], $m) ? 'Proyecto ' . $m[1] : '';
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
.mt-meta{display:block;margin:2px 0;font-size:13px;color:#5a6b5d}
.mt-cuenta{font-size:13px;color:#5a6b5d;margin:8px 0 2px;border-top:1px solid #eef1ee;padding-top:6px}
.mt-fila{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;padding:6px 0;border-bottom:1px dashed #eef1ee}
.mt-leyenda{font-size:13px;color:#5a6b5d;margin:0 0 10px}.mt-leyenda span{margin-left:10px;white-space:nowrap}.mt-leyenda i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:4px;vertical-align:-1px}
.mt-barra-fila{margin:0 0 12px}.mt-barra-et{font-size:14px;margin-bottom:3px}
.mt-barra2{display:flex;height:14px;border-radius:7px;overflow:hidden;background:#eef1ee;min-width:24px}.mt-barra2 span{display:block;height:100%}
.mt-trim{display:inline-flex;gap:3px;vertical-align:middle;margin-right:6px}.mt-trim b{display:inline-block;width:22px;height:8px;border-radius:4px;background:#eef1ee}
.mt-trim b.si{background:#9bb89f}.mt-trim b.hoy{background:#2f6b3a}.mt-trim b.ok{background:#2f6b3a;opacity:.55}
.mt-comision{font-size:13px;background:#f3f7f3;border-radius:6px;padding:4px 8px;margin:6px 0}
.mt-acc2{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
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
  <p class="texto-suave" style="margin-top:0">Cada tarea se hace y se registra <strong>a más tardar el día 19 del mes en que termina el trimestre</strong>
    (19 de marzo, 19 de junio y 19 de septiembre; el 4.º trimestre, <strong>el 1 de diciembre</strong>; en 2030 el 3.er trimestre, último de la administración, vence el 19 de agosto), subiendo sus evidencias en un .zip.
    Ocho días antes llega un recordatorio. Si la atiende una comisión,
    ella las sube y la coordinación las acepta o las regresa con observaciones; si no, las sube la coordinación y las valida la Subdirección Académica
    (coordinaciones de docencia y Posgrado) o Planeación (las demás áreas).
    «PD02-04» = Plan de Desarrollo, proyecto 2, meta 4.
    <?php if ($mios): ?>Tu puesto: <strong><?= e(implode(' · ', array_map([Puestos::class, 'nombre'], $mios))) ?></strong>.<?php endif; ?></p>
  <form method="get" action="<?= e(url('metas')) ?>" class="mt-filtros">
    <label>Ver
      <select name="ver" data-sin-filtro onchange="this.form.submit()">
        <?php foreach (Metas::opcionesVer() as $grupo => $ops): ?><optgroup label="<?= e($grupo) ?>">
          <?php foreach ($ops as $valor => $texto): ?><option value="<?= e($valor) ?>"<?= $valor === ($periodo['valor'] === '' ? 'todo' : $periodo['valor']) ? ' selected' : '' ?>><?= e($texto) ?></option><?php endforeach; ?>
        </optgroup><?php endforeach; ?>
      </select></label>
    <?php if (count($visibles) > 1): ?>
      <label>Área <select name="puesto" data-sin-filtro onchange="this.form.submit()">
        <option value=""><?= $mios ? 'La mía' : 'Todas' ?></option>
        <?php foreach ($visibles as $p): ?><option value="<?= e($p) ?>"<?= $p === $filtro ? ' selected' : '' ?>><?= e(Puestos::nombre($p)) ?></option><?php endforeach; ?>
      </select></label>
    <?php endif; ?>
    <noscript><button class="btn">Ver</button></noscript>
  </form>
</section>

<section class="tarjeta" style="margin-top:16px">
  <h2 style="margin-top:0">Comisiones <?= \App\Modules\Metas\Services\Fichas::ANIO ?></h2>
  <p style="margin:0">Una comisión (un Responsable y colaboradores) puede atender una tarea durante el año.
    <a href="<?= e(url('metas/catalogo')) ?>"><strong>Catálogo de comisiones por área (PDF con QR para proponerse)</strong></a></p>
  <?php if ($misComisiones): ?>
    <h3>Mis comisiones</h3>
    <?php foreach ($misComisiones as $c): ?>
      <div class="mt-fila"><div><a href="<?= e(url($c['mi_estado'] === 'invitado' ? \App\Modules\Metas\Services\Fichas::rutaComision($c) : 'metas/tarea/' . (int) $c['entrega_id'])) ?>"><strong><?= e((string) $c['metas']) ?></strong></a>
        (<?= (int) $c['anio'] ?>) <?= e(mb_strimwidth((string) $c['actividad'], 0, 140, '…')) ?></div>
        <span class="mt-estado" style="background:#eef4ee"><?= e($c['mi_estado'] === 'invitado' ? 'Invitación por responder' : (\App\Modules\Metas\Services\Comisiones::ESTADOS[$c['estado']] ?? $c['estado'])) ?></span></div>
    <?php endforeach; ?>
  <?php endif; ?>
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
?>
<h2 style="margin:20px 0 4px"><?= $filtro !== '' ? e(Puestos::nombre($filtro)) : ($mios ? 'Lo que le toca a tu área' : 'Entregas programadas') ?></h2>
<p class="texto-suave" style="margin:0 0 8px"><?= e(Metas::nombrePeriodo($periodo)) ?> · <?= count($entregas) ?> registro(s)</p>
<?php if (!$entregas): ?>
  <section class="tarjeta"><div class="ux-empty">No hay nada programado en este periodo.</div></section>
<?php endif; ?>
<?php foreach ($porTri as $clave => $grupo): $a0 = (int) $grupo[0]['anio']; $t0 = (int) $grupo[0]['trimestre'];
    // Una tarjeta por tarea: si varias metas piden la misma actividad con la misma evidencia (p. ej. PD02-03 y PD02-04),
    // se muestran juntas y la evidencia se sube una vez para todas.
    $tareas = [];
    foreach ($grupo as $e) {
        $tareas[Metas::claveTarea($e)][] = $e;
    } ?>
  <h3 class="mt-tri"><?= e(Metas::nombreTrimestre($a0, $t0)) ?></h3>
  <?php foreach ($tareas as $metas): $e = $metas[0]; $acts = json_decode((string) $e['actividades'], true) ?: [];
      $pend = in_array($e['estado'], ['pendiente', 'observaciones'], true); $atraso = $e['fecha_limite'] < $hoy && $pend;
      $estados = array_unique(array_column($metas, 'estado')); ?>
  <article class="mt-carta">
    <?php if ($acts): foreach ($acts as $ac): ?>
      <p class="mt-hacer"><strong><?= e((string) ($ac['descripcion'] ?? '')) ?></strong>
        <?php if (!empty($ac['evidencia'])): ?><span class="mt-meta">Evidencia: <?= e((string) $ac['evidencia']) ?></span><?php endif; ?></p>
    <?php endforeach; else: ?>
      <p class="mt-hacer"><strong><?= e((string) $e['texto']) ?></strong></p>
    <?php endif; ?>
    <div class="mt-cuenta">
      <strong><?= e(implode(' · ', array_column($metas, 'meta_id'))) ?></strong>
      <?php foreach ($metas as $m): ?>
        <?php if ($m['revisar']): ?><span class="mt-revisar" title="<?= e((string) $m['nota']) ?>"><?= e($m['meta_id']) ?> por confirmar</span><?php endif; ?>
      <?php endforeach; ?>
      <?php if ($e['rol'] === 'apoyo'): ?><span class="mt-revisar" style="background:#eef1f6;color:#334">apoyo</span><?php endif; ?>
      <?php foreach ($metas as $m): ?>
        <span class="mt-meta"><?= count($metas) > 1 ? e($m['meta_id']) . ': ' : '' ?><?= e(mb_strimwidth((string) $m['texto'], 0, 110, '…')) ?>
          <?= str_contains((string) $m['registro'], 'ejecuci') ? ' — ' . e(Metas::cantidad($m)) . ' en este trimestre' : '' ?></span>
      <?php endforeach; ?>
      <?php if (count($lista) > 1): ?><span class="mt-meta"><?= e(Puestos::nombre($e['puesto'])) ?></span><?php endif; ?>
    </div>
    <?php $ca = Metas::claveAnual($e); $trs = $anual[$ca] ?? [(int) $e['trimestre'] => $e['estado']]; $nT = (int) $e['anio'] === Metas::FIN ? 3 : 4;
          $com = $comisiones[sha1($ca)] ?? []; ?>
    <div class="mt-meta" style="margin-top:6px">
      <span class="mt-trim" title="Trimestres de <?= (int) $e['anio'] ?> en que se repite"><?php for ($i = 1; $i <= $nT; $i++): ?><b class="<?= isset($trs[$i]) ? ($i === (int) $e['trimestre'] ? 'hoy' : ($trs[$i] === 'aceptada' ? 'ok' : 'si')) : '' ?>"></b><?php endfor; ?></span>
      Se repite en <?= count($trs) ?> de <?= $nT ?> trimestres de <?= (int) $e['anio'] ?> · <a href="<?= e(url('metas/tarea/' . (int) $e['id'])) ?>">Ver todo el año</a>
    </div>
    <div class="mt-comision"><?php if ($com): ?>Comisión <?= (int) $e['anio'] ?>: <strong><?= e(implode(', ', $com)) ?></strong>
      <?php else: ?>Sin comisión. <a href="<?= e(url('metas/tarea/' . (int) $e['id'])) ?>#comision">Formar una comisión de hasta 10 profesores</a><?php endif; ?></div>
    <div class="mt-pie">
      <span<?= $atraso ? ' style="color:#a33;font-weight:600"' : '' ?>>Fecha límite: <?= e(date('d/m/Y', strtotime($e['fecha_limite']))) ?><?= $atraso ? ' (atrasada)' : '' ?></span>
      <span class="mt-acc2">
        <?php if (count($estados) === 1): ?><span class="mt-estado" style="background:<?= $colores[$e['estado']] ?>"><?= e(Metas::ESTADOS[$e['estado']]) ?></span>
        <?php else: foreach ($metas as $m): ?><span class="mt-estado" style="background:<?= $colores[$m['estado']] ?>"><?= e($m['meta_id']) ?>: <?= e(Metas::ESTADOS[$m['estado']]) ?></span><?php endforeach; endif; ?>
        <a class="btn btn-mini<?= $pend && in_array($e['puesto'], $mios, true) ? ' btn-primario' : '' ?>" href="<?= e(url('metas/entrega/' . (int) $e['id'])) ?>"><?= $pend && in_array($e['puesto'], $mios, true) ? 'Subir evidencia' : 'Abrir' ?></a>
      </span>
    </div>
  </article>
  <?php endforeach; ?>
<?php endforeach; ?>

<?php foreach ($tableros as $t): $maxT = max(1, ...array_map(static fn($f) => (int) $f['total'], $t['filas'] ?: [['total' => 1]])); ?>
<section class="tarjeta" style="margin-top:16px">
  <h2 style="margin-bottom:4px"><?= e($t['titulo']) ?></h2>
  <p class="mt-leyenda"><?= e($t['nota']) ?>
    <span><i style="background:#2f6b3a"></i>Completadas</span><span><i style="background:#7fa2d9"></i>Por revisar</span>
    <span><i style="background:#e3a64a"></i>Con observaciones</span><span><i style="background:#dfe4df"></i>Por hacer</span></p>
  <?php if (!$t['filas']): ?><div class="ux-empty">Nada programado en este periodo.</div><?php else: ?>
  <?php foreach ($t['filas'] as $f): $tot = max(1, (int) $f['total']);
      $seg = ['#2f6b3a' => $f['aceptada'], '#7fa2d9' => $f['enviada'], '#e3a64a' => $f['observaciones'], '#dfe4df' => $f['pendiente']]; ?>
    <div class="mt-barra-fila">
      <div class="mt-barra-et">
        <?php if (!empty($t['porMeta'])): ?><strong><?= e($f['meta']) ?></strong> <span class="mt-meta" style="display:inline"><?= e(mb_strimwidth($f['texto'], 0, 90, '…')) ?></span>
        <?php else: ?><a href="<?= e($q(['puesto' => $f['puesto']])) ?>"><?= e(Puestos::nombre($f['puesto'])) ?></a><?php endif; ?>
      </div>
      <div class="mt-barra2" style="width:<?= max(8, (int) round(100 * $f['total'] / $maxT)) ?>%" title="<?= (int) $f['aceptada'] ?> de <?= (int) $f['total'] ?> completadas">
        <?php foreach ($seg as $color => $n): if ($n > 0): ?><span style="width:<?= 100 * $n / $tot ?>%;background:<?= $color ?>"></span><?php endif; endforeach; ?>
      </div>
      <div class="mt-meta">Completadas <strong><?= (int) $f['aceptada'] ?></strong> de <?= (int) $f['total'] ?> planeadas<?= $f['enviada'] ? ' · ' . (int) $f['enviada'] . ' por revisar' : '' ?><?= $f['atrasadas'] ? ' · <strong style="color:#a33">' . (int) $f['atrasadas'] . ' atrasadas</strong>' : '' ?></div>
    </div>
  <?php endforeach; ?>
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

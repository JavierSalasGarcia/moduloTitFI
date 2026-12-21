<?php
use App\Core\Auth;
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;

$acts = json_decode((string) $e['actividades'], true) ?: [];
$colores = ['pendiente' => '#f4f4f0', 'enviada' => '#e6eefb', 'aceptada' => '#e5f3e8', 'observaciones' => '#fdf0dc'];
$porTri = [];
foreach ($anio as $p) {
    $porTri[(int) $p['trimestre']][] = $p;
}
$nT = (int) $e['anio'] === Metas::FIN ? 3 : 4;
$hechos = count(array_filter($anio, static fn($p) => $p['estado'] === 'aceptada'));
$metas = array_values(array_unique(array_column($anio, 'meta_id')));
$estadoSol = ['visto_bueno' => 'en la cartera de los Consejos', 'incorporada' => 'ya es un caso en la reunión de los Consejos', 'cancelada' => 'cancelada',
    'borrador' => 'en borrador', 'enviada' => 'enviada', 'devuelta' => 'devuelta'];
?>
<style>
.ta-tris{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-top:10px}
.ta-tri{border:1px solid #e3e8e3;border-radius:10px;padding:10px;background:#fff}
.ta-tri.vacio{background:#f6f7f6;color:#8a948b}
.ta-tri h4{margin:0 0 6px;font-size:14px}
.ta-tri p{margin:3px 0;font-size:13px}
.ta-barra{display:flex;height:14px;border-radius:7px;overflow:hidden;background:#eef1ee;margin:8px 0 4px}
.ta-barra span{display:block;height:100%;background:#2f6b3a}
</style>
<p><a href="<?= e(url('metas')) ?>">← Metas del Plan de Desarrollo</a></p>

<section class="tarjeta">
  <small class="texto-suave"><?= e(Puestos::nombre($e['puesto'])) ?> · <?= (int) $e['anio'] ?> · <?= e(implode(' · ', $metas)) ?></small>
  <?php if ($acts): foreach ($acts as $a): ?>
    <h2 style="margin:8px 0 2px"><?= e((string) ($a['descripcion'] ?? '')) ?></h2>
    <?php if (!empty($a['evidencia'])): ?><p class="texto-suave" style="margin:0">Evidencia: <?= e((string) $a['evidencia']) ?></p><?php endif; ?>
  <?php endforeach; else: ?>
    <h2 style="margin:8px 0 2px"><?= e((string) $e['texto']) ?></h2>
  <?php endif; ?>

  <h3 style="margin-top:16px">Lo que implica en <?= (int) $e['anio'] ?></h3>
  <p>Se repite en <strong><?= count($porTri) ?> de <?= $nT ?> trimestres</strong> (<?= count($anio) ?> entrega(s) en el año); van <strong><?= $hechos ?></strong> aceptadas.</p>
  <div class="ta-barra" title="<?= $hechos ?> de <?= count($anio) ?>"><span style="width:<?= count($anio) ? 100 * $hechos / count($anio) : 0 ?>%"></span></div>
  <div class="ta-tris">
    <?php for ($t = 1; $t <= $nT; $t++): ?>
      <div class="ta-tri<?= isset($porTri[$t]) ? '' : ' vacio' ?>">
        <h4><?= e(Metas::nombreTrimestre((int) $e['anio'], $t)) ?></h4>
        <?php if (!isset($porTri[$t])): ?><p>Sin entrega</p><?php else: ?>
          <p>Fecha límite: <strong><?= e(date('d/m/Y', strtotime($porTri[$t][0]['fecha_limite']))) ?></strong></p>
          <?php foreach ($porTri[$t] as $p): ?>
            <p><a href="<?= e(url('metas/entrega/' . (int) $p['id'])) ?>"><?= e($p['meta_id']) ?></a>: <?= e(Metas::cantidad($p)) ?>
              <span style="padding:1px 6px;border-radius:8px;background:<?= $colores[$p['estado']] ?>"><?= e(Metas::ESTADOS[$p['estado']]) ?></span></p>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    <?php endfor; ?>
  </div>
  <p class="texto-suave" style="margin-top:10px"><small>Meta<?= count($metas) > 1 ? 's' : '' ?> del plan:
    <?= e(implode(' / ', array_values(array_unique(array_map(static fn($p) => $p['meta_id'] . ': ' . $p['texto'], $anio))))) ?></small></p>
</section>

<section class="tarjeta" id="comision" style="margin-top:16px">
  <h2>Comisión de <?= (int) $e['anio'] ?></h2>
  <p class="texto-suave" style="margin-top:0">Hasta tres profesores atienden esta tarea durante todo el año; sus nombres aparecen en cada trimestre.
    Al guardarla, la asignación de la comisión va a la cartera de los HH. Consejos Académico y de Gobierno, y cuando se acepten todas las entregas del año
    se les pide la constancia de cumplimiento.</p>
  <?php if ($comision && $comision['miembros']): ?>
    <p>Integrantes: <strong><?= e(implode(', ', array_column($comision['miembros'], 'nombre'))) ?></strong></p>
  <?php endif; ?>
  <?php foreach (['asignacion' => 'Asignación de la comisión', 'cumplimiento' => 'Constancia de cumplimiento'] as $k => $txt): if (!empty($solicitudes[$k])): ?>
    <p><?= e($txt) ?>: solicitud <?= e((string) $solicitudes[$k]['folio']) ?>, <?= e($estadoSol[$solicitudes[$k]['estado']] ?? $solicitudes[$k]['estado']) ?>.</p>
  <?php endif; endforeach; ?>
  <?php if ($puedeComision): ?>
    <form method="post" action="<?= e(url('metas/tarea/' . (int) $e['id'] . '/comision')) ?>" style="display:grid;gap:10px;max-width:560px">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <?php
      $campo = 'integrantes[]'; $url = url('metas/personas'); $seleccion = $comision['miembros'] ?? []; $id = 'integrantes'; $max = 3; $libre = false; $valor = 'id';
      $placeholder = 'Escribe el nombre o correo del profesor…'; $etiqueta = 'Integrantes (hasta 3)';
      include dirname(__DIR__, 3) . '/Views/selector_personas.php';
      ?>
      <div><button class="btn btn-primario"><?= $comision ? 'Guardar cambios' : 'Formar la comisión' ?></button></div>
      <?php if ($comision): ?><p class="texto-suave" style="margin:0"><small>Para quitar la comisión, quita a sus integrantes y guarda.</small></p><?php endif; ?>
    </form>
  <?php elseif (!$comision): ?>
    <div class="ux-empty">Aún no hay comisión.</div>
  <?php endif; ?>
</section>

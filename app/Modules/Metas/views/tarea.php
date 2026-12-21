<?php
use App\Core\Auth;
use App\Modules\Metas\Services\Comisiones;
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
  <?php
  $est = $comision['estado'] ?? 'abierta';
  $etq = ['invitado' => ['Invitación enviada', '#e6eefb'], 'aceptado' => ['Aceptó', '#e5f3e8'], 'rechazado' => ['Rechazó', '#fbe7e5']];
  $activos = $comision ? count(array_filter($comision['miembros'], static fn($m) => $m['estado'] !== 'rechazado')) : 0;
  $ids = array_map('intval', array_column($comision['miembros'] ?? [], 'id'));
  ?>
  <h2>Comisión de <?= (int) $e['anio'] ?> <small class="texto-suave">· <?= e(Comisiones::ESTADOS[$est]) ?></small></h2>
  <p class="texto-suave" style="margin-top:0">Hasta tres profesores atienden esta tarea durante el año. Los profesores se proponen con el QR de la ficha
    (<a href="<?= e(url('metas/proponer/' . (int) $e['id'])) ?>">página de la ficha</a>); la coordinación elige e invita, ellos confirman y la solicitud entra
    a los HH. Consejos un mes antes del inicio (a partir del <?= e(date('d/m/Y', strtotime($envioDesde))) ?>). Con la comisión aprobada, ella sube las evidencias y la
    coordinación las acepta o regresa; al aceptarse todas, va a los Consejos la constancia de cumplimiento.</p>

  <?php if ($comision && $comision['miembros']): ?>
    <h3>Integrantes</h3>
    <?php foreach ($comision['miembros'] as $m): ?>
      <div class="ta-fila" style="display:flex;justify-content:space-between;gap:8px;align-items:center;padding:6px 0;border-bottom:1px dashed #eef1ee">
        <span><?= e((string) $m['nombre']) ?> <span style="padding:1px 8px;border-radius:8px;font-size:12px;background:<?= $etq[$m['estado']][1] ?>"><?= e($etq[$m['estado']][0]) ?></span></span>
        <?php if ($administra && $est === 'abierta'): ?>
          <form method="post" action="<?= e(url('metas/tarea/' . (int) $e['id'] . '/comision')) ?>">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="accion" value="quitar"><input type="hidden" name="usuario" value="<?= (int) $m['id'] ?>">
            <button class="btn" style="padding:2px 10px">Quitar</button></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($administra && $est === 'abierta'): ?>
    <h3>Se propusieron (<?= count($propuestos) ?>)</h3>
    <?php if (!$propuestos): ?><div class="ux-empty">Nadie se ha propuesto todavía.</div><?php endif; ?>
    <?php foreach ($propuestos as $p): ?>
      <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;padding:6px 0;border-bottom:1px dashed #eef1ee">
        <span><?= e((string) $p['nombre']) ?> <small class="texto-suave"><?= e(date('d/m/Y', strtotime((string) $p['creado_en']))) ?></small></span>
        <?php if (!in_array((int) $p['id'], $ids, true) && $activos < Comisiones::MAX): ?>
          <form method="post" action="<?= e(url('metas/tarea/' . (int) $e['id'] . '/comision')) ?>">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="accion" value="invitar"><input type="hidden" name="integrantes[]" value="<?= (int) $p['id'] ?>">
            <button class="btn btn-primario" style="padding:2px 10px">Invitar</button></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if ($activos < Comisiones::MAX): ?>
      <form method="post" action="<?= e(url('metas/tarea/' . (int) $e['id'] . '/comision')) ?>" style="display:grid;gap:10px;max-width:560px;margin-top:12px">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="accion" value="invitar">
        <?php
        $campo = 'integrantes[]'; $url = url('metas/personas'); $seleccion = []; $id = 'integrantes'; $max = Comisiones::MAX - $activos; $libre = false; $valor = 'id';
        $placeholder = 'Escribe el nombre o correo del profesor…'; $etiqueta = 'Invitar a alguien que no se propuso';
        include dirname(__DIR__, 3) . '/Views/selector_personas.php';
        ?>
        <div><button class="btn">Enviar invitación</button></div>
      </form>
    <?php endif; ?>
    <?php if ($comision && $comision['aceptados']): ?>
      <form method="post" action="<?= e(url('metas/tarea/' . (int) $e['id'] . '/comision')) ?>" style="margin-top:14px">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="accion" value="enviar">
        <button class="btn btn-primario"<?= date('Y-m-d') < $envioDesde ? ' disabled' : '' ?>>Firmar y enviar la solicitud a los HH. Consejos</button>
        <p class="texto-suave" style="margin:4px 0 0"><small>Ya no cambian sus integrantes. Se avisa a quienes se propusieron y no quedaron, con el enlace a los catálogos.</small></p>
      </form>
    <?php endif; ?>
  <?php elseif (!$comision): ?>
    <div class="ux-empty">Aún no hay comisión.</div>
  <?php endif; ?>

  <?php foreach (['asignacion' => 'Solicitud de la comisión', 'cumplimiento' => 'Constancia de cumplimiento'] as $k => $txt): if (!empty($solicitudes[$k])): ?>
    <p><?= e($txt) ?>: solicitud <?= e((string) $solicitudes[$k]['folio']) ?>, <?= e($estadoSol[$solicitudes[$k]['estado']] ?? $solicitudes[$k]['estado']) ?>.</p>
  <?php endif; endforeach; ?>
  <?php if ($apruebaSA && in_array($est, ['enviada', 'cumplida'], true)): ?>
    <form method="post" action="<?= e(url('metas/tarea/' . (int) $e['id'] . '/comision')) ?>" style="margin-top:10px">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="accion" value="<?= $est === 'enviada' ? 'aprobar' : 'constancia' ?>">
      <button class="btn btn-primario"><?= $est === 'enviada' ? 'Aprobar la comisión (avalada por los HH. Consejos)' : 'Emitir la constancia (validada por los HH. Consejos)' ?></button>
      <p class="texto-suave" style="margin:4px 0 0"><small>Genera el oficio con los nombres y lo manda a «Por firmar»: firma el Subdirector Académico como Secretario y después el Director como Presidente.</small></p>
    </form>
  <?php endif; ?>
</section>

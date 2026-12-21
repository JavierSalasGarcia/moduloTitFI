<?php
/**
 * Metas para un profesor sin puesto de área: los catálogos de comisiones por tipo de meta y el seguimiento de las suyas.
 * Hoy el único tipo es el Plan de Desarrollo; otro tipo de metas se agrega como otra entrada de $tipos.
 * Variables: $areas (puesto => fichas), $mias (Comisiones::delProfesor).
 */
use App\Modules\Metas\Services\Comisiones;
use App\Modules\Metas\Services\Fichas;
use App\Modules\Metas\Services\Metas;

$tipos = [
    'plan' => ['titulo' => 'Plan de Desarrollo 2026-2030', 'areas' => $areas, 'mias' => $mias],
];
$colorEstado = ['aceptada' => '#e5f3e8', 'enviada' => '#e6eefb', 'observaciones' => '#fdf0dc'];
?>
<style>
  .pf-fila{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid #e3e8e3}
  .pf-num{display:inline-block;background:#2c5234;color:#fff;font-weight:700;padding:1px 8px;border-radius:6px;font-size:13px}
  .pf-chip{display:inline-block;padding:1px 8px;border-radius:8px;font-size:12px;background:#eef4ee;margin:2px 2px 0 0}
</style>

<?php foreach ($tipos as $t): ?>
<h2 style="margin:6px 0 10px"><?= e($t['titulo']) ?></h2>

<section class="tarjeta">
  <h3 style="margin-top:0">Mis comisiones</h3>
  <?php if (!$t['mias']): ?>
    <div class="ux-empty">Aún no participas en ninguna comisión. Busca una ficha en los catálogos de abajo y postúlate como Responsable o colaborador.</div>
  <?php endif; ?>
  <?php foreach ($t['mias'] as $c): ?>
    <div style="padding:10px 0;border-bottom:1px solid #e3e8e3">
      <div><?php if ($c['ficha'] !== ''): ?><span class="pf-num"><?= e($c['ficha']) ?></span> <?php endif; ?>
        <a href="<?= e(url($c['enlace'])) ?>"><strong><?= e((string) $c['metas']) ?></strong></a> (<?= (int) $c['anio'] ?>)</div>
      <div style="margin:4px 0"><?= e(mb_strimwidth((string) $c['actividad'], 0, 160, '…')) ?></div>
      <span class="pf-chip"><?= $c['mi_estado'] === 'postulado' ? 'Te postulaste como ' . e(mb_strtolower(Comisiones::PAPELES[$c['mi_papel']] ?? '')) : e(Comisiones::PAPELES[$c['mi_papel']] ?? '') ?></span>
      <span class="pf-chip"><?= e($c['situacion']) ?></span>
      <?php if (in_array($c['estado'] ?? '', ['aprobada', 'cumplida', 'constancia'], true) && $c['mi_estado'] === 'aceptado'): ?>
        <div style="margin-top:6px"><small class="texto-suave">Entregas:</small>
          <?php $vistos = []; foreach ($c['entregas'] as $p): if (isset($vistos[(int) $p['trimestre']])) { continue; } $vistos[(int) $p['trimestre']] = true; ?>
            <span class="pf-chip" style="background:<?= $colorEstado[$p['estado']] ?? '#f4f4f4' ?>">T<?= (int) $p['trimestre'] ?> · <?= e(Metas::ESTADOS[$p['estado']] ?? '') ?></span>
          <?php endforeach; ?>
          <a href="<?= e(url($c['enlace'])) ?>">Panel de seguimiento →</a></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>

<section class="tarjeta" style="margin-top:16px">
  <h3 style="margin-top:0">Catálogos de comisiones <?= Fichas::ANIO ?></h3>
  <p class="texto-suave" style="margin-top:0">Cada ficha es una tarea que atiende durante el año una comisión con un Responsable y colaboradores. Abre el PDF,
    elige una ficha y escanea su QR (o ábrelo desde el PDF) para postularte; la coordinación responsable decide los papeles y envía las invitaciones.</p>
  <?php foreach ($t['areas'] as $p => $n): ?>
    <div class="pf-fila"><span><strong><?= e(Fichas::nombreCatalogo($p)) ?></strong> <small class="texto-suave">· <?= (int) $n ?> ficha<?= $n === 1 ? '' : 's' ?></small></span>
      <a class="btn" href="<?= e(url('metas/catalogo/' . $p)) ?>" target="_blank" rel="noopener">PDF</a></div>
  <?php endforeach; ?>
</section>
<?php endforeach; ?>

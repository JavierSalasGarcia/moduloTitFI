<?php
use App\Core\Auth;
use App\Modules\Metas\Services\Comisiones;
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;

$acts = json_decode((string) $e['actividades'], true) ?: [];
[$ini, $fin] = Comisiones::vigencia($anio);
$tris = array_values(array_unique(array_map('intval', array_column($anio, 'trimestre'))));
$metas = array_values(array_unique(array_map(static fn($p) => $p['meta_id'] . ': ' . $p['texto'], $anio)));
?>
<p><a href="<?= e(url('metas/catalogo')) ?>">← Catálogo de comisiones</a></p>

<section class="tarjeta">
  <small class="texto-suave">Comisión <?= (int) $e['anio'] ?> · <?= e(Puestos::nombre($e['puesto'])) ?></small>
  <?php if ($acts): foreach ($acts as $a): ?>
    <h2 style="margin:8px 0 2px"><?= e((string) ($a['descripcion'] ?? '')) ?></h2>
    <?php if (!empty($a['evidencia'])): ?><p class="texto-suave" style="margin:0">Evidencia de cumplimiento: <?= e((string) $a['evidencia']) ?></p><?php endif; ?>
  <?php endforeach; else: ?>
    <h2 style="margin:8px 0 2px"><?= e((string) $e['texto']) ?></h2>
  <?php endif; ?>
  <p style="margin-top:12px">Vigencia: del <strong><?= e(Comisiones::fechaLarga($ini)) ?></strong> al <strong><?= e(Comisiones::fechaLarga($fin)) ?></strong>
    (<?= count($tris) ?> de <?= (int) $e['anio'] === Metas::FIN ? 3 : 4 ?> trimestres).</p>
  <div style="overflow-x:auto"><table class="tabla" style="width:100%;border-collapse:collapse;font-size:14px">
    <thead><tr><th style="text-align:left">Trimestre</th><th style="text-align:left">Meta</th><th style="text-align:left">Se requiere</th><th style="text-align:left">Fecha límite</th></tr></thead><tbody>
    <?php foreach ($anio as $p): ?>
      <tr><td><?= (int) $p['trimestre'] ?>.º</td><td><?= e((string) $p['meta_id']) ?></td><td><?= e(Metas::cantidad($p)) ?></td><td><?= e(date('d/m/Y', strtotime((string) $p['fecha_limite']))) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <p class="texto-suave"><small><?= e(implode(' / ', $metas)) ?></small></p>
</section>

<section class="tarjeta" style="margin-top:16px">
  <?php if ($mi === 'invitado' && ($comision['estado'] ?? '') === 'abierta'): ?>
    <h2 style="margin-top:0">Te invitaron a esta comisión</h2>
    <p>La <?= e(Puestos::nombre($e['puesto'])) ?> te invita a formar parte de la comisión. Al aceptar, la solicitud irá a los HH. Consejos Académico y de Gobierno;
      con su aprobación recibirás el oficio de comisión y, al concluir, la constancia de cumplimiento.</p>
    <form method="post" action="<?= e(url('metas/proponer/' . (int) $e['id'])) ?>" style="display:flex;gap:8px;flex-wrap:wrap">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <button class="btn btn-primario" name="accion" value="aceptar">Aceptar la invitación</button>
      <button class="btn" name="accion" value="rechazar">Rechazar</button>
    </form>
  <?php elseif ($mi === 'aceptado'): ?>
    <h2 style="margin-top:0">Formas parte de esta comisión</h2>
    <p>Estado: <strong><?= e(Comisiones::ESTADOS[$comision['estado']] ?? '') ?></strong>.
      <?php if (in_array($comision['estado'], ['aprobada', 'cumplida', 'constancia'], true)): ?><a href="<?= e(url('metas/tarea/' . (int) $e['id'])) ?>">Ver la tarea y subir evidencias</a><?php endif; ?></p>
  <?php elseif (!$disponible): ?>
    <h2 style="margin-top:0">Esta comisión ya no está disponible</h2>
    <p>Ya quedó integrada. Puedes buscar otra en el <a href="<?= e(url('metas/catalogo')) ?>">catálogo de comisiones</a>.</p>
  <?php elseif ($propuesto): ?>
    <h2 style="margin-top:0">Ya te propusiste</h2>
    <p>La <?= e(Puestos::nombre($e['puesto'])) ?> verá tu propuesta; si te elige, te llegará la invitación para confirmarla.</p>
    <form method="post" action="<?= e(url('metas/proponer/' . (int) $e['id'])) ?>">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn" name="accion" value="retirar">Retirar mi propuesta</button>
    </form>
  <?php else: ?>
    <h2 style="margin-top:0">¿Quieres formar parte de esta comisión?</h2>
    <p>Es de hasta tres profesores. La <?= e(Puestos::nombre($e['puesto'])) ?> elige a los integrantes entre quienes se propongan y les envía la invitación.</p>
    <form method="post" action="<?= e(url('metas/proponer/' . (int) $e['id'])) ?>">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-primario" name="accion" value="proponer">Proponerme para esta comisión</button>
    </form>
  <?php endif; ?>
  <?php if ($administra): ?><p style="margin-top:12px"><a href="<?= e(url('metas/tarea/' . (int) $e['id'] . '#comision')) ?>">Administrar la comisión →</a></p><?php endif; ?>
</section>

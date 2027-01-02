<?php
/** @var array $s @var bool $esAlumno @var bool $esRevisor */
use App\Modules\Reinscripciones\Services\Formato;
use App\Modules\Reinscripciones\Services\Reinscripciones;
$fechaHora = static fn(?string $d): string => $d ? date('d/m/Y H:i', strtotime($d) ?: 0) : '';
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars()); ?>
<p style="margin:0 0 10px"><a href="<?= e(url($esRevisor && !$esAlumno ? 'reinscripciones/revision' : 'reinscripciones')) ?>">← Volver</a></p>
<style>.rei-tabla{width:100%;border-collapse:collapse}.rei-tabla td,.rei-tabla th{padding:6px;border-bottom:1px solid var(--gris-100,#eee);text-align:left;vertical-align:top}</style>
<section class="card" style="padding:20px">
  <h2 style="margin:0 0 4px;font-size:24px"><?= e(Formato::titulo($s)) ?> <span class="chip"><?= e(Reinscripciones::ESTADOS[$s['estado']] ?? $s['estado']) ?></span></h2>
  <p class="texto-suave" style="margin:0 0 10px"><?= e($s['ambito_nombre']) ?> · <?= e($s['alumno']) ?> · Cuenta <?= e($s['cuenta']) ?> · Plan <?= e($s['plan_version']) ?>
    <?= $s['enviada_en'] ? ' · Enviada ' . e($fechaHora($s['enviada_en'])) : '' ?><?= $s['resuelta_en'] ? ' · Resuelta ' . e($fechaHora($s['resuelta_en'])) : '' ?>
    <?= $s['consecutivo'] ? ' · Consecutivo <strong>' . e(Formato::folio($s)) . '</strong>' : '' ?></p>

  <?php if ($s['motivo'] !== ''): ?><p style="margin:0 0 8px"><strong><?= $s['tipo'] === 'baja_temporal' ? 'Motivo de la baja temporal' : 'Comentario del alumno' ?>:</strong> <?= e($s['motivo']) ?></p><?php endif; ?>
  <?php include __DIR__ . '/_movimientos.php'; ?>
  <?php if ($semana): ?><div style="margin-top:18px"><?php include __DIR__ . '/_semana.php'; ?></div><?php endif; ?>
  <?php if ($s['observaciones'] !== ''): ?><p style="margin:12px 0 0;white-space:pre-line"><strong>Observaciones de la revisión:</strong> <?= e($s['observaciones']) ?></p><?php endif; ?>

  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
    <?php if ($s['estado'] === 'autorizada'): ?>
      <a class="btn btn-primario" href="<?= e(url('reinscripciones/solicitudes/' . (int) $s['id'] . '/pdf')) ?>" target="_blank" rel="noopener">Formato para imprimir (PDF)</a>
      <?php if ($esAlumno): ?><small class="texto-suave" style="align-self:center">Imprímelo, recórtalo por la línea punteada y entrega a Servicios Escolares la «Copia para Servicios Escolares». Conserva la otra mitad.</small><?php endif; ?>
    <?php elseif ($s['estado'] === 'no_autorizada' && $esAlumno): ?>
      <p class="texto-suave" style="margin:0">Ningún movimiento procedió, así que no se genera formato. Si tienes dudas, acude a la Coordinación.</p>
    <?php elseif ($s['estado'] === 'devuelta' && $esAlumno): ?>
      <a class="btn btn-primario" href="<?= e(url('reinscripciones/solicitud/' . $s['ambito'])) ?>">Corregir y reenviar</a>
    <?php elseif (in_array($s['estado'], ['enviada', 'reenviada'], true) && $esRevisor): ?>
      <a class="btn btn-primario" href="<?= e(url('reinscripciones/revision/' . (int) $s['id'])) ?>">Revisar y decidir</a>
    <?php endif; ?>
  </div>
</section>

<?php
/** @var ?array $s @var string $codigo */
use App\Modules\Reinscripciones\Services\Formato;
?>
<style>.rei-tabla{width:100%;border-collapse:collapse}.rei-tabla td,.rei-tabla th{padding:6px;border-bottom:1px solid var(--gris-100,#eee);text-align:left;vertical-align:top}</style>
<section class="card" style="padding:20px;max-width:860px;margin:0 auto">
  <h2 style="margin:0 0 8px;font-size:20px">Verificación del formato de reinscripción</h2>
  <?php if ($s): ?>
    <p style="margin:0 0 10px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:10px 12px"><strong>Formato auténtico.</strong> Compara cada dato con el papel: si algo no coincide, el formato fue alterado.</p>
    <p style="margin:0 0 4px"><strong><?= e(Formato::titulo($s)) ?></strong> · <?= e($s['ambito_nombre']) ?></p>
    <p style="margin:0 0 4px">Alumno: <strong><?= e($s['alumno']) ?></strong> · Cuenta <strong><?= e($s['cuenta']) ?></strong> · Plan <?= e($s['plan_version']) ?></p>
    <p style="margin:0 0 4px">Consecutivo <strong><?= e(Formato::folio($s)) ?></strong> · Autorizó <?= e(\App\Core\Persona::conGrado((string) ($s['revisor']['grado'] ?? ''), (string) ($s['revisor']['nombre'] ?? ''))) ?> el <?= e(date('d/m/Y', strtotime((string) $s['resuelta_en']) ?: 0)) ?></p>
    <?php include __DIR__ . '/_movimientos.php'; ?>
    <?php if ($s['observaciones'] !== ''): ?><p style="margin:12px 0 0"><strong>Observaciones:</strong> <?= e($s['observaciones']) ?></p><?php endif; ?>
  <?php else: ?>
    <?php if ($codigo !== ''): ?><p style="margin:0 0 10px;background:#fef2f2;border:1px solid #f3c1c1;border-radius:8px;padding:10px 12px">No existe un formato autorizado con el código <strong><?= e($codigo) ?></strong>.</p><?php endif; ?>
    <form method="get" action="<?= e(url('reinscripciones/verificar')) ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
      <label>Código impreso en el formato<input type="text" name="codigo" maxlength="20" required autocomplete="off" style="text-transform:uppercase"></label>
      <button class="btn btn-primario" type="submit">Verificar</button>
    </form>
  <?php endif; ?>
</section>

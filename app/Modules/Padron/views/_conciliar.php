<?php
/**
 * Dos cuentas con el mismo número: cada una se nombra por su correo, nunca «esta» o «la otra».
 * @var array<string,mixed> $a caso de Detalle::completar() @var string $csrf @var callable $fecha @var callable $situacion
 */
use App\Modules\Padron\Services\Detalle;

$p = $a['padron'][0] ?? null;
$numero = (string) $a['cuenta'];
$cuentas = $a['conservar'] === 'otra' ? ['otra', 'propia'] : ['propia', 'otra'];
$sicde = static fn(?bool $ok): string => $ok === null ? '' : ($ok ? '<br><span class="val-si">✓ igual que SICDE</span>' : '<br><span class="val-no">≠ distinto de SICDE</span>');
?>
<div class="val-problema"><strong><?= e($a['problema']) ?></strong>
  <?php if ($a['conservar']): $queda = $a[$a['conservar']]; $baja = $a[$a['conservar'] === 'propia' ? 'otra' : 'propia']; ?>
  <p style="margin:8px 0 4px"><strong>Recomendación:</strong> conservar la cuenta de <strong class="val-correo"><?= e($queda['email']) ?></strong>, con los datos de SICDE, y deshabilitar la de <strong class="val-correo"><?= e($baja['email']) ?></strong>.</p>
  <?php endif; ?>
  <p style="margin:4px 0 0"><?= e($a['consejo']) ?></p>
</div>

<div class="val-sicde"><h5>Datos de SICDE (los que valen)</h5>
  <?php if ($p): ?><p><strong><?= e($p['nombre']) ?></strong> · Número de cuenta <?= e($p['cuenta']) ?><br>
    <?php foreach ($a['padron'] as $x): ?><?= e($x['plan_version']) ?> · ingreso <?= e($x['periodo_inicio']) ?> · <?= e($situacion($x)) ?><br><?php endforeach; ?></p>
  <?php else: ?><p class="val-no">SICDE no tiene registro con el número <?= e($numero) ?>.</p><?php endif; ?>
</div>

<div class="val-cuentas">
  <?php foreach ($cuentas as $k): $c = $a[$k]; $destino = $a['conservar'] ? ($a['conservar'] === $k ? 'queda' : 'baja') : ''; ?>
  <section class="val-cuenta<?= $destino ? ' val-' . $destino : '' ?>">
    <?php if ($destino): ?><p class="val-destino"><?= $destino === 'queda' ? 'Se conserva' : 'Se deshabilita' ?></p><?php endif; ?>
    <h5 class="val-correo"><?= e($c['email']) ?></h5>
    <p style="margin:0 0 8px"><?= $c['verificado'] ? '<span class="val-si">✓ correo verificado</span>' : '<span class="val-no">✗ correo sin verificar</span>' ?></p>
    <dl>
      <dt>Nombre</dt><dd><?= $p ? Detalle::marcar((string) $c['nombre'], (string) $p['nombre']) : e($c['nombre']) ?><?= $sicde($p ? $c['nombre_sicde'] : null) ?></dd>
      <dt>Número de cuenta</dt><dd><?= e($numero) ?><?= $sicde($p ? true : null) ?></dd>
      <dt>Carrera</dt><dd><?= !empty($c['siglas']) ? e($c['siglas'] . ' · ' . $c['programa']) : 'Sin registrar' ?><?= $sicde($c['carrera_sicde']) ?></dd>
      <dt>Se registró</dt><dd><?= e($fecha($c['creado_en'])) ?></dd>
      <dt>Última actividad</dt><dd><?= e($fecha($c['actividad'])) ?></dd>
      <dt>Trámites y solicitudes</dt><dd><?= $c['registros'] ? (int) $c['registros'] . ' registro' . ($c['registros'] === 1 ? '' : 's') : 'Ninguno' ?></dd>
    </dl>
  </section>
  <?php endforeach; ?>
</div>

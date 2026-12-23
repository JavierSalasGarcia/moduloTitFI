<?php
/** @var array $solicitudes @var bool $esAdmin @var array $llaves @var array $cuentas @var ?array $nueva @var int $dias @var string $direccion @var string $folio @var bool $reciente */
$csrf = '<input type="hidden" name="_csrf" value="' . e(\App\Core\Auth::csrfToken()) . '">';
$fecha = static fn(?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '—';
?>
<?php require __DIR__ . '/_llave_estilo.php'; ?>
<p style="max-width:900px">Con una llave, un asistente de inteligencia artificial consulta y opera Traza FI como la persona dueña de la cuenta: ve lo mismo que ella y pide confirmación antes de cambiar algo. Cada llave dura <?= $dias ?> días.</p>

<?php require __DIR__ . '/_llave_nueva.php'; ?>
<section class="lm-caja" id="solicitudes">
  <h2>Solicitudes</h2>
  <?php if (!$solicitudes): ?><p>Todavía no hay solicitudes.</p><?php endif; ?>
  <?php $anteriores = array_filter($solicitudes, static fn(array $s): bool => $s['estado'] !== 'pendiente');
  foreach ($solicitudes as $s): if ($s['estado'] !== 'pendiente') { continue; } ?>
  <form class="lm-sol" method="post" action="<?= e(url('seguridad/llaves-mcp/solicitudes/' . (int) $s['id'])) ?>"><?= $csrf ?>
    <p><strong><?= e((string) $s['nombre']) ?></strong> <small><?= e(ucfirst((string) $s['rol']) . ($s['programa'] ? ' · ' . $s['programa'] : '') . ($s['area'] ? ' · ' . $s['area'] : '') . ' · ' . $s['email'] . ' · ' . $fecha($s['creado_en'])) ?></small></p>
    <p><?= nl2br(e((string) $s['motivo'])) ?></p>
    <div class="lm-form"><label>Nota para la persona (opcional)<input type="text" name="nota" maxlength="400"></label>
      <button class="btn btn-primario" name="decision" value="aprobar">Aprobar</button><button class="btn" name="decision" value="negar">Negar</button></div>
  </form>
  <?php endforeach; ?>
  <?php if ($anteriores): ?><details><summary>Respondidas (<?= count($anteriores) ?>)</summary><ul class="lm-pasos">
    <?php foreach ($anteriores as $s): ?><li><?= e($s['nombre'] . ' · ' . ucfirst((string) $s['estado']) . ' el ' . $fecha($s['resuelto_en']) . ($s['resolvio'] ? ' por ' . $s['resolvio'] : '')) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
</section>

<?php if ($esAdmin): ?>
<section class="lm-caja">
  <h2>Generar una llave</h2>
  <?php if (!$cuentas): ?><p>No hay cuentas autorizadas para usar el MCP.</p>
  <?php elseif (!$reciente): ?><p>Por seguridad, cierra sesión y vuelve a entrar para generar una llave.</p>
  <?php else: ?>
  <form class="lm-form" method="post" action="<?= e(url('seguridad/llaves-mcp')) ?>">
    <?= $csrf ?><input type="hidden" name="folio" value="<?= e($folio) ?>">
    <label>Cuenta autorizada
      <select name="usuario_id" required><?php foreach ($cuentas as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['nombre'] . ' · ' . $c['email']) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn-primario">Generar llave de <?= $dias ?> días</button>
  </form>
  <?php endif; ?>
</section>

<section class="lm-caja">
  <h2>Llaves emitidas</h2>
  <?php if (!$llaves): ?><p>Todavía no hay llaves.</p><?php else: ?>
  <table class="lm-tabla">
    <thead><tr><th>Cuenta</th><th>Creada</th><th>Vence</th><th>Último uso</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($llaves as $l): $activa = $l['revocado_en'] === null && $l['vence_en'] >= date('Y-m-d'); ?>
      <tr><td class="cuenta"><strong><?= e((string) $l['nombre']) ?></strong><br><small><?= e((string) $l['email']) ?></small></td>
        <td data-t="Creada"><?= $fecha($l['creado_en']) ?></td><td data-t="Vence"><?= $fecha($l['vence_en']) ?></td><td data-t="Último uso"><?= $l['ultimo_uso'] ? $fecha($l['ultimo_uso']) : 'Sin uso' ?></td>
        <td data-t="Estado"><span class="lm-chip<?= $activa ? ' si' : '' ?>"><?= $l['revocado_en'] !== null ? 'Revocada el ' . $fecha($l['revocado_en']) : ($activa ? 'Vigente' : 'Vencida') ?></span></td>
        <td><?php if ($activa): ?><form method="post" action="<?= e(url('seguridad/llaves-mcp/' . (int) $l['id'] . '/revocar')) ?>" onsubmit="return confirm('¿Revocar esta llave? El asistente que la usa dejará de entrar.')"><?= $csrf ?><button class="btn btn-mini">Revocar</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_llave_antigravity.php'; ?>
<?php endif; ?>

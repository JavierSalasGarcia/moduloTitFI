<?php
/** @var bool $permitida @var ?array $solicitud @var ?array $llave @var ?array $nueva @var int $dias @var string $direccion @var string $folio @var bool $reciente */
$csrf = '<input type="hidden" name="_csrf" value="' . e(\App\Core\Auth::csrfToken()) . '">';
$fecha = static fn(?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '—';
$estado = $solicitud['estado'] ?? '';
?>
<?php require __DIR__ . '/_llave_estilo.php'; ?>
<p style="max-width:900px">Con tu llave, un asistente de inteligencia artificial como Antigravity consulta y opera Traza FI por ti: ve lo mismo que tú y te pide confirmación antes de cambiar algo.</p>

<?php require __DIR__ . '/_llave_nueva.php'; ?>

<?php if (!$permitida): ?>
<section class="lm-caja">
  <?php if ($estado === 'pendiente'): ?>
  <h2>Tu solicitud está en revisión</h2>
  <p style="margin:0">La enviaste el <?= $fecha($solicitud['creado_en']) ?>. Te llega una notificación cuando la respondan.</p>
  <?php else: ?>
  <h2>Solicitar llave MCP</h2>
  <?php if ($estado !== ''): ?><p class="flash flash-alerta"><?= $estado === 'negada' ? 'Tu solicitud anterior no se aprobó.' : 'La administración revocó tu llave.' ?><?= $solicitud['nota'] && $estado === 'negada' ? ' Nota: ' . e((string) $solicitud['nota']) : '' ?> Puedes solicitarla de nuevo.</p><?php endif; ?>
  <form class="lm-form" method="post" action="<?= e(url('seguridad/mi-llave-mcp/solicitar')) ?>"><?= $csrf ?>
    <label style="max-width:none;flex-basis:100%">¿Para qué la usarás?<textarea name="motivo" rows="3" maxlength="400" minlength="10" required></textarea></label>
    <button class="btn btn-primario">Solicitar llave MCP</button>
  </form>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="lm-caja">
  <h2>Tu llave</h2>
  <?php if ($llave): ?>
  <p><span class="lm-chip<?= $llave['vencida'] ? '' : ' si' ?>"><?= $llave['vencida'] ? 'Vencida' : 'Vigente' ?></span> <?= $llave['vencida'] ? 'Venció' : 'Vence' ?> el <strong><?= $fecha($llave['vence_en']) ?></strong>. Último uso: <?= $llave['ultimo_uso'] ? e(date('d/m/Y H:i', strtotime((string) $llave['ultimo_uso']))) . ' h' : 'sin uso' ?>.</p>
  <?php else: ?><p>Tu solicitud está aprobada. Genera tu llave: se muestra una sola vez y dura <?= $dias ?> días.</p><?php endif; ?>
  <?php if ($nueva): ?>
  <?php elseif (!$reciente): ?><p>Por seguridad, cierra sesión y vuelve a entrar para generar <?= $llave ? 'otra' : 'tu llave' ?>.</p>
  <?php else: ?>
  <form style="display:inline" method="post" action="<?= e(url('seguridad/mi-llave-mcp/generar')) ?>"<?= $llave ? ' data-confirm="La llave anterior deja de servir. ¿Generar otra?"' : '' ?>><?= $csrf ?><input type="hidden" name="folio" value="<?= e($folio) ?>">
    <button class="btn btn-primario"><?= $llave ? 'Generar otra' : 'Generar mi llave' ?></button></form>
  <?php endif; ?>
  <?php if ($llave && !$llave['vencida']): ?><form style="display:inline" method="post" action="<?= e(url('seguridad/mi-llave-mcp/revocar')) ?>" data-confirm="El asistente que la usa dejará de entrar. ¿Revocarla?"><?= $csrf ?><button class="btn">Revocar</button></form><?php endif; ?>
</section>
<?php require __DIR__ . '/_llave_antigravity.php'; ?>
<?php endif; ?>

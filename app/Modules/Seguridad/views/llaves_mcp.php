<?php
/** @var array $llaves @var array $cuentas @var ?array $nueva @var int $dias @var string $direccion @var string $folio @var bool $reciente */
$csrf = '<input type="hidden" name="_csrf" value="' . e(\App\Core\Auth::csrfToken()) . '">';
$fecha = static fn(?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '—';
$config = static fn(string $llave): string => (string) json_encode(['mcpServers' => ['trazafi' => ['serverUrl' => $direccion, 'headers' => ['Authorization' => 'Bearer ' . $llave]]]],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
<style>
.lm-caja{background:#fff;border:1px solid #e3e8e3;border-radius:12px;padding:16px 18px;margin:0 0 16px;max-width:980px}
.lm-caja h2{margin:0 0 8px;font-size:18px}
.lm-nueva{border-color:#2f8f4e;border-width:2px}
.lm-codigo{display:block;background:#f3f6f3;border:1px solid #dfe6df;border-radius:8px;padding:10px 12px;font:13.5px/1.5 ui-monospace,Consolas,monospace;white-space:pre-wrap;overflow-wrap:anywhere;margin:6px 0}
.lm-form{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}.lm-form label{display:grid;gap:4px;font-size:14px;flex:1 1 260px;max-width:460px}.lm-form select{width:100%}
.lm-tabla{width:100%;border-collapse:collapse;font-size:14px}.lm-tabla th,.lm-tabla td{padding:9px 8px;border-bottom:1px solid #e3e8e3;text-align:left;vertical-align:top}
.lm-chip{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600;background:#f0f1ee;color:#55645a;white-space:nowrap}.lm-chip.si{background:#e5f3e8;color:#1f5a30}
.lm-pasos{padding-left:20px;margin:6px 0}.lm-pasos li{margin:6px 0}
@media (max-width:700px){.lm-tabla thead{display:none}.lm-tabla tr{display:block;border:1px solid #e3e8e3;border-radius:10px;padding:8px 12px;margin:0 0 10px}.lm-tabla td{display:flex;justify-content:space-between;gap:12px;border:0;padding:4px 0;text-align:right}.lm-tabla td::before{content:attr(data-t);color:#55645a;text-align:left}.lm-tabla td.cuenta{display:block;text-align:left}.lm-tabla td.cuenta::before,.lm-tabla td:empty::before{content:none}}
</style>
<p style="max-width:900px">Con una llave, un asistente de inteligencia artificial consulta y opera Traza FI como la persona dueña de la cuenta: ve lo mismo que ella y pide confirmación antes de cambiar algo. Cada llave dura <?= $dias ?> días.</p>

<?php if ($nueva): ?>
<section class="lm-caja lm-nueva" aria-live="polite">
  <h2>Llave de <?= e($nueva['cuenta']) ?></h2>
  <p><strong>Cópiala ahora: no se vuelve a mostrar.</strong> Equivale a la sesión de esa cuenta; no la pegues en chats ni correos.</p>
  <code class="lm-codigo" id="lm-llave"><?= e($nueva['llave']) ?></code>
  <button class="btn btn-primario" type="button" data-copiar="lm-llave">Copiar la llave</button>
  <h3 style="margin:18px 0 4px">Archivo de Antigravity con la llave puesta</h3>
  <code class="lm-codigo" id="lm-config"><?= e($config($nueva['llave'])) ?></code>
  <button class="btn" type="button" data-copiar="lm-config">Copiar la configuración</button>
</section>
<?php endif; ?>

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

<section class="lm-caja">
  <h2>Conectar Antigravity</h2>
  <ol class="lm-pasos">
    <li>Abre Antigravity y, en el panel del agente, presiona <strong>…</strong> y elige <strong>MCP Servers</strong>. En Antigravity 2.0 está en <strong>Settings → Customizations → Installed MCP Servers</strong>.</li>
    <li>Elige <strong>Manage MCP Servers</strong> y después <strong>View raw config</strong>. Se abre el archivo <code>mcp_config.json</code>.</li>
    <li>Pega la configuración<?= $nueva ? ' de arriba, que ya trae la llave' : ', con tu llave en lugar de <code>mcp_TU_LLAVE</code>' ?>. Si el archivo ya tenía otros servidores, agrega solo el bloque <code>"trazafi"</code> dentro de <code>"mcpServers"</code>.
      <?php if (!$nueva): ?><code class="lm-codigo"><?= e($config('mcp_TU_LLAVE')) ?></code><?php endif; ?></li>
    <li>Guarda el archivo y presiona <strong>Refresh</strong>. Debe aparecer <strong>trazafi</strong> con siete herramientas.</li>
    <li>Prueba con: «Usa Traza FI y dime quién soy y qué tengo pendiente».</li>
  </ol>
</section>
<script>
document.querySelectorAll('[data-copiar]').forEach(function (b) {
  b.addEventListener('click', function () {
    var c = document.getElementById(b.dataset.copiar), antes = b.textContent, listo = function () { b.textContent = 'Copiado'; setTimeout(function () { b.textContent = antes; }, 2000); };
    var marcar = function () { var r = document.createRange(); r.selectNodeContents(c); var s = getSelection(); s.removeAllRanges(); s.addRange(r); };
    if (navigator.clipboard) navigator.clipboard.writeText(c.textContent).then(listo, marcar); else marcar();
  });
});
</script>

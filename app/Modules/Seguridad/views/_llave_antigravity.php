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

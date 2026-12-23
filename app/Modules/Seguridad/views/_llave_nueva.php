<?php /** La llave recién creada, una sola vez. @var ?array $nueva @var string $direccion */
$config = static fn(string $llave): string => (string) json_encode(['mcpServers' => ['trazafi' => ['serverUrl' => $direccion, 'headers' => ['Authorization' => 'Bearer ' . $llave]]]],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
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

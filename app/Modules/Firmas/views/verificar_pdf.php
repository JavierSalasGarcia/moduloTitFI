<?php
/** @var ?array $r */
use App\Core\Auth;
?>
<div style="max-width:680px;margin:0 auto;padding:8px 0">
  <section class="card">
    <h2 style="margin:0 0 6px;font-size:20px">Verificar un PDF firmado en Traza FI</h2>
    <p class="texto-suave" style="margin:0 0 12px">Sube el PDF tal como lo recibiste. La plataforma calcula su huella SHA-256 y la compara con el registro de firmas; el archivo no se guarda. Si alguien lo modificó después de firmarse, la huella ya no coincide.</p>
    <form method="post" action="<?= e(url('verificar-pdf')) ?>" enctype="multipart/form-data" style="display:grid;gap:10px">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <label>PDF a verificar<input type="file" name="pdf" accept="application/pdf" required></label>
      <div><button class="btn btn-primario" type="submit">Verificar</button></div>
    </form>
  </section>
<?php if ($r): ?>
  <section class="card" role="status" aria-live="polite">
  <?php if ($r['estado'] === 'integro'): ?>
    <h3 style="margin:0 0 6px;color:#166534">✔ El archivo es íntegro</h3>
    <p style="margin:0 0 8px">Es exactamente el PDF que salió de la plataforma<?= $r['folio'] ? ' (solicitud ' . e($r['folio']) . ')' : '' ?>. No ha sido modificado desde la última firma que lo incluye.</p>
    <?php if ($r['posteriores'] > 0): ?><p class="texto-suave" style="margin:0 0 8px">Ojo: es una versión intermedia. Después de ella se registraron <?= (int) $r['posteriores'] ?> firma(s) más; la versión vigente es la que contiene todas.</p><?php endif; ?>
    <table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr><th align="left">Orden</th><th align="left">Firmó</th><th align="left">Fecha</th><th align="left">Código</th></tr></thead><tbody>
    <?php foreach ($r['cadena'] as $c): ?><tr><td><?= (int) $c['orden'] ?></td><td><?= e($c['nombre_firmante']) ?></td><td><?= e($c['creado_en']) ?></td><td><code><?= e($c['codigo']) ?></code></td></tr><?php endforeach; ?>
    </tbody></table>
  <?php elseif ($r['estado'] === 'modificado'): ?>
    <h3 style="margin:0 0 6px;color:#b91c1c">✖ El archivo fue modificado</h3>
    <p style="margin:0 0 6px">Este PDF lleva el registro de una firma de Traza FI (código <code><?= e($r['codigo']) ?></code>, firmó <?= e($r['firmante']) ?> el <?= e($r['fecha']) ?>), pero su contenido ya no coincide con ninguna versión que salió de la plataforma. No lo consideres válido: pide una copia a quien te lo envió.</p>
  <?php elseif ($r['estado'] === 'desconocido'): ?>
    <h3 style="margin:0 0 6px;color:#92400e">El archivo no está en el registro</h3>
    <p style="margin:0">Este PDF no coincide con ninguna firma registrada en Traza FI y no trae un código de firma. No salió de la plataforma o es de antes de este registro (los oficios con e.firma o firma autógrafa de la Subdirección se verifican con su propio código QR).</p>
  <?php else: ?>
    <p style="margin:0;color:#b91c1c"><?= e($r['mensaje']) ?></p>
  <?php endif; ?>
    <?php if (!empty($r['sha'])): ?><p class="texto-suave" style="margin:10px 0 0;font-size:12px;word-break:break-all">Huella SHA-256 del archivo subido: <?= e($r['sha']) ?></p><?php endif; ?>
  </section>
<?php endif; ?>
</div>

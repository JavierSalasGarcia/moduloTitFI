<?php /** Invitación a registrarse en las páginas del enlace personal. @var bool $invitar @var string $pagos */ ?>
<?php if ($invitar): ?>
<section class="card" style="padding:24px;margin-top:16px">
  <h2 style="margin:0 0 8px;font-size:16px">¿Aún no tienes cuenta en Traza FI?</h2>
  <p style="margin:0 0 8px">Para confirmar no la necesitas, pero te recomendamos registrarte con tu correo institucional. Con tu cuenta de profesor puedes:</p>
  <ul style="margin:0 0 16px;padding-left:20px;line-height:1.6">
    <li>Recibir en tu celular los avisos y oficios que te corresponden.</li>
    <?php if ($pagos !== ''): ?><li>Ver el monto que te toca por <?= e($pagos) ?>.</li><?php endif; ?>
    <li>Pasar asistencia con código QR y llevar la planeación de tus clases.</li>
    <li>Descargar tus constancias y firmar documentos en línea.</li>
  </ul>
  <p style="margin:0;display:flex;gap:12px;flex-wrap:wrap;align-items:center"><a class="btn" href="<?= url('registro') ?>">Crear mi cuenta</a> <a href="<?= url('login') ?>">Ya tengo cuenta</a></p>
</section>
<?php endif; ?>

<?php
/** Pasos para verificar el correo: página que sustituye a los documentos de una cuenta sin verificar (docs/CUENTAS_SIN_VERIFICAR.md). */
$correo = (string) (\App\Core\Auth::usuario()['email'] ?? '');
$ayuda = 'academica_fi@uaemex.mx';
?>
<ol class="verifica-pasos">
  <li>Pulsa <strong>«Reenviar correo de verificación»</strong>. Te enviaremos un código de 6 dígitos a <strong><?= e($correo) ?></strong>.</li>
  <li>Abre ese correo y busca el mensaje <strong>«Verifica tu correo · Traza FI»</strong>. Si no está, revisa las carpetas de spam, correo no deseado y «Otros».</li>
  <li>Pulsa <strong>«Escribir mi código»</strong> y captura los 6 dígitos. El código dura 10 minutos; si venció, pide otro.</li>
</ol>
<div class="verifica-acciones">
  <form method="post" action="<?= url('cuenta/reenviar') ?>"><input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>"><button type="submit" class="btn btn-primario">Reenviar correo de verificación</button></form>
  <a class="btn" href="<?= url('cuenta/verificar') ?>">Escribir mi código</a>
</div>
<p><strong>¿El correo está mal escrito o ya no lo usas?</strong> Escribe a <a href="mailto:<?= e($ayuda) ?>"><?= e($ayuda) ?></a> (Subdirección Académica) desde tu correo institucional, con tu nombre completo, tu número de cuenta o de empleado y el correo correcto. También ahí te ayudan si el código no llega.</p>

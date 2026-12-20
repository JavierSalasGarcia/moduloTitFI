<?php use App\Core\Auth; $csrf = e(Auth::csrfToken()); $vencida = !empty($vencida); $flash = $vencida ? flash_leer() : null; ?>
<section class="card" style="max-width:560px;<?= $vencida ? 'margin:32px auto;padding:24px' : '' ?>"><h2>Confirma tu dirección de correo</h2>
<?php if ($flash): ?><div class="flash flash-<?= e($flash['tipo']) ?>" role="status"><?= e($flash['mensaje']) ?></div><?php endif; ?>
<?php if ($pendiente): ?>
<?php if ($vencida): ?><p role="alert"><strong>Se cumplió el plazo de <?= \App\Core\AccessControl::PLAZO_DIAS ?> días.</strong> Para volver a entrar a la plataforma, verifica tu correo. Tu cuenta y tus datos se conservan.</p>
<?php elseif (!empty($plazo)): ?><p><strong>Tienes hasta el <?= e(date('d/m/Y \a \l\a\s H:i', $plazo)) ?>.</strong> Después ya no podrás entrar sin verificarlo. Mientras tanto no verás tus documentos ni trámites, ni podrás enviar nada.</p><?php endif; ?>
<p><strong>Cómo verificarlo:</strong></p>
<ol>
  <li>Pulsa «Reenviar correo de verificación» si no tienes uno vigente.</li>
  <li>Abre tu correo <strong><?= e(Auth::usuario()['email']) ?></strong> y busca «Verifica tu correo · Traza FI» (revisa también spam o correo no deseado).</li>
  <li>Escribe aquí el código de 6 dígitos antes de 10 minutos.</li>
</ol>
<form method="post" action="<?= url('cuenta/verificar') ?>" class="formulario"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><label>Código de verificación<input type="text" name="codigo" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required></label><button type="submit" class="btn btn-primario">Verificar mi correo</button></form>
<form method="post" action="<?= url('cuenta/reenviar') ?>" style="margin-top:16px"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><button type="submit" class="btn">Reenviar correo de verificación</button></form>
<p style="margin-top:16px"><strong>¿El correo está mal escrito o el código no llega?</strong> Escribe a <a href="mailto:academica_fi@uaemex.mx">academica_fi@uaemex.mx</a> (Subdirección Académica) desde tu correo institucional, con tu nombre completo, tu número de cuenta o de empleado y el correo correcto.</p>
<?php else: ?><p>Tu cuenta ya tiene habilitado el acceso de escritura según sus permisos.</p><?php endif; ?>
<?php if ($vencida): ?><form method="post" action="<?= url('logout') ?>" style="margin-top:16px"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><button type="submit" class="btn">Salir</button></form>
<?php else: ?><a href="<?= url('') ?>">Volver al inicio</a><?php endif; ?></section>

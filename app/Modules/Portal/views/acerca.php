<section class="card" style="max-width:640px;margin:<?= empty($conSesion) ? '32px auto' : '0' ?>;padding:24px">
  <?= empty($conSesion) ? '<h1>Acerca de Traza FI</h1>' : '<h2>Acerca de Traza FI</h2>' ?>
  <p>Traza FI es una plataforma creada y operada por el Dr. Javier Salas García. Actualmente está en trámite para su uso oficial en la Facultad de Ingeniería de la UAEMEX.</p>
  <h3>Incidencias y mejoras</h3>
  <p>Para reportar un error o proponer una mejora, escribe a <a href="mailto:<?= e($correo) ?>?subject=Traza%20FI"><?= e($correo) ?></a>. Indica en qué página estabas y qué ocurrió. No envíes contraseñas ni códigos de verificación.</p>
  <h3>Privacidad</h3>
  <p><a href="<?= url('assets/docs/aviso-de-privacidad.pdf') ?>" target="_blank" rel="noopener">Aviso de Privacidad Integral (UAEMEX)</a></p>
  <?php if (empty($conSesion)): ?><p><a href="<?= url('login') ?>">Volver al inicio de sesión</a></p><?php endif; ?>
</section>

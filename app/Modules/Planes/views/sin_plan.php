<?php
/** @var string $estado (Planes\Acceso::deSesion) */
[$texto, $boton, $ruta] = [
    'sin_cuenta' => ['Registra tu número de cuenta para ver tu programa de estudios. Con él sabemos en qué carrera y plan estás inscrito.', 'Registrar mi número de cuenta', url('perfil') . '#numero-cuenta'],
    'en_revision' => ['Tu número de cuenta está en revisión de la Subdirección Académica. En cuanto se valide podrás ver aquí tu programa de estudios.', 'Ver mi número de cuenta', url('perfil') . '#numero-cuenta'],
    'sin_correo' => ['Para ver tu programa de estudios, primero verifica tu correo y después registra tu número de cuenta en tu perfil.', 'Verificar mi correo', url('cuenta/verificar')],
    'profesor_pendiente' => ['Tu registro como profesor está en revisión. En cuanto se confirme verás aquí todos los planes de estudio.', '', ''],
][$estado] ?? ['Tu plan de estudios aún no está disponible en Traza FI.', '', ''];
?>
<section class="card" style="padding:24px;max-width:640px">
  <p style="margin:0;font-size:17px"><?= e($texto) ?></p>
  <?php if ($boton !== ''): ?><p style="margin:16px 0 0"><a class="btn btn-primario" href="<?= e($ruta) ?>"><?= e($boton) ?></a></p><?php endif; ?>
</section>

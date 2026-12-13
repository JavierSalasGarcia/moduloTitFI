<?php
use App\Core\Auth;
include __DIR__ . '/_estilos.php';
$csrf = e(Auth::csrfToken());
?>
<div class="tit-cabecera">
  <div>
    <p class="texto-secundario" style="margin:0"><a href="<?= url('titulacion/configuracion') ?>">← Configuración</a></p>
    <p class="texto-secundario">Pega aquí el enlace de YouTube de cada video publicado. Desde ese momento, cada aviso de titulación (correo y Notificaciones) lleva el video que explica lo que se le pide a quien lo recibe: al pasante, el del hito en que va su trámite; a la Coordinación de carrera, revisores, firmantes, sinodales y autoridades, el de su papel. Un video sin enlace simplemente no se menciona.</p>
  </div>
</div>

<form method="post" action="<?= url('titulacion/configuracion/videos') ?>">
  <input type="hidden" name="_csrf" value="<?= $csrf ?>">
  <?php foreach ($filas as $actor => $videos): ?>
  <section class="tarjeta" style="margin-bottom:18px">
    <h2 style="font-size:17px"><?= e($actor) ?></h2>
    <?php foreach ($videos as $clave => $v): ?>
    <label style="display:block;margin:0 0 10px"><?= e($v['titulo']) ?>
      <input type="url" name="video[<?= e($clave) ?>]" value="<?= e($v['url']) ?>" placeholder="https://youtu.be/…" style="width:100%" inputmode="url" autocomplete="off">
    </label>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>
  <button class="btn btn-primario" type="submit">Guardar enlaces</button>
</form>

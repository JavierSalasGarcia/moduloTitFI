<?php /** @var string $codigo @var ?array $g */
use App\Core\Auth; ?>
<p><a href="<?= url('herramientas/mis-asistencias') ?>">← Mis asistencias</a></p>
<section class="card" style="padding:22px;max-width:520px">
<?php if ($g): ?>
  <h3 style="margin-top:0"><?= e($g['materia']) ?></h3>
  <p>Grupo <?= e($g['grupo']) ?> · <?= e($g['programa']) ?> · <?= e($g['periodo']) ?><br>Profesor: <?= e($g['profesor']) ?></p>
  <?php if ($g['abierto']): ?>
  <form method="post" action="<?= url('acuerdos-evaluacion/unirse') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="codigo" value="<?= e($codigo) ?>"><button class="btn btn-primario btn-bloque">Pedir unirme a este grupo</button></form>
  <p class="texto-suave" style="margin-bottom:0">Tu profesor revisa y acepta las solicitudes.</p>
  <?php else: ?><p class="flash flash-alerta" style="margin:0">El grupo ya no recibe solicitudes. Pídele a tu profesor que abra el código.</p><?php endif; ?>
<?php else: ?>
  <?php if ($codigo !== ''): ?><p class="flash flash-error">No hay ningún grupo con ese código. Revísalo con tu profesor.</p><?php endif; ?>
  <form method="get" action="<?= url('acuerdos-evaluacion/unirse') ?>"><label>Código del grupo<input type="text" name="codigo" required maxlength="10" autocomplete="off" autocapitalize="characters" value="<?= e($codigo) ?>" style="font:700 26px ui-monospace,Consolas,monospace;letter-spacing:.14em;text-transform:uppercase;text-align:center"></label>
  <p class="ayuda-form">Son 6 letras y números; te lo da tu profesor. También puedes escanear su QR con la cámara de tu celular.</p>
  <button class="btn btn-primario btn-bloque">Continuar</button></form>
<?php endif; ?>
</section>

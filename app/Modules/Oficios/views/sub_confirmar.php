<?php
/**
 * «Ya lo hice», sin sesión. Muestra lo mínimo (número, asunto e iniciales): el enlace también va en el PDF y puede abrirlo otra persona.
 * Lo que se dice de Traza FI debe existir para el profesorado; al quitar una de esas funciones, quitarla también de aquí.
 * @var ?array $o @var string $iniciales @var bool $hecho @var string $token @var bool $muestra @var bool $invitar @var string $pagos
 */
?>
<div style="max-width:560px;margin:24px auto">
<section class="card" style="padding:24px">
<?php if (!$o): ?>
  <h1 style="margin-top:0;font-size:22px">Página no encontrada</h1>
  <p>Revisa que la dirección esté completa, tal como viene en tu oficio o en tu correo.</p>
<?php else: ?>
  <?php if ($muestra): ?><p class="texto-suave" style="margin:0 0 12px"><strong>Ejemplo.</strong> Así verá esta página cada profesor. Aquí el botón no registra nada.</p><?php endif; ?>
  <p class="texto-suave" style="margin:0 0 4px">Oficio <?= e((string) $o['numero_texto']) ?> · <?= e(\App\Modules\Oficios\Services\Areas::de((string) $o['serie'])['nombre'] ?? 'Facultad de Ingeniería') ?></p>
  <h1 style="margin:0 0 12px;font-size:22px"><?= e((string) $o['asunto']) ?></h1>
  <?php if ($hecho): ?>
    <p role="status" style="font-size:17px;margin-bottom:0"><strong>✓ Gracias. Ya quedó registrado.</strong></p>
  <?php else: ?>
    <p>Dirigido a: <strong><?= e($iniciales) ?></strong><br><span class="texto-suave">Si no son tus iniciales, este enlace es de otra persona: cierra la página.</span></p>
    <p>Si ya hiciste lo que se pide en el oficio, avísanos con este botón.</p>
    <form method="post" action="<?= url('oficios/confirmar/' . $token) ?>">
      <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
      <button class="btn btn-primario" type="<?= $muestra ? 'button' : 'submit' ?>" style="width:100%;min-height:52px;font-size:18px;justify-content:center">Ya lo hice</button>
    </form>
  <?php endif; ?>
<?php endif; ?>
</section>
<?php if ($invitar): ?>
<section class="card" style="padding:24px;margin-top:16px">
  <h2 style="margin:0 0 8px;font-size:18px">¿Aún no tienes cuenta en Traza FI?</h2>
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
</div>

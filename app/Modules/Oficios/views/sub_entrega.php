<?php
/** Enlace personal de un oficio, sin sesión. Muestra lo mínimo: puede abrirlo otra persona. @var string $estado @var ?array $o @var string $iniciales @var string $token */
?>
<div style="max-width:560px;margin:24px auto">
<section class="card" style="padding:24px">
<?php if ($estado === 'vigente'): ?>
  <p class="texto-suave" style="margin:0 0 4px"><?= e((string) $o['numero_texto']) ?> · <?= e(\App\Modules\Oficios\Services\Areas::de((string) $o['serie'])['nombre'] ?? 'Facultad de Ingeniería') ?></p>
  <h1 style="margin:0 0 12px;font-size:24px"><?= e((string) $o['asunto']) ?></h1>
  <p>Enlace personal de: <strong><?= e($iniciales) ?></strong><br><span class="texto-suave">Si no son sus iniciales, este enlace es de otra persona: cierre la página.</span></p>
  <form method="post" action="<?= e(url('oficios/entrega/' . $token)) ?>">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <button class="btn btn-primario" type="submit" style="width:100%;min-height:52px;font-size:16px;justify-content:center">Descargar el documento (PDF)</button>
  </form>
  <p class="texto-suave" style="margin:14px 0 0">No necesita cuenta. Para comprobar que es auténtico: <a href="<?= e(\App\Modules\Oficios\Services\OficiosSub::urlVerificacion((string) $o['codigo'])) ?>">página de verificación</a>.</p>
<?php elseif ($estado === 'otra_version'): ?>
  <h1 style="margin-top:0;font-size:24px">Esta versión ya no es válida</h1>
  <p style="margin-bottom:0">El documento <?= e((string) $o['numero_texto']) ?> se corrigió o se retiró después de enviarle este enlace. Si hay una versión nueva, le llegará por correo con otro enlace.</p>
<?php elseif ($estado === 'anulado'): ?>
  <h1 style="margin-top:0;font-size:24px">Este enlace se anuló</h1>
  <p style="margin-bottom:0">Ya no descarga el documento. Si lo necesita, pídalo a la Facultad de Ingeniería respondiendo al correo con el que lo recibió.</p>
<?php else: ?>
  <h1 style="margin-top:0;font-size:24px">Página no encontrada</h1>
  <p style="margin-bottom:0">Revise que la dirección esté completa, tal como viene en su correo.</p>
<?php endif; ?>
</section>
</div>

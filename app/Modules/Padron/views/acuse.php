<?php /** Acuse de recibido del alumno. Variables: $a (aviso enviado) y $ref (código del enlace). */ ?>
<section class="card" style="padding:20px;max-width:720px">
  <p class="texto-suave" style="margin-top:0">Correo enviado el <?= e(date('d/m/Y H:i', strtotime((string) $a['enviado_en']))) ?></p>
  <div style="line-height:1.6"><?= texto_enlazado((string) $a['mensaje']) ?></div>
  <?php if ($a['acuse_en']): ?>
    <p role="status"><strong>✓ Acusaste de recibido el <?= e(date('d/m/Y H:i', strtotime((string) $a['acuse_en']))) ?>.</strong></p>
  <?php else: ?>
    <form method="post" action="<?= url('padron/acuse/' . $ref) ?>" style="margin-top:16px">
      <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
      <button class="btn btn-primario" type="submit">Acusar de recibido</button>
    </form>
  <?php endif; ?>
</section>

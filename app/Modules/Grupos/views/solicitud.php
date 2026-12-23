<?php /** @var ?array $area @var array $previo */
use App\Core\Auth;
use App\Modules\Grupos\Services\Justificantes; ?>
<p><a href="<?= url('herramientas/mis-asistencias') ?>">← Mis asistencias</a></p>
<?php if (!$area): ?><section class="card" style="padding:22px;max-width:640px"><p>Para solicitar un justificante necesitamos saber cuál es tu carrera o programa.</p><a class="btn btn-primario" href="<?= url('perfil') ?>">Ir a mi perfil</a></section><?php return; endif; ?>
<form class="card formulario" style="padding:20px;max-width:720px" method="post" enctype="multipart/form-data" action="<?= url('herramientas/mis-asistencias/justificante') ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <p style="margin-top:0">La revisa <strong><?= e($area['nombre']) ?></strong>, que tiene una semana para responder. Si se aprueba, tus faltas de esas fechas quedan justificadas en todas tus materias.</p>
  <?php require __DIR__ . '/_justificante_campos.php'; ?>
  <label>Explica brevemente <small class="texto-suave">(opcional)</small><textarea name="descripcion" rows="3" maxlength="2000"><?= e($previo['descripcion'] ?? '') ?></textarea></label>
  <label>Documentos que lo comprueban<input type="file" name="documentos[]" data-max-mb="5" multiple required accept=".pdf,.jpg,.jpeg,.png"></label>
  <p class="ayuda-form"><span id="jc-docs"></span> PDF, JPG o PNG; hasta <?= Justificantes::MAX_ARCHIVOS ?> archivos de 5 MB. Se guardan cifrados y solo los ve quien revisa tu solicitud; tus profesores no.</p>
  <p class="flash flash-alerta" style="margin-top:14px">El justificante solo corrige tu porcentaje de asistencia. No te exime de exámenes, trabajos ni prácticas: acuerda con cada profesor cómo entregarlos.</p>
  <div class="acciones-formulario"><button class="btn btn-primario">Enviar solicitud</button></div>
</form>

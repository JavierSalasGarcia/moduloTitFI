<?php /** @var array $areas @var array $previo */
use App\Core\Auth; ?>
<p><a href="<?= url('oficios-justificantes') ?>">← Justificantes</a></p>
<form class="card formulario" style="padding:20px;max-width:760px" method="post" action="<?= url('oficios-justificantes/nuevo') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <p style="margin-top:0" class="texto-suave">Se arma un oficio por alumno, con la base legal que aprobaron los HH. Consejos. Las faltas quedan justificadas en todas sus materias.</p>
  <?php if (count($areas) > 1): ?><label>Área que lo emite<select name="serie" required><?php foreach ($areas as $k => $a): ?><option value="<?= e($k) ?>"><?= e($a['nombre']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <div style="margin-bottom:14px"><label>Alumnos</label><?php $campo = 'alumnos[]'; $url = url('oficios-justificantes/personas'); $max = 60; $etiqueta = 'Alumnos'; $placeholder = 'Escribe un nombre o correo'; require __DIR__ . '/../../../Views/selector_personas.php'; ?></div>
  <?php require __DIR__ . '/_justificante_campos.php'; ?>
  <label>Nota interna <small class="texto-suave">(opcional; la ven el alumno y tu área, no aparece en el oficio)</small><textarea name="descripcion" rows="3" maxlength="2000"><?= e($previo['descripcion'] ?? '') ?></textarea></label>
  <div class="acciones-formulario"><button class="btn btn-primario">Emitir y pasar a firma</button></div>
</form>

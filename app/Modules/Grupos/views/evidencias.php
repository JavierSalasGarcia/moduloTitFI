<?php /** @var array $g @var ?array $e */
use App\Core\Auth;
$id = (int) $g['id'];
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$tieneZip = $e && $e['archivo'] !== ''; ?>
<style>.ev-op{border:1px solid var(--gris-100);border-radius:12px;padding:16px;margin-bottom:14px}.ev-op h3{margin:0 0 6px;font-size:16px}.ev-op p{margin:0 0 10px}</style>
<p><strong><?= e($g['materia']) ?></strong> · Grupo <?= e($g['grupo']) ?> · <?= e($g['periodo']) ?></p>
<section class="card" style="padding:20px">
  <p style="margin-top:0">Es el <strong>«folder bolsa» que entregas en Servicios Escolares, pero en digital</strong>: exámenes, tareas, proyectos y listas que respaldan tu curso. Sirven para las acreditaciones y para cuando un alumno solicita una revisión.</p>
  <p class="texto-suave">Puedes entregarlas de dos formas, o combinar las dos: <strong>a) digitales</strong>, aquí mismo; <strong>b) en papel</strong>, en un folder bolsa sellado en Servicios Escolares.</p>
  <form method="post" action="<?= url("clases/$id/evidencias") ?>" enctype="multipart/form-data"><?= $csrf ?>
    <div class="ev-op">
      <h3>a) Evidencias digitales</h3>
      <p class="texto-suave">Junta tus archivos en una sola carpeta comprimida (ZIP) de hasta 10 MB. Si pesa más, comparte la carpeta con un enlace.</p>
      <?php if ($tieneZip): ?><p><?= icono('descargar') ?> <a href="<?= url("clases/$id/evidencias/carpeta") ?>"><?= e($e['nombre']) ?></a> <span class="texto-suave">(<?= number_format($e['bytes'] / 1048576, 1) ?> MB, subida el <?= e(date('d/m/Y', (int) strtotime($e['actualizado_en']))) ?>)</span></p><?php endif; ?>
      <label><?= $tieneZip ? 'Reemplazar la carpeta ZIP (opcional)' : 'Carpeta ZIP' ?><input type="file" name="carpeta" accept=".zip,application/zip"></label>
      <label>O el enlace de tu carpeta en la nube<input type="url" name="enlace" style="display:block;width:100%;box-sizing:border-box;padding:9px 12px;border:1px solid var(--borde-fuerte,#9ca3af);border-radius:8px;font:inherit" maxlength="480" placeholder="https://…" value="<?= e((string) ($e['enlace'] ?? '')) ?>"></label>
      <p class="texto-suave" style="margin:0">El enlace debe dar permiso de <strong>lectura a cualquier persona que lo tenga</strong>; de otro modo no se podrá abrir.</p>
    </div>
    <div class="ev-op">
      <h3>b) Evidencias en papel</h3>
      <label style="display:flex;gap:10px;align-items:flex-start;font-weight:400"><input type="checkbox" name="en_papel" value="1" id="ev-papel"<?= $e && (int) $e['en_papel'] ? ' checked' : '' ?> style="width:22px;height:22px;margin:2px 0 0;flex:none"><span>El resto de mis evidencias (o todas) están en papel, en el folder bolsa que entrego sellado en Servicios Escolares.</span></label>
      <label id="ev-desc">¿Qué contiene el folder bolsa?<input type="text" name="descripcion_papel" maxlength="500" placeholder="Por ejemplo: exámenes parciales en papel" value="<?= e((string) ($e['descripcion_papel'] ?? '')) ?>"></label>
    </div>
    <div class="acciones-formulario"><button class="btn btn-primario">Guardar evidencias</button></div>
  </form>
  <?php if ($tieneZip): ?><form method="post" action="<?= url("clases/$id/evidencias/quitar") ?>" onsubmit="return confirm('¿Quitar la carpeta ZIP que subiste?')" style="margin-top:8px"><?= $csrf ?><button class="btn btn-mini btn-peligro">Quitar la carpeta ZIP</button></form><?php endif; ?>
</section>
<script>(function(){var c=document.getElementById('ev-papel'),d=document.getElementById('ev-desc');function v(){d.hidden=!c.checked;d.querySelector('input').required=c.checked}c.addEventListener('change',v);v()})();</script>

<?php /* Campos para anexar al caso: cámara del teléfono y archivos. Se usa dentro de un formulario multipart. */ ?>
<div class="adjuntar" data-adjuntar>
  <div>
    <button class="btn" type="button" data-camara><?= icono('mas', 16) ?> Tomar foto</button>
    <span class="ayuda-form">Abre la cámara del teléfono. Puedes tomar varias fotos antes de guardar.</span>
    <ul class="fotos-pendientes" data-fotos></ul>
    <p class="ayuda-form" data-estado role="status"></p>
  </div>
  <label>Agregar archivos adjuntos
    <input type="file" name="archivos[]" multiple accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx,.pptx,.zip">
    <span class="ayuda-form">Cada archivo puede pesar hasta <?= e((string) round(\App\Core\App::config('archivos.max_bytes') / 1048576)) ?> MB.</span>
  </label>
</div>

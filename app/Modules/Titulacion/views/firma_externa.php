<?php
/**
 * Pantalla de firma de un formato con varias firmas: quien firma marca en el PDF el área de su firma (se le sugiere la línea
 * que le corresponde) y dibuja su garabato, aquí o en el celular con el QR. La firma electrónica aparece deshabilitada mientras
 * no se autorice (App\Core\FirmaElectronica).
 * @var array $f @var string $base @var ?array $banner @var string $que @var string $asunto @var bool $puedeFirmar @var bool $enEspera
 * @var ?array $sugerida @var array $ocupadas @var ?string $pdfUrl
 */
use App\Core\Auth;
use App\Core\FirmaElectronica;
include __DIR__ . '/_estilos.php';
$esPasante = $f['rol'] === 'pasante';
$electronica = FirmaElectronica::autorizada();
\App\Core\Portada::desde(__DIR__ . '/_portada_firma.php', get_defined_vars());
?>
<?php if ($banner): ?>
  <div class="tit-banner" role="status">
    <?php if ($banner['tipo'] === 'registro'): ?>
      <strong>Estás usando tu enlace personal. Para firmar necesitas registrarte.</strong>
      Puedes leer el documento ahora. Para firmar, crea tu cuenta con <b><?= e($banner['email']) ?></b>.
      <div style="margin-top:8px"><a class="btn btn-primario btn-mini" href="<?= url('registro') ?>">Crear mi cuenta</a> <a class="btn btn-mini" href="<?= url('login') ?>">Ya tengo cuenta</a></div>
    <?php elseif ($banner['tipo'] === 'login'): ?>
      <strong>Ya existe una cuenta con tu correo. Inicia sesión para firmar.</strong>
      <div style="margin-top:8px"><a class="btn btn-primario btn-mini" href="<?= url('login') ?>">Iniciar sesión</a></div>
    <?php elseif ($banner['tipo'] === 'otra'): ?>
      <strong>Tu sesión es de otra cuenta.</strong> Esta firma se pidió a <b><?= e($banner['email']) ?></b>; inicia sesión con ese correo para firmar.
    <?php else: ?>
      <strong>Verifica tu correo para firmar.</strong> <a href="<?= url('cuenta/verificar') ?>">Verificar ahora</a>
    <?php endif; ?>
  </div>
<?php endif; ?>
<section class="tarjeta" style="max-width:980px;margin:20px auto">
  <?php $rol = mb_strtolower(\App\Modules\Titulacion\Services\FirmasExternas::etiquetaRol((string) $f['rol'])); ?>
  <h2><?= e($asunto) ?> · <?= e($folio) ?></h2>
  <?php if ($esPasante): ?>
    <p>Firma <?= e($que) ?>, que la plataforma llenó con los datos de tu trámite:</p>
  <?php else: ?>
    <p>Se te pide firmar, como <?= e(\App\Core\Persona::f(\App\Core\Persona::completar(['nombre' => $f['nombre'], 'genero' => $f['genero']], (string) $f['email']), $rol, $rol . 'a')) ?>, <?= e($que) ?> de <strong><?= e($alumno) ?></strong>:</p>
  <?php endif; ?>
  <?php if ($tema !== ''): ?><p style="font-style:italic">«<?= e($tema) ?>»</p><?php endif; ?>
  <p><a class="btn" href="<?= url(str_contains($base, '/t/') ? $base . '/documento' : \App\Modules\Titulacion\Services\Archivos::url('firma_mia', (int) $f['id'])) ?>" target="_blank" rel="noopener">Abrir el documento en otra pestaña (PDF)</a>
    <?php if (\App\Core\Auth::usuario()): ?><a class="btn" href="<?= url('titulacion/ruta/' . (int) $tramiteId) ?>">Ver la ruta del trámite</a><?php endif; ?></p>

  <?php if ($f['estado'] === 'firmada'): ?>
    <p class="tit-ok">Firmaste este documento el <?= e(fecha_corta((string) $f['firmada_en'])) ?>. No hay nada más que hacer.</p>
  <?php elseif ($enEspera): ?>
    <p class="texto-secundario">Aún no es tu turno: primero firma el pasante. Te llegará un correo en cuanto lo haga.</p>
  <?php elseif ($puedeFirmar && $pdfUrl): ?>
    <form method="post" action="<?= url($base . '/firmar') ?>" id="form-firma">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <?php foreach (['p', 'x', 'y', 'w', 'h'] as $k): ?><input type="hidden" name="area_<?= $k ?>" id="area-<?= $k ?>"><?php endforeach; ?>
      <input type="hidden" name="trazo_png" id="trazo-png"><input type="hidden" name="trazo_id" id="trazo-id">

      <h3 style="margin:18px 0 4px;font-size:16px">1. Marca en el documento el área de tu firma</h3>
      <p class="texto-secundario" style="margin:0 0 8px">Este formato lleva varias firmas: arrastra sobre el documento un recuadro donde irá la tuya (normalmente sobre la línea con tu nombre). <?= $sugerida ? 'Te dejamos uno sugerido en tu línea: muévelo o cámbialo de tamaño si hace falta.' : '' ?> Los recuadros grises son de quienes ya firmaron.</p>
      <div id="visor" style="max-height:72vh;overflow:auto;background:#e5e7eb;border:1px solid #cbd5e1;border-radius:10px;padding:10px;position:relative">
        <p id="visor-msg" class="texto-secundario" style="margin:8px">Cargando el documento…</p>
      </div>
      <p id="area-estado" class="nota" style="margin:6px 0 0"></p>

      <h3 style="margin:18px 0 4px;font-size:16px">2. Firma</h3>
      <div style="display:grid;gap:8px;margin:6px 0 10px">
        <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer"><input type="radio" name="metodo" value="autografa" checked style="margin-top:4px"><span><strong>Firma autógrafa (garabato)</strong><br><small class="texto-secundario">Dibújala aquí o en tu celular. Se estampa dentro del recuadro, con tu nombre, la fecha y un código; cualquiera puede comprobar en <a href="<?= e(url('verificar-pdf')) ?>" target="_blank" rel="noopener">verificar-pdf</a> que el PDF no se modificó.</small></span></label>
        <label style="display:flex;gap:10px;align-items:flex-start;<?= $electronica ? 'cursor:pointer' : 'opacity:.55' ?>"><input type="radio" name="metodo" value="electronica" <?= $electronica ? '' : 'disabled' ?> style="margin-top:4px"><span><strong>Firma electrónica</strong><br><small class="texto-secundario"><?= $electronica ? 'Se estampa el sello de firma electrónica en el recuadro.' : e(FirmaElectronica::AVISO) ?></small></span></label>
      </div>
      <div id="bloque-garabato">
        <canvas id="pad-firma" style="width:100%;max-width:560px;height:170px;border:2px dashed #cbd5e1;border-radius:10px;background:#fff;display:block;touch-action:none"></canvas>
        <img id="vista-celular" alt="Firma recibida del celular" hidden style="max-width:560px;width:100%;border:2px solid #16a34a;border-radius:10px;background:#fff;margin-top:6px">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
          <button type="button" class="btn btn-mini" id="pad-borrar">Borrar</button>
          <button type="button" class="btn btn-mini" id="pad-celular">Firmar desde mi celular (QR)</button>
        </div>
        <div id="caja-qr" hidden style="margin-top:10px;display:flex;gap:14px;align-items:center;flex-wrap:wrap">
          <div id="qr" style="width:170px;height:170px;background:#fff;border:1px solid #e2e8f0;border-radius:8px"></div>
          <p class="texto-secundario" id="qr-estado" style="margin:0;max-width:340px">Escanea el código con tu celular, dibuja tu firma y envíala. El enlace es de un solo uso y dura 10 minutos.</p>
        </div>
        <p class="texto-secundario" style="font-size:14px;margin:8px 0 0">Tu garabato se descarta al firmar, salvo que uses «Guardar este garabato» (si esa opción aparece bajo el lienzo).</p>
      </div>
      <p id="firma-error" role="alert" style="color:#b91c1c;font-weight:600;margin:10px 0 0"></p>
      <button class="btn btn-primario" type="submit" style="margin-top:10px">Firmar</button>
    </form>
  <?php elseif ($puedeFirmar): ?>
    <p class="texto-secundario">Inicia sesión con <b><?= e($f['email']) ?></b> para firmar.</p>
  <?php else: ?>
    <p class="texto-secundario">Cuando tengas sesión con <b><?= e($f['email']) ?></b> aparecerá aquí lo necesario para firmar.</p>
  <?php endif; ?>
</section>
<?php if ($puedeFirmar && $pdfUrl && $f['estado'] === 'pendiente'): ?>
<div data-sin-garabato-guardado hidden></div>
<script src="<?= e(url('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-trazo.js'))) ?>"></script>
<script src="<?= e(url('assets/js/titulacion-firma-area.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/titulacion-firma-area.js'))) ?>"></script>
<script>
FirmaArea.iniciar({
  pdf: <?= json_js($pdfUrl) ?>,
  worker: <?= json_js(url('assets/vendor/pdfjs/pdf.worker.min.js')) ?>,
  sugerida: <?= json_js($sugerida) ?>,
  ocupadas: <?= json_js($ocupadas) ?>,
  base: <?= json_js(url($base)) ?>,
  csrf: <?= json_js(Auth::csrfToken()) ?>
});
</script>
<?php endif; ?>

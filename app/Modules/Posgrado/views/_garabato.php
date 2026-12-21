<?php
/**
 * Área de firma y garabato de Posgrado (va dentro del formulario #form-firma): quien firma marca en el PDF dónde va su firma
 * (se le sugiere su línea) y la dibuja aquí o en su celular. Mismo componente que Titulación; la electrónica se muestra
 * deshabilitada mientras no se autorice (docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md).
 * @var string $base @var ?array $sugerida @var array $ocupadas @var bool $conQr
 */
use App\Core\Auth;
use App\Core\FirmaElectronica;

$electronica = FirmaElectronica::autorizada();
$js = static fn(string $a): string => url('assets/js/' . $a . '?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/' . $a));
?>
<input type="hidden" name="area_p" id="area-p"><input type="hidden" name="area_x" id="area-x"><input type="hidden" name="area_y" id="area-y">
<input type="hidden" name="area_w" id="area-w"><input type="hidden" name="area_h" id="area-h">
<input type="hidden" name="trazo_png" id="trazo-png"><input type="hidden" name="trazo_id" id="trazo-id">

<h3 style="margin:16px 0 4px;font-size:16px">Marca en el documento el área de tu firma</h3>
<p class="texto-secundario" style="margin:0 0 8px;font-size:13px">Arrastra un recuadro donde irá tu firma. <?= $sugerida ? 'Te dejamos uno sugerido en tu línea: muévelo o cámbialo de tamaño si hace falta.' : '' ?> Los recuadros grises son de quienes ya firmaron.</p>
<div id="visor" style="max-height:72vh;overflow:auto;background:#e5e7eb;border:1px solid #cbd5e1;border-radius:10px;padding:10px;position:relative">
  <p id="visor-msg" class="texto-secundario" style="margin:8px">Cargando el documento…</p>
</div>
<p id="area-estado" class="texto-secundario" style="margin:6px 0 0;font-size:13px"></p>

<div style="display:grid;gap:8px;margin:12px 0 10px">
  <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer"><input type="radio" name="metodo" value="autografa" checked style="margin-top:4px"><span><strong>Firma autógrafa (garabato)</strong><br><small class="texto-secundario">Se estampa en el recuadro con tu nombre, la fecha y un código; en <a href="<?= e(url('verificar-pdf')) ?>" target="_blank" rel="noopener">verificar-pdf</a> se comprueba que el PDF no cambió.</small></span></label>
  <label style="display:flex;gap:10px;align-items:flex-start;<?= $electronica ? 'cursor:pointer' : 'opacity:.55' ?>"><input type="radio" name="metodo" value="electronica" <?= $electronica ? '' : 'disabled' ?> style="margin-top:4px"><span><strong>Firma electrónica</strong><br><small class="texto-secundario"><?= $electronica ? 'Se estampa el sello de firma electrónica en el recuadro.' : e(FirmaElectronica::AVISO) ?></small></span></label>
</div>
<div id="bloque-garabato">
  <canvas id="pad-firma" style="width:100%;max-width:560px;height:170px;border:2px dashed #cbd5e1;border-radius:10px;background:#fff;display:block;touch-action:none"></canvas>
  <img id="vista-celular" alt="Firma recibida del celular" hidden style="max-width:560px;width:100%;border:2px solid #16a34a;border-radius:10px;background:#fff;margin-top:6px">
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
    <button type="button" class="btn btn-mini" id="pad-borrar">Borrar</button>
    <?php if ($conQr): ?><button type="button" class="btn btn-mini" id="pad-celular">Firmar desde mi celular (QR)</button><?php endif; ?>
  </div>
  <div id="caja-qr" hidden style="margin-top:10px;gap:14px;align-items:center;flex-wrap:wrap">
    <div id="qr" style="width:170px;height:170px;background:#fff;border:1px solid #e2e8f0;border-radius:8px"></div>
    <p class="texto-secundario" id="qr-estado" style="margin:0;max-width:340px"></p>
  </div>
  <p class="texto-secundario" style="font-size:13px;margin:8px 0 0">Tu garabato se descarta al firmar, salvo que uses «Guardar este garabato» (si esa opción aparece bajo el lienzo).</p>
</div>
<p id="firma-error" role="alert" style="color:#b91c1c;font-weight:600;margin:10px 0 0"></p>
<?php if (empty($conQr)): ?><div data-sin-garabato-guardado hidden></div><?php endif; ?>
<script src="<?= e(url('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e($js('oficios-trazo.js')) ?>"></script>
<script src="<?= e($js('titulacion-firma-area.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  FirmaArea.iniciar({
    pdf: <?= json_encode(url($base . '/pdf')) ?>,
    worker: <?= json_encode(url('assets/vendor/pdfjs/pdf.worker.min.js')) ?>,
    sugerida: <?= json_encode($sugerida) ?>,
    ocupadas: <?= json_encode($ocupadas, JSON_UNESCAPED_UNICODE) ?>,
    base: <?= json_encode(url($base)) ?>,
    csrf: <?= json_encode(Auth::csrfToken()) ?>
  });
});
</script>

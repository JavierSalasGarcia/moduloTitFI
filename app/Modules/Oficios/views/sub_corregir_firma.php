<?php
/** @var array $o @var bool $entregado @var array $caja @var bool $selloListo @var bool $gsListo */
use App\Core\Auth;
$id = (int) $o['id'];
$js = static fn(string $a): string => url('assets/js/' . $a . '?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/' . $a));
?>
<p style="margin:0 0 10px"><a href="<?= e(url('oficios/subdireccion/' . $id)) ?>">← Oficio</a></p>
<section class="card">
  <h2 style="margin:0 0 6px;font-size:20px"><?= $entregado ? 'Emitir de nuevo en sustitución' : 'Corregir firma' ?> · <?= e((string) $o['numero_texto']) ?></h2>
  <?php if ($entregado): ?>
    <p style="margin:0 0 10px;background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>Este oficio ya se entregó.</strong> Al firmarlo de nuevo, la versión que recibió su destinatario queda anulada y esta la sustituye, con el mismo número. No se manda ningún correo en este paso: después decides cuándo avisar.</p>
  <?php else: ?>
    <p class="texto-suave" style="margin:0 0 10px">El oficio aún no se envía. Al firmarlo de nuevo conserva su número y su contenido; la versión anterior queda anulada en el historial y el código de verificación solo reconoce la nueva.</p>
  <?php endif; ?>
  <h3 style="margin:0 0 4px;font-size:17px">1. Lugar de la firma</h3>
  <p class="texto-suave" style="margin:0 0 8px">Arrastra el recuadro para moverlo y usa la esquina para cambiar su tamaño. El sello se mueve junto con tu firma.</p>
  <div id="visor" style="max-height:72vh;overflow:auto;background:#e5e7eb;border:1px solid #cbd5e1;border-radius:10px;padding:10px;position:relative"><p id="visor-msg" class="texto-suave" style="margin:8px">Cargando el oficio…</p></div>
  <p id="area-estado" class="texto-suave" style="margin:6px 0 0;font-size:13px"></p>
</section>
<section class="card">
  <h3 style="margin:0 0 8px;font-size:17px">2. Tu firma</h3>
  <div role="radiogroup" aria-label="Tipo de firma" style="display:grid;gap:8px;max-width:620px;margin-bottom:12px">
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;font-weight:400;opacity:.6"><input type="radio" name="tipo-firma" disabled style="margin-top:4px"><span><strong>Firma electrónica (e.firma del SAT)</strong><br><small class="texto-suave"><?= \App\Core\FirmaElectronica::autorizada() ? 'Solo se corrige el lugar de la firma autógrafa.' : e(\App\Core\FirmaElectronica::AVISO) ?></small></span></label>
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;font-weight:400"><input type="radio" name="tipo-firma" checked style="margin-top:4px"><span><strong>Firma autógrafa (garabato) con sello</strong><br><small class="texto-suave">Dibújala aquí, en tu celular o usa la que tienes guardada.</small></span></label>
  </div>
  <?php if (!$selloListo): ?><p style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>Falta el sello:</strong> cárgalo en <a href="<?= e(url('oficios/subdireccion/configuracion')) ?>">Configuración</a>.</p><?php endif; ?>
  <?php if (!$gsListo): ?><p style="background:#fef2f2;border:1px solid #f3c1c1;border-radius:8px;padding:10px 12px">Este servidor no tiene Ghostscript, necesario para quemar la firma en el PDF.</p><?php endif; ?>
  <div style="max-width:640px">
    <canvas id="pad-firma" style="width:100%;height:190px;border:2px dashed var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;display:block"></canvas>
    <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap"><button class="btn btn-mini" type="button" id="pad-borrar">Borrar</button>
      <button class="btn btn-mini" type="button" id="btn-celular">Capturarla con mi celular (QR)</button></div>
    <label style="display:block;margin-top:12px">Qué se corrige<input type="text" id="motivo" maxlength="150" value="Lugar de la firma"></label>
    <button class="btn btn-primario" type="button" id="btn-corregir" style="margin-top:12px"<?= $selloListo && $gsListo ? '' : ' disabled' ?>><?= $entregado ? 'Firmar y sustituir la versión anterior' : 'Firmar de nuevo' ?></button>
    <p id="cor-estado" role="status" aria-live="polite" style="margin:8px 0 0"></p>
  </div>
</section>
<script src="<?= e(url('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e($js('oficios-trazo.js')) ?>"></script>
<script src="<?= e($js('titulacion-firma-area.js')) ?>"></script>
<script>
(function () {
  var csrf = <?= json_js(Auth::csrfToken()) ?>, base = <?= json_js(url('oficios/subdireccion/' . $id)) ?>;
  var est = document.getElementById('cor-estado'), btn = document.getElementById('btn-corregir');
  function msg(t, error) { est.textContent = t; est.style.color = error ? '#b91c1c' : ''; }
  var visor = FirmaArea.visor({ visor: document.getElementById('visor'), msg: document.getElementById('visor-msg'), texto: function (t) { document.getElementById('area-estado').textContent = t; },
    pdf: base + '/pdf?base=1', worker: <?= json_js(url('assets/vendor/pdfjs/pdf.worker.min.js')) ?>, sugerida: <?= json_js($caja) ?>, mover: true });
  var pad = OficioTrazo.montar(document.getElementById('pad-firma'), {});
  document.getElementById('pad-borrar').addEventListener('click', function () { pad.limpiar(); });
  OficioTrazo.celular({ boton: document.getElementById('btn-celular'), pad: pad, csrf: csrf });
  btn.addEventListener('click', function () {
    var a = visor.area();
    if (!a) { msg('Espera a que cargue el oficio y coloca el recuadro.', true); return; }
    if (pad.vacio()) { msg('Dibuja tu firma o captúrala con el celular.', true); return; }
    if (!confirm(<?= json_js($entregado ? 'La versión que ya se entregó quedará anulada y esta la sustituirá. ¿Continuar?' : 'La versión firmada anterior quedará anulada. ¿Firmar de nuevo?') ?>)) return;
    var c = new URLSearchParams(); c.set('_csrf', csrf); c.set('trazo_png', pad.png()); c.set('motivo', document.getElementById('motivo').value);
    c.set('sha', <?= json_js((string) $o['sha256']) ?>); c.set('sustituye', <?= $entregado ? "'1'" : "'0'" ?>);
    ['p', 'x', 'y', 'w', 'h'].forEach(function (k) { c.set('area_' + k, a[k]); });
    btn.disabled = true; msg('Estampando firma, sello y trama (puede tardar unos segundos)…');
    fetch(base + '/firma/corregir', { method: 'POST', credentials: 'same-origin', body: c, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo completar.'); return d; }); })
      .then(function (d) { msg('Oficio firmado de nuevo.'); setTimeout(function () { location.href = d.url; }, 900); })
      .catch(function (e) { btn.disabled = false; msg(e.message, true); });
  });
})();
</script>

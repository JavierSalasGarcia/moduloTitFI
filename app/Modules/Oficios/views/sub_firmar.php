<?php
/** @var array $o @var bool $rfcRegistrado @var int $certificadosSat @var bool $selloListo @var bool $gsListo */
use App\Core\Auth;
$id = (int) $o['id'];
$efirmaOk = \App\Core\FirmaElectronica::autorizada();
?>
<p style="margin:0 0 10px"><a href="<?= e(url('oficios/subdireccion/' . $id)) ?>">← Oficio</a></p>
<section class="card">
  <h2 style="margin:0 0 6px;font-size:20px"><?= e($o['numero_texto']) ?> · <?= e($o['asunto']) ?></h2>
  <p class="texto-suave" style="margin:0 0 12px">Revisa el oficio y fírmalo con tu e.firma del SAT o con tu firma autógrafa. Si necesitas corregir algo, puedes <a href="<?= e(url('oficios/subdireccion/' . $id . '/editar')) ?>"><strong>editarlo</strong></a>; conserva su número y regresas aquí para firmarlo.</p>
  <iframe title="Vista previa del oficio" src="<?= e(url('oficios/subdireccion/' . $id . '/pdf')) ?>" style="width:100%;height:560px;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px"></iframe>
</section>

<section class="card" id="selector-firma">
  <h3 style="margin:0 0 8px;font-size:18px">¿Cómo vas a firmar?</h3>
  <div role="radiogroup" aria-label="Tipo de firma" style="display:grid;gap:8px;max-width:620px">
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:pointer;font-weight:400">
      <input type="radio" name="tipo-firma" value="efirma"<?= $efirmaOk ? ' checked' : ' disabled' ?> style="margin-top:4px"><span><strong>Firma electrónica (e.firma del SAT)</strong><?= $efirmaOk ? '' : ' <span class="chip">Aún no autorizada</span>' ?><br><small class="texto-suave"><?= $efirmaOk ? 'Firma criptográfica PAdES con tu certificado; el PDF conserva su texto y la firma se valida en Acrobat.' : e(\App\Core\FirmaElectronica::AVISO) ?></small></span></label>
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:pointer;font-weight:400">
      <input type="radio" name="tipo-firma" value="autografa"<?= $efirmaOk ? '' : ' checked' ?> style="margin-top:4px"><span><strong>Firma autógrafa (garabato) con sello</strong><br><small class="texto-suave">Dibujas tu firma en el celular; se estampa con el sello de la Subdirección, una trama antialteración y el QR, y queda quemada en la imagen del PDF.</small></span></label>
  </div>
</section>

<section class="card" id="bloque-firma"<?= $efirmaOk ? '' : ' hidden' ?>>
  <h3 style="margin:0 0 6px;font-size:18px">Firmar con e.firma (SAT)</h3>
  <p style="margin:0 0 10px;background:#f3f8f3;border:1px solid var(--gris-100,#dfe6e0);border-radius:8px;padding:10px 12px">
    <strong>Tu llave nunca sale de este navegador.</strong> El certificado (.cer), la llave (.key) y la contraseña se usan aquí para firmar y se descartan; el servidor solo recibe tu certificado público y la firma. Se piden cada vez que firmas.
  </p>
  <?php if (!$rfcRegistrado): ?>
    <p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>Falta un paso:</strong> registra tu RFC en <a href="<?= e(url('oficios/subdireccion/configuracion')) ?>">Configuración</a> para que la plataforma compruebe que la e.firma es la tuya. No se muestra en ningún documento.</p>
  <?php endif; ?>
  <form id="form-firma" autocomplete="off" onsubmit="return false" style="display:grid;gap:12px;max-width:560px">
    <label>Certificado (.cer)<input type="file" id="f-cer" accept=".cer" required></label>
    <label>Llave privada (.key)<input type="file" id="f-key" accept=".key" required></label>
    <label>Contraseña de la llave<input type="password" id="f-pass" autocomplete="off" required></label>
    <div><button class="btn btn-primario" type="button" id="btn-firmar"<?= $rfcRegistrado ? '' : ' disabled' ?>>Firmar oficio</button>
      <span id="firma-estado" role="status" aria-live="polite" class="texto-suave" style="margin-left:8px"></span></div>
  </form>
  <?php if ($certificadosSat === 0): ?><p class="texto-suave" style="font-size:13px;margin:12px 0 0">Aún no hay certificados del SAT cargados: la firma se hará, pero la cadena del certificado quedará como «no verificada» hasta que se carguen en Configuración.</p><?php endif; ?>
</section>


<section class="card" id="bloque-autografa"<?= $efirmaOk ? ' hidden' : '' ?>>
  <h3 style="margin:0 0 6px;font-size:18px">Firma autógrafa con sello</h3>
  <?php if (!$selloListo): ?>
    <p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>Falta el sello:</strong> cárgalo en <a href="<?= e(url('oficios/subdireccion/configuracion')) ?>">Configuración</a> (foto del sello; el fondo se quita solo).</p>
  <?php endif; ?>
  <?php if (!$gsListo): ?>
    <p class="texto-suave" style="background:#fef2f2;border:1px solid #f3c1c1;border-radius:8px;padding:10px 12px">Este servidor no tiene Ghostscript, necesario para quemar la firma en el PDF.</p>
  <?php endif; ?>
  <p style="margin:0 0 10px;background:#f3f8f3;border:1px solid var(--gris-100,#dfe6e0);border-radius:8px;padding:10px 12px">
    Tu garabato se descarta al firmar, salvo que uses «Guardar este garabato» (opción bajo el lienzo; se guarda cifrado y solo tú lo ves). Se funde con el sello y la trama en la imagen de cada hoja; no queda como archivo aparte que se pueda copiar.
  </p>
  <div style="display:grid;gap:10px;max-width:640px">
    <div>
      <label style="font-weight:600;display:block;margin:0 0 4px">Dibuja tu firma aquí (dedo, lápiz o ratón)</label>
      <canvas id="pad-firma" style="width:100%;height:190px;border:2px dashed var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;display:block"></canvas>
      <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap">
        <button class="btn btn-mini" type="button" id="pad-borrar">Borrar</button>
        <button class="btn btn-mini" type="button" id="btn-celular">Capturarla con mi celular (QR)</button>
      </div>
    </div>
    <div id="caja-celular" hidden style="border:1px solid var(--gris-100,#dfe6e0);border-radius:10px;padding:12px;display:none;gap:14px;align-items:center;flex-wrap:wrap">
      <div id="qr-celular" style="width:180px;height:180px;flex:none"></div>
      <div style="flex:1;min-width:200px"><strong>Escanea con tu celular</strong><p class="texto-suave" style="margin:4px 0">Se abre una hoja para firmar. El enlace sirve una sola vez y vence en 10 minutos.</p>
        <p id="estado-celular" role="status" aria-live="polite" class="texto-suave" style="margin:4px 0"></p>
        <img id="vista-celular" alt="Firma recibida del celular" hidden style="max-width:100%;max-height:120px;border:1px solid var(--gris-100,#dfe6e0);border-radius:6px;background:#fff"></div>
    </div>
    <div><button class="btn btn-primario" type="button" id="btn-autografa" data-falta="<?= e(!$selloListo ? 'Falta cargar el sello de la Subdirección en Configuración (enlace de arriba).' : (!$gsListo ? 'Este servidor no tiene Ghostscript.' : '')) ?>">Estampar firma y sello, y firmar</button>
      <span id="auto-estado" role="status" aria-live="polite" class="texto-suave" style="margin-left:8px"></span></div>
  </div>
</section>

<section class="card">
  <h3 style="margin:0 0 6px;font-size:16px">¿Hay algo que corregir? Devuélvelo sin firmar</h3>
  <form method="post" action="<?= e(url('oficios/subdireccion/' . $id . '/devolver')) ?>" style="display:grid;gap:8px;max-width:560px">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <label>Qué se debe corregir<textarea name="observacion" rows="3" maxlength="500" required minlength="5"></textarea></label>
    <div><button class="btn" type="submit">Devolver a quien lo redactó</button></div>
  </form>
</section>

<script src="<?= e(url('assets/js/vendor/forge.min.js?v=1.3.1')) ?>"></script>
<script src="<?= e(url('assets/js/oficios-firma.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-firma.js'))) ?>"></script>
<script>
(function () {
  var csrf = <?= json_encode(Auth::csrfToken()) ?>;
  var urlPreparar = <?= json_encode(url('oficios/subdireccion/' . $id . '/firma/preparar')) ?>;
  var urlGuardar = <?= json_encode(url('oficios/subdireccion/' . $id . '/firma/guardar')) ?>;
  var estado = document.getElementById('firma-estado'), btn = document.getElementById('btn-firmar');
  function msg(t, error) { estado.textContent = t; estado.style.color = error ? '#b91c1c' : ''; }
  function post(url, datos) {
    var cuerpo = new URLSearchParams(); cuerpo.set('_csrf', csrf);
    Object.keys(datos).forEach(function (k) { cuerpo.set(k, datos[k]); });
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: cuerpo, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo completar.'); return d; }); });
  }
  btn.addEventListener('click', function () {
    var cer = document.getElementById('f-cer').files[0], key = document.getElementById('f-key').files[0], pass = document.getElementById('f-pass').value;
    if (!cer || !key || !pass) { msg('Elige el .cer, el .key y escribe la contraseña.', true); return; }
    if (!window.forge || !window.OficioFiel) { msg('No se cargó el módulo de firma. Recarga la página.', true); return; }
    btn.disabled = true; msg('Abriendo tu e.firma…');
    var fiel = null;
    Promise.all([OficioFiel.leerArchivo(cer), OficioFiel.leerArchivo(key)]).then(function (a) {
      fiel = OficioFiel.abrir(a[0], a[1], pass);
      pass = ''; document.getElementById('f-pass').value = '';
      msg('Preparando el documento…');
      return post(urlPreparar, { certificado: fiel.resumen.certificadoDer });
    }).then(function (p) {
      var bin = atob(p.pdf), r = p.rango;                                  // [0, a, b, c]
      var contenido = bin.substr(r[0], r[1]) + bin.substr(r[2], r[3]);
      msg('Firmando con ' + p.resumen.nombre + ' (certificado ' + p.resumen.serie + ')…');
      var hex = OficioFiel.firmar(fiel, contenido);
      fiel = null;
      msg('Guardando la firma…');
      return post(urlGuardar, { firma: hex });
    }).then(function (d) {
      msg('Oficio firmado. ' + d.cadena);
      setTimeout(function () { location.href = d.url; }, 1200);
    }).catch(function (e) {
      fiel = null; btn.disabled = false; msg(e.message, true);
    });
  });
  // La llave y la contraseña no se conservan: al salir de la página se vacían los campos.
  window.addEventListener('pagehide', function () { ['f-cer', 'f-key', 'f-pass'].forEach(function (i) { var x = document.getElementById(i); if (x) x.value = ''; }); });
})();
</script>
<script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-trazo.js'))) ?>"></script>
<script>
(function () {
  var csrf = <?= json_encode(Auth::csrfToken()) ?>, base = <?= json_encode(url('oficios/subdireccion/' . $id)) ?>;
  var bEf = document.getElementById('bloque-firma'), bAu = document.getElementById('bloque-autografa');
  var pad = null, trazoId = 0, sondeo = null;
  document.querySelectorAll('input[name=tipo-firma]').forEach(function (r) {
    r.addEventListener('change', function () {
      var auto = this.value === 'autografa'; bEf.hidden = auto; bAu.hidden = !auto;
      if (auto) { if (!pad) pad = OficioTrazo.montar(document.getElementById('pad-firma'), {}); else pad.reajustar(); }
    });
  });
  function post(url, datos) {
    var c = new URLSearchParams(); c.set('_csrf', csrf);
    Object.keys(datos || {}).forEach(function (k) { c.set(k, datos[k]); });
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: c, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo completar.'); return d; }); });
  }
  if (!document.querySelector('input[name=tipo-firma][value=efirma]:checked')) { pad = OficioTrazo.montar(document.getElementById('pad-firma'), {}); }
  var est = document.getElementById('auto-estado'), btn = document.getElementById('btn-autografa');
  function msg(t, error) { est.textContent = t; est.style.color = error ? '#b91c1c' : ''; }
  document.getElementById('pad-borrar').addEventListener('click', function () { if (pad) pad.limpiar(); trazoId = 0; document.getElementById('vista-celular').hidden = true; });
  document.getElementById('btn-celular').addEventListener('click', function () {
    var caja = document.getElementById('caja-celular'), e2 = document.getElementById('estado-celular');
    post(base + '/firma/trazo-enlace', {}).then(function (d) {
      trazoId = 0; caja.hidden = false; caja.style.display = 'flex';
      document.getElementById('qr-celular').innerHTML = d.qr; document.querySelector('#qr-celular svg').style.cssText = 'width:100%;height:100%';
      e2.textContent = 'Esperando tu firma…'; clearInterval(sondeo);
      var vence = Date.now() + d.segundos * 1000, id = d.id;
      sondeo = setInterval(function () {
        if (Date.now() > vence) { clearInterval(sondeo); e2.textContent = 'El enlace venció. Genera otro.'; return; }
        fetch(base + '/firma/trazo-estado?t=' + id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
          if (r.recibido) { clearInterval(sondeo); trazoId = id; var im = document.getElementById('vista-celular'); im.src = r.png; im.hidden = false; e2.textContent = 'Firma recibida. Revísala y confirma abajo.'; }
        }).catch(function () {});
      }, 2000);
    }).catch(function (e) { e2.textContent = e.message; caja.hidden = false; caja.style.display = 'flex'; });
  });
  btn.addEventListener('click', function () {
    var datos = {};
    if (btn.dataset.falta) { msg(btn.dataset.falta, true); return; }
    if (trazoId) datos.trazo_id = trazoId;
    else if (pad && !pad.vacio()) datos.trazo_png = pad.png();
    else { msg('Dibuja tu firma o captúrala con el celular.', true); return; }
    btn.disabled = true; msg('Estampando firma, sello y trama (puede tardar unos segundos)…');
    post(base + '/firma/autografa', datos).then(function (d) {
      msg('Oficio firmado.'); setTimeout(function () { location.href = d.url; }, 900);
    }).catch(function (e) { btn.disabled = false; msg(e.message, true); });
  });
})();
</script>

<?php use App\Core\Auth; ?>
<p><a class="enlace" href="<?= url('firmas') ?>"><?= icono('flecha-izq', 14) ?> Volver a firmas</a></p>

<div class="rejilla-detalle">
  <section class="card">
    <header class="tarjeta-cabecera columna-movil">
      <div>
        <h2><?= e($s['titulo']) ?></h2>
        <small class="texto-suave monoespacio"><?= e($s['folio']) ?> · solicitud <?= e($s['modo']) ?> de <?= e($s['creador']) ?> el <?= e(fecha_corta($s['creado_en'])) ?></small>
      </div>
      <span class="chip estado-<?= $s['estado'] === 'en_ruta' ? 'en_atencion' : ($s['estado'] === 'completada' ? 'resuelto' : 'cerrado') ?>"><?= e(str_replace('_', ' ', $s['estado'])) ?></span>
    </header>

    <?php if ($s['mensaje']): ?>
      <p class="descripcion-solicitud"><?= nl2br(e($s['mensaje'])) ?></p>
    <?php endif; ?>

    <?php if ($s['modo'] === 'secuencial'): ?>
      <div class="ruta-flujo">
        <?php $ultimoOrden = null; foreach ($firmantes as $i => $f): ?>
          <?php if ($ultimoOrden !== null && $f['orden'] !== $ultimoOrden): ?><?= icono('flecha-der', 16) ?><?php endif; ?>
          <span title="Paso <?= (int) $f['orden'] ?>">
            <?= $f['estado'] === 'firmado' ? icono('ok', 15) : ($f['estado'] === 'rechazado' ? icono('alerta', 15) : icono('usuario', 15)) ?>
            <?= e($f['nombre']) ?>
          </span>
          <?php $ultimoOrden = $f['orden']; endforeach; ?>
      </div>
    <?php endif; ?>

    <h3 class="subtitulo">Documentos</h3>
    <div class="tabla-contenedor">
      <table class="tabla">
        <thead><tr><th>Documento</th><th class="oculta-movil">Tipo</th><th>Descargar</th></tr></thead>
        <tbody>
          <?php foreach ($documentos as $d): ?>
            <tr>
              <td>
                <?= e($d['nombre']) ?>
                <?php if ($d['tipo'] !== 'hoja_firmas' && !empty($d['sha256_actual'])): ?>
                  <small class="texto-suave monoespacio" title="Huella del documento vigente">· SHA-256 <?= e(substr($d['sha256_actual'], 0, 16)) ?>…</small>
                <?php endif; ?>
              </td>
              <td class="oculta-movil texto-suave"><?= e(str_replace('_', ' ', $d['tipo'])) ?> · subió <?= e($d['subido_por']) ?></td>
              <td>
                <a class="enlace" href="<?= url_archivo('firmas/documento/' . $d['id']) ?>">original</a>
                <?php if ($d['archivo_firmado']): ?>
                  · <a class="enlace" href="<?= url_archivo('firmas/documento/' . $d['id']) . '?v=firmado' ?>"><strong>firmado</strong></a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <h3 class="subtitulo">Firmantes</h3>
    <div class="tabla-contenedor">
      <table class="tabla">
        <thead><tr><th>Paso</th><th>Firmante</th><th>Estado</th><th class="oculta-movil">Respuesta</th></tr></thead>
        <tbody>
          <?php foreach ($firmantes as $f): ?>
            <tr>
              <td class="monoespacio"><?= (int) $f['orden'] ?></td>
              <td><?= e($f['nombre']) ?> <small class="texto-suave oculta-movil"><?= e($f['email']) ?></small></td>
              <td>
                <span class="chip estado-<?= $f['estado'] === 'firmado' ? 'resuelto' : ($f['estado'] === 'rechazado' ? 'cerrado' : 'pendiente') ?>"><?= e($f['estado']) ?></span>
                <?php if ($f['estado'] === 'rechazado' && $f['motivo_rechazo']): ?>
                  <small class="texto-suave">· <?= e($f['motivo_rechazo']) ?></small>
                <?php endif; ?>
              </td>
              <td class="oculta-movil texto-suave"><?= $f['respondido_en'] ? e(fecha_corta($f['respondido_en'])) : '—' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <h3 class="subtitulo">Bitácora</h3>
    <ul class="bitacora">
      <?php foreach ($eventos as $ev): ?>
        <li class="evento evento-<?= e($ev['tipo']) ?>">
          <span class="evento-punto"></span>
          <div>
            <p class="evento-meta">
              <strong><?= e($ev['autor']) ?></strong>
              <small class="texto-suave">· <?= e(str_replace('_', ' ', $ev['tipo'])) ?> · <?= e(fecha_corta($ev['creado_en'])) ?></small>
            </p>
            <?php if ($ev['contenido']): ?><p><?= nl2br(e($ev['contenido'])) ?></p><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <aside class="card">
    <?php if ($meToca): ?>
      <p class="texto-suave">Revisa los documentos y su huella del Algoritmo de Hash Seguro de 256 bits (SHA-256), que permite detectar cambios, antes de autorizar la firma.</p>
      <?php foreach ($documentos as $vd): if ($vd['tipo'] !== 'hoja_firmas'): ?>
        <div style="position:relative;height:240px;margin:10px 0;border:1px solid var(--gris-200);overflow:hidden;background:#f3f4f6">
          <iframe src="<?= url_archivo('firmas/documento/' . $vd['id']) ?>#toolbar=0" title="Visor PDF" style="width:100%;height:100%;border:0"></iframe>
          <div class="zona-firma" style="position:absolute;right:12%;bottom:12%;width:150px;height:55px;border:2px dashed #b08b1e;background:rgba(255,248,210,.65);cursor:move"></div>
        </div>
      <?php endif; endforeach; ?>
      <header class="tarjeta-cabecera"><h2>¿Cómo vas a firmar?</h2></header>
      <div role="radiogroup" aria-label="Tipo de firma" style="display:grid;gap:8px;margin-bottom:12px">
        <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:<?= $firmaElectronica ? 'pointer' : 'not-allowed' ?>;font-weight:400;<?= $firmaElectronica ? '' : 'opacity:.6;background:#f8fafc' ?>">
          <input type="radio" name="tipo-firma-doc" value="electronica" style="margin-top:4px"<?= $firmaElectronica ? '' : ' disabled' ?>><span><strong>Firma electrónica</strong><?= $firmaElectronica ? '' : ' <span class="chip">Aún no autorizada</span>' ?><br><small class="texto-suave"><?= $firmaElectronica ? 'Firma criptográfica PAdES con tu certificado individual y segundo factor.' : e(\App\Core\FirmaElectronica::AVISO) ?></small></span></label>
        <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:pointer;font-weight:400">
          <input type="radio" name="tipo-firma-doc" value="autografa" checked style="margin-top:4px"><span><strong>Firma autógrafa (garabato)</strong><br><small class="texto-suave">Dibujas tu firma aquí o en tu celular y se estampa en el PDF. El PDF conserva su texto y lleva el registro de la firma en sus metadatos; cualquiera puede verificar que no se modificó en <a href="<?= e(url('verificar-pdf')) ?>" target="_blank" rel="noopener">verificar-pdf</a>.</small></span></label>
      </div>

      <div id="bloque-autografa-doc">
        <label>Página de la firma
          <select id="aut-pagina"><?php foreach ($paginas as $p): ?><option value="<?= e($p) ?>" <?= $p === 'ultima' ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select>
        </label>
        <label>Posición
          <select id="aut-posicion"><?php foreach ($posiciones as $p): ?><option value="<?= e($p) ?>" <?= $p === 'abajo_derecha' ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $p)) ?></option><?php endforeach; ?></select>
        </label>
        <label style="font-weight:600;display:block;margin:10px 0 4px">Dibuja tu firma aquí (dedo, lápiz o ratón)</label>
        <canvas id="pad-firma-doc" style="width:100%;height:170px;border:2px dashed var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;display:block;touch-action:none"></canvas>
        <div style="display:flex;gap:8px;margin:8px 0;flex-wrap:wrap">
          <button class="btn btn-mini" type="button" id="pad-borrar-doc">Borrar</button>
          <button class="btn btn-mini" type="button" id="btn-celular-doc">Capturarla con mi celular (QR)</button>
        </div>
        <div id="caja-celular-doc" hidden style="border:1px solid var(--gris-100,#dfe6e0);border-radius:10px;padding:12px;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
          <div id="qr-celular-doc" style="width:160px;height:160px;flex:none"></div>
          <div style="flex:1;min-width:180px"><strong>Escanea con tu celular</strong><p class="texto-suave" style="margin:4px 0">El enlace sirve una sola vez y vence en 10 minutos.</p>
            <p id="estado-celular-doc" role="status" aria-live="polite" class="texto-suave" style="margin:4px 0"></p>
            <img id="vista-celular-doc" alt="Firma recibida del celular" hidden style="max-width:100%;max-height:110px;border:1px solid var(--gris-100,#dfe6e0);border-radius:6px;background:#fff"></div>
        </div>
        <p class="texto-suave" style="font-size:13px;margin:0 0 8px">Tu garabato se descarta al firmar, salvo que uses «Guardar este garabato» (si esa opción aparece bajo el lienzo). Se estampa en todos los documentos vigentes de la solicitud.</p>
        <button type="button" class="btn btn-primario btn-bloque" id="btn-autografa-doc">Firmar con mi garabato</button>
        <p id="auto-estado-doc" role="status" aria-live="polite" class="texto-suave" style="margin:6px 0 0"></p>
      </div>

      <div id="bloque-electronica-doc" hidden>
      <p class="texto-suave">Se aplicará PDF Advanced Electronic Signatures (PAdES), estándar que incorpora una firma verificable en cada documento, mediante la infraestructura de llave pública (PKI) interna de la Facultad.</p>
      <?php if (!$pkiLista): ?>
        <p class="alerta"><?= icono('alerta', 14) ?> La infraestructura criptográfica aún no está lista. No es posible firmar hasta que la administración complete la instalación.</p>
      <?php elseif (!$tieneTotp): ?>
        <p class="alerta"><?= icono('alerta', 14) ?> Debes activar la contraseña de un solo uso basada en tiempo como segundo factor en <a class="enlace" href="<?= url('seguridad') ?>">Seguridad</a>.</p>
      <?php endif; ?>
      <?php if ($certificado): ?>
        <p class="texto-suave">Certificado individual: serie <span class="monoespacio"><?= e($certificado['serie']) ?></span> · vence <?= e(fecha_corta($certificado['valido_hasta'])) ?>.</p>
      <?php else: ?>
        <p class="texto-suave">Tu certificado individual se emitirá dentro del servicio protegido al realizar la primera firma.</p>
      <?php endif; ?>
      <?php if ($pkiLista): ?><p><a class="enlace" href="<?= url('firmas/certificado') ?>">Descargar certificado público raíz para Adobe Acrobat o Foxit</a></p><?php endif; ?>
      <form method="post" action="<?= url('firmas/' . $s['id'] . '/firmar') ?>" class="formulario" data-confirm="Se aplicará tu firma digital a todos los documentos vigentes de la solicitud. ¿Confirmas?">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <label>Página del sello
          <select name="pagina">
            <?php foreach ($paginas as $p): ?>
              <option value="<?= e($p) ?>" <?= $p === 'ultima' ? 'selected' : '' ?>><?= e($p) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Posición
          <select name="posicion">
            <?php foreach ($posiciones as $p): ?>
              <option value="<?= e($p) ?>" <?= $p === 'abajo_derecha' ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $p)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Código de segundo factor
          <input type="text" name="codigo_2fa" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required placeholder="000000">
          <small class="ayuda-form">Código temporal de seis dígitos de tu aplicación autenticadora. Se consume una sola vez.</small>
        </label>
        <button type="submit" class="btn btn-primario btn-bloque" <?= (!$pkiLista || !$tieneTotp) ? 'disabled' : '' ?>>Firmar con certificado individual</button>
      </form>

      </div>

      <form method="post" action="<?= url('firmas/' . $s['id'] . '/rechazar') ?>" class="formulario" style="margin-top:14px">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <label>Rechazar con motivo
          <textarea name="motivo" rows="2" required placeholder="Motivo del rechazo…"></textarea>
        </label>
        <button type="submit" class="btn btn-bloque">Rechazar</button>
      </form>
    <?php elseif ($s['estado'] === 'en_ruta'): ?>
      <header class="tarjeta-cabecera"><h2>En ruta</h2></header>
      <p class="texto-suave"><?= $s['modo'] === 'secuencial' ? 'La solicitud va en el paso ' . (int) $s['paso_actual'] . '.' : 'Esperando las firmas pendientes.' ?></p>
    <?php else: ?>
      <header class="tarjeta-cabecera"><h2>Solicitud <?= e(str_replace('_', ' ', $s['estado'])) ?></h2></header>
      <p class="texto-suave">Consulta los documentos y la hoja de firmas.</p>
    <?php endif; ?>

    <?php if ($puedeAnexar): ?>
      <form method="post" action="<?= url('firmas/' . $s['id'] . '/anexar') ?>" enctype="multipart/form-data" class="formulario" style="margin-top:14px">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <label>Añadir anexos (PDF)
          <input type="file" name="documentos[]" accept="application/pdf" multiple required>
          <small class="ayuda-form">Los anexos acompañan la solicitud hacia el destinatario final.</small>
        </label>
        <button type="submit" class="btn btn-bloque">Anexar</button>
      </form>
    <?php endif; ?>

    <?php if ($puedeCancelar): ?>
      <form method="post" action="<?= url('firmas/' . $s['id'] . '/cancelar') ?>" data-confirm="¿Cancelar esta solicitud de firma?" style="margin-top:14px">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <button type="submit" class="btn btn-bloque">Cancelar solicitud</button>
      </form>
    <?php endif; ?>
  </aside>
</div>
<?php if ($meToca): ?><script>(function(){document.querySelectorAll('.zona-firma').forEach(function(z){let d=false,sx=0,sy=0,ox=0,oy=0;z.onpointerdown=function(e){d=true;sx=e.clientX;sy=e.clientY;ox=z.offsetLeft;oy=z.offsetTop;z.setPointerCapture(e.pointerId)};z.onpointermove=function(e){if(!d)return;z.style.left=(ox+e.clientX-sx)+'px';z.style.top=(oy+e.clientY-sy)+'px';z.style.right='auto';z.style.bottom='auto'};z.onpointerup=function(){d=false}})})();</script><?php endif; ?>
<?php if ($meToca): ?><script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-trazo.js'))) ?>"></script>
<script>
(function () {
  var csrf = <?= json_encode(Auth::csrfToken()) ?>, base = <?= json_encode(url('firmas/' . (int) $s['id'])) ?>;
  var bAu = document.getElementById('bloque-autografa-doc'), bEl = document.getElementById('bloque-electronica-doc'), pad = null, trazoId = 0, sondeo = null;
  function mostrar() {
    var sel = document.querySelector('input[name=tipo-firma-doc]:checked'), aut = !sel || sel.value === 'autografa';
    bAu.hidden = !aut; bEl.hidden = aut;
    if (aut) { if (!pad) pad = OficioTrazo.montar(document.getElementById('pad-firma-doc'), {}); else pad.reajustar(); }
  }
  document.querySelectorAll('input[name=tipo-firma-doc]').forEach(function (r) { r.addEventListener('change', mostrar); });
  mostrar();
  function post(url, datos) {
    var c = new URLSearchParams(); c.set('_csrf', csrf);
    Object.keys(datos || {}).forEach(function (k) { c.set(k, datos[k]); });
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: c, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo completar.'); return d; }); });
  }
  var est = document.getElementById('auto-estado-doc'), btn = document.getElementById('btn-autografa-doc');
  function msg(t, error) { est.textContent = t; est.style.color = error ? '#b91c1c' : ''; }
  document.getElementById('pad-borrar-doc').addEventListener('click', function () { if (pad) pad.limpiar(); trazoId = 0; document.getElementById('vista-celular-doc').hidden = true; });
  document.getElementById('btn-celular-doc').addEventListener('click', function () {
    var caja = document.getElementById('caja-celular-doc'), e2 = document.getElementById('estado-celular-doc');
    post(base + '/trazo-enlace', {}).then(function (d) {
      trazoId = 0; caja.hidden = false; caja.style.display = 'flex';
      document.getElementById('qr-celular-doc').innerHTML = d.qr; document.querySelector('#qr-celular-doc svg').style.cssText = 'width:100%;height:100%';
      e2.textContent = 'Esperando tu firma…'; clearInterval(sondeo);
      var vence = Date.now() + d.segundos * 1000, id = d.id;
      sondeo = setInterval(function () {
        if (Date.now() > vence) { clearInterval(sondeo); e2.textContent = 'El enlace venció. Genera otro.'; return; }
        fetch(base + '/trazo-estado?t=' + id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
          if (r.recibido) { clearInterval(sondeo); trazoId = id; var im = document.getElementById('vista-celular-doc'); im.src = r.png; im.hidden = false; e2.textContent = 'Firma recibida. Revísala y confirma abajo.'; }
        }).catch(function () {});
      }, 2000);
    }).catch(function (e) { e2.textContent = e.message; caja.hidden = false; caja.style.display = 'flex'; });
  });
  btn.addEventListener('click', function () {
    var datos = { pagina: document.getElementById('aut-pagina').value, posicion: document.getElementById('aut-posicion').value };
    if (trazoId) datos.trazo_id = trazoId;
    else if (pad && !pad.vacio()) datos.trazo_png = pad.png();
    else { msg('Dibuja tu firma o captúrala con el celular.', true); return; }
    btn.disabled = true; msg('Estampando tu firma en los documentos…');
    post(base + '/firmar-autografa', datos).then(function (d) {
      msg('Firmado.'); setTimeout(function () { location.href = d.url; }, 700);
    }).catch(function (e) { btn.disabled = false; msg(e.message, true); });
  });
})();
</script><?php endif; ?>

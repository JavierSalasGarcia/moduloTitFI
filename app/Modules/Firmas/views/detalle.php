<?php use App\Core\Auth; ?>
<p><a class="enlace" href="<?= url('firmas') ?>"><?= icono('flecha-izq', 14) ?> Volver a firmas</a></p>

<?php \App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars()); ?>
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

    <?php if (!empty($s['vence_en'])): ?>
      <p class="flash flash-alerta" role="note"><?= $s['estado'] === 'vencida' ? 'El plazo para firmar terminó el' : 'Se firma antes del' ?> <strong><?= e(date('d/m/Y', (int) strtotime((string) $s['vence_en']))) ?> a las <?= e(date('H:i', (int) strtotime((string) $s['vence_en']))) ?> h</strong>.</p>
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

    <?php $muchos = count($firmantes) > 8;   // un grupo completo: la lista va plegada para no alejar la firma
    if ($muchos): ?><details><summary style="cursor:pointer;font-weight:600;padding:8px 0">Firmantes (<?= count(array_filter($firmantes, static fn(array $f): bool => $f['estado'] === 'firmado')) ?> de <?= count($firmantes) ?> firmaron) y bitácora</summary><?php endif; ?>
    <h3 class="subtitulo">Firmantes</h3>
    <div class="tabla-contenedor">
      <table class="tabla">
        <thead><tr><th>Paso</th><th>Firmante</th><th>Estado</th><th class="oculta-movil">Respuesta</th></tr></thead>
        <tbody>
          <?php foreach ($firmantes as $f): ?>
            <tr>
              <td class="monoespacio"><?= (int) $f['orden'] ?></td>
              <td><?= e($f['nombre']) ?><?php if (!Auth::tieneRol('alumno')): ?> <small class="texto-suave oculta-movil"><?= e($f['email']) ?></small><?php endif; ?></td>
              <td>
                <span class="chip estado-<?= $f['estado'] === 'firmado' ? 'resuelto' : ($f['estado'] === 'rechazado' ? 'cerrado' : 'pendiente') ?>"><?= $f['estado'] === 'pendiente' && $s['estado'] === 'vencida' ? 'no firmó' : e($f['estado']) ?></span>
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
    <?php if ($muchos): ?></details><?php endif; ?>
    <?php if ($meToca): ?>
      <h3 class="subtitulo" id="lugar-firma">Dónde va tu firma</h3>
      <p class="texto-suave" style="margin:0 0 8px"><?= $miArea ? 'Tu firma se estampa en el recuadro verde, junto a tu nombre.' : 'Mueve el recuadro verde al lugar de tu firma, cambia su tamaño desde la esquina y presiona «Mi firma va aquí». Sin eso no se puede firmar. Si el documento lleva tu firma en varios lugares, agrega un recuadro para cada uno: firmas una sola vez.' ?> Los recuadros grises son de quienes ya firmaron.</p>
      <?php foreach ($documentos as $vd): if ($vd['tipo'] !== 'hoja_firmas'): ?>
        <h4 style="margin:12px 0 6px;font-size:16px"><?= e($vd['nombre']) ?></h4>
        <div class="visor-firma" data-doc="<?= (int) $vd['id'] ?>" data-pdf="<?= e(url_archivo('firmas/documento/' . $vd['id']) . ($vd['archivo_firmado'] ? '?v=firmado' : '')) ?>" data-ocupadas="<?= e((string) json_encode($lugares[(int) $vd['id']] ?? [], JSON_UNESCAPED_UNICODE)) ?>"
          style="max-height:65vh;overflow:auto;background:#e5e7eb;border:1px solid var(--gris-300,#cbd5e1);border-radius:10px;padding:10px;position:relative"><p class="texto-suave" style="margin:8px">Cargando el documento…</p></div>
        <p class="texto-suave visor-estado" style="margin:6px 0 0;font-size:14px"></p>
        <?php if (!$miArea): ?><button type="button" class="btn btn-mini visor-otro" style="margin-top:8px">+ Firmar también en otro lugar</button> <button type="button" class="btn btn-mini btn-primario visor-aqui" data-doc="<?= (int) $vd['id'] ?>" style="margin-top:8px">Mi firma va aquí</button> <span class="visor-elegido" role="status"></span><?php endif; ?>
      <?php endif; endforeach; ?>
    <?php endif; ?>
  </section>

  <aside class="card">
    <?php if ($meToca): ?>
      <p class="texto-suave">Revisa los documentos y su huella del Algoritmo de Hash Seguro de 256 bits (SHA-256), que permite detectar cambios, antes de autorizar la firma.</p>
      <header class="tarjeta-cabecera" id="firmar"><h2>¿Cómo vas a firmar?</h2></header>
      <div role="radiogroup" aria-label="Tipo de firma" style="display:grid;gap:8px;margin-bottom:12px">
        <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:<?= $firmaElectronica ? 'pointer' : 'not-allowed' ?>;font-weight:400;<?= $firmaElectronica ? '' : 'opacity:.6;background:#f8fafc' ?>">
          <input type="radio" name="tipo-firma-doc" value="electronica" style="margin-top:4px"<?= $firmaElectronica ? '' : ' disabled' ?>><span><strong>Firma electrónica</strong><?= $firmaElectronica ? '' : ' <span class="chip">Aún no autorizada</span>' ?><br><small class="texto-suave"><?= $firmaElectronica ? 'Firma criptográfica PAdES con tu certificado individual y segundo factor.' : e(\App\Core\FirmaElectronica::AVISO) ?></small></span></label>
        <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:pointer;font-weight:400">
          <input type="radio" name="tipo-firma-doc" value="autografa" checked style="margin-top:4px"><span><strong>Firma autógrafa (garabato)</strong><br><small class="texto-suave">Dibujas tu firma aquí o en tu celular y se estampa en el PDF. El PDF conserva su texto y lleva el registro de la firma en sus metadatos; cualquiera puede verificar que no se modificó en <a href="<?= e(url('verificar-pdf')) ?>" target="_blank" rel="noopener">verificar-pdf</a>.</small></span></label>
      </div>

      <div id="bloque-autografa-doc">
        <label style="font-weight:600;display:block;margin:10px 0 4px">Dibuja tu firma aquí (dedo, lápiz o ratón)</label>
        <canvas id="pad-firma-doc" style="width:100%;height:170px;border:2px dashed var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;display:block;touch-action:none"></canvas>
        <div style="display:flex;gap:8px;margin:8px 0;flex-wrap:wrap">
          <button class="btn btn-mini" type="button" id="pad-borrar-doc">Borrar</button>
          <button class="btn btn-mini" type="button" id="btn-celular-doc">Capturarla con mi celular (QR)</button>
        </div>
        <p class="texto-suave" style="font-size:14px;margin:0 0 8px">Tu garabato se descarta al firmar, salvo que uses «Guardar este garabato» (si esa opción aparece bajo el lienzo). Se estampa en cada documento, en cada recuadro que ves en «Dónde va tu firma».</p>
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
<?php if ($meToca): $jsv = static fn(string $a): string => url('assets/js/' . $a . '?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/' . $a)); ?>
<script src="<?= e(url('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e($jsv('oficios-trazo.js')) ?>"></script>
<script src="<?= e($jsv('titulacion-firma-area.js')) ?>"></script>
<script>
(function () {
  var csrf = <?= json_js(Auth::csrfToken()) ?>, base = <?= json_js(url('firmas/' . (int) $s['id'])) ?>;
  var bAu = document.getElementById('bloque-autografa-doc'), bEl = document.getElementById('bloque-electronica-doc'), pad = null, visores = {};
  document.querySelectorAll('.visor-firma').forEach(function (v) {
    var est = v.nextElementSibling, otro = est.nextElementSibling;
    if (otro && !otro.classList.contains('visor-otro')) otro = null;
    visores[v.dataset.doc] = FirmaArea.visor({ visor: v, msg: v.firstElementChild, texto: function (t) { est.textContent = t; }, pdf: v.dataset.pdf,
      worker: <?= json_js(url('assets/vendor/pdfjs/pdf.worker.min.js')) ?>, sugerida: <?= json_js($miArea ?: 'auto') ?>, ocupadas: JSON.parse(v.dataset.ocupadas), mover: true, agregar: otro, fijo: <?= $miArea ? 'true' : 'false' ?> });
  });
  // En un PDF ya hecho, quien firma confirma el lugar en cada documento; si después mueve el recuadro, lo confirma otra vez.
  var elegido = {};
  function sinLugar(d) { var b = document.querySelector('.visor-aqui[data-doc="' + d + '"]'); return !!b && elegido[d] !== JSON.stringify(visores[d].areas()); }
  function avisar(b) { var d = b.dataset.doc, s = b.nextElementSibling, f = sinLugar(d); s.textContent = f ? (elegido[d] ? 'Moviste el recuadro: confírmalo otra vez' : 'Falta elegir el lugar') : '✓ Lugar elegido'; s.style.color = f ? '#92400e' : '#166534'; }
  document.querySelectorAll('.visor-aqui').forEach(function (b) {
    b.addEventListener('click', function () { var a = visores[b.dataset.doc].areas(); if (a.length) elegido[b.dataset.doc] = JSON.stringify(a); avisar(b); });
    avisar(b); setInterval(function () { avisar(b); }, 600);
  });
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
  document.getElementById('pad-borrar-doc').addEventListener('click', function () { if (pad) pad.limpiar(); });
  OficioTrazo.celular({ boton: document.getElementById('btn-celular-doc'), pad: { cargar: function (png, listo) { pad.cargar(png, listo); } }, csrf: csrf, enlace: base + '/trazo-enlace', estado: base + '/trazo-estado' });
  btn.addEventListener('click', function () {
    var datos = {}, areas = {}, falta = false;
    Object.keys(visores).forEach(function (d) { areas[d] = visores[d].areas(); if (!areas[d].length) falta = true; });
    if (falta) { msg('Espera a que carguen los documentos para ver dónde va tu firma.', true); return; }
    var sin = Object.keys(visores).filter(sinLugar)[0];
    if (sin) { msg('Primero elige dónde va tu firma y presiona «Mi firma va aquí» en cada documento.', true); document.querySelector('.visor-aqui[data-doc="' + sin + '"]').focus(); return; }
    datos.areas = JSON.stringify(areas);
    if (pad && !pad.vacio()) datos.trazo_png = pad.png();
    else { msg('Dibuja tu firma o captúrala con el celular.', true); return; }
    btn.disabled = true; msg('Estampando tu firma en los documentos…');
    post(base + '/firmar-autografa', datos).then(function (d) {
      msg('Firmado.'); setTimeout(function () { location.href = d.url; }, 700);
    }).catch(function (e) { btn.disabled = false; msg(e.message, true); });
  });
})();
</script><?php endif; ?>

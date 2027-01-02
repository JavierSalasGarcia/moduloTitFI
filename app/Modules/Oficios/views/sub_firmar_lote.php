<?php
/** @var array $cola @var bool $rfcRegistrado @var int $certificadosSat @var bool $selloListo @var bool $gsListo @var array $grupos @var string $lote @var array $sinCorreo personas sin correo (Entregas::personas) */
use App\Modules\Oficios\Services\Listado;
use App\Core\Auth;
use App\Modules\Oficios\OficiosAccess;
use App\Modules\Oficios\Services\Areas;
use App\Modules\Oficios\Services\Firmas;
$edita = [];   // se comprueba una vez por área, no por oficio
$puedeEditar = static function (array $f) use (&$edita): bool {
    return $edita[$f['serie'] . '|' . (int) Firmas::deSubdireccion($f)] ??= OficiosAccess::puedeRedactarOficio($f);
};
$conSello = in_array(Areas::SUBDIRECCION, array_column($cola, 'serie'), true);
$efirmaOk = \App\Core\FirmaElectronica::autorizada();
?>
<p style="margin:0 0 10px"><a href="<?= e(url('oficios/subdireccion?estado=en_firma')) ?>">← Oficios</a></p>

<?php if (!$cola): ?>
  <section class="card"><p class="texto-suave" style="margin:0">No hay oficios esperando tu firma.</p></section>
<?php else: ?>
<section class="card sin-relleno">
  <div style="padding:14px 16px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between">
    <div>
      <h2 style="margin:0 0 2px;font-size:16px">Cola de firma</h2>
      <p class="texto-suave" style="margin:0"><span id="lt-cuenta">0</span> seleccionados de <?= count($cola) ?> · se firman en orden de número.<?= count($grupos) > 1 ? ' Marca un lote completo o ábrelo para elegir sus oficios.' : '' ?></p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <input type="search" id="lt-filtro" placeholder="Buscar por número, asunto o persona…" aria-label="Buscar en la cola" style="min-width:220px">
      <button type="button" class="btn" id="lt-todos">Seleccionar todos</button>
      <button type="button" class="btn" id="lt-ninguno">Quitar selección</button>
    </div>
  </div>
  <div class="tabla-contenedor" style="max-height:420px;overflow:auto">
    <table class="tabla tabla-firmar">
      <thead><tr><th style="width:44px"><input type="checkbox" id="lt-marca" aria-label="Seleccionar todos los visibles"><span class="sr-only">Firmar</span></th><th>Número</th><th>Asunto</th><th>Destinatarios</th><th>Estado</th><th><span class="sr-only">Editar</span></th></tr></thead>
      <?php foreach ($grupos as $i => $g): $deLote = $g['clave'] !== ''; $marcado = count($grupos) === 1 || ($deLote && $g['clave'] === $lote); ?>
      <?php if ($deLote): $r = Listado::resumen($g['filas']); $n = count($g['filas']); ?>
      <tbody class="lote-cabeza"><tr data-lote="lt-g<?= $i ?>">
        <td><input type="checkbox" class="lt-grupo" aria-label="Firmar el lote <?= e($g['lote']) ?> completo"></td>
        <td><span><button type="button" class="lote-abrir" aria-expanded="false" aria-controls="lt-g<?= $i ?>"><?= $n ?> <?= $n === 1 ? 'oficio' : 'oficios' ?></button><br><small class="texto-suave"><?= e(implode(' a ', $r['numeros'])) ?></small></span></td>
        <td><span><strong><?= e($r['asunto']) ?></strong><br><small class="texto-suave">Lote <?= e($g['lote']) ?></small></span></td>
        <td><?= $n ?> <?= $n === 1 ? 'persona' : 'personas' ?></td><td class="lt-grupo-cuenta texto-suave"></td><td></td>
      </tr></tbody>
      <?php endif; ?>
      <tbody<?= $deLote ? ' id="lt-g' . $i . '" class="lote-filas" hidden' : '' ?>>
      <?php foreach ($g['filas'] as $f): $dest = json_decode((string) $f['destinatarios'], true) ?: []; ?>
        <tr data-id="<?= (int) $f['id'] ?>" data-turno="<?= Firmas::turno($f) ?>" data-texto="<?= e(mb_strtolower($f['numero_texto'] . ' ' . $f['asunto'] . ' ' . implode(' ', array_map(static fn($d) => (string) $d['nombre'], $dest)))) ?>">
          <td><input type="checkbox" class="lt-sel" value="<?= (int) $f['id'] ?>"<?= $marcado ? ' checked' : '' ?> aria-label="Firmar <?= e($f['numero_texto']) ?>"></td>
          <td class="monoespacio"><a href="<?= e(url('oficios/subdireccion/' . (int) $f['id'])) ?>" target="_blank" rel="noopener"><?= e($f['numero_texto']) ?></a></td>
          <td><?= e($f['asunto']) ?></td>
          <td><?= e(implode('; ', array_map(static fn($d) => (string) $d['nombre'], array_slice($dest, 0, 2)))) ?><?= count($dest) > 2 ? ' (+' . (count($dest) - 2) . ')' : '' ?></td>
          <td class="lt-estado texto-suave">Pendiente</td>
          <td><?php if ($puedeEditar($f)): ?><a href="<?= e(url('oficios/subdireccion/' . (int) $f['id'] . '/editar')) ?>" target="_blank" rel="noopener">Editar</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <?php endforeach; ?>
    </table>
  </div>
</section>

<?php if ($sinCorreo): ?>
<section class="card">
  <h3 style="margin:0 0 6px;font-size:16px">Falta el correo de <?= count($sinCorreo) === 1 ? 'una persona' : count($sinCorreo) . ' personas' ?></h3>
  <p class="texto-suave" style="margin:0 0 10px">Si lo sabes, escríbelo aquí y le llegará con la última firma. No es obligatorio para firmar: también se puede completar después.</p>
  <?php $personas = $sinCorreo; $firmado = false; include __DIR__ . '/_sin_correo.php'; ?>
</section>
<?php endif; ?>

<section class="card" id="selector-firma">
  <h3 style="margin:0 0 8px;font-size:16px">¿Cómo vas a firmar la selección?</h3>
  <div role="radiogroup" aria-label="Tipo de firma" style="display:grid;gap:8px;max-width:620px">
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:pointer;font-weight:400">
      <input type="radio" name="tipo-firma" value="efirma"<?= $efirmaOk ? ' checked' : ' disabled' ?> style="margin-top:4px"><span><strong>Firma electrónica (e.firma del SAT)</strong><?= $efirmaOk ? '' : ' <span class="chip">Aún no autorizada</span><br><small class="texto-suave">' . e(\App\Core\FirmaElectronica::AVISO) . '</small>' ?></span></label>
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;cursor:pointer;font-weight:400">
      <input type="radio" name="tipo-firma" value="autografa"<?= $efirmaOk ? '' : ' checked' ?> style="margin-top:4px"><span><strong>Firma autógrafa (garabato)<?= $conSello ? ' con sello' : '' ?></strong><br><small class="texto-suave">Dibujas tu firma una vez y se estampa, con <?= $conSello ? 'el sello, ' : '' ?>la trama y el QR, en todos los oficios seleccionados, en el lugar que le toca en cada uno.</small></span></label>
  </div>
</section>

<section class="card" id="bloque-firma"<?= $efirmaOk ? '' : ' hidden' ?>>
  <h3 style="margin:0 0 6px;font-size:16px">Firmar la selección con tu e.firma (SAT)</h3>
  <p style="margin:0 0 10px;background:#f3f8f3;border:1px solid var(--gris-100,#dfe6e0);border-radius:8px;padding:10px 12px">
    <strong>Tu llave nunca sale de este navegador.</strong> Se abre una sola vez para toda la selección y se descarta al terminar; el servidor solo recibe tu certificado público y cada firma. Se pide en cada lote.
  </p>
  <?php if (!$rfcRegistrado): ?>
    <p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>Falta un paso:</strong> registra tu RFC en <a href="<?= e(url('oficios/subdireccion/configuracion')) ?>">Configuración</a>.</p>
  <?php endif; ?>
  <form id="form-firma" autocomplete="off" onsubmit="return false" style="display:grid;gap:12px;max-width:560px">
    <label>Certificado (.cer)<input type="file" id="f-cer" accept=".cer" required></label>
    <label>Llave privada (.key)<input type="file" id="f-key" accept=".key" required></label>
    <label>Contraseña de la llave<input type="password" id="f-pass" autocomplete="off" required></label>
    <div><button class="btn btn-primario" type="button" id="btn-firmar"<?= $rfcRegistrado ? '' : ' disabled' ?>>Firmar oficios seleccionados</button>
      <button class="btn" type="button" id="btn-detener" hidden>Detener</button></div>
  </form>
  <?php if ($certificadosSat === 0): ?><p class="texto-suave" style="font-size:14px;margin:12px 0 0">Aún no hay certificados del SAT cargados: la cadena quedará como «no verificada» hasta cargarlos en Configuración.</p><?php endif; ?>
</section>


<section class="card" id="bloque-autografa"<?= $efirmaOk ? ' hidden' : '' ?>>
  <h3 style="margin:0 0 6px;font-size:16px">Firma autógrafa<?= $conSello ? ' con sello' : '' ?> para la selección</h3>
  <?php if (!$selloListo): ?><p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>Falta el sello:</strong> cárgalo en <a href="<?= e(url('oficios/subdireccion/configuracion')) ?>">Configuración</a>.</p><?php endif; ?>
  <?php if (!$gsListo): ?><p class="texto-suave" style="background:#fef2f2;border:1px solid #f3c1c1;border-radius:8px;padding:10px 12px">Este servidor no tiene Ghostscript, necesario para quemar la firma en el PDF.</p><?php endif; ?>
  <p style="margin:0 0 10px;background:#f3f8f3;border:1px solid var(--gris-100,#dfe6e0);border-radius:8px;padding:10px 12px">Tu garabato se descarta al firmar, salvo que uses «Guardar este garabato» (opción bajo el lienzo; se guarda cifrado y solo tú lo ves). Cada oficio tarda unos segundos en prepararse.</p>
  <h4 style="margin:0 0 4px;font-size:16px">Dónde quedará tu firma</h4>
  <p class="texto-suave" style="margin:0 0 8px">Página de la firma de cada oficio seleccionado; el recuadro verde es el lugar guardado de tu garabato y puede ser distinto en cada uno. Toca una para verla grande o usa «Mover» si alguna no quedó bien.</p>
  <div id="lt-vistas" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;max-height:560px;overflow:auto;background:#eef1ee;border:1px solid var(--gris-100,#dfe6e0);border-radius:10px;padding:12px;margin-bottom:12px"></div>
  <label style="display:flex;gap:10px;align-items:flex-start;font-weight:400;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;margin-bottom:12px"><input type="checkbox" id="lt-confirma" style="margin-top:4px"><span>Revisé los oficios seleccionados y <strong>el lugar de mi firma en cada uno</strong>.</span></label>
  <div style="display:grid;gap:10px;max-width:640px">
    <canvas id="pad-firma" style="width:100%;height:190px;border:2px dashed var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;display:block"></canvas>
    <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-mini" type="button" id="pad-borrar">Borrar</button>
      <button class="btn btn-mini" type="button" id="btn-celular">Capturarla con mi celular (QR)</button>
      <button class="btn btn-primario" type="button" id="btn-autografa"<?= ($selloListo && $gsListo) ? '' : ' disabled' ?>>Firmar oficios seleccionados</button>
      <button class="btn" type="button" id="btn-detener-auto" hidden>Detener</button></div>
  </div>
</section>

<section class="card" id="lt-progreso" hidden>
    <progress id="lt-barra" value="0" max="1" style="width:100%"></progress>
    <p id="firma-estado" role="status" aria-live="polite" style="margin:6px 0 0"></p>
    <p id="lt-faltan" style="margin:6px 0 0" hidden><a href="<?= e(url('oficios/subdireccion/entregas')) ?>"></a></p>
</section>

<script src="<?= e(url('assets/js/oficios-lotes.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-lotes.js'))) ?>"></script>
<script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-trazo.js'))) ?>"></script>
<script src="<?= e(url('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e(url('assets/js/vendor/forge.min.js?v=1.3.1')) ?>"></script>
<script src="<?= e(url('assets/js/oficios-firma.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-firma.js'))) ?>"></script>
<script>
(function () {
  var csrf = <?= json_js(Auth::csrfToken()) ?>;
  var base = <?= json_js(url('oficios/subdireccion/')) ?>;
  var filas = Array.prototype.slice.call(document.querySelectorAll('tbody tr[data-id]'));
  var estado = document.getElementById('firma-estado'), btn = document.getElementById('btn-firmar'), stop = document.getElementById('btn-detener');
  var barra = document.getElementById('lt-barra'), cuenta = document.getElementById('lt-cuenta'), detener = false;
  if (!btn) return;

  function visibles() { return filas.filter(function (f) { return !f.hidden; }); }
  function sel(f) { return f.querySelector('.lt-sel'); }
  // Lotes: un renglón que se abre al pulsarlo; su casilla marca todos los oficios del lote que siguen pendientes.
  var lotes = Array.prototype.map.call(document.querySelectorAll('tr[data-lote]'), function (cab) {
    var cuerpo = document.getElementById(cab.getAttribute('data-lote'));
    return { cab: cab, cuerpo: cuerpo, casilla: cab.querySelector('.lt-grupo'), filas: filas.filter(function (f) { return f.parentNode === cuerpo; }) };
  });
  function pendientes(l) { return l.filas.filter(function (f) { return !sel(f).disabled; }); }
  function actualizar() {
    cuenta.textContent = filas.filter(function (f) { return sel(f).checked; }).length;
    lotes.forEach(function (l) {
      var p = pendientes(l), n = p.filter(function (f) { return sel(f).checked; }).length;
      l.casilla.checked = n > 0 && n === p.length; l.casilla.indeterminate = n > 0 && n < p.length; l.casilla.disabled = !p.length;
      l.cab.querySelector('.lt-grupo-cuenta').textContent = p.length ? n + ' de ' + p.length + ' elegidos' : 'Firmados';
    });
    if (window.ltVistas) ltVistas();
  }
  lotes.forEach(function (l) { l.casilla.addEventListener('change', function () { marcar(pendientes(l), l.casilla.checked); }); });
  function marcar(lista, v) { lista.forEach(function (f) { if (!sel(f).disabled) sel(f).checked = v; }); actualizar(); }
  document.getElementById('lt-todos').addEventListener('click', function () { marcar(visibles(), true); });
  document.getElementById('lt-ninguno').addEventListener('click', function () { marcar(filas, false); });
  document.getElementById('lt-marca').addEventListener('change', function () { marcar(visibles(), this.checked); });
  filas.forEach(function (f) { sel(f).addEventListener('change', actualizar); });
  document.getElementById('lt-filtro').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    filas.forEach(function (f) { f.hidden = q !== '' && f.getAttribute('data-texto').indexOf(q) === -1; });
    // Al buscar se abre cada lote con coincidencias y se oculta el que no tiene.
    lotes.forEach(function (l) {
      var hay = l.filas.some(function (f) { return !f.hidden; });
      l.cab.parentNode.hidden = !hay; OficiosLotes.abrir(l.cab, q !== '' && hay);
    });
  });
  stop.addEventListener('click', function () { detener = true; stop.disabled = true; msg('Deteniendo al terminar el oficio en curso…'); });

  function msg(t, error) { estado.textContent = t; estado.style.color = error ? '#b91c1c' : ''; }
  function post(url, datos) {
    var cuerpo = new URLSearchParams(); cuerpo.set('_csrf', csrf); cuerpo.set('lote', '1');
    Object.keys(datos).forEach(function (k) { cuerpo.set(k, datos[k]); });
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: cuerpo, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo completar.'); return d; }); });
  }
  // Al terminar la tanda: un solo aviso a la Coordinación y, si faltan correos, el enlace para completarlos.
  function cerrarTanda(hechos) {
    if (!hechos) return;
    post(base + 'entregas/avisar', {}).then(function (d) {
      if (!d.personas) return;
      var p = document.getElementById('lt-faltan'); p.hidden = false;
      p.firstElementChild.textContent = 'Falta el correo de ' + (d.personas === 1 ? 'una persona' : d.personas + ' personas') + ' para entregarles su documento: completar';
    }).catch(function () {});
  }
  function ponerEstado(fila, texto, color) { var c = fila.querySelector('.lt-estado'); c.textContent = texto; c.style.color = color || ''; }

  btn.addEventListener('click', function () {
    var elegidas = filas.filter(function (f) { return sel(f).checked; });
    var cer = document.getElementById('f-cer').files[0], key = document.getElementById('f-key').files[0], pass = document.getElementById('f-pass').value;
    document.getElementById('lt-progreso').hidden = false;
    if (!elegidas.length) { msg('Selecciona al menos un oficio.', true); return; }
    if (!cer || !key || !pass) { msg('Elige el .cer, el .key y escribe la contraseña.', true); return; }
    if (!window.forge || !window.OficioFiel) { msg('No se cargó el módulo de firma. Recarga la página.', true); return; }
    if (!confirm('Se firmarán ' + elegidas.length + ' oficio(s) con tu e.firma. ¿Continuar?')) return;
    btn.disabled = true; stop.hidden = false; stop.disabled = false; detener = false;
    barra.max = elegidas.length; barra.value = 0;
    var fiel = null, hechos = 0, fallos = [];
    msg('Abriendo tu e.firma…');
    Promise.all([OficioFiel.leerArchivo(cer), OficioFiel.leerArchivo(key)]).then(function (a) {
      fiel = OficioFiel.abrir(a[0], a[1], pass);
      pass = ''; document.getElementById('f-pass').value = '';
      var i = 0;
      function siguiente() {
        if (detener || i >= elegidas.length) return Promise.resolve();
        var fila = elegidas[i++], id = fila.getAttribute('data-id');
        ponerEstado(fila, 'Firmando…');
        return post(base + id + '/firma/preparar', { certificado: fiel.resumen.certificadoDer }).then(function (p) {
          var bin = atob(p.pdf), r = p.rango;
          var hex = OficioFiel.firmar(fiel, bin.substr(r[0], r[1]) + bin.substr(r[2], r[3]));
          return post(base + id + '/firma/guardar', { firma: hex });
        }).then(function () {
          hechos++; ponerEstado(fila, 'Firmado', '#166534'); sel(fila).checked = false; sel(fila).disabled = true;
        }).catch(function (e) {
          fallos.push(e.message); ponerEstado(fila, 'Error: ' + e.message, '#b91c1c');
          // Si falla el primero, lo normal es un problema de la e.firma: no se insiste con todos.
          if (hechos === 0 && fallos.length >= 2) detener = true;
        }).then(function () {
          barra.value = hechos + fallos.length; msg('Firmados ' + hechos + ' de ' + elegidas.length + (fallos.length ? ' · con error: ' + fallos.length : '') + '…');
          actualizar();
          return siguiente();
        });
      }
      return siguiente();
    }).then(function () {
      fiel = null; stop.hidden = true; btn.disabled = false; actualizar(); cerrarTanda(hechos);
      msg((detener ? 'Detenido. ' : 'Listo. ') + 'Firmados: ' + hechos + (fallos.length ? ' · con error: ' + fallos.length + ' (' + fallos[0] + ')' : '') + '. Los firmados salen de la cola al recargar.', fallos.length > 0);
    }).catch(function (e) {
      fiel = null; stop.hidden = true; btn.disabled = false; msg(e.message, true);
    });
  });
  // ---- firma autógrafa en lote: un solo garabato para todos los oficios seleccionados
  var bEf = document.getElementById('bloque-firma'), bAu = document.getElementById('bloque-autografa'), pad = null;
  document.querySelectorAll('input[name=tipo-firma]').forEach(function (r) {
    r.addEventListener('change', function () {
      var auto = this.value === 'autografa'; bEf.hidden = auto; bAu.hidden = !auto;
      if (auto) { if (!pad) pad = OficioTrazo.montar(document.getElementById('pad-firma'), {}); else pad.reajustar(); }
    });
  });
  if (!document.querySelector('input[name=tipo-firma][value=efirma]:checked')) { pad = OficioTrazo.montar(document.getElementById('pad-firma'), {}); }
  document.getElementById('pad-borrar').addEventListener('click', function () { if (pad) pad.limpiar(); });
  OficioTrazo.celular({ boton: document.getElementById('btn-celular'), pad: { cargar: function (png, listo) { pad.cargar(png, listo); } }, csrf: csrf });

  // Miniaturas de la página de la firma: solo se piden las que están a la vista, de dos en dos.
  var vistas = document.getElementById('lt-vistas'), confirma = document.getElementById('lt-confirma'), tarjetas = {}, espera = [], activas = 0, clave = null;
  var lib = window.pdfjsLib || window['pdfjs-dist/build/pdf'];
  if (lib) lib.GlobalWorkerOptions.workerSrc = <?= json_js(url('assets/vendor/pdfjs/pdf.worker.min.js')) ?>;
  function pintar(t) {
    var hoja = t.querySelector('.lt-hoja');
    return fetch(base + t.dataset.id + '/pdf', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
      if (!r.ok) throw new Error();
      var c = JSON.parse(r.headers.get('X-Firma-Caja') || 'null');
      return r.arrayBuffer().then(function (b) { return lib.getDocument({ data: new Uint8Array(b) }).promise; }).then(function (doc) {
        return doc.getPage((c ? c.p : 0) + 1).then(function (pg) {
          var b = pg.getViewport({ scale: 1 }), vp = pg.getViewport({ scale: 420 / b.width }), lienzo = document.createElement('canvas');
          lienzo.width = vp.width; lienzo.height = vp.height; lienzo.style.cssText = 'width:100%;display:block';
          return pg.render({ canvasContext: lienzo.getContext('2d'), viewport: vp }).promise.then(function () {
            hoja.textContent = ''; hoja.appendChild(lienzo);
            if (c) {
              var m = document.createElement('div'); m.className = 'lt-caja';
              m.style.cssText = 'position:absolute;border:2px solid #15803d;background:rgba(21,128,61,.18);box-sizing:border-box;left:' + (c.x / b.width * 100) + '%;top:' + (c.y / b.height * 100) + '%;width:' + (c.w / b.width * 100) + '%;height:' + (c.h / b.height * 100) + '%';
              hoja.appendChild(m);
            }
            t.querySelector('small').textContent = 'Página ' + ((c ? c.p : 0) + 1) + ' de ' + doc.numPages;
            doc.destroy();
          });
        });
      });
    }).catch(function () { hoja.textContent = 'No se pudo mostrar; ábrelo desde la cola.'; });
  }
  function atender() {
    while (activas < 2 && espera.length) {
      var t = espera.shift(); if (!t.isConnected || t.dataset.lista) continue;
      t.dataset.lista = '1'; activas++; pintar(t).then(function () { activas--; atender(); });
    }
  }
  var ojo = new IntersectionObserver(function (es) { es.forEach(function (x) { if (x.isIntersecting && !x.target.dataset.lista) { espera.push(x.target); } }); atender(); }, { root: vistas, rootMargin: '150px' });
  // Al volver de «Mover», se dibuja otra vez la hoja y se confirma de nuevo.
  var movidas = [];
  window.addEventListener('focus', function () {
    if (!movidas.length) return;
    movidas.forEach(function (t) { delete t.dataset.lista; if (espera.indexOf(t) === -1) espera.push(t); });
    movidas = []; confirma.checked = false; atender();
  });
  window.ltVistas = function () {
    var elegidas = filas.filter(function (f) { return sel(f).checked; }), ids = elegidas.map(function (f) { return f.getAttribute('data-id'); }).join(',');
    if (ids === clave) return;
    clave = ids; confirma.checked = false;   // al cambiar la selección se confirma de nuevo
    var marco = document.createDocumentFragment();
    elegidas.forEach(function (f) {
      var id = f.getAttribute('data-id');
      if (!tarjetas[id]) {
        var t = document.createElement('div'); t.dataset.id = id; t.className = 'lt-vista'; t.style.fontSize = '14px';
        var a = document.createElement('a'); a.href = base + id + '/pdf'; a.target = '_blank'; a.rel = 'noopener'; a.style.cssText = 'display:block;color:inherit;text-decoration:none';
        var mv = document.createElement('a'); mv.href = base + id + '/lugar-firma?firma=' + f.getAttribute('data-turno'); mv.target = '_blank'; mv.rel = 'noopener'; mv.textContent = 'Mover'; mv.style.cssText = 'display:inline-block;padding:10px 0';
        mv.setAttribute('aria-label', 'Mover mi firma en ' + f.cells[1].textContent.trim());
        mv.addEventListener('click', function () { movidas.push(t); });
        var h = document.createElement('div'); h.className = 'lt-hoja'; h.style.cssText = 'position:relative;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.2);min-height:190px;padding:0';
        h.textContent = 'Cargando…';
        var n = document.createElement('strong'); n.textContent = f.cells[1].textContent.trim(); n.style.cssText = 'display:block;margin-top:4px;word-break:break-word';
        a.appendChild(h); a.appendChild(n); a.appendChild(document.createElement('small')); t.appendChild(a); t.appendChild(mv); tarjetas[id] = t;
      }
      marco.appendChild(tarjetas[id]);
    });
    ojo.disconnect(); vistas.textContent = ''; vistas.appendChild(marco);
    if (!elegidas.length) vistas.textContent = 'Selecciona oficios en la cola para ver dónde quedará tu firma.';
    Array.prototype.forEach.call(vistas.children, function (t) { ojo.observe(t); });
  };
  actualizar();
  if (lib) ltVistas(); else vistas.textContent = 'No se pudo cargar el visor de PDF. Recarga la página.';
  var btnAu = document.getElementById('btn-autografa'), stopAu = document.getElementById('btn-detener-auto');
  stopAu.addEventListener('click', function () { detener = true; stopAu.disabled = true; msg('Deteniendo al terminar el oficio en curso…'); });
  btnAu.addEventListener('click', function () {
    var elegidas = filas.filter(function (f) { return sel(f).checked; });
    document.getElementById('lt-progreso').hidden = false;
    if (!elegidas.length) { msg('Selecciona al menos un oficio.', true); return; }
    if (!confirma.checked) { msg('Revisa el lugar de tu firma en cada oficio y marca la casilla.', true); confirma.focus(); return; }
    if (!pad || pad.vacio()) { msg('Dibuja tu firma o captúrala con el celular.', true); return; }
    if (!confirm('Se firmarán ' + elegidas.length + ' oficio(s) con tu firma autógrafa. ¿Continuar?')) return;
    var png = pad.png(), i = 0, hechos = 0, fallos = [];
    btnAu.disabled = true; confirma.disabled = true; stopAu.hidden = false; stopAu.disabled = false; detener = false;
    barra.max = elegidas.length; barra.value = 0;
    function siguiente() {
      if (detener || i >= elegidas.length) return Promise.resolve();
      var fila = elegidas[i++], id = fila.getAttribute('data-id');
      ponerEstado(fila, 'Estampando…');
      return post(base + id + '/firma/autografa', { trazo_png: png, confirma_lote: '1' }).then(function (d) {
        hechos++; ponerEstado(fila, d.sigue ? 'Firmado; sigue ' + d.sigue : 'Firmado', '#166534'); sel(fila).checked = false; sel(fila).disabled = true;
      }).catch(function (e) {
        fallos.push(e.message); ponerEstado(fila, 'Error: ' + e.message, '#b91c1c');
        if (hechos === 0 && fallos.length >= 2) detener = true;
      }).then(function () {
        barra.value = hechos + fallos.length; msg('Firmados ' + hechos + ' de ' + elegidas.length + (fallos.length ? ' · con error: ' + fallos.length : '') + '…');
        actualizar(); return siguiente();
      });
    }
    siguiente().then(function () {
      png = null; stopAu.hidden = true; btnAu.disabled = false; confirma.disabled = false; actualizar(); cerrarTanda(hechos);
      msg((detener ? 'Detenido. ' : 'Listo. ') + 'Firmados: ' + hechos + (fallos.length ? ' · con error: ' + fallos.length + ' (' + fallos[0] + ')' : '') + '. Los firmados salen de la cola al recargar.', fallos.length > 0);
    });
  });
  window.addEventListener('pagehide', function () { ['f-cer', 'f-key', 'f-pass'].forEach(function (i) { var x = document.getElementById(i); if (x) x.value = ''; }); });
})();
</script>
<?php endif; ?>

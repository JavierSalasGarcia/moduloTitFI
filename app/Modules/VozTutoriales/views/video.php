<?php
use App\Core\Auth;

$hechos = count(array_filter($estados, static fn(string $x): bool => $x === 'grabado'));
$etiquetas = ['grabado' => 'Grabado', 'falta' => 'Falta', 'cambio' => 'El texto cambió: vuelve a grabarlo'];
?>
<p><a class="btn btn-primario vt-regresar" href="<?= e(url('herramientas/voz-tutoriales')) ?>">← Regresar</a></p>
<div class="vt-avance tarjeta" id="vt-avance">
  <strong><span id="vt-hechos"><?= $hechos ?></span> de <?= count($video['parrafos']) ?> párrafos grabados</strong>
  <span class="texto-suave">Lee con calma y a tu ritmo; al presionar «Grabar» hay una cuenta de 3 segundos. Presiona «Detener» al terminar el párrafo.</span>
</div>
<input type="hidden" id="vt-csrf" value="<?= e(Auth::csrfToken()) ?>">
<ol class="vt-parrafos">
<?php foreach ($video['parrafos'] as $i => $p): $e = $estados[$i]; ?>
  <li class="tarjeta vt-p vt-<?= e($e) ?>" data-clave="<?= e($p['clave']) ?>" id="p<?= $i + 1 ?>">
    <div class="vt-cab">
      <span class="vt-n">Párrafo <?= $i + 1 ?><?= $p['tipo'] !== '' ? ' · ' . e($p['tipo']) : '' ?></span>
      <span class="vt-estado" data-estado><?= e($etiquetas[$e]) ?></span>
    </div>
    <p class="vt-texto"><?= e($p['texto']) ?></p>
    <div class="vt-acciones">
      <button type="button" class="btn vt-grabar" data-grabar><?= $e === 'grabado' ? 'Volver a grabar' : '● Grabar' ?></button>
      <button type="button" class="btn vt-escuchar" data-escuchar<?= $e === 'grabado' ? '' : ' hidden' ?>>▶ Escuchar</button>
      <span class="vt-nivel" hidden><span></span></span>
      <span class="vt-msg" aria-live="polite"></span>
    </div>
  </li>
<?php endforeach; ?>
</ol>
<p class="vt-nav">
  <?php if ($n > 0): ?><a class="btn" href="<?= e(url('herramientas/voz-tutoriales/video/' . ($n - 1))) ?>">← Video anterior</a><?php endif; ?>
  <?php if ($n < $total - 1): ?><a class="btn" href="<?= e(url('herramientas/voz-tutoriales/video/' . ($n + 1))) ?>">Video siguiente →</a><?php endif; ?>
</p>
<div class="vt-cuenta" id="vt-cuenta" role="status" hidden>Empieza en <span></span></div>
<style>
.vt-avance{position:sticky;top:56px;z-index:5;display:flex;flex-direction:column;gap:2px;padding:10px 14px}
.vt-parrafos{list-style:none;padding:0;margin:14px 0;display:grid;gap:12px}
.vt-p{padding:14px 16px;border-left:6px solid #c9d2c7}
.vt-grabado{border-left-color:#2f5d3a}.vt-cambio{border-left-color:#b7791f}.vt-falta{border-left-color:#c9d2c7}
.vt-grabando{border-left-color:#c62828;box-shadow:0 0 0 3px #c6282833}
.vt-cab{display:flex;justify-content:space-between;gap:8px;font-size:13px;color:#55645a}
.vt-grabado .vt-estado{color:#2f5d3a;font-weight:700}.vt-cambio .vt-estado{color:#8a5a12;font-weight:700}
.vt-texto{font-size:20px;line-height:1.55;margin:8px 0 12px}
.vt-acciones{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.vt-acciones .btn{min-height:52px;min-width:150px;font-size:17px}
.vt-acciones .vt-grabar,.vt-acciones .vt-grabar:hover,.vt-acciones .vt-grabar:focus,.vt-acciones .vt-grabar:disabled{background:#c62828;border-color:#c62828;color:#fff}
.vt-grabado .vt-acciones .vt-grabar,.vt-grabado .vt-acciones .vt-grabar:hover,.vt-grabado .vt-acciones .vt-grabar:focus{background:#fff;color:#c62828}
.vt-grabando .vt-acciones .vt-grabar,.vt-grabando .vt-acciones .vt-grabar:hover,.vt-grabando .vt-acciones .vt-grabar:focus{background:#222;border-color:#222;color:#fff}
.vt-nivel{display:inline-block;width:120px;height:10px;background:#eee;border-radius:5px;overflow:hidden}
.vt-nivel span{display:block;height:100%;width:0;background:#2f5d3a;transition:width .08s}
.vt-msg{font-size:14px;color:#55645a}
.vt-cuenta{position:fixed;left:50%;bottom:calc(18px + env(safe-area-inset-bottom,0px));transform:translateX(-50%);z-index:50;display:flex;align-items:center;gap:8px;padding:6px 16px;border-radius:999px;background:#222;color:#fff;font-size:14px;white-space:nowrap;pointer-events:none}
.vt-cuenta[hidden]{display:none}
.vt-cuenta span{font-size:22px;line-height:1;font-weight:800;min-width:14px;text-align:center}
.vt-nav{display:flex;justify-content:space-between;gap:10px}
@media (max-width:600px){.vt-texto{font-size:19px}.vt-acciones .btn{flex:1 1 45%;min-width:0}}
</style>
<script>
(function () {
  var csrf = document.getElementById('vt-csrf').value;
  var base = <?= json_js(url('herramientas/voz-tutoriales')) ?>;
  var flujo = null, grabadora = null, actual = null, contexto = null, preparando = false;
  var tipo = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'].filter(function (t) {
    return window.MediaRecorder && MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t);
  })[0] || '';
  var hechos = document.getElementById('vt-hechos');

  function msg(li, t) { li.querySelector('.vt-msg').textContent = t; }

  function microfono() {
    if (flujo) return Promise.resolve(flujo);
    if (!navigator.mediaDevices || !window.MediaRecorder) return Promise.reject(new Error('Este navegador no puede grabar audio.'));
    return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: false, noiseSuppression: false, autoGainControl: false, channelCount: 1 } })
      .then(function (s) { flujo = s; return s; });
  }

  function cuenta(n) {
    var c = document.getElementById('vt-cuenta'), s = c.querySelector('span');
    c.hidden = false;
    return new Promise(function (listo) {
      (function paso(k) {
        if (k === 0) { c.hidden = true; listo(); return; }
        s.textContent = k; setTimeout(function () { paso(k - 1); }, 800);
      })(n);
    });
  }

  function medidor(li) {
    var barra = li.querySelector('.vt-nivel'), lleno = barra.querySelector('span');
    barra.hidden = false;
    try {
      contexto = contexto || new (window.AudioContext || window.webkitAudioContext)();
      if (contexto.state === 'suspended') contexto.resume();
      var an = contexto.createAnalyser(); an.fftSize = 512;
      contexto.createMediaStreamSource(flujo).connect(an);
      var d = new Uint8Array(an.fftSize);
      (function dibujar() {
        if (actual !== li) { barra.hidden = true; return; }
        an.getByteTimeDomainData(d);
        var m = 0; for (var i = 0; i < d.length; i++) m = Math.max(m, Math.abs(d[i] - 128));
        lleno.style.width = Math.min(100, m / 1.28 * 1.6) + '%';
        requestAnimationFrame(dibujar);
      })();
    } catch (e) { barra.hidden = true; }
  }

  function iniciar(li) {
    preparando = true;   // durante la cuenta no se inicia otra grabación ni se escucha una toma
    microfono().then(function () { return cuenta(3); }).then(function () {
      var partes = [];
      grabadora = new MediaRecorder(flujo, tipo ? { mimeType: tipo, audioBitsPerSecond: 128000 } : undefined);
      grabadora.ondataavailable = function (ev) { if (ev.data && ev.data.size) partes.push(ev.data); };
      grabadora.onstop = function () { subir(li, new Blob(partes, { type: grabadora.mimeType || tipo || 'audio/webm' })); };
      grabadora.start();
      actual = li;
      preparando = false;
      li.classList.add('vt-grabando');
      li.querySelector('[data-grabar]').textContent = '■ Detener';
      msg(li, 'Grabando…');
      medidor(li);
    }).catch(function (e) {
      preparando = false;
      msg(li, (e && e.name === 'NotAllowedError') ? 'Permite el uso del micrófono en el navegador y vuelve a intentarlo.' : (e.message || 'No se pudo usar el micrófono.'));
    });
  }

  function detener() {
    if (grabadora && grabadora.state === 'recording') grabadora.stop();
  }

  function subir(li, blob) {
    actual = null;
    li.classList.remove('vt-grabando');
    var boton = li.querySelector('[data-grabar]');
    boton.disabled = true; boton.textContent = 'Guardando…';
    var f = new FormData();
    f.append('_csrf', csrf); f.append('clave', li.getAttribute('data-clave'));
    f.append('audio', blob, 'parrafo.' + (/mp4/.test(blob.type) ? 'm4a' : /ogg/.test(blob.type) ? 'ogg' : 'webm'));
    fetch(base + '/grabar', { method: 'POST', body: f, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'La sesión expiró; recarga la página.' }; }); })
      .then(function (r) {
        boton.disabled = false;
        if (!r.ok) { boton.textContent = '● Grabar'; msg(li, r.error || 'No se guardó; vuelve a grabarlo.'); return; }
        var antes = li.classList.contains('vt-grabado');
        li.classList.remove('vt-falta', 'vt-cambio'); li.classList.add('vt-grabado');
        li.querySelector('[data-estado]').textContent = 'Grabado';
        li.querySelector('[data-escuchar]').hidden = false;
        boton.textContent = 'Volver a grabar';
        msg(li, 'Guardado.');
        if (!antes) hechos.textContent = +hechos.textContent + 1;
        var sig = li.nextElementSibling;
        if (sig && !sig.classList.contains('vt-grabado')) sig.scrollIntoView({ behavior: 'smooth', block: 'center' });
      })
      .catch(function () { boton.disabled = false; boton.textContent = '● Grabar'; msg(li, 'Sin conexión: no se guardó; vuelve a grabarlo.'); });
  }

  document.querySelectorAll('.vt-p').forEach(function (li) {
    li.querySelector('[data-grabar]').addEventListener('click', function () {
      if (actual === li) { detener(); return; }
      if (actual || preparando) return;
      iniciar(li);
    });
    li.querySelector('[data-escuchar]').addEventListener('click', function () {
      if (actual || preparando) return;
      new Audio(base + '/audio/' + li.getAttribute('data-clave') + '?t=' + Date.now()).play();
    });
  });
})();
</script>

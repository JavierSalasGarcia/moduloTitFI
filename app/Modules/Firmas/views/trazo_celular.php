<?php
/** @var ?string $folio @var bool $personal */
use App\Core\Auth;
?>
<div style="max-width:560px;margin:0 auto;padding:8px 0">
<?php if ($folio === null && empty($personal)): ?>
  <section class="card">
    <h2 style="margin:0 0 6px;font-size:20px">Enlace no disponible</h2>
    <p class="texto-suave" style="margin:0">Este enlace ya se usó o venció. Vuelve a la computadora y genera otro código QR.</p>
  </section>
<?php else: ?>
  <section class="card">
    <h2 style="margin:0 0 4px;font-size:20px"><?= !empty($personal) ? 'Dibuja tu garabato de firma' : 'Firma de la solicitud ' . e($folio) ?></h2>
    <p class="texto-suave" style="margin:0 0 10px">Dibuja tu firma con el dedo. Gira el celular a horizontal para más espacio. Al enviarla aparece en la computadora, donde la revisas antes de usarla.</p>
    <canvas id="pad" style="width:100%;height:46vh;min-height:200px;border:2px dashed #94a3b8;border-radius:12px;background:#fff;display:block;touch-action:none"></canvas>
    <div style="display:flex;gap:10px;margin-top:12px;flex-wrap:wrap">
      <button class="btn" type="button" id="borrar" style="min-height:48px;flex:1">Borrar</button>
      <button class="btn btn-primario" type="button" id="enviar" style="min-height:48px;flex:2" disabled>Enviar firma</button>
    </div>
    <p id="msg" role="status" aria-live="polite" style="margin:10px 0 0;font-weight:600"></p>
  </section>
  <script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-trazo.js'))) ?>"></script>
  <script>
  (function () {
    var enviar = document.getElementById('enviar'), msg = document.getElementById('msg');
    var pad = OficioTrazo.montar(document.getElementById('pad'), { sinGuardado: true, onCambio: function (vacio) { enviar.disabled = vacio; } });
    document.getElementById('borrar').addEventListener('click', function () { pad.limpiar(); msg.textContent = ''; });
    enviar.addEventListener('click', function () {
      enviar.disabled = true; msg.textContent = 'Enviando…'; msg.style.color = '';
      var c = new URLSearchParams(); c.set('_csrf', <?= json_js(Auth::csrfToken()) ?>); c.set('trazo_png', pad.png());
      fetch(location.pathname, { method: 'POST', credentials: 'same-origin', body: c, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
        .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo enviar.'); }); })
        .then(function () { document.getElementById('pad').style.display = 'none'; document.getElementById('borrar').style.display = 'none'; enviar.style.display = 'none'; msg.style.color = '#166534'; msg.textContent = 'Listo. Regresa a la computadora: tu firma ya aparece en el recuadro.'; })
        .catch(function (e) { enviar.disabled = false; msg.style.color = '#b91c1c'; msg.textContent = e.message; });
    });
  })();
  </script>
<?php endif; ?>
</div>

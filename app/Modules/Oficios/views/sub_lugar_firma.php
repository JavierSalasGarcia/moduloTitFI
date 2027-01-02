<?php
/** @var array $o @var int $cual @var int[] $mueve @var array $firmantes @var array $otras @var array $caja @var bool $movida */
use App\Core\Auth;
$id = (int) $o['id'];
$ruta = 'oficios/subdireccion/' . $id;
$js = 'assets/js/titulacion-firma-area.js';
?>
<p style="margin:0 0 10px"><a href="<?= e(url($ruta)) ?>">← Oficio</a></p>
<section class="card">
  <h2 style="margin:0 0 6px;font-size:24px">Lugar de la firma · <?= e((string) ($o['numero_texto'] ?: $o['asunto'])) ?></h2>
  <p class="texto-suave" style="margin:0 0 10px">El oficio ya trae el lugar de tu firma, sobre tu nombre. Aquí puedes moverla; las de otras personas no se cambian. Si después cambia el texto del oficio, la firma vuelve a su lugar automático.</p>
  <?php if (count($mueve) > 1): ?>
    <nav class="grupo-chips" aria-label="Firma que se coloca" style="margin-bottom:10px">
      <?php foreach ($mueve as $n): ?><a class="chip<?= $n === $cual ? ' estado-en_atencion' : '' ?>"<?= $n === $cual ? ' aria-current="true"' : '' ?> href="<?= e(url($ruta . '/lugar-firma?firma=' . $n)) ?>"><?= e($firmantes[$n - 1]['nombre']) ?></a><?php endforeach; ?>
    </nav>
  <?php endif; ?>
  <p style="margin:0 0 8px">Firma de <strong><?= e($firmantes[$cual - 1]['nombre']) ?></strong></p>
  <div id="visor" style="max-height:72vh;overflow:auto;background:#e5e7eb;border:1px solid #cbd5e1;border-radius:10px;padding:10px;position:relative"><p id="visor-msg" class="texto-suave" style="margin:8px">Cargando el oficio…</p></div>
  <p id="area-estado" class="texto-suave" style="margin:6px 0 12px;font-size:14px"></p>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn btn-primario" type="button" id="btn-lugar">Guardar el lugar</button>
    <?php if ($movida): ?><button class="btn" type="button" id="btn-auto">Volver al lugar automático</button><?php endif; ?>
  </div>
  <p id="lugar-estado" role="status" aria-live="polite" style="margin:8px 0 0"></p>
</section>
<script src="<?= e(url('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e(url($js . '?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/' . $js))) ?>"></script>
<script>
(function () {
  var base = <?= json_js(url($ruta)) ?>, est = document.getElementById('lugar-estado'), btn = document.getElementById('btn-lugar'), auto = document.getElementById('btn-auto');
  function msg(t, error) { est.textContent = t; est.style.color = error ? '#b91c1c' : ''; }
  var visor = FirmaArea.visor({ visor: document.getElementById('visor'), msg: document.getElementById('visor-msg'), texto: function (t) { document.getElementById('area-estado').textContent = t.replace('Tu firma', 'La firma'); },
    pdf: base + '/pdf', worker: <?= json_js(url('assets/vendor/pdfjs/pdf.worker.min.js')) ?>, sugerida: <?= json_js($caja) ?>, ocupadas: <?= json_js($otras) ?>, mover: true });
  function enviar(datos) {
    var c = new URLSearchParams(); c.set('_csrf', <?= json_js(Auth::csrfToken()) ?>); c.set('firma', <?= json_js((string) $cual) ?>); c.set('version', <?= json_js((string) $o['actualizado_en']) ?>);
    Object.keys(datos).forEach(function (k) { c.set(k, datos[k]); });
    btn.disabled = true; if (auto) auto.disabled = true; msg('Guardando…');
    fetch(base + '/firma/lugar', { method: 'POST', credentials: 'same-origin', body: c, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo guardar.'); return d; }); })
      .then(function (d) { location.href = d.url; })
      .catch(function (e) { btn.disabled = false; if (auto) auto.disabled = false; msg(e.message, true); });
  }
  btn.addEventListener('click', function () {
    var a = visor.area();
    if (!a) { msg('Espera a que cargue el oficio.', true); return; }
    enviar({ area_p: a.p, area_x: a.x, area_y: a.y, area_w: a.w, area_h: a.h });
  });
  if (auto) auto.addEventListener('click', function () { enviar({ automatico: '1' }); });
})();
</script>

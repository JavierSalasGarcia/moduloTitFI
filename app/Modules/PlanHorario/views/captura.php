<?php
use App\Core\Auth;
use App\Modules\PlanHorario\Services\Horario;

$tot = Horario::totales($plan['celdas']);
$colores = ['DOC' => '#cfe3d4', 'GAC' => '#d6e4f5', 'TUT' => '#f6e3c3', 'GA' => '#e8d8f0', 'FDP' => '#f5d4d4', 'OA' => '#e4e4e4'];
?>
<style>
.ph-paleta{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0}
.ph-paleta button{display:flex;align-items:center;gap:8px;border:2px solid #c9d3c9;background:#fff;border-radius:10px;padding:8px 12px;cursor:pointer;font:600 14px 'DM Sans',sans-serif;text-align:left}
.ph-paleta button[aria-pressed="true"]{border-color:var(--verde,#2f5d3a);box-shadow:0 0 0 2px #2f5d3a33}
.ph-paleta .ph-c{display:inline-grid;place-items:center;min-width:42px;height:26px;border-radius:6px;font-weight:800;font-size:12px}
.ph-paleta small{display:block;font-weight:400;font-size:12px;color:#55645a}
.ph-rejilla{display:grid;grid-template-columns:76px repeat(6,minmax(0,1fr));border:1px solid #c9d3c9;border-radius:8px;overflow:hidden;user-select:none;-webkit-user-select:none;max-width:860px}
.ph-rejilla>div{border-bottom:1px solid #e3e8e2;border-right:1px solid #e3e8e2;height:28px;display:grid;place-items:center;font-size:12px}
.ph-cab{background:#f1f4f0;font-weight:700}
.ph-corto{display:none}
.ph-hora{background:#fafbf9;color:#4a594d;font-variant-numeric:tabular-nums}
.ph-hora.en-punto{font-weight:700;color:#24342a}
.ph-celda{cursor:pointer;touch-action:none;font-weight:800;font-size:11px;color:#24342a}
.ph-celda:hover{outline:2px solid #2f5d3a55;outline-offset:-2px}
.ph-pie{font-weight:700;background:#f1f4f0}
.ph-totales{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px;margin:12px 0}
.ph-totales div{border:1px solid #dfe6df;border-radius:8px;padding:8px 10px;background:#fff}
.ph-totales strong{font-size:20px;display:block}
.ph-acciones{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0}
.ph-campos{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}
.ph-campos label{display:flex;flex-direction:column;gap:4px;font-weight:600}
@media (max-width:600px){.ph-largo{display:none}.ph-corto{display:inline}.ph-rejilla{grid-template-columns:54px repeat(6,minmax(0,1fr))}.ph-rejilla>div{height:30px;font-size:11px}.ph-paleta button{flex:1 1 45%}}
</style>
<p class="texto-suave">Distribución horaria de actividades académicas. Elige una actividad y toca o arrastra sobre las medias horas para marcarlas. Al terminar, guarda y descarga el PDF: se imprime en una hoja y se firma en papel.</p>

<form method="post" action="<?= e(url('plan-horario')) ?>" id="ph-forma">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <input type="hidden" name="celdas" id="ph-celdas">

  <section class="tarjeta">
    <h2>1. Tus datos</h2>
    <div class="ph-campos">
      <label>Edificio <input name="edificio" maxlength="60" value="<?= e($plan['edificio']) ?>" placeholder="Por ejemplo: Edificio A"></label>
      <label>No. cubículo <input name="cubiculo" maxlength="20" value="<?= e($plan['cubiculo']) ?>" placeholder="Por ejemplo: 12"></label>
      <label>¿Quién firma como jefe del área académica?
        <select name="firmante" required>
          <option value="">Elige la coordinación</option>
          <?php foreach ($firmantes as $clave => $f): ?>
            <option value="<?= e($clave) ?>"<?= $plan['firmante'] === $clave ? ' selected' : '' ?>><?= e($f['cargo'] . ($f['persona'] ? ' · ' . Horario::nombreConGrado($f['persona']) : '')) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <p class="texto-suave" style="margin:8px 0 0">La segunda firma es siempre de la Subdirección Académica.</p>
  </section>

  <section class="tarjeta" style="margin-top:16px">
    <h2>2. Marca tus horas</h2>
    <div class="ph-paleta" role="group" aria-label="Actividad para marcar">
      <?php $primera = true; foreach (Horario::CATEGORIAS as $clave => $nombre): ?>
        <button type="button" data-cat="<?= e($clave) ?>" aria-pressed="<?= $primera ? 'true' : 'false' ?>">
          <span class="ph-c" style="background:<?= e($colores[$clave]) ?>"><?= e($clave) ?></span>
          <span><?= e(preg_replace('/^[IVX]+\. /', '', $nombre)) ?><small data-total="<?= e($clave) ?>"><?= e(Horario::horas($tot['categorias'][$clave])) ?> h</small></span>
        </button>
      <?php $primera = false; endforeach; ?>
      <button type="button" data-cat="" aria-pressed="false"><span class="ph-c" style="background:#fff;border:1px dashed #98a69b">✕</span><span>Borrar<small>Quita la marca</small></span></button>
    </div>

    <div class="ph-rejilla" id="ph-rejilla" aria-label="Horario de lunes a sábado por medias horas">
      <div class="ph-cab">Hora</div>
      <?php foreach (Horario::DIAS as $d): ?><div class="ph-cab"><span class="ph-largo"><?= e($d) ?></span><span class="ph-corto"><?= e(mb_substr($d, 0, 2)) ?></span></div><?php endforeach; ?>
      <?php for ($s = 0; $s < Horario::franjas(); $s++): ?>
        <div class="ph-hora<?= $s % 2 === 0 ? ' en-punto' : '' ?>"><?= e(Horario::hora($s)) ?></div>
        <?php for ($d = 0; $d < count(Horario::DIAS); $d++): $c = $plan['celdas'][$d . '-' . $s] ?? ''; ?>
          <div class="ph-celda" data-k="<?= $d . '-' . $s ?>" aria-label="<?= e(Horario::DIAS[$d] . ' ' . Horario::hora($s) . ' a ' . Horario::hora($s + 1)) ?>" style="<?= $c !== '' ? 'background:' . e($colores[$c]) : '' ?>"><?= e($c) ?></div>
        <?php endfor; ?>
      <?php endfor; ?>
      <div class="ph-pie">Total</div>
      <?php for ($d = 0; $d < count(Horario::DIAS); $d++): ?><div class="ph-pie" data-dia="<?= $d ?>"><?= e(Horario::horas($tot['dias'][$d])) ?></div><?php endfor; ?>
    </div>
    <div class="ph-acciones">
      <button type="button" class="btn btn-mini" id="ph-copiar">Copiar el lunes de martes a viernes</button>
      <button type="button" class="btn btn-mini" id="ph-limpiar">Borrar todo</button>
    </div>
    <div class="ph-totales" aria-live="polite">
      <div><span>Total de horas</span><strong id="ph-total"><?= e(Horario::horas($tot['total'])) ?></strong></div>
    </div>
  </section>

  <section class="tarjeta" style="margin-top:16px">
    <h2>3. Nota (opcional)</h2>
    <textarea name="nota" rows="3" maxlength="500" style="width:100%"><?= e($plan['nota']) ?></textarea>
  </section>

  <div class="ph-acciones" style="margin-top:16px">
    <button class="btn" type="submit" name="accion" value="guardar">Guardar</button>
    <button class="btn btn-primario" type="submit" name="accion" value="pdf" formtarget="_blank">Guardar y descargar el PDF</button>
  </div>
  <?php if ($plan['actualizado_en']): ?><p class="texto-suave">Guardado por última vez: <?= e(date('d/m/Y H:i', strtotime((string) $plan['actualizado_en']))) ?>.</p><?php endif; ?>
</form>

<script>
(function () {
  var colores = <?= json_encode($colores) ?>;
  var celdas = <?= json_encode((object) $plan['celdas']) ?>;
  var actual = 'DOC', pintando = false, valorTrazo = null;
  var rejilla = document.getElementById('ph-rejilla');
  var botones = document.querySelectorAll('.ph-paleta button');
  botones.forEach(function (b) {
    b.addEventListener('click', function () {
      actual = b.getAttribute('data-cat');
      botones.forEach(function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
    });
  });
  function pintar(el, valor) {
    var k = el.getAttribute('data-k');
    if (valor) { celdas[k] = valor; el.textContent = valor; el.style.background = colores[valor]; }
    else { delete celdas[k]; el.textContent = ''; el.style.background = ''; }
  }
  function totales() {
    var cat = {}, dias = [0, 0, 0, 0, 0, 0], total = 0;
    Object.keys(celdas).forEach(function (k) { var v = celdas[k]; cat[v] = (cat[v] || 0) + 0.5; dias[+k.split('-')[0]] += 0.5; total += 0.5; });
    document.querySelectorAll('[data-total]').forEach(function (s) { s.textContent = (cat[s.getAttribute('data-total')] || 0) + ' h'; });
    document.querySelectorAll('[data-dia]').forEach(function (s) { s.textContent = dias[+s.getAttribute('data-dia')]; });
    document.getElementById('ph-total').textContent = total;
  }
  function celdaEn(x, y) { var el = document.elementFromPoint(x, y); return el && el.classList.contains('ph-celda') ? el : null; }
  rejilla.addEventListener('pointerdown', function (e) {
    var el = e.target.closest('.ph-celda'); if (!el) return;
    e.preventDefault();
    if (el.hasPointerCapture && el.hasPointerCapture(e.pointerId)) el.releasePointerCapture(e.pointerId);   // con el dedo, el arrastre debe llegar a las demás celdas
    pintando = true;
    // Tocar una media hora que ya tiene esa actividad la quita; si no, la marca. Arrastrar sigue igual.
    valorTrazo = (actual && celdas[el.getAttribute('data-k')] === actual) ? '' : actual;
    pintar(el, valorTrazo); totales();
  });
  rejilla.addEventListener('pointermove', function (e) {
    if (!pintando) return;
    var el = celdaEn(e.clientX, e.clientY); if (el) { pintar(el, valorTrazo); totales(); }
  });
  ['pointerup', 'pointercancel'].forEach(function (t) { document.addEventListener(t, function () { pintando = false; }); });
  document.getElementById('ph-copiar').addEventListener('click', function () {
    document.querySelectorAll('.ph-celda').forEach(function (el) {
      var p = el.getAttribute('data-k').split('-');
      if (+p[0] >= 1 && +p[0] <= 4) pintar(el, celdas['0-' + p[1]] || '');
    });
    totales();
  });
  document.getElementById('ph-limpiar').addEventListener('click', function () {
    if (!confirm('¿Borrar todas las marcas del horario?')) return;
    document.querySelectorAll('.ph-celda').forEach(function (el) { pintar(el, ''); });
    totales();
  });
  document.getElementById('ph-forma').addEventListener('submit', function () {
    document.getElementById('ph-celdas').value = JSON.stringify(celdas);
  });
})();
</script>

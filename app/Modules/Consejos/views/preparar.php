<?php
/** @var array $r @var array $casos @var bool $terminada */
use App\Core\Auth;
include __DIR__ . '/_estilos.php';
$tipos = ['profesor' => 'Caso de profesor', 'alumno' => 'Caso de alumno', 'general' => 'Asunto general'];
?>
<style>
.prep-barra{display:flex;gap:8px;flex-wrap:wrap;align-items:center;position:sticky;top:0;z-index:5;background:var(--blanco,#fff);padding:8px 0;border-bottom:1px solid var(--gris-100)}
.prep-caso{scroll-margin-top:70px}
.prep-caso h2{margin:0;font-size:1.15em;color:var(--verde-900)}
.prep-cab{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center;margin-bottom:6px}
.prep-sol{border:1px solid var(--gris-100);border-radius:var(--radio);padding:8px 12px;background:var(--gris-050,#fafafa);max-height:9em;overflow:auto;margin-bottom:8px}
.prep-sol.abierta{max-height:none}
.prep-opcion{margin:8px 0}
.prep-opcion label{font-weight:700;display:flex;justify-content:space-between;gap:8px;align-items:center}
.prep-opcion textarea{width:100%;min-height:5.5em;font:inherit;line-height:1.45}
.prep-est{font-size:13px;color:var(--gris-600)}
.prep-est.sucio{color:#b45309;font-weight:700}
.prep-lista{display:flex;gap:6px;flex-wrap:wrap}
.prep-lista a{padding:2px 8px;border-radius:999px;border:1px solid var(--gris-100);text-decoration:none;font-weight:700;font-size:13px}
.prep-lista a.listo{background:var(--verde-050);border-color:var(--verde-700);color:var(--verde-900)}
</style>
<div class="cns-pila">
  <section class="tarjeta">
    <p class="cns-sub" style="margin:0"><a href="<?= e(url('consejos/reunion/' . $r['id'])) ?>">← <?= e($r['etiqueta']) ?></a></p>
    <h1 style="margin:4px 0">Preparar las respuestas del Consejo Académico</h1>
    <p class="cns-sub">Para los casos que requieren una redacción particular, escribe aquí con calma cómo quedaría el acuerdo <strong>si se avala</strong>, <strong>si se avala con condición</strong> y <strong>si no se avala</strong>. Los casos que dejes en blanco usan la redacción habitual. Durante la sesión solo eliges la opción: el cuadro del acuerdo se llena con tu redacción y ahí mismo la editas en pleno y la guardas como respuesta definitiva del Consejo (esa edición no cambia lo que preparaste aquí).</p>
    <?php if ($terminada): ?><p class="flash flash-alerta">La sesión del Consejo Académico ya terminó: lo que escribas aquí ya no cambia los acuerdos definitivos.</p><?php endif; ?>
  </section>

  <div class="prep-barra">
    <strong id="prep-resumen"></strong>
    <label class="cns-ayuda" style="margin:0"><input type="checkbox" id="solo-prep"> Ver solo los que tienen redacción preparada</label>
    <span class="prep-est" id="prep-estado" role="status"></span>
    <button type="button" class="btn btn-primario btn-mini" id="prep-guardar-todo">💾 Guardar todo</button>
  </div>
  <nav class="tarjeta prep-lista" aria-label="Casos" id="prep-nav">
    <?php foreach ($casos as $c): ?><a href="#c<?= (int) $c['id'] ?>" data-id="<?= (int) $c['id'] ?>"><?= e($c['clave']) ?></a><?php endforeach; ?>
  </nav>

  <?php if (!$casos): ?><section class="tarjeta"><p class="cns-sub">Esta reunión aún no tiene casos del Consejo Académico.</p></section><?php endif; ?>
  <?php foreach ($casos as $c): ?>
  <section class="tarjeta prep-caso" id="c<?= (int) $c['id'] ?>" data-id="<?= (int) $c['id'] ?>">
    <div class="prep-cab">
      <h2><?= e($c['clave']) ?> · <?= e($tipos[$c['grupo']] ?? '') ?></h2>
      <span class="prep-est" data-est></span>
      <button type="button" class="btn btn-mini" data-guardar>Guardar</button>
      <button type="button" class="btn btn-mini" data-ver>Ver el caso completo</button>
    </div>
    <div class="prep-sol cns-doc" data-sol><?= $c['solicitud'] ?></div>
    <?php if ($c['antecedentes']): ?><div class="prep-sol cns-doc" data-ant hidden><?= $c['antecedentes'] ?></div><?php endif; ?>
    <?php foreach (['avala' => 'Si se avala', 'condiciona' => 'Si se avala con condición / se turna', 'no_avala' => 'Si no se avala'] as $k => $t): ?>
    <div class="prep-opcion">
      <label for="p<?= (int) $c['id'] . $k ?>"><span><?= e($t) ?></span><button type="button" class="btn btn-mini" data-proponer="<?= e($k) ?>">Proponer la redacción habitual</button></label>
      <textarea id="p<?= (int) $c['id'] . $k ?>" data-campo="<?= e($k) ?>" placeholder="En blanco: se usa la redacción habitual."><?= e($c['prep'][$k]) ?></textarea>
    </div>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>
</div>

<script>
(() => {
  const DATOS = <?= json_encode(array_map(static fn($c) => ['id' => $c['id'], 'solicitud' => $c['solicitud']], $casos), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const CSRF = '<?= e(Auth::csrfToken()) ?>', URL = id => '<?= e(url('consejos/asunto')) ?>/' + id + '/redacciones';
<?php include __DIR__ . '/_frases_js.php'; ?>
  const HAB = {
    avala: a => 'El H. Consejo Académico otorga el aval ' + tramoAval(a) + (materia(a) ? '.' : ''),
    no_avala: a => 'El H. Consejo Académico no otorga el aval ' + tramoAval(a) + ' en virtud de que ',
    condiciona: () => 'El H. Consejo Académico solicita que '
  };
  const secciones = [...document.querySelectorAll('.prep-caso')];
  const estado = document.getElementById('prep-estado');
  const campos = s => [...s.querySelectorAll('textarea')];
  const valores = s => Object.fromEntries(campos(s).map(t => [t.dataset.campo, t.value.trim()]));
  const base = new Map();   // lo último guardado de cada caso
  secciones.forEach(s => base.set(s.dataset.id, JSON.stringify(valores(s))));
  const sucio = s => JSON.stringify(valores(s)) !== base.get(s.dataset.id);
  const preparado = s => Object.values(valores(s)).some(v => v !== '');

  function resumen() {
    const n = secciones.filter(preparado).length;
    document.getElementById('prep-resumen').textContent = n + ' de ' + secciones.length + ' casos con redacción preparada';
    secciones.forEach(s => {
      const a = document.querySelector('#prep-nav a[data-id="' + s.dataset.id + '"]');
      if (a) a.classList.toggle('listo', preparado(s));
      const e = s.querySelector('[data-est]');
      e.className = 'prep-est' + (sucio(s) ? ' sucio' : ''); if (sucio(s)) e.textContent = 'Cambios sin guardar';
    });
  }
  function guardar(s) {
    if (!sucio(s)) return Promise.resolve(true);
    const f = new FormData(); f.append('_csrf', CSRF);
    Object.entries(valores(s)).forEach(([k, v]) => f.append(k, v));
    const e = s.querySelector('[data-est]'); e.textContent = 'Guardando…';
    return fetch(URL(s.dataset.id), {method: 'POST', body: f, headers: {'Accept': 'application/json'}})
      .then(r => r.json().then(d => ({ok: r.ok && d.ok, d})))
      .then(({ok, d}) => { if (ok) { base.set(s.dataset.id, JSON.stringify(valores(s))); resumen(); e.className = 'prep-est'; e.textContent = 'Guardado ✓ ' + d.hora; } else { e.textContent = '⚠️ ' + (d.error || 'No se pudo guardar'); } return ok; })
      .catch(() => { e.textContent = '⚠️ Sin conexión: no se guardó'; return false; });
  }
  secciones.forEach(s => {
    const a = DATOS.find(x => String(x.id) === s.dataset.id);
    campos(s).forEach(t => { t.addEventListener('input', resumen); t.addEventListener('blur', () => guardar(s)); });
    s.querySelector('[data-guardar]').addEventListener('click', () => guardar(s));
    s.querySelectorAll('[data-proponer]').forEach(b => b.addEventListener('click', () => {
      const t = s.querySelector('[data-campo="' + b.dataset.proponer + '"]');
      if (t.value.trim() !== '' && !confirm('Este cuadro ya tiene texto. ¿Reemplazarlo por la redacción habitual?')) return;
      t.value = HAB[b.dataset.proponer](a); t.focus(); t.setSelectionRange(t.value.length, t.value.length); resumen();
    }));
    s.querySelector('[data-ver]').addEventListener('click', e => {
      const abierta = s.querySelector('[data-sol]').classList.toggle('abierta');
      const an = s.querySelector('[data-ant]'); if (an) { an.hidden = !abierta; an.classList.toggle('abierta', abierta); }
      e.target.textContent = abierta ? 'Ocultar el resto del caso' : 'Ver el caso completo';
    });
  });
  document.getElementById('prep-guardar-todo').addEventListener('click', async () => {
    estado.textContent = 'Guardando…'; let ok = true;
    for (const s of secciones) ok = (await guardar(s)) && ok;
    estado.textContent = ok ? 'Todo guardado ✓' : '⚠️ Algunos casos no se guardaron';
  });
  document.getElementById('solo-prep').addEventListener('change', e => secciones.forEach(s => { s.hidden = e.target.checked && !preparado(s); }));
  window.addEventListener('beforeunload', e => { if (secciones.some(sucio)) { e.preventDefault(); e.returnValue = ''; } });
  resumen();
})();
</script>

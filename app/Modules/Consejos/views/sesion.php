<?php
/** @var array $r @var string $consejo @var array $asuntos */
use App\Core\Auth;
include __DIR__ . '/_estilos.php';
$gob = $consejo === 'gobierno';
$terminada = !empty($r[$consejo . '_fin']);
$nombre = $gob ? 'Consejo de Gobierno' : 'Consejo Académico';
$desde = 'sesion:' . $consejo;
?>
<style>
.cns-ses{display:grid;grid-template-columns:230px 1fr;gap:16px;align-items:start}
.cns-lado{position:sticky;top:12px;max-height:calc(100vh - 24px);overflow:auto;padding:10px}
.cns-lado h3{margin:10px 0 4px;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--gris-600)}
.cns-lado button{display:flex;gap:8px;align-items:center;width:100%;text-align:left;border:0;background:none;padding:6px 8px;border-radius:6px;cursor:pointer;font:inherit;font-weight:700}
.cns-lado button.act{background:var(--verde-050);color:var(--verde-900)}
.cns-lado .cns-nuevos{margin-top:10px;border-top:1px solid var(--gris-100);padding-top:8px;font-size:12px;color:var(--gris-600)}
.cns-lado .cns-nuevos summary{cursor:pointer}
.cns-lado .cns-nuevos div{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.cns-pt{width:10px;height:10px;border-radius:50%;background:#cbd5e1;flex:none}
.cns-pt.si{background:#16a34a}.cns-pt.no{background:#dc2626}
.cns-caso{display:flex;flex-direction:column;gap:14px}
.cns-caso-cab{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center}
.cns-caso h2{margin:0;font-size:1.4em;color:var(--verde-900)}
.cns-cols{display:grid;grid-template-columns:1fr;gap:14px}
.cns-col{display:flex;flex-direction:column;gap:12px;min-width:0}
@media (min-width:1200px){.cns-ses:not(.proy) .cns-cols{grid-template-columns:1.2fr 1fr}}
.cns-caja{border:1px solid var(--gris-100);border-radius:var(--radio);padding:12px 16px;background:#fff;position:relative}
.cns-sec{display:flex;flex-direction:column;gap:3px;min-width:0}
.cns-zoom{align-self:flex-end;display:flex;gap:3px;flex:none}
.cns-zb{border:1px solid var(--gris-100);background:#fff;color:var(--verde-900);border-radius:6px;min-width:28px;height:26px;padding:0 6px;font:inherit;font-size:15px !important;font-weight:800;line-height:1;cursor:pointer}
.cns-zb:hover{background:var(--verde-050)}
.cns-ses.una .cns-cols{grid-template-columns:1fr !important}
.cns-zb.act{background:var(--verde-700);color:#fff}
.cns-zb.sep{margin-right:.5em}
.cns-zb[hidden]{display:none}
.cns-caja.edit{border-color:var(--verde-700);box-shadow:0 0 0 2px var(--verde-050)}
.cns-doc[contenteditable="true"]{outline:none;min-height:2.5em;cursor:text}
.cns-caja>h3{margin:0 0 6px;font-size:.8em;text-transform:uppercase;letter-spacing:.05em;color:var(--gris-600)}
.cns-decide{display:flex;flex-wrap:wrap;gap:8px}
.cns-decide label{display:flex;gap:8px;align-items:center;border:2px solid var(--gris-100);border-radius:var(--radio);padding:10px 16px;cursor:pointer;font-weight:700;margin:0;font-size:1em}
.cns-decide label:has(input:checked){border-color:var(--verde-700);background:var(--verde-050)}
.cns-decide label.neg:has(input:checked){border-color:#dc2626;background:#fdecec}
.cns-caso textarea{width:100%;min-height:150px;font:inherit;line-height:1.5}
.cns-frases{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.cns-nav{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between}
.cns-nav .cns-bot{display:flex;gap:8px;align-items:center}
.cns-estado-guardado{font-size:13px;color:var(--gris-600)}
.cns-estado-guardado.sucio{color:#b45309;font-weight:700}
.cns-solo-proy{display:none}
@media (max-width:860px){.cns-ses{grid-template-columns:1fr}.cns-lado{position:static;max-height:none}}

/* Modo proyección: la pantalla arranca directamente con el caso, ocupa todo el alto, es horizontal (dos columnas) y el tamaño del
   texto se ajusta a la pantalla (--fs lo calcula el script para que el caso quepa sin desplazarse). */
.cns-ses.proy{position:fixed;inset:0;z-index:9999;display:flex;flex-direction:column;gap:1vh;padding:1.4vh 1.6vw;background:#fff;overflow:hidden;font-size:var(--fs,18px);line-height:1.35}
.cns-ses.proy .cns-lado,.cns-ses.proy .cns-solo-gestion{display:none}
.cns-ses.proy .cns-solo-proy{display:inline-flex}
.cns-ses.proy .cns-main{display:flex;flex-direction:column;flex:1;min-height:0;gap:1vh}
.cns-ses.proy #caso{flex:1;min-height:0;gap:1vh;border:0;box-shadow:none;padding:0;background:transparent}
.cns-ses.proy .cns-caso h2{font-size:1.3em}
.cns-ses.proy .cns-cols{flex:1;min-height:0;grid-template-columns:1fr 1.05fr;gap:1.4vw}
.cns-ses.proy .cns-col{min-height:0;overflow:auto}
.cns-ses.proy .cns-sec.crece{flex:1 0 auto}
.cns-ses.proy .cns-sec.crece>.cns-caja{flex:1;display:flex;flex-direction:column}
.cns-ses.proy .cns-zb{min-width:1.6em;height:1.6em;font-size:max(12px,.75em) !important}
.cns-ses.proy .cns-caja{padding:.6em .9em}
.cns-ses.proy .cns-caja.sin-titulo>h3{display:none}
.cns-ses.proy .cns-caja>h3{font-size:.62em}
.cns-ses.proy .cns-doc,.cns-ses.proy .cns-doc p,.cns-ses.proy .cns-doc li,.cns-ses.proy .cns-doc td,.cns-ses.proy .cns-doc th{font-size:1em}
.cns-ses.proy .cns-doc table{font-size:.92em}
.cns-ses.proy textarea{flex:1;min-height:5em;font-size:1em;resize:none}
.cns-ses.proy #nota{flex:none;height:2.6em}
.cns-ses.proy .cns-caja.ref{flex:none}
.cns-ses.proy .cns-decide label{padding:.45em .9em;font-size:1em}
.cns-ses.proy .cns-nav{flex:none}
.cns-oficio{position:fixed;inset:0;z-index:400;background:#2b2b2b;display:flex;flex-direction:column}
.cns-oficio[hidden]{display:none}
.cns-oficio-bar{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 12px;background:#fff;flex-wrap:wrap}
.cns-oficio-bar .btn{min-height:0 !important}
.cns-oficio iframe{flex:1;border:0;background:#fff;width:100%}
.cns-ses.proy.una .cns-cols{display:flex;flex-direction:column;overflow:auto;gap:1vh}
.cns-ses.proy.una .cns-col{overflow:visible;flex:none;min-height:auto}
.cns-ses.proy.una .cns-sec.crece{flex:none}
.cns-ses.proy.una textarea{min-height:8em}
.cns-ses.proy .cns-nav .btn{min-height:0 !important;min-width:0 !important;padding:.3em .8em;font-size:max(11px,.7em);line-height:1.2}
.cns-ses.proy .cns-nav .cns-bot{gap:.5em}
.cns-ses.proy #nota{min-height:0 !important}
.cns-ses.proy .cns-decide{gap:.5em}
.cns-ses.proy .cns-decide label{padding:.3em .8em}
.cns-ses.proy .cns-etq{font-size:.7em}
</style>
<div class="cns-pila">
  <section class="tarjeta cns-solo-gestion" id="cab-gestion">
    <div class="cns-cab">
      <div>
        <p class="cns-sub" style="margin:0"><a href="<?= e(url('consejos/reunion/' . $r['id'])) ?>">← <?= e($r['etiqueta']) ?></a></p>
        <h1>Sesión del <?= e($nombre) ?></h1>
        <p class="cns-sub"><?= $gob ? 'Son los mismos casos que vio el Consejo Académico (se crearon al preparar la reunión): se proyecta cada uno con su acuerdo y se redacta el del Consejo de Gobierno.' : 'Se proyecta cada caso y se redacta el acuerdo del Consejo Académico.' ?> Al elegir la decisión el acuerdo se redacta solo; edítalo y pulsa <strong>Guardar</strong>; con <strong>✎ Editar</strong> también se corrige ahí mismo la redacción del caso (o <strong>Deshacer</strong> para volver a lo guardado).</p>
      </div>
      <div class="cns-acciones">
        <button class="btn btn-primario" type="button" id="btn-proy">🖥️ Modo proyección</button>
        <?php if (!$gob && !$terminada): ?><a class="btn" href="<?= e(url('consejos/reunion/' . $r['id'] . '/preparar')) ?>">✎ Preparar respuestas</a><?php endif; ?>
        <a class="btn" href="<?= e(url('consejos/reunion/' . $r['id'] . '/acta/' . $consejo)) ?>">Acta en Word</a>
      </div>
    </div>
    <?php if ($terminada): ?>
      <p class="flash flash-alerta" style="margin:10px 0 0">La sesión terminó el <?= e(date('d/m/Y \a \l\a\s H:i', strtotime((string) $r[$consejo . '_fin']))) ?> h. Para corregir un acuerdo, reábrela desde el panel de la reunión.</p>
    <?php endif; ?>
  </section>

  <?php if (!$asuntos): ?>
    <section class="tarjeta"><p class="cns-sub">Esta reunión aún no tiene casos. Se crean al preparar la reunión: <a href="<?= e(url('consejos/reunion/' . $r['id'])) ?>">vuelve a la reunión y agrégalos</a>.</p></section>
  <?php else: ?>
  <div class="cns-ses" id="ses">
    <nav class="tarjeta cns-lado" id="lado" aria-label="Casos"></nav>
    <div class="cns-main">
      <section class="tarjeta cns-caso" id="caso" aria-live="polite"></section>
      <div class="cns-nav" id="nav">
        <button class="btn" type="button" id="ant">← Anterior</button>
        <span class="cns-estado-guardado" id="estado" role="status"></span>
        <span class="cns-estado-guardado" id="pend" role="status" title="Los acuerdos se guardan primero en este equipo y se envían solos al servidor; si se cae el internet se reintenta hasta que regrese."></span>
        <span class="cns-bot">
          <button class="btn" type="button" id="ver-oficio" aria-label="Mostrar el oficio original de la solicitud" hidden>📄 Oficio</button>
          <button class="btn" type="button" id="una-col" aria-label="Mostrar todo en una columna (útil con tablas anchas)" aria-pressed="false">▤ 1 columna</button>
          <button class="btn cns-solo-gestion" type="button" id="respaldo" aria-label="Descargar un archivo de texto con todos los acuerdos de esta sesión" title="Descarga un respaldo en texto de todos los acuerdos">⬇ Respaldo</button>
          <button class="btn" type="button" id="deshacer" aria-label="Deshacer: vuelve a lo último que se guardó en este caso">↶ Deshacer</button>
          <button class="btn btn-primario" type="button" id="guardar" aria-label="Guardar (Ctrl+S)">💾 Guardar</button>
          <button class="btn btn-mini cns-solo-proy" type="button" id="btn-salir-proy">Salir</button>
        </span>
        <button class="btn btn-primario" type="button" id="sig">Siguiente →</button>
      </div>
      <div class="cns-oficio" id="oficio-vista" hidden role="dialog" aria-label="Oficio original de la solicitud">
        <div class="cns-oficio-bar">
          <strong id="of-titulo">Oficio original y anexos</strong>
          <span class="cns-bot" id="of-lista"></span><button class="btn btn-primario btn-mini" type="button" id="of-cerrar">Cerrar</button>
        </div>
        <iframe id="of-marco" title="Oficio original de la solicitud"></iframe>
      </div>
      <?php if (!$terminada): ?>
      <form method="post" action="<?= e(url('consejos/reunion/' . $r['id'] . '/sesion/' . $consejo . '/terminar')) ?>" class="tarjeta cns-solo-gestion cns-acciones" style="margin-top:14px">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <strong>Al concluir:</strong>
        <label class="cns-ayuda" style="margin:0">Fecha de terminación <input type="date" name="fecha" value="<?= e((string) ($r[$consejo . '_fecha'] ?: date('Y-m-d'))) ?>"></label>
        <label class="cns-ayuda" style="margin:0">Hora <input type="time" name="hora" value="<?= e(date('H:i')) ?>" required></label>
        <button class="btn btn-primario" type="submit">Terminar la sesión</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
(() => {
  const DATOS = <?= json_encode($asuntos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  if (!DATOS.length) return;
  const GOB = <?= $gob ? 'true' : 'false' ?>, BLOQUEADA = <?= $terminada ? 'true' : 'false' ?>;
  const REUNION = <?= (int) $r['id'] ?>, DESDE = '<?= e($desde) ?>';
  const URL_GUARDAR = id => '<?= e(url('consejos/asunto')) ?>/' + id + '/acuerdo';
  const URL_NUEVO = g => '<?= e(url('consejos/reunion/' . $r['id'] . '/asunto/nuevo')) ?>?grupo=' + g + '&desde=' + encodeURIComponent(DESDE);
  const URL_EDITAR = id => '<?= e(url('consejos/asunto')) ?>/' + id + '/editar?desde=' + encodeURIComponent(DESDE);
  const CSRF = '<?= e(Auth::csrfToken()) ?>';
  const GRUPOS = {profesor: 'Casos de profesores', alumno: 'Casos de alumnos', general: 'Asuntos generales'};
  const TIPOS = {profesor: 'Caso de profesor', alumno: 'Caso de alumno', general: 'Asunto general'};

  /* ---- Cómo se redactan los acuerdos. La fórmula del Consejo Académico (actas de 2026) es «El H. Consejo Académico otorga el aval a / para …» y se repite
     parte de lo que dice el caso, sin el «<Persona>, <cargo>, solicita» del principio: materia(a) toma lo que se solicita (hasta el fin de esa oración).
     Consejo de Gobierno: «Se aprueba el Acuerdo del H. Consejo Académico.» (+ lo que se precise) / «No se aprueba el aval del H. Consejo Académico en virtud de que …» */
<?php include __DIR__ . '/_frases_js.php'; ?>
<?php include __DIR__ . '/_pegado_js.php'; ?>
  const FRASES = GOB
    ? {aprueba: () => 'Se aprueba el acuerdo del H. Consejo Académico.', no_aprueba: () => 'No se aprueba el aval del H. Consejo Académico en virtud de que '}
    : {avala: a => 'El H. Consejo Académico otorga el aval ' + tramoAval(a) + (materia(a) ? '.' : ''),
       no_avala: a => 'El H. Consejo Académico no otorga el aval ' + tramoAval(a) + ' en virtud de que ',
       condiciona: () => 'El H. Consejo Académico solicita que '};
  // Si para este caso se dejó una redacción preparada para la decisión (Consejo Académico), esa es la que aparece al elegirla; si no, la fórmula habitual.
  const preparada = (a, dec) => (!GOB && a.prep && a.prep[dec]) ? a.prep[dec] : '';
  const frase = (a, dec) => preparada(a, dec) || (FRASES[dec] ? FRASES[dec](a) : '');
  /* Al elegir la decisión el acuerdo cambia a la frase que le corresponde. Lo que se haya escrito para la decisión anterior no se pierde:
     se recuerda por decisión, así que al volver a elegirla reaparece tal como estaba (y «Deshacer» regresa a lo último guardado). */
  function cambiarFrase(a, dec) {
    a._mem = a._mem || {};
    const previa = a[CD] || 'pendiente', actual = (a[CA] || '');
    if (actual.trim() !== '' && actual.trim() !== frase(a, previa).trim()) a._mem[previa] = actual;
    return a._mem[dec] !== undefined ? a._mem[dec] : frase(a, dec);
  }
  const OPCIONES = GOB
    ? [['aprueba', 'Se aprueba', ''], ['no_aprueba', 'No se aprueba', 'neg']]
    : [['avala', 'Se avala', ''], ['condiciona', 'Con condición / se turna', ''], ['no_avala', 'No se avala', 'neg']];
  const RAPIDAS = GOB
    ? [['Se da por enterado el H. Consejo de Gobierno.', null], ['No es competencia del H. Consejo de Gobierno ', null]]
    : [['Se da por enterado el H. Consejo Académico.', null],
       ['El H. Consejo Académico solicita que se revisen ', 'condiciona'],
       ['El H. Consejo Académico solicita que el aval a la integración de las comisiones revisoras se realice en el momento que se autoricen los exámenes a los alumnos.', 'condiciona'],
       ['El H. Consejo Académico solicita se envíe el caso a la Comisión de Responsabilidades y Sanciones de la Universidad para su resolución, y se informe la determinación a este H. Consejo.', 'condiciona'],
       ['El H. Consejo Académico resuelve que, con base en ', 'no_avala']];
  const CD = GOB ? 'aprob' : 'aval', CA = GOB ? 'acuerdoGobierno' : 'acuerdoAcademico';

  const lado = document.getElementById('lado'), caso = document.getElementById('caso'), estado = document.getElementById('estado');
  const bGuardar = document.getElementById('guardar'), bDeshacer = document.getElementById('deshacer'), ses = document.getElementById('ses');
  let i = 0, guardando = false;
  // Tamaño del texto de cada sección (− / +) y «todo en una columna»: se recuerdan en este navegador.
  const PREF = 'trazafi_consejos_sesion';
  let Z = {sol: 1, ant: 1, acad: 1, gob: 1}, UNA = false;
  try { const g = JSON.parse(localStorage.getItem(PREF) || '{}'); if (g.Z) Z = Object.assign(Z, g.Z); UNA = !!g.UNA; } catch (_) { /* sin almacenamiento: se usan los valores por omisión */ }
  const guardarPref = () => { try { localStorage.setItem(PREF, JSON.stringify({Z, UNA})); } catch (_) { /* opcional */ } };
  function conZoom(clave, caja, extra = '', antes = []) {
    if (Z[clave] !== 1) caja.style.fontSize = Z[clave] + 'em';
    const w = h('div', {class: 'cns-zoom'}, ...antes);
    [['−', 1 / 1.15, 'Reducir el texto de esta sección'], ['+', 1.15, 'Ampliar el texto de esta sección']].forEach(([t, f, lab]) => {
      const b = h('button', {type: 'button', class: 'cns-zb', 'aria-label': lab}, t);
      b.addEventListener('click', () => { Z[clave] = Math.max(0.6, Math.min(3.5, +(Z[clave] * f).toFixed(3))); caja.style.fontSize = Z[clave] === 1 ? '' : Z[clave] + 'em'; guardarPref(); });
      w.append(b);
    });
    return h('div', {class: 'cns-sec ' + extra}, w, caja);   // la franja de − / + queda arriba a la derecha, fuera de la caja de texto
  }
  /* Cola local: «Guardar» asienta primero el acuerdo en este equipo (localStorage) y lo envía al servidor en segundo plano. Si el internet falla, la cola se
     conserva (incluso si se recarga o se cierra la ventana), se reintenta sola y no impide pasar a otro caso. Un cambio nuevo del mismo caso reemplaza al pendiente. */
  const COLA_K = 'trazafi_consejos_cola_' + REUNION + (GOB ? '_g' : '_a');
  let cola = {};
  try { cola = JSON.parse(localStorage.getItem(COLA_K) || '{}') || {}; } catch (_) { cola = {}; }
  const guardarCola = () => { try { localStorage.setItem(COLA_K, JSON.stringify(cola)); } catch (_) { /* sin almacenamiento: queda solo en memoria */ } };
  const nPend = () => Object.keys(cola).length;
  const base = a => ({d: a[CD], a: a[CA] || '', n: a.nota || '', s: a.solicitud, an: a.antecedentes || ''});
  const textoCambio = a => a.solicitud !== a._b.s || (a.antecedentes || '') !== a._b.an;   // ¿se editó la redacción del caso?
  DATOS.forEach(a => {
    const q = cola[a.id];   // lo guardado en este equipo y aún no enviado prevalece sobre lo que trae el servidor
    if (q) { a[CD] = q.d; a[CA] = q.a; if (GOB) a.nota = q.n; if (q.s !== undefined) { a.solicitud = limpiarPegado(q.s); a.antecedentes = limpiarPegado(q.an || ''); } }
    a._b = base(a);
  });
  const sucio = a => a[CD] !== a._b.d || (a[CA] || '') !== a._b.a || (GOB && (a.nota || '') !== a._b.n) || textoCambio(a);
  const h = (tag, attrs = {}, ...hijos) => { const e = document.createElement(tag); Object.entries(attrs).forEach(([k, v]) => k === 'class' ? e.className = v : e.setAttribute(k, v)); hijos.forEach(x => e.append(x)); return e; };

  const pend = document.getElementById('pend');
  let sinRed = false, errorServidor = '', ultimaHora = '', enviando = false, temporizador = null;
  function pintarPend() {
    const n = nPend();
    pend.style.color = n ? '#b45309' : '';
    pend.style.fontWeight = n ? '700' : '';
    if (!n) { pend.textContent = '☁ Todo en el servidor' + (ultimaHora ? ' · ' + ultimaHora : ''); return; }
    pend.textContent = '⏳ ' + n + (n === 1 ? ' caso' : ' casos') + ' por enviar' + (errorServidor ? ' — ' + errorServidor : (sinRed || navigator.onLine === false ? ' — sin conexión, se reintenta solo' : ' — enviando…'));
  }
  async function enviar() {
    if (enviando) return;
    enviando = true; clearTimeout(temporizador); let fallo = false;
    for (const id of Object.keys(cola)) {
      const q = cola[id]; if (!q) continue;
      const f = new FormData();
      f.append('_csrf', CSRF); f.append('consejo', GOB ? 'gobierno' : 'academico'); f.append('decision', q.d); f.append('acuerdo', q.a || ''); if (GOB) f.append('nota', q.n || '');
      if (q.s !== undefined) { f.append('solicitud_html', q.s); f.append('antecedentes_html', q.an || ''); }   // solo viaja si se editó la redacción del caso
      try {
        const r = await fetch(URL_GUARDAR(id), {method: 'POST', body: f, headers: {'Accept': 'application/json'}});
        let d = {}; try { d = await r.json(); } catch (_) { /* respuesta que no es JSON: se trata como rechazo */ }
        if (r.ok && d.ok) { if (cola[id] && cola[id].t === q.t) { delete cola[id]; guardarCola(); } ultimaHora = d.hora || ultimaHora; sinRed = false; errorServidor = ''; }
        else { fallo = true; sinRed = false; errorServidor = d.error || ('el servidor no aceptó el cambio (' + r.status + '); revisa que tu sesión siga abierta'); }
      } catch (_) { fallo = true; sinRed = true; errorServidor = ''; break; }   // sin red: se detiene y se reintenta
    }
    enviando = false; pintarPend();
    if (nPend()) temporizador = setTimeout(enviar, fallo ? 6000 : 400);
    else if (!estado.textContent || estado.textContent.startsWith('Guardado')) estado.textContent = 'Guardado ✓ ' + (ultimaHora || '');
  }
  window.addEventListener('online', () => { sinRed = false; enviar(); });

  function refrescar(mensaje) {
    pintarPend();
    const a = DATOS[i], s = sucio(a);
    bGuardar.disabled = BLOQUEADA || !s || guardando; bDeshacer.disabled = BLOQUEADA || !s || guardando;
    estado.className = 'cns-estado-guardado' + (s ? ' sucio' : '');
    if (mensaje !== undefined) estado.textContent = mensaje; else if (s) estado.textContent = 'Cambios sin guardar';
    else if (!estado.textContent.startsWith('Guardado')) estado.textContent = '';
  }

  function pintarLado() {
    lado.innerHTML = ''; let g = '';
    DATOS.forEach((a, k) => {
      if (a.grupo !== g) { g = a.grupo; lado.append(h('h3', {}, GRUPOS[g])); }
      const dec = a[CD], b = h('button', {type: 'button', class: k === i ? 'act' : ''}, h('span', {class: 'cns-pt ' + (dec === 'avala' || dec === 'aprueba' ? 'si' : (dec === 'no_avala' || dec === 'no_aprueba' ? 'no' : ''))}), a.clave + (a.origen === 'gobierno' ? ' · nuevo' : ''));
      b.addEventListener('click', () => ir(k)); lado.append(b);
    });
    if (!BLOQUEADA) {
      // Los casos se crean al preparar la reunión; agregar uno durante la sesión es la excepción, por eso va recogido.
      const nu = h('details', {class: 'cns-nuevos'}, h('summary', {}, 'Caso excepcional…')), en = h('div');
      [['profesor', '+ Profesor'], ['alumno', '+ Alumno'], ['general', '+ General']].forEach(([g2, t]) => en.append(h('a', {class: 'btn btn-mini', href: URL_NUEVO(g2)}, t)));
      nu.append(en); lado.append(nu);
    }
  }

  /* Editar la redacción del caso en la misma pantalla (también proyectando): «✎ Editar» vuelve editable el recuadro; lo escrito se guarda con el
     mismo botón Guardar (o al cambiar de caso) y «Deshacer» regresa a lo último guardado. Devuelve los botones que van en la franja de − / +. */
  function editable(a, campo, doc, caja) {
    if (BLOQUEADA) return [];
    const esSol = campo === 'solicitud', clave = esSol ? 's' : 'an';
    const tomar = () => { const v = limpiarPegado(doc.innerHTML); a[campo] = v === limpiarPegado(a._b[clave]) ? a._b[clave] : v; refrescar(); };
    const boton = (t, titulo, fn) => { const b = h('button', {type: 'button', class: 'cns-zb', title: titulo, 'aria-label': titulo}, t); b.addEventListener('mousedown', e => e.preventDefault()); b.addEventListener('click', fn); b.hidden = true; return b; };
    const orden = c => () => { doc.focus(); document.execCommand(c); tomar(); };
    const fila = quitar => () => {
      let n = getSelection().anchorNode; if (n && n.nodeType !== 1) n = n.parentNode;
      const tr = n && doc.contains(n) ? n.closest('tr') : null;
      if (!tr) { refrescar('Haz clic dentro de una fila de la tabla.'); return; }
      if (quitar) { const t = tr.closest('table'); if (t.rows.length > 1) tr.remove(); else t.remove(); }
      else { const c = tr.cloneNode(true); c.querySelectorAll('td,th').forEach(x => { x.innerHTML = '<br>'; x.removeAttribute('rowspan'); }); tr.after(c); }
      tomar();
    };
    const herr = [boton('N', 'Negrita (Ctrl+B)', orden('bold')), boton('C', 'Cursiva (Ctrl+I)', orden('italic'))];
    if (!esSol) herr.push(boton('•', 'Lista con viñetas', orden('insertUnorderedList')), boton('+ fila', 'Agregar una fila debajo de donde estás', fila(false)), boton('− fila', 'Quitar la fila donde estás', fila(true)));
    const b = h('button', {type: 'button', class: 'cns-zb sep', 'data-campo': campo, 'aria-pressed': 'false', title: esSol ? 'Editar la redacción de la solicitud' : 'Editar los documentos y antecedentes'}, '✎ Editar');
    const poner = on => {
      if (on) doc.setAttribute('contenteditable', 'true'); else doc.removeAttribute('contenteditable');
      caja.classList.toggle('edit', on); b.classList.toggle('act', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.textContent = on ? '✓ Listo' : '✎ Editar';
      herr.forEach(x => { x.hidden = !on; });
      if (on) doc.focus(); else { doc.blur(); ajustar(); }
    };
    b.addEventListener('click', () => poner(doc.getAttribute('contenteditable') !== 'true'));
    doc.addEventListener('input', tomar);
    doc.addEventListener('drop', e => e.preventDefault());
    doc.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); poner(false); } });   // Esc termina la edición, no la proyección
    doc.addEventListener('paste', e => {
      const cd = e.clipboardData; if (!cd) return;
      e.preventDefault();
      let x = limpiarPegado(cd.getData('text/html') || '');
      if (!x) x = cd.getData('text/plain').split(/\r?\n/).filter(l => l.trim()).map(l => '<p>' + esc(l.trim()) + '</p>').join('');
      if (esSol) { const t = document.createElement('div'); t.innerHTML = x; x = [...t.querySelectorAll('p, li')].filter(p => !p.querySelector('p, li')).map(p => '<p>' + p.innerHTML.trim() + '</p>').join(''); }
      if ((x.match(/<p>/g) || []).length === 1 && /^<p>[\s\S]*<\/p>$/.test(x)) x = x.slice(3, -4);   // un solo párrafo se inserta dentro del renglón
      document.execCommand('insertHTML', false, x);
    });
    return [...herr, b];
  }

  function pintarCaso() {
    const a = DATOS[i]; caso.innerHTML = '';
    const nDocs = (a.docs || []).length, bDocs = document.getElementById('ver-oficio'); bDocs.hidden = !nDocs; bDocs.textContent = (a.docs || []).some(d => d.oficio) ? '📄 Oficio' + (nDocs > 1 ? ' y anexos (' + nDocs + ')' : '') : '📄 Anexos (' + nDocs + ')';
    const cab = h('div', {class: 'cns-caso-cab'}, h('h2', {}, a.clave + ' · ' + TIPOS[a.grupo]));
    if (a.origen === 'gobierno') cab.append(h('span', {class: 'cns-etq', title: 'Se presentó directamente al Consejo de Gobierno'}, 'Nuevo en el Consejo de Gobierno'));
    if (!BLOQUEADA) cab.append(h('a', {class: 'btn btn-mini cns-solo-gestion', href: URL_EDITAR(a.id)}, 'Editar el caso'));
    caso.append(cab);

    const izq = h('div', {class: 'cns-col cns-col-izq'}), der = h('div', {class: 'cns-col cns-col-der'});
    const sol = h('div', {class: 'cns-caja sin-titulo'}, h('h3', {}, 'Solicitud')); const d1 = h('div', {class: 'cns-doc'}); d1.innerHTML = a.solicitud; sol.append(d1);
    const bSol = editable(a, 'solicitud', d1, sol);
    if (!BLOQUEADA && !a.antecedentes && !a._conAnt) {
      const mas = h('button', {type: 'button', class: 'cns-zb', title: 'Agregar documentos y/o antecedentes'}, '＋ Antecedentes');
      mas.addEventListener('click', () => { a._conAnt = true; pintarCaso(); caso.querySelector('[data-campo="antecedentes"]')?.click(); });
      bSol.unshift(mas);
    }
    izq.append(conZoom('sol', sol, '', bSol));
    if (a.antecedentes || a._conAnt) { const an = h('div', {class: 'cns-caja sin-titulo'}, h('h3', {}, 'Documentos y/o antecedentes')); const d2 = h('div', {class: 'cns-doc'}); d2.innerHTML = a.antecedentes; an.append(d2); izq.append(conZoom('ant', an, '', editable(a, 'antecedentes', d2, an))); }
    if (a.observacion) { const ob = h('div', {class: 'cns-caja cns-solo-gestion', style: 'background:#fffbeb'}, h('h3', {}, 'Observación de la Subdirección (no se proyecta)')); ob.append(h('div', {style: 'white-space:pre-wrap'}, a.observacion)); izq.append(ob); }

    if (GOB && a.origen !== 'gobierno') {
      const ac = h('div', {class: 'cns-caja ref'}, h('h3', {}, 'Acuerdo del H. Consejo Académico'));
      const et = {avala: ['Avalado', 'ok'], no_avala: ['No avalado', 'no'], condiciona: ['Con condición', ''], pendiente: ['Sin decisión', '']}[a.aval];
      ac.append(h('p', {style: 'margin:0 0 6px'}, h('span', {class: 'cns-etq ' + et[1]}, et[0])));
      ac.append(h('div', {style: 'white-space:pre-wrap'}, a.acuerdoAcademico || '(sin acuerdo capturado)')); izq.append(conZoom('acad', ac));   // junto al caso: la columna izquierda es lo que se lee; la derecha, lo que se redacta
    }
    const mio = h('div', {class: 'cns-caja crece'}, h('h3', {}, GOB ? 'Acuerdo del H. Consejo de Gobierno' : 'Acuerdo del H. Consejo Académico'));
    const dec = h('div', {class: 'cns-decide', role: 'radiogroup', 'aria-label': 'Decisión'});
    const ta = h('textarea', {id: 'acuerdo', placeholder: 'Redacta el acuerdo…', 'aria-label': 'Acuerdo'}); ta.value = a[CA] || ''; ta.disabled = BLOQUEADA;
    OPCIONES.forEach(([v, txt, cls]) => {
      const r = h('input', {type: 'radio', name: 'decision', value: v}); r.checked = a[CD] === v; r.disabled = BLOQUEADA;
      r.addEventListener('change', () => {
        a[CA] = ta.value; const nuevo = cambiarFrase(a, v); a[CD] = v; a[CA] = nuevo; ta.value = nuevo;
        ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length);
        pintarLado(); refrescar();
      });
      dec.append(h('label', {class: cls, title: preparada(a, v) ? 'Hay una redacción preparada para esta decisión' : ''}, r, txt + (preparada(a, v) ? ' ✎' : '')));
    });
    mio.append(dec);
    ta.addEventListener('input', () => { a[CA] = ta.value; refrescar(); });
    mio.append(h('div', {style: 'margin-top:10px;display:flex;flex-direction:column;flex:1;min-height:5em'}, ta));
    if (!BLOQUEADA && !GOB && preparada(a, a[CD])) {
      const rp = h('button', {type: 'button', class: 'btn btn-mini cns-solo-gestion', title: 'Vuelve a poner la redacción preparada antes de la sesión'}, '↺ Restaurar la redacción preparada');
      rp.addEventListener('click', () => { a[CA] = preparada(a, a[CD]); ta.value = a[CA]; ta.focus(); refrescar(); });
      mio.append(h('div', {style: 'margin-top:6px'}, rp));
    }
    if (!BLOQUEADA) {
      const fr = h('div', {class: 'cns-frases cns-solo-gestion'}, h('small', {class: 'cns-ayuda'}, 'Frases frecuentes:'));
      RAPIDAS.forEach(([txt, d]) => {
        const b = h('button', {type: 'button', class: 'btn btn-mini'}, txt.trim());
        b.addEventListener('click', () => { a[CA] = txt; ta.value = txt; if (d) { a[CD] = d; pintarCaso(); pintarLado(); } ta.focus(); ta.setSelectionRange(txt.length, txt.length); refrescar(); });
        fr.append(b);
      });
      mio.append(fr);
    }
    if (GOB) {
      const nota = h('textarea', {id: 'nota', placeholder: 'Nota adicional (opcional; se agrega al acuerdo)', style: 'min-height:4.5em', 'aria-label': 'Nota adicional'}); nota.value = a.nota || ''; nota.disabled = BLOQUEADA;
      nota.addEventListener('input', () => { a.nota = nota.value; refrescar(); });
      mio.append(h('div', {style: 'margin-top:8px;flex:none'}, h('small', {class: 'cns-ayuda'}, 'Nota adicional'), nota));
    }
    der.append(conZoom('gob', mio, 'crece'));
    caso.append(h('div', {class: 'cns-cols'}, izq, der));

    document.getElementById('ant').disabled = i === 0; document.getElementById('sig').disabled = i === DATOS.length - 1;
    refrescar('');
    if (!BLOQUEADA && !ses.classList.contains('proy')) setTimeout(() => ta.focus({preventScroll: true}), 0);
    requestAnimationFrame(ajustar);
  }

  /* Tamaño del texto en proyección: parte de un tamaño proporcional a la pantalla y lo reduce hasta que el caso quepa sin desplazarse. */
  function ajustar() {
    if (!ses.classList.contains('proy')) { ses.style.removeProperty('--fs'); return; }
    let fs = Math.max(15, Math.min(36, Math.min(innerWidth / 56, innerHeight / 30)));
    ses.style.setProperty('--fs', fs + 'px');
    if (ses.classList.contains('una')) return;   // en una columna el caso se desplaza: no se reduce la letra
    const cajas = [...ses.querySelectorAll('.cns-col, .cns-caja.ref')];   // la letra baja hasta que ninguna columna ni el cuadro del acuerdo del Académico se desborde
    for (let k = 0; k < 80 && fs > 9 && cajas.some(c => c.scrollHeight > c.clientHeight + 2); k++) { fs *= 0.94; ses.style.setProperty('--fs', fs + 'px'); }
  }

  function guardar() {
    const a = DATOS[i];
    if (BLOQUEADA || !sucio(a)) return Promise.resolve(true);
    const previa = cola[a.id] || {}, q = {d: a[CD], a: a[CA] || '', n: a.nota || '', t: Date.now()};
    if (textoCambio(a)) {
      if (!limpiarPegado(a.solicitud).replace(/<[^>]*>/g, '').trim()) { refrescar('La solicitud no puede quedar vacía: escríbela o pulsa Deshacer.'); return Promise.resolve(false); }
      q.s = a.solicitud; q.an = a.antecedentes || '';
    } else if (previa.s !== undefined) { q.s = previa.s; q.an = previa.an; }   // una redacción aún sin enviar no se pierde al guardar otro cambio
    cola[a.id] = q; guardarCola();   // primero queda en este equipo
    a._b = base(a);
    refrescar(nPend() > 1 || sinRed || navigator.onLine === false ? 'Guardado en este equipo ✓' : 'Guardado ✓');
    enviar();
    return Promise.resolve(true);
  }

  function respaldo() {
    const nom = {avala: 'SE AVALA', no_avala: 'NO SE AVALA', condiciona: 'CON CONDICIÓN', pendiente: 'sin decisión', aprueba: 'SE APRUEBA', no_aprueba: 'NO SE APRUEBA'};
    const t = DATOS.map(a => a.clave + ' — ' + (nom[a[CD]] || a[CD]) + '\n' + (a[CA] || '(sin acuerdo)') + (GOB && a.nota ? '\nNota: ' + a.nota : '')).join('\n\n');
    const enc = 'Respaldo de acuerdos del H. Consejo ' + (GOB ? 'de Gobierno' : 'Académico') + ' — ' + new Date().toLocaleString('es-MX') + '\n\n';
    const url = URL.createObjectURL(new Blob([enc + t], {type: 'text/plain;charset=utf-8'}));
    const l = document.createElement('a'); l.href = url; l.download = 'respaldo_consejo_' + (GOB ? 'gobierno' : 'academico') + '_' + new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '') + '.txt';
    document.body.append(l); l.click(); l.remove(); setTimeout(() => URL.revokeObjectURL(url), 2000);
  }

  function deshacer() {
    const a = DATOS[i]; if (BLOQUEADA || !sucio(a)) return;
    a[CD] = a._b.d; a[CA] = a._b.a; a._mem = null; if (GOB) a.nota = a._b.n;
    a.solicitud = a._b.s; a.antecedentes = a._b.an; a._conAnt = false;
    pintarLado(); pintarCaso(); refrescar('Se volvió a lo último guardado.');
  }

  async function ir(k) { if (k < 0 || k >= DATOS.length || k === i) return; if (!(await guardar())) return; i = k; pintarLado(); pintarCaso(); window.scrollTo({top: 0}); }
  document.getElementById('ant').addEventListener('click', () => ir(i - 1));
  document.getElementById('sig').addEventListener('click', () => ir(i + 1));
  bGuardar.addEventListener('click', guardar); bDeshacer.addEventListener('click', deshacer); document.getElementById('respaldo').addEventListener('click', respaldo);
  document.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); guardar(); return; }
    if (e.altKey && e.key === 'ArrowRight') { e.preventDefault(); ir(i + 1); }
    if (e.altKey && e.key === 'ArrowLeft') { e.preventDefault(); ir(i - 1); }
    if (ses.classList.contains('proy') && !/^(TEXTAREA|INPUT)$/.test(document.activeElement?.tagName || '') && !document.activeElement?.isContentEditable) {
      if (e.key === 'ArrowRight' || e.key === 'PageDown') { e.preventDefault(); ir(i + 1); }
      if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); ir(i - 1); }
    }
  });
  window.addEventListener('beforeunload', e => { if (sucio(DATOS[i]) || nPend() > 0) { e.preventDefault(); e.returnValue = ''; } });
  window.addEventListener('resize', ajustar);

  const bUna = document.getElementById('una-col');
  const pintarUna = () => { ses.classList.toggle('una', UNA); bUna.setAttribute('aria-pressed', UNA ? 'true' : 'false'); bUna.textContent = UNA ? '▥ 2 columnas' : '▤ 1 columna'; ajustar(); };
  bUna.addEventListener('click', () => { UNA = !UNA; guardarPref(); pintarUna(); });
  // Oficio original de la solicitud (cuando el caso nació de una): el generado, o el escaneado con las firmas.
  const bOf = document.getElementById('ver-oficio'), vista = document.getElementById('oficio-vista'), marco = document.getElementById('of-marco');
  // Cada documento del caso (oficio de la solicitud, escaneado firmado, oficio original escaneado y anexos) tiene su botón en el visor;
  // los que no se pueden ver en pantalla (Word, Excel) se descargan.
  const abrirDoc = d => {
    if (!d.vis) { window.open(d.url, '_blank', 'noopener'); return; }
    marco.src = d.url; document.getElementById('of-titulo').textContent = d.etq;
    [...document.getElementById('of-lista').children].forEach(x => x.classList.toggle('btn-primario', x.dataset.url === d.url));
  };
  const abrirOficio = () => {
    const docs = DATOS[i].docs || []; if (!docs.length) return;
    const lista = document.getElementById('of-lista'); lista.innerHTML = '';
    docs.forEach(d => { const b = h('button', {type: 'button', class: 'btn btn-mini', 'data-url': d.url}, mb_corto(d.etq)); b.addEventListener('click', () => abrirDoc(d)); lista.append(b); });
    vista.hidden = false; abrirDoc(docs.find(d => d.vis) || docs[0]);
  };
  const mb_corto = t => t.length > 38 ? t.slice(0, 36) + '…' : t;
  const cerrarOficio = () => { vista.hidden = true; marco.removeAttribute('src'); };
  bOf.addEventListener('click', abrirOficio);
  document.getElementById('of-cerrar').addEventListener('click', cerrarOficio);
  const proyectar = on => {
    ses.classList.toggle('proy', on); ajustar();
    if (on && document.documentElement.requestFullscreen) document.documentElement.requestFullscreen().catch(() => {});
    else if (!on && document.fullscreenElement) document.exitFullscreen();
  };
  document.getElementById('btn-proy').addEventListener('click', () => proyectar(!ses.classList.contains('proy')));
  document.getElementById('btn-salir-proy').addEventListener('click', () => proyectar(false));
  document.addEventListener('keydown', e => { if (e.key !== 'Escape') return; if (!vista.hidden) { cerrarOficio(); return; } if (ses.classList.contains('proy')) proyectar(false); });

  // Caso a mostrar al regresar de agregar o editar uno (?caso=ID) y «Proyectar» desde la reunión (?proyectar=1: la pantalla completa la pide el botón).
  const p = new URLSearchParams(location.search), k0 = DATOS.findIndex(a => String(a.id) === p.get('caso'));
  if (k0 >= 0) i = k0;
  if (p.get('proyectar') === '1') ses.classList.add('proy');
  pintarUna(); pintarLado(); pintarCaso();
  if (nPend()) enviar();   // lo que quedó pendiente en una visita anterior se envía al abrir
})();
</script>

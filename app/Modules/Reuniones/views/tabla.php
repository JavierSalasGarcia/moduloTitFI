<?php
/**
 * Convocar varias reuniones en tabla (coordinaciones de docencia y de posgrado). Variables: $usuarios, $previo (JSON que
 * regresó con errores), $errores. Cada fila es una reunión: asunto, presidente (con cuenta) y convocados (cuentas o
 * externos con nombre y correo). El periodo y las horas son comunes. Docs: docs/REUNIONES_PRESIDENTE_Y_LOTES.md
 */
$errores = $errores ?? [];
?>
<style>
.rt-sec{border:1px solid #cbd5e1;border-radius:12px;padding:16px;margin:0 0 16px;background:#fff}
.rt-sec h2{font-size:17px;margin:0 0 6px}
.rt-fila{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:10px 0}
.rt-fila label{display:flex;flex-direction:column;gap:4px;font-weight:600;color:#475569}
.rt-sec input[type=date],.rt-sec select{padding:8px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font:inherit}
.rt-ayuda{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:6px 0;font-size:14px}
.rt-cal{display:flex;gap:8px;overflow-x:auto;padding:8px 0}
.rt-dia{flex:0 0 108px;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;background:#f8fafc}
.rt-dia button.rt-cab{display:block;width:100%;background:#e2e8f0;border:0;border-bottom:1px solid #cbd5e1;padding:6px;font-size:12px;font-weight:700;color:#334155;cursor:pointer}
.rt-hora{display:block;width:100%;border:0;border-bottom:1px dashed #e2e8f0;background:transparent;padding:8px 4px;font-size:11px;color:#475569;cursor:pointer}
.rt-hora[aria-pressed=true]{background:#3b82f6;color:#fff}
.rt-scroll{overflow-x:auto;border:1px solid #e2e8f0;border-radius:10px}
.rt-tabla{border-collapse:separate;border-spacing:0;width:100%;min-width:640px}
.rt-tabla th,.rt-tabla td{border-bottom:1px solid #e2e8f0;padding:6px;vertical-align:top;text-align:left}
.rt-tabla th{background:#f1f5f9;font-size:13px;color:#334155;white-space:nowrap;position:sticky;top:0}
.rt-tabla td.rt-num{width:34px;color:#64748b;font-weight:700;text-align:center;padding-top:14px}
.rt-tabla td.rt-asunto{min-width:200px}
.rt-tabla td.rt-persona{min-width:190px}
.rt-tabla input.rt-texto{width:100%;box-sizing:border-box;padding:8px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;background:#fff}
.rt-tabla tr.rt-mal td{background:#fef2f2}
.rt-celda{position:relative}
.rt-chip{display:flex;align-items:center;gap:6px;justify-content:space-between;background:#eef2ff;border:1px solid #c7d2fe;color:#1e3a8a;border-radius:999px;padding:6px 6px 6px 12px;font-size:14px;line-height:1.2}
.rt-chip.rt-ext{background:#fff7ed;border-color:#fed7aa;color:#7c2d12}
.rt-chip b{font-weight:600;overflow:hidden;text-overflow:ellipsis}
.rt-chip small{display:block;font-weight:400;color:inherit;opacity:.8;font-size:11px}
.rt-chip .rt-marca{font-size:10px;font-weight:700;text-transform:uppercase;background:#fdba74;color:#7c2d12;border-radius:6px;padding:1px 5px;margin-left:4px}
.rt-chip.rt-pend{background:#fef9c3;border-color:#facc15;color:#713f12;cursor:pointer}
.rt-chip.rt-pend .rt-marca{background:#facc15;color:#713f12}
.rt-chip button{border:0;background:transparent;font-size:18px;line-height:1;cursor:pointer;color:inherit;padding:0 4px}
.rt-lista{position:absolute;z-index:30;left:0;right:0;top:100%;margin:2px 0 0;padding:4px;list-style:none;background:#fff;border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 8px 20px rgba(15,23,42,.15);max-height:260px;overflow:auto;min-width:240px}
.rt-lista li{padding:8px;border-radius:6px;cursor:pointer;font-size:14px}
.rt-lista li small{display:block;color:#64748b;font-size:12px}
.rt-lista li[aria-selected=true],.rt-lista li:hover{background:#eff6ff}
.rt-lista li.rt-nueva{color:#7c2d12;border-top:1px solid #e2e8f0}
.rt-lista li.rt-nota{color:#64748b;cursor:default;background:transparent}
.rt-quitar{border:0;background:transparent;color:#b91c1c;cursor:pointer;font-size:12px;padding:2px 4px}
.rt-botones{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.rt-errores{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:10px 14px;margin:0 0 14px}
.rt-errores ul{margin:6px 0 0 18px;padding:0}
dialog.rt-modal{border:0;border-radius:14px;padding:0;max-width:min(560px,94vw);width:100%;box-shadow:0 20px 50px rgba(15,23,42,.35)}
dialog.rt-modal::backdrop{background:rgba(15,23,42,.45)}
.rt-modal form,.rt-modal .rt-cuerpo{padding:20px}
.rt-modal h3{margin:0 0 8px}
.rt-modal label{display:flex;flex-direction:column;gap:4px;font-weight:600;color:#475569;margin:10px 0}
.rt-modal input{padding:9px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}
.rt-modal .rt-pie{display:flex;justify-content:flex-end;gap:8px;margin-top:14px;flex-wrap:wrap}
.rt-resumen{max-height:50vh;overflow:auto;margin:8px 0;padding:0;list-style:none}
.rt-resumen li{border-bottom:1px solid #e2e8f0;padding:8px 0;font-size:14px}
@media (max-width:640px){.rt-sec{padding:12px}.rt-tabla td.rt-asunto{min-width:170px}.rt-tabla td.rt-persona{min-width:170px}}
</style>

<div class="barra-acciones">
  <a class="btn btn-mini" href="<?= url('reuniones') ?>">← Reuniones</a>
  <a class="btn btn-mini" href="<?= url('reuniones/nueva') ?>">Convocar con el formulario por pasos</a>
</div>

<div class="card" style="max-width:1200px;margin:0 auto;padding:20px;">
  <p class="texto-secundario" style="margin-top:0">Cada fila es una reunión: su <b>asunto</b>, quién la <b>preside</b> (elige el horario definitivo) y
    las personas <b>convocadas</b>. En cada celda escribe el nombre o el correo y elige de la lista. Si alguien no tiene cuenta en Traza FI,
    agrégalo con su nombre y correo: recibirá un enlace para responder solo su disponibilidad. Al crear, todas las convocatorias se envían
    solas, un correo por persona con todas sus reuniones.</p>

  <?php if ($errores): ?>
    <div class="rt-errores" role="alert"><b>Revisa la tabla antes de crear:</b>
      <ul><?php foreach ($errores as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <form id="rt-form" method="post" action="<?= url('reuniones/tabla') ?>" novalidate>
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <input type="hidden" name="tabla_json" id="rt-json" value="">

    <section class="rt-sec" aria-labelledby="rt-tit1">
      <h2 id="rt-tit1">1. Periodo y horas que propones (para todas las reuniones)</h2>
      <div class="rt-fila">
        <label>Fecha inicial<input type="date" id="rt-inicio"></label>
        <label>Fecha final<input type="date" id="rt-fin"></label>
      </div>
      <div class="rt-ayuda">
        <label style="display:flex;gap:6px;align-items:center;font-weight:500"><input type="checkbox" id="rt-finde" checked> Omitir sábados y domingos</label>
        <span>· Marcar de</span>
        <select id="rt-h0" aria-label="Hora inicial"></select>
        <span>a</span>
        <select id="rt-h1" aria-label="Hora final"></select>
        <button type="button" class="btn btn-mini" id="rt-aplicar">en todos los días</button>
        <button type="button" class="btn btn-mini" id="rt-limpiar">Limpiar horarios</button>
        <span class="texto-secundario" id="rt-cuenta" aria-live="polite"></span>
      </div>
      <div class="rt-cal" id="rt-cal"></div>
    </section>

    <section class="rt-sec" aria-labelledby="rt-tit2">
      <h2 id="rt-tit2">2. Reuniones</h2>
      <p class="texto-secundario" style="margin:0 0 8px">También puedes importar un CSV: una reunión por renglón, con el asunto, el correo de quien preside y los correos de los convocados (separados por coma o punto y coma; el encabezado es opcional). El archivo se lee en tu navegador y no se guarda en el servidor. Los correos que Traza FI no encuentra quedan en <b style="background:#fef9c3;padding:0 4px;border-radius:4px">amarillo</b>: haz clic para corregirlos o capturar el nombre de la persona externa.</p>
      <div class="rt-scroll"><table class="rt-tabla" id="rt-tabla"><thead></thead><tbody></tbody></table></div>
      <div class="rt-botones">
        <button type="button" class="btn" id="rt-mas-fila">+ Agregar reunión</button>
        <button type="button" class="btn" id="rt-mas-col">+ Agregar columna de convocados</button>
        <label class="btn" for="rt-csv" style="cursor:pointer">Importar CSV…</label>
        <input type="file" id="rt-csv" accept=".csv,text/csv" hidden data-sin-mejora>
        <button type="button" class="btn btn-mini" id="rt-plantilla">Descargar plantilla CSV</button>
        <span class="texto-secundario" id="rt-filas-cuenta" style="align-self:center"></span>
      </div>
    </section>

    <button type="button" class="btn btn-primario" id="rt-revisar" style="padding:12px 18px;font-size:16px;font-weight:600">Revisar y crear reuniones</button>
  </form>
</div>

<dialog class="rt-modal" id="rt-externo" aria-labelledby="rt-ext-t">
  <form method="dialog" id="rt-ext-form">
    <h3 id="rt-ext-t">Persona sin cuenta en Traza FI</h3>
    <p class="texto-secundario" style="margin:0" id="rt-ext-ayuda">Recibirá por correo un enlace para responder su disponibilidad; no necesita cuenta.</p>
    <label id="rt-ext-l-nombre">Nombre completo<input type="text" id="rt-ext-nombre" maxlength="120" autocomplete="off"></label>
    <label>Correo<input type="email" id="rt-ext-correo" maxlength="120" autocomplete="off"></label>
    <p class="texto-secundario" id="rt-ext-aviso" role="alert" style="color:#b91c1c;margin:0"></p>
    <div class="rt-pie">
      <button type="button" class="btn" id="rt-ext-cancelar">Cancelar</button>
      <button type="submit" class="btn btn-primario" id="rt-ext-ok">Agregar</button>
    </div>
  </form>
</dialog>

<dialog class="rt-modal" id="rt-resumen" aria-labelledby="rt-res-t">
  <div class="rt-cuerpo">
    <h3 id="rt-res-t">Revisa antes de crear</h3>
    <p id="rt-res-periodo" style="margin:0"></p>
    <ul class="rt-resumen" id="rt-res-lista"></ul>
    <p class="texto-secundario" id="rt-res-pie" style="margin:0"></p>
    <div class="rt-pie">
      <button type="button" class="btn" id="rt-res-volver">Seguir editando</button>
      <button type="button" class="btn btn-primario" id="rt-res-crear">Crear y enviar convocatorias</button>
    </div>
  </div>
</dialog>

<script>
(() => {
  const USUARIOS = <?= json_encode(array_map(static fn($u) => ['id' => (int) $u['id'], 'nombre' => $u['nombre'], 'email' => strtolower((string) $u['email'])], $usuarios), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  const PREVIO = <?= json_encode($previo ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const MAX_FILAS = 20, MAX_COLS = 40, MAX_DIAS = 31, H0 = 8, H1 = 20, BORRADOR = 'reuniones-tabla-v1';
  const $ = id => document.getElementById(id);
  const pad = n => String(n).padStart(2, '0');
  const fmt = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const dia = s => new Date(s + 'T00:00:00');
  const NDIA = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
  const plano = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const correoValido = s => /^[^\s@<>]+@[^\s@<>]+\.[a-z]{2,}$/i.test(s);
  const porCorreo = new Map(USUARIOS.map(u => [u.email, u]));
  USUARIOS.forEach(u => u._b = plano(u.nombre + ' ' + u.email));

  // ---------------- estado
  const vacia = () => ({asunto: '', presidente: null, personas: []});
  let estado = {inicio: '', fin: '', finde: true, slots: [], cols: 3, filas: [vacia(), vacia(), vacia()]};
  const cargar = d => {
    if (!d || typeof d !== 'object') return false;
    const filas = (Array.isArray(d.filas) ? d.filas : []).slice(0, MAX_FILAS).map(f => ({
      asunto: String(f.asunto || ''),
      presidente: f.presidente_id ? (USUARIOS.find(u => u.id === +f.presidente_id) || null) : (f.presidente_pendiente ? {correo: String(f.presidente_pendiente), pendiente: true} : null),
      personas: (Array.isArray(f.personas) ? f.personas : []).map(p => p && p.id ? (USUARIOS.find(u => u.id === +p.id) || null) : (p && p.pendiente ? {correo: String(p.pendiente), pendiente: true} : (p && p.correo ? {nombre: String(p.nombre || ''), correo: String(p.correo), externo: true} : null))),
    }));
    estado = {inicio: d.inicio || '', fin: d.fin || '', finde: d.finde !== false,
      slots: (Array.isArray(d.horarios) ? d.horarios : []).map(h => String(h.inicio || '').replace(' ', 'T')).filter(Boolean),
      cols: Math.min(MAX_COLS, Math.max(1, ...filas.map(f => f.personas.length), +d.cols || 1)), filas: filas.length ? filas : [vacia()]};
    return true;
  };
  const serializar = () => ({
    inicio: estado.inicio, fin: estado.fin, finde: estado.finde, cols: estado.cols,
    horarios: horariosValidos().map(k => { const h = +k.slice(11, 13); return {inicio: k.replace('T', ' '), fin: `${k.slice(0, 10)} ${pad(h + 1)}:00:00`}; }),
    filas: estado.filas.map(f => ({asunto: f.asunto.trim(), presidente_id: f.presidente && !f.presidente.pendiente ? f.presidente.id : 0,
      presidente_pendiente: f.presidente && f.presidente.pendiente ? f.presidente.correo : undefined,
      personas: f.personas.filter(Boolean).map(p => p.pendiente ? {pendiente: p.correo} : (p.externo ? {nombre: p.nombre, correo: p.correo} : {id: p.id}))})),
  });
  const guardarBorrador = () => { try { localStorage.setItem(BORRADOR, JSON.stringify(serializar())); } catch (e) {} };
  let previoOk = false;
  try { previoOk = PREVIO ? cargar(JSON.parse(PREVIO)) : false; } catch (e) {}
  if (!previoOk) { try { cargar(JSON.parse(localStorage.getItem(BORRADOR) || 'null')); } catch (e) {} }

  // ---------------- periodo y cuadrícula
  const slots = new Set(estado.slots);
  const diasDelRango = () => {
    const a = estado.inicio, b = estado.fin; if (!a || !b || a > b) return [];
    const out = []; for (let d = dia(a); fmt(d) <= b && out.length < MAX_DIAS; d.setDate(d.getDate() + 1)) { if (estado.finde && [0, 6].includes(d.getDay())) continue; out.push(fmt(d)); }
    return out;
  };
  const horariosValidos = () => { const dias = diasDelRango(); return [...slots].filter(k => dias.includes(k.slice(0, 10))).sort(); };
  const contar = () => { $('rt-cuenta').textContent = horariosValidos().length + ' hora(s) marcadas'; };
  const dibujarCal = () => {
    const cal = $('rt-cal'); cal.innerHTML = '';
    const dias = diasDelRango();
    if (!dias.length) { cal.innerHTML = `<p class="texto-secundario">Elige las fechas para ver la cuadrícula (máximo ${MAX_DIAS} días). Clic en una hora para marcarla; clic en el día para marcarlo completo.</p>`; contar(); return; }
    dias.forEach(ds => {
      const col = document.createElement('div'); col.className = 'rt-dia';
      const d = dia(ds); const cab = document.createElement('button'); cab.type = 'button'; cab.className = 'rt-cab';
      cab.textContent = `${NDIA[d.getDay()]} ${pad(d.getDate())}/${pad(d.getMonth() + 1)}`; col.append(cab);
      const botones = [];
      for (let h = H0; h < H1; h++) {
        const k = `${ds}T${pad(h)}:00:00`; const b = document.createElement('button'); b.type = 'button'; b.className = 'rt-hora';
        b.textContent = `${pad(h)}:00`; b.setAttribute('aria-pressed', slots.has(k)); b.setAttribute('aria-label', `${cab.textContent} ${b.textContent}`);
        b.addEventListener('click', () => { slots.has(k) ? slots.delete(k) : slots.add(k); b.setAttribute('aria-pressed', slots.has(k)); contar(); guardarBorrador(); });
        botones.push([k, b]); col.append(b);
      }
      cab.addEventListener('click', () => { const todas = botones.every(([k]) => slots.has(k)); botones.forEach(([k, b]) => { todas ? slots.delete(k) : slots.add(k); b.setAttribute('aria-pressed', slots.has(k)); }); contar(); guardarBorrador(); });
      cal.append(col);
    });
    contar();
  };
  const opcionesHora = (sel, desde, elegida) => { sel.innerHTML = Array.from({length: H1 - H0}, (_, i) => { const v = H0 + i + desde; return `<option value="${v}"${v === elegida ? ' selected' : ''}>${pad(v)}:00</option>`; }).join(''); };
  opcionesHora($('rt-h0'), 0, 9); opcionesHora($('rt-h1'), 1, 14);
  $('rt-inicio').value = estado.inicio; $('rt-fin').value = estado.fin; $('rt-finde').checked = estado.finde;
  const cambioFechas = (id, alSalir) => {
    // Al teclear el año, el campo pasa por 0002, 0020 y 0202: se espera a que esté completo para no cambiar la fecha final.
    // Con el día final pasa igual («21» empieza como 02): si queda antes de la inicial, solo se corrige al salir del campo.
    if ([$('rt-inicio').value, $('rt-fin').value].some(f => f && f < '2000')) return;
    if (id === 'rt-fin' && !alSalir && $('rt-fin').value < $('rt-inicio').value) return;
    estado.inicio = $('rt-inicio').value; estado.fin = $('rt-fin').value; estado.finde = $('rt-finde').checked;
    if (estado.inicio && (!estado.fin || estado.fin < estado.inicio)) { estado.fin = estado.inicio; $('rt-fin').value = estado.fin; }
    dibujarCal(); guardarBorrador();
  };
  ['rt-inicio', 'rt-fin', 'rt-finde'].forEach(id => $(id).addEventListener('change', () => cambioFechas(id, false)));
  $('rt-fin').addEventListener('blur', () => { if ($('rt-fin').value !== estado.fin) cambioFechas('rt-fin', true); });
  $('rt-aplicar').addEventListener('click', () => {
    const a = +$('rt-h0').value, b = +$('rt-h1').value; if (b <= a) { alert('La hora final debe ser posterior a la inicial.'); return; }
    diasDelRango().forEach(ds => { for (let h = a; h < b; h++) slots.add(`${ds}T${pad(h)}:00:00`); }); dibujarCal(); guardarBorrador();
  });
  $('rt-limpiar').addEventListener('click', () => { slots.clear(); dibujarCal(); guardarBorrador(); });

  // ---------------- tabla
  const tabla = $('rt-tabla');
  const clave = p => p ? ((p.externo || p.pendiente) ? p.correo.toLowerCase() : p.email) : '';
  const repetidosDe = f => { const c = new Map(); [f.presidente, ...f.personas].filter(Boolean).forEach(p => c.set(clave(p), (c.get(clave(p)) || 0) + 1)); return c; };
  const dibujarTabla = () => {
    const th = ['<tr><th scope="col">#</th><th scope="col">Asunto</th><th scope="col">Presidente</th>'];
    for (let c = 0; c < estado.cols; c++) th.push(`<th scope="col">Convocado ${c + 1}${estado.cols > 1 ? ` <button type="button" class="rt-quitar" data-quitar-col="${c}" aria-label="Quitar la columna Convocado ${c + 1}">✕</button>` : ''}</th>`);
    th.push('<th scope="col"><span class="sr-only">Quitar</span></th></tr>');
    tabla.tHead.innerHTML = th.join('');
    const tb = tabla.tBodies[0]; tb.innerHTML = '';
    estado.filas.forEach((f, i) => {
      const tr = document.createElement('tr');
      const rep = repetidosDe(f);
      const n = document.createElement('td'); n.className = 'rt-num'; n.textContent = i + 1; tr.append(n);
      const ta = document.createElement('td'); ta.className = 'rt-asunto';
      const inp = document.createElement('input'); inp.type = 'text'; inp.className = 'rt-texto'; inp.maxLength = 180; inp.placeholder = 'Asunto de la reunión';
      inp.value = f.asunto; inp.setAttribute('aria-label', `Asunto de la reunión ${i + 1}`);
      inp.addEventListener('input', () => { f.asunto = inp.value; guardarBorrador(); });
      ta.append(inp); tr.append(ta);
      tr.append(celda(f, i, 'presidente', -1, rep));
      for (let c = 0; c < estado.cols; c++) tr.append(celda(f, i, 'persona', c, rep));
      const tq = document.createElement('td');
      if (estado.filas.length > 1) { const q = document.createElement('button'); q.type = 'button'; q.className = 'rt-quitar'; q.textContent = 'Quitar'; q.setAttribute('aria-label', `Quitar la reunión ${i + 1}`); q.addEventListener('click', () => { estado.filas.splice(i, 1); dibujarTabla(); guardarBorrador(); }); tq.append(q); }
      tr.append(tq);
      tb.append(tr);
    });
    tabla.tHead.querySelectorAll('[data-quitar-col]').forEach(b => b.addEventListener('click', () => {
      const c = +b.dataset.quitarCol; estado.filas.forEach(f => f.personas.splice(c, 1)); estado.cols--; dibujarTabla(); guardarBorrador();
    }));
    $('rt-filas-cuenta').textContent = `${estado.filas.length} de ${MAX_FILAS} reuniones`;
    $('rt-mas-fila').disabled = estado.filas.length >= MAX_FILAS;
    $('rt-mas-col').disabled = estado.cols >= MAX_COLS;
  };

  let pendiente = null;   // celda que espera los datos del modal de externo
  function celda(f, i, tipo, c, rep) {
    const td = document.createElement('td'); td.className = 'rt-persona';
    const caja = document.createElement('div'); caja.className = 'rt-celda'; td.append(caja);
    const valor = tipo === 'presidente' ? f.presidente : f.personas[c];
    const poner = p => { if (tipo === 'presidente') f.presidente = p; else { while (f.personas.length <= c) f.personas.push(null); f.personas[c] = p; } };
    const etiqueta = tipo === 'presidente' ? `Presidente de la reunión ${i + 1}` : `Convocado ${c + 1} de la reunión ${i + 1}`;
    if (valor && valor.pendiente) {
      const chip = document.createElement('div'); chip.className = 'rt-chip rt-pend'; chip.tabIndex = 0; chip.setAttribute('role', 'button');
      chip.setAttribute('aria-label', `Verificar ${valor.correo} (${etiqueta}): Traza FI no lo encontró`);
      const txt = document.createElement('span'); const b = document.createElement('b'); b.textContent = valor.correo; txt.append(b);
      const m = document.createElement('span'); m.className = 'rt-marca'; m.textContent = 'verificar'; txt.append(m);
      const sm = document.createElement('small'); sm.textContent = tipo === 'presidente' ? 'Sin cuenta: corrige el correo' : 'No encontrado: corrige el correo o escribe el nombre'; txt.append(sm);
      const x = document.createElement('button'); x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', `Quitar ${valor.correo} (${etiqueta})`);
      x.addEventListener('click', ev => { ev.stopPropagation(); poner(null); dibujarTabla(); guardarBorrador(); enfocar(i, tipo, c); });
      const abrir = () => { pendiente = {poner, i, tipo, c}; abrirExterno(valor.correo, tipo === 'presidente'); };
      chip.addEventListener('click', abrir); chip.addEventListener('keydown', ev => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); abrir(); } });
      chip.append(txt, x); caja.append(chip);
      return td;
    }
    if (valor) {
      const chip = document.createElement('div'); chip.className = 'rt-chip' + (valor.externo ? ' rt-ext' : '');
      const txt = document.createElement('span'); const b = document.createElement('b'); b.textContent = valor.nombre; txt.append(b);
      if (valor.externo) { const m = document.createElement('span'); m.className = 'rt-marca'; m.textContent = 'externo'; txt.append(m); }
      const sm = document.createElement('small'); sm.textContent = valor.externo ? valor.correo : valor.email; txt.append(sm);
      if (rep.get(clave(valor)) > 1) { sm.textContent += ' · repetida en esta fila'; chip.style.outline = '2px solid #dc2626'; }
      const x = document.createElement('button'); x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', `Quitar a ${valor.nombre} (${etiqueta})`);
      x.addEventListener('click', () => { poner(null); dibujarTabla(); guardarBorrador(); enfocar(i, tipo, c); });
      chip.append(txt, x); caja.append(chip);
      return td;
    }
    const inp = document.createElement('input'); inp.type = 'text'; inp.className = 'rt-texto'; inp.autocomplete = 'off';
    inp.placeholder = tipo === 'presidente' ? 'Nombre o correo (con cuenta)' : 'Nombre o correo';
    inp.setAttribute('aria-label', etiqueta); inp.setAttribute('role', 'combobox'); inp.setAttribute('aria-expanded', 'false'); inp.setAttribute('aria-autocomplete', 'list');
    inp.dataset.fila = i; inp.dataset.tipo = tipo; inp.dataset.col = c;
    const lista = document.createElement('ul'); lista.className = 'rt-lista'; lista.setAttribute('role', 'listbox'); lista.hidden = true;
    lista.id = `rt-l-${i}-${tipo}-${c}`; inp.setAttribute('aria-controls', lista.id);
    caja.append(inp, lista);
    let opciones = [], activa = -1;
    const cerrar = () => { lista.hidden = true; inp.setAttribute('aria-expanded', 'false'); activa = -1; };
    const elegir = o => {
      if (!o || o.nota) return;
      if (o.nueva) { pendiente = {poner, i, tipo, c}; abrirExterno(inp.value.trim()); cerrar(); return; }
      poner(o.u); dibujarTabla(); guardarBorrador(); siguiente(i, tipo, c);
    };
    const pintar = () => {
      lista.innerHTML = '';
      opciones.forEach((o, k) => {
        const li = document.createElement('li'); li.setAttribute('role', 'option'); li.id = `${lista.id}-${k}`;
        if (o.nota) { li.className = 'rt-nota'; li.textContent = o.nota; }
        else if (o.nueva) { li.className = 'rt-nueva'; li.textContent = o.texto; }
        else { li.textContent = o.u.nombre; const s = document.createElement('small'); s.textContent = o.u.email; li.append(s); }
        li.setAttribute('aria-selected', k === activa);
        li.addEventListener('mousedown', ev => { ev.preventDefault(); elegir(o); });
        lista.append(li);
      });
      lista.hidden = !opciones.length; inp.setAttribute('aria-expanded', String(!lista.hidden));
      if (activa >= 0) inp.setAttribute('aria-activedescendant', `${lista.id}-${activa}`); else inp.removeAttribute('aria-activedescendant');
    };
    inp.addEventListener('input', () => {
      const q = plano(inp.value.trim()); activa = -1;
      if (q.length < 2) { opciones = []; pintar(); return; }
      const partes = q.split(/\s+/);
      const hall = USUARIOS.filter(u => partes.every(p => u._b.includes(p))).slice(0, 8).map(u => ({u}));
      opciones = hall;
      if (tipo === 'presidente') { if (!hall.length) opciones = [{nota: 'Sin coincidencias. Quien preside debe tener cuenta en Traza FI.'}]; }
      else if (!porCorreo.has(inp.value.trim().toLowerCase())) opciones = hall.concat([{nueva: true, texto: `＋ Agregar «${inp.value.trim()}» como persona sin cuenta…`}]);
      if (opciones.length && !opciones[0].nota) activa = 0;
      pintar();
    });
    inp.addEventListener('keydown', ev => {
      if (lista.hidden && ev.key === 'Enter') { ev.preventDefault(); return; }
      if (lista.hidden) return;
      if (ev.key === 'ArrowDown') { ev.preventDefault(); activa = Math.min(opciones.length - 1, activa + 1); pintar(); }
      else if (ev.key === 'ArrowUp') { ev.preventDefault(); activa = Math.max(0, activa - 1); pintar(); }
      else if (ev.key === 'Enter') { ev.preventDefault(); elegir(opciones[activa]); }
      else if (ev.key === 'Escape') { cerrar(); }
    });
    inp.addEventListener('blur', () => setTimeout(cerrar, 120));
    return td;
  }
  const enfocar = (i, tipo, c) => { const el = tabla.querySelector(`input[data-fila="${i}"][data-tipo="${tipo}"][data-col="${c}"]`); if (el) el.focus(); };
  const siguiente = (i, tipo, c) => {
    const vacias = [...tabla.querySelectorAll('input.rt-texto[data-tipo]')];
    const tras = vacias.find(el => +el.dataset.fila > i || (+el.dataset.fila === i && (el.dataset.tipo === 'persona' && (tipo === 'presidente' || +el.dataset.col > c))));
    (tras || vacias[0])?.focus();
  };
  $('rt-mas-fila').addEventListener('click', () => { if (estado.filas.length >= MAX_FILAS) return; estado.filas.push(vacia()); dibujarTabla(); guardarBorrador(); tabla.querySelector(`tr:last-child input.rt-texto`)?.focus(); });
  $('rt-mas-col').addEventListener('click', () => { if (estado.cols >= MAX_COLS) return; estado.cols++; dibujarTabla(); guardarBorrador(); });

  // ---------------- modal de persona sin cuenta
  const modalExt = $('rt-externo');
  let modoPresidente = false;
  const abrirExterno = (texto, presidente = false) => {
    modoPresidente = presidente;
    $('rt-ext-t').textContent = presidente ? 'Correo de quien preside' : 'Persona sin cuenta en Traza FI';
    $('rt-ext-ayuda').textContent = presidente ? 'Quien preside debe tener cuenta en Traza FI: corrige su correo.' : 'Corrige el correo si está mal escrito. Si la persona no tiene cuenta, escribe su nombre: recibirá un enlace para responder su disponibilidad.';
    $('rt-ext-l-nombre').style.display = presidente ? 'none' : '';
    $('rt-ext-aviso').textContent = '';
    if (correoValido(texto)) { $('rt-ext-correo').value = texto.toLowerCase(); $('rt-ext-nombre').value = ''; }
    else { $('rt-ext-nombre').value = texto; $('rt-ext-correo').value = ''; }
    modalExt.showModal(); (correoValido(texto) ? $('rt-ext-nombre') : $('rt-ext-correo')).focus();
  };
  $('rt-ext-cancelar').addEventListener('click', () => { modalExt.close(); pendiente = null; });
  $('rt-ext-form').addEventListener('submit', ev => {
    ev.preventDefault();
    const nombre = $('rt-ext-nombre').value.trim().replace(/\s+/g, ' '), correo = $('rt-ext-correo').value.trim().toLowerCase();
    if (!correoValido(correo)) { $('rt-ext-aviso').textContent = 'Escribe un correo válido.'; $('rt-ext-correo').focus(); return; }
    const cuenta = porCorreo.get(correo);   // si el correo ya es de una cuenta, se usa la cuenta
    if (modoPresidente && !cuenta) { $('rt-ext-aviso').textContent = 'Ese correo no tiene cuenta en Traza FI. Quien preside debe tenerla.'; $('rt-ext-correo').focus(); return; }
    if (!cuenta && nombre.length < 3) { $('rt-ext-aviso').textContent = 'Ese correo no tiene cuenta: escribe el nombre completo de la persona.'; $('rt-ext-nombre').focus(); return; }
    if (!pendiente) { modalExt.close(); return; }
    const {poner, i, tipo, c} = pendiente; pendiente = null;
    poner(cuenta || {nombre, correo, externo: true}); modalExt.close(); dibujarTabla(); guardarBorrador(); siguiente(i, tipo, c);
  });

  // ---------------- CSV (se lee en el navegador; nunca se sube)
  const leerCsv = texto => {
    texto = texto.replace(/^\uFEFF/, '');
    const primera = texto.split(/\r?\n/, 1)[0] || '';
    const sep = (primera.match(/;/g) || []).length > (primera.match(/,/g) || []).length ? ';' : ',';
    const filas = []; let fila = [], campo = '', comillas = false;
    for (let k = 0; k < texto.length; k++) {
      const ch = texto[k];
      if (comillas) { if (ch === '"') { if (texto[k + 1] === '"') { campo += '"'; k++; } else comillas = false; } else campo += ch; }
      else if (ch === '"') comillas = true;
      else if (ch === sep) { fila.push(campo); campo = ''; }
      else if (ch === '\n' || ch === '\r') { if (ch === '\r' && texto[k + 1] === '\n') k++; fila.push(campo); filas.push(fila); fila = []; campo = ''; }
      else campo += ch;
    }
    if (campo !== '' || fila.length) { fila.push(campo); filas.push(fila); }
    return filas.map(f => f.map(c => c.trim())).filter(f => f.some(c => c !== ''));
  };
  const personaPorCorreo = correo => { correo = correo.toLowerCase(); return porCorreo.get(correo) || {correo, pendiente: true}; };
  $('rt-csv').addEventListener('change', async ev => {
    const archivo = ev.target.files[0]; ev.target.value = '';
    if (!archivo) return;
    if (archivo.size > 512 * 1024) { alert('El archivo es muy grande (máximo 512 KB).'); return; }
    const bytes = await archivo.arrayBuffer();
    let texto; try { texto = new TextDecoder('utf-8', {fatal: true}).decode(bytes); } catch (e) { texto = new TextDecoder('windows-1252').decode(bytes); }
    let filas = leerCsv(texto);
    if (filas.length && !/@/.test(filas[0][1] || '')) filas = filas.slice(1);   // encabezado opcional
    if (!filas.length) { alert('El archivo no tiene reuniones. Revisa la plantilla.'); return; }
    const actuales = estado.filas.filter(f => f.asunto.trim() || f.presidente || f.personas.some(Boolean));
    const libres = MAX_FILAS - actuales.length;
    if (filas.length > libres) alert(`La tabla admite ${MAX_FILAS} reuniones: se importan las primeras ${Math.max(0, libres)}.`);
    const nuevas = filas.slice(0, Math.max(0, libres)).map(f => ({
      asunto: (f[0] || '').slice(0, 180),
      presidente: f[1] ? personaPorCorreo(f[1]) : null,
      personas: f.slice(2).filter(Boolean).slice(0, MAX_COLS).map(personaPorCorreo),
    }));
    estado.filas = actuales.concat(nuevas);
    if (!estado.filas.length) estado.filas = [vacia()];
    estado.cols = Math.min(MAX_COLS, Math.max(estado.cols, ...estado.filas.map(f => f.personas.length)));
    dibujarTabla(); guardarBorrador();
    const amarillas = nuevas.reduce((n, f) => n + (f.presidente && f.presidente.pendiente ? 1 : 0) + f.personas.filter(p => p.pendiente).length, 0);
    $('rt-filas-cuenta').textContent = `${nuevas.length} reunión(es) importadas` + (amarillas ? ` · ${amarillas} correo(s) en amarillo por verificar` : '') + ` · ${estado.filas.length} de ${MAX_FILAS}`;
  });
  $('rt-plantilla').addEventListener('click', () => {
    const csv = 'asunto;presidente;convocado 1;convocado 2;convocado 3\r\n'
      + 'Academia de enero;juan.ejemplo@uaemex.mx;mary.ejemplo@uaemex.mx;pedro.ejemplo@uaemex.mx;invitada@ejemplo.com\r\n'
      + 'Revisión de programas;mary.ejemplo@uaemex.mx;juan.ejemplo@uaemex.mx;rocio.ejemplo@uaemex.mx;\r\n';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'}));
    a.download = 'plantilla_reuniones.csv'; document.body.append(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  });

  // ---------------- revisión y envío
  const problemas = () => {
    const err = [];
    if (!estado.inicio || !estado.fin || estado.inicio > estado.fin) err.push('Elige la fecha inicial y la final del periodo.');
    else if (!horariosValidos().length) err.push('Marca al menos una hora en la cuadrícula.');
    else if (horariosValidos().length > 120) err.push('Marca como máximo 120 horas.');
    const usadas = estado.filas.filter(f => f.asunto.trim() || f.presidente || f.personas.some(Boolean));
    if (!usadas.length) err.push('Llena al menos una reunión.');
    estado.filas.forEach((f, i) => {
      if (!(f.asunto.trim() || f.presidente || f.personas.some(Boolean))) return;
      const etq = `Fila ${i + 1}: `;
      if (!f.asunto.trim()) err.push(etq + 'falta el asunto.');
      if (!f.presidente) err.push(etq + 'falta el presidente.');
      if ((f.presidente && f.presidente.pendiente) || f.personas.some(p => p && p.pendiente)) err.push(etq + 'hay celdas en amarillo sin resolver.');
      if (!f.personas.some(Boolean)) err.push(etq + 'agrega al menos a una persona convocada.');
      if ([...repetidosDe(f).values()].some(v => v > 1)) err.push(etq + 'hay una persona repetida (o es quien preside).');
    });
    return err;
  };
  $('rt-revisar').addEventListener('click', () => {
    const err = problemas(); const lista = $('rt-res-lista'); lista.innerHTML = '';
    const dias = diasDelRango(); const hs = horariosValidos().length;
    $('rt-res-periodo').textContent = dias.length ? `Periodo: ${estado.inicio} a ${estado.fin} · ${hs} hora(s) propuestas en ${dias.length} día(s).` : '';
    tabla.querySelectorAll('tbody tr').forEach(tr => tr.classList.remove('rt-mal'));
    if (err.length) {
      $('rt-res-t').textContent = 'Falta completar la tabla';
      err.forEach(e => { const li = document.createElement('li'); li.textContent = e; li.style.color = '#991b1b'; lista.append(li); const m = /^Fila (\d+)/.exec(e); if (m) tabla.tBodies[0].rows[+m[1] - 1]?.classList.add('rt-mal'); });
      $('rt-res-pie').textContent = ''; $('rt-res-crear').style.display = 'none';
    } else {
      $('rt-res-t').textContent = 'Revisa antes de crear';
      let personas = new Set(), externos = 0;
      estado.filas.filter(f => f.asunto.trim()).forEach((f, i) => {
        const conv = f.personas.filter(Boolean); conv.forEach(p => { personas.add(clave(p)); if (p.externo) externos++; });
        const li = document.createElement('li'); const b = document.createElement('b'); b.textContent = f.asunto.trim(); li.append(b);
        li.append(document.createTextNode(` · Preside: ${f.presidente.nombre} · ${conv.length} convocado(s): ${conv.map(p => p.nombre + (p.externo ? ' (externo)' : '')).join(', ')}`));
        lista.append(li);
      });
      $('rt-res-pie').textContent = `Se enviará un solo correo a cada persona (${personas.size} en total${externos ? `, ${new Set(estado.filas.flatMap(f => f.personas.filter(p => p && p.externo).map(clave))).size} sin cuenta` : ''}) y a cada presidente el aviso de que preside.`;
      $('rt-res-crear').style.display = '';
    }
    $('rt-resumen').showModal();
  });
  $('rt-res-volver').addEventListener('click', () => $('rt-resumen').close());
  $('rt-res-crear').addEventListener('click', () => {
    const datos = serializar(); datos.filas = datos.filas.filter(f => f.asunto || f.presidente_id || f.personas.length);
    $('rt-json').value = JSON.stringify(datos);
    $('rt-res-crear').disabled = true; $('rt-res-crear').textContent = 'Creando…';
    try { localStorage.removeItem(BORRADOR); } catch (e) {}
    $('rt-form').submit();
  });

  dibujarCal(); dibujarTabla();
})();
</script>

<?php
/**
 * Convocar reuniones (una o varias de golpe). Variables: $usuario, $usuarios, $posgrados, $puedeDesignar, $copia.
 * Se eligen primero las personas y el presidente (quien fija el horario definitivo); después se capturan las reuniones.
 * Docs: docs/REUNIONES_PRESIDENTE_Y_LOTES.md
 */
$copia = $copia ?? null;
$seleccion = [];
$externosCopia = [];
if ($copia) {
    foreach ($copia['personas'] as $p) {
        if ($p['usuario_id']) { if ((int) $p['usuario_id'] !== (int) $usuario['id']) $seleccion[] = ['id' => (int) $p['usuario_id'], 'nombre' => $p['nombre'], 'email' => strtolower((string) $p['correo'])]; }
        else $externosCopia[] = ['nombre' => $p['correo'], 'email' => $p['correo'], 'libre' => true];
    }
}
?>
<style>
  .rn-card{border:1px solid #cbd5e1;border-radius:12px;padding:16px;margin:0 0 16px;background:#fff}
  .rn-card header{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px}
  .rn-card h3{margin:0;font-size:16px}
  .rn-fila{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:10px 0}
  .rn-card label.rn-campo{display:flex;flex-direction:column;gap:4px;font-weight:600;color:#475569}
  .rn-card input[type=text],.rn-card input[type=date],.rn-card textarea,.rn-card select,#presidente{padding:9px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font:inherit}
  .rn-cal{display:flex;gap:8px;overflow-x:auto;padding:8px 0}
  .rn-dia{flex:0 0 118px;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;background:#f8fafc}
  .rn-dia button.rn-cab{display:block;width:100%;background:#e2e8f0;border:0;border-bottom:1px solid #cbd5e1;padding:6px;font-size:12px;font-weight:700;color:#334155;cursor:pointer}
  .rn-hora{display:block;width:100%;border:0;border-bottom:1px dashed #e2e8f0;background:transparent;padding:8px 4px;font-size:11px;color:#475569;cursor:pointer}
  .rn-hora[aria-pressed=true]{background:#3b82f6;color:#fff}
  .rn-ayuda{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:6px 0;font-size:13px}
  .rn-ayuda select{padding:5px;border-radius:6px;border:1px solid #cbd5e1}
  .rn-pres{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;margin-top:14px}
</style>

<div class="barra-acciones">
  <a class="btn btn-mini" href="<?= url('reuniones') ?>">← Regresar</a>
</div>

<div class="card" style="max-width: 980px; margin: 0 auto; padding: 24px;">
  <p class="texto-secundario">Elige primero a las personas; después captura una o varias reuniones con las mismas personas. Quienes responden marcan los horarios en los que pueden y <b>el presidente</b> fija el definitivo.</p>

  <form method="post" action="<?= url('reuniones') ?>" data-wizard<?= $copia ? '' : ' data-draft="reuniones-lote" data-draft-auto' ?>>
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">

    <fieldset class="ux-step" data-title="Personas"><legend>¿Quiénes participan?</legend>
      <?= \App\Core\RecipientGroups::selector('grupos_invitados', 'Agregar un grupo guardado completo') ?>
      <div style="margin-top: 10px;">
        <label style="font-weight: 600; color: #475569;">Buscar y añadir personas (internas, o un correo externo)</label>
        <?php $campo = 'invitados[]'; $url = ''; $listaVar = 'usuariosReunion'; $id = 'sp-invitados'; $max = 0; $libre = 'correo'; $campoLibre = 'invitados_externos'; $valor = 'id';
              $placeholder = 'Escribe el nombre o correo… (un correo ajeno a la plataforma se añade como externo)'; $etiqueta = 'Personas invitadas';
              $seleccionPrevia = $seleccion; $seleccion = array_merge($seleccionPrevia, $externosCopia);
              include dirname(__DIR__, 3) . '/Views/selector_personas.php'; unset($listaVar, $campoLibre); ?>
      </div>

      <div class="rn-pres">
        <?php if ($puedeDesignar): ?>
          <label style="display:flex;flex-direction:column;gap:6px;font-weight:600;color:#14532d;">Presidente de la reunión
            <select name="presidente_id" id="presidente"><option value="0">Yo: <?= e($usuario['nombre']) ?></option></select>
          </label>
          <p class="texto-secundario" style="margin:6px 0 0">Es quien, con las respuestas de disponibilidad, elige el horario definitivo y finaliza la reunión. Se elige entre las personas de arriba. En cada reunión puedes poner a otra persona.</p>
        <?php else: ?>
          <p style="margin:0"><b>Tú presides</b> las reuniones que convocas: verás qué horarios coinciden y elegirás el definitivo.</p>
        <?php endif; ?>
      </div>

      <?php if ($posgrados): ?>
        <label style="display:flex;flex-direction:column;gap:6px;font-weight:600;color:#475569;margin-top:14px;">Posgrado (opcional)
          <select name="posgrado_id" style="padding:9px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;"><option value="0">Sin posgrado</option>
            <?php foreach ($posgrados as $pg): ?><option value="<?= (int) $pg['id'] ?>"><?= e($pg['codigo'] . ' · ' . $pg['nombre']) ?></option><?php endforeach; ?>
          </select>
        </label>
      <?php endif; ?>
    </fieldset>

    <fieldset class="ux-step" data-title="Reuniones"><legend>Reuniones por convocar</legend>
      <p class="texto-secundario">Cada tarjeta es una reunión con las personas de arriba. «Agregar otra reunión» copia fechas y horarios de la anterior para que solo cambies el asunto. Se crean como borrador y las convocatorias se envían juntas (cada persona recibe un solo correo).</p>
      <div id="rn-lista"></div>
      <button class="btn" type="button" id="rn-agregar">+ Agregar otra reunión</button>
      <input type="hidden" name="reuniones_json" id="reuniones_json" value="[]">
    </fieldset>

    <button class="btn btn-primario" type="submit" style="padding: 12px; font-size: 16px; font-weight: 600; border-radius: 8px; margin-top: 12px; background: #2563eb; color: #fff;">Crear reuniones</button>
  </form>
</div>

<script>
(() => {
  const usuariosDb = <?= json_encode(array_map(static fn($u) => ['id' => (int) $u['id'], 'nombre' => $u['nombre'], 'email' => strtolower($u['email'])], $usuarios), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  window.usuariosReunion = usuariosDb;
  const puedeDesignar = <?= $puedeDesignar ? 'true' : 'false' ?>;
  const copia = <?= json_encode($copia ? ['asunto' => $copia['asunto'], 'descripcion' => $copia['descripcion'] ?? '', 'presidente_id' => (int) $copia['presidente_id']] : null, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const MAX_DIAS = 31, MAX_REUNIONES = 20, H0 = 8, H1 = 20;
  const form = document.getElementById('rn-lista').closest('form');
  const lista = document.getElementById('rn-lista');
  const salida = document.getElementById('reuniones_json');
  const selPres = document.getElementById('presidente');
  const pad = n => String(n).padStart(2, '0');
  const fmt = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const dia = s => new Date(s + 'T00:00:00');
  const nombresDia = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
  const tarjetas = [];   // {el, estado:{slots:Set}, leer()}

  const personas = () => (window.SelectorPersonas ? SelectorPersonas.valores(document.getElementById('sp-invitados')) : []).filter(p => p.id);
  const opcionesPresidente = (primera) => {
    const o = [primera];
    personas().forEach(p => o.push(`<option value="${p.id}">${esc(p.nombre)}</option>`));
    return o.join('');
  };
  const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

  function refrescarPresidentes() {
    if (!puedeDesignar) return;
    const previo = selPres.value; const yo = selPres.options[0].outerHTML;
    selPres.innerHTML = opcionesPresidente(yo);
    selPres.value = [...selPres.options].some(o => o.value === previo) ? previo : '0';
    tarjetas.forEach(t => t.refrescarPresidente());
  }

  function sincronizar() {
    salida.value = JSON.stringify(tarjetas.map(t => t.leer()));
    salida.dispatchEvent(new Event('change', {bubbles: true}));
  }

  function nuevaTarjeta(datos) {
    datos = datos || {};
    const slots = new Set(datos.slots || []);
    const el = document.createElement('section'); el.className = 'rn-card';
    el.innerHTML = `
      <header><h3></h3><button type="button" class="btn btn-mini" data-quitar>Quitar esta reunión</button></header>
      <label class="rn-campo">Asunto<input type="text" data-f="asunto" required maxlength="180" placeholder="Asunto de la reunión"></label>
      <label class="rn-campo" style="margin-top:10px">Descripción (opcional)<textarea data-f="descripcion" rows="2" placeholder="Se envía en la invitación…"></textarea></label>
      <div class="rn-fila">
        <label class="rn-campo">Fecha inicial<input type="date" data-f="inicio" required></label>
        <label class="rn-campo">Fecha final<input type="date" data-f="fin" required></label>
        ${puedeDesignar ? '<label class="rn-campo">Preside esta reunión<select data-f="presidente"></select></label>' : ''}
      </div>
      <div class="rn-ayuda">
        <label><input type="checkbox" data-f="finde" checked> Omitir sábados y domingos</label>
        <span>· Marcar de</span>
        <select data-f="h0">${Array.from({length: H1 - H0}, (_, i) => `<option value="${H0 + i}"${H0 + i === 9 ? ' selected' : ''}>${pad(H0 + i)}:00</option>`).join('')}</select>
        <span>a</span>
        <select data-f="h1">${Array.from({length: H1 - H0}, (_, i) => `<option value="${H0 + i + 1}"${H0 + i + 1 === 14 ? ' selected' : ''}>${pad(H0 + i + 1)}:00</option>`).join('')}</select>
        <button type="button" class="btn btn-mini" data-aplicar>en todos los días</button>
        <button type="button" class="btn btn-mini" data-limpiar>Limpiar horarios</button>
        <span class="texto-secundario" data-cuenta></span>
      </div>
      <div class="rn-cal" data-cal><p class="texto-secundario">Elige las fechas para ver la cuadrícula de horarios (máximo ${MAX_DIAS} días). Clic en una hora para marcarla; clic en el día para marcar o quitar todo el día.</p></div>`;
    const f = n => el.querySelector(`[data-f="${n}"]`);
    f('asunto').value = datos.asunto || ''; f('descripcion').value = datos.descripcion || '';
    f('inicio').value = datos.inicio || ''; f('fin').value = datos.fin || '';
    if (datos.finde === false) f('finde').checked = false;
    const cal = el.querySelector('[data-cal]'), cuenta = el.querySelector('[data-cuenta]');

    const diasDelRango = () => {
      const a = f('inicio').value, b = f('fin').value; if (!a || !b || a > b) return [];
      const out = []; for (let d = dia(a); fmt(d) <= b && out.length <= MAX_DIAS; d.setDate(d.getDate() + 1)) { if (f('finde').checked && [0, 6].includes(d.getDay())) continue; out.push(fmt(d)); }
      return out;
    };
    const validar = () => {
      const dias = diasDelRango(); const dentro = [...slots].filter(k => dias.includes(k.slice(0, 10)));
      f('fin').setCustomValidity(dentro.length ? '' : 'Marca al menos una hora en la cuadrícula de esta reunión.');
      cuenta.textContent = dentro.length + ' hora(s) marcadas';
    };
    const dibujar = () => {
      const dias = diasDelRango(); cal.innerHTML = '';
      if (!dias.length) { cal.innerHTML = '<p class="texto-secundario">Elige las fechas para ver la cuadrícula de horarios.</p>'; validar(); return; }
      if (dias.length > MAX_DIAS) { cal.innerHTML = `<p class="texto-secundario">El rango supera ${MAX_DIAS} días; acórtalo.</p>`; validar(); return; }
      dias.forEach(ds => {
        const col = document.createElement('div'); col.className = 'rn-dia';
        const d = dia(ds); const cab = document.createElement('button'); cab.type = 'button'; cab.className = 'rn-cab'; cab.textContent = `${nombresDia[d.getDay()]} ${pad(d.getDate())}/${pad(d.getMonth() + 1)}`; cab.title = 'Marcar o quitar todo el día';
        col.append(cab);
        const botones = [];
        for (let h = H0; h < H1; h++) {
          const k = `${ds}T${pad(h)}:00:00`; const b = document.createElement('button'); b.type = 'button'; b.className = 'rn-hora'; b.textContent = `${pad(h)}:00 – ${pad(h + 1)}:00`;
          b.setAttribute('aria-pressed', slots.has(k)); b.setAttribute('aria-label', `${cab.textContent} ${b.textContent}`);
          b.addEventListener('click', () => { slots.has(k) ? slots.delete(k) : slots.add(k); b.setAttribute('aria-pressed', slots.has(k)); validar(); sincronizar(); });
          botones.push([k, b]); col.append(b);
        }
        cab.addEventListener('click', () => { const todas = botones.every(([k]) => slots.has(k)); botones.forEach(([k, b]) => { todas ? slots.delete(k) : slots.add(k); b.setAttribute('aria-pressed', slots.has(k)); }); validar(); sincronizar(); });
        cal.append(col);
      });
      validar();
    };
    const marcarRango = () => {
      const a = +f('h0').value, b = +f('h1').value; if (b <= a) return;
      diasDelRango().forEach(ds => { for (let h = a; h < b; h++) slots.add(`${ds}T${pad(h)}:00:00`); });
      dibujar(); sincronizar();
    };
    ['inicio', 'fin', 'finde'].forEach(n => f(n).addEventListener('change', () => { dibujar(); sincronizar(); }));
    ['asunto', 'descripcion'].forEach(n => f(n).addEventListener('input', sincronizar));
    el.querySelector('[data-aplicar]').addEventListener('click', marcarRango);
    el.querySelector('[data-limpiar]').addEventListener('click', () => { slots.clear(); dibujar(); sincronizar(); });
    el.querySelector('[data-quitar]').addEventListener('click', () => {
      if (tarjetas.length === 1) { alert('Debe quedar al menos una reunión.'); return; }
      tarjetas.splice(tarjetas.indexOf(t), 1); el.remove(); numerar(); sincronizar();
    });
    const t = {
      el, slots,
      refrescarPresidente() {
        const s = f('presidente'); if (!s) return; const previo = s.value;
        s.innerHTML = opcionesPresidente('<option value="0">El de arriba</option>'); s.value = [...s.options].some(o => o.value === previo) ? previo : '0';
      },
      leer() {
        const dias = diasDelRango();
        const horarios = [...slots].filter(k => dias.includes(k.slice(0, 10))).sort().map(k => { const h = +k.slice(11, 13); return {inicio: k.replace('T', ' '), fin: `${k.slice(0, 10)} ${pad(h + 1)}:00:00`}; });
        return {asunto: f('asunto').value.trim(), descripcion: f('descripcion').value.trim(), rango_inicio: f('inicio').value, rango_fin: f('fin').value, presidente_id: f('presidente') ? +f('presidente').value : 0, horarios, _slots: [...slots], _finde: f('finde').checked};
      },
    };
    tarjetas.push(t); lista.append(el); t.refrescarPresidente();
    if (datos.presidente_id && f('presidente')) f('presidente').value = String(datos.presidente_id);
    numerar(); dibujar();
    return t;
  }
  function numerar() { tarjetas.forEach((t, i) => { t.el.querySelector('h3').textContent = 'Reunión ' + (i + 1); }); }
  const cargar = datos => { tarjetas.splice(0).forEach(t => t.el.remove()); (datos.length ? datos : [{}]).forEach(d => nuevaTarjeta(d)); sincronizar(); };

  document.getElementById('rn-agregar').addEventListener('click', () => {
    if (tarjetas.length >= MAX_REUNIONES) { alert('El máximo es de ' + MAX_REUNIONES + ' reuniones a la vez.'); return; }
    const u = tarjetas[tarjetas.length - 1]?.leer();
    const t = nuevaTarjeta(u ? {inicio: u.rango_inicio, fin: u.rango_fin, slots: u._slots, finde: u._finde, presidente_id: u.presidente_id} : {});
    sincronizar(); t.el.querySelector('[data-f="asunto"]').focus();
  });

  // Los datos que se guardan o se envían no incluyen los campos auxiliares «_».
  form.addEventListener('submit', () => { salida.value = JSON.stringify(tarjetas.map(t => { const o = t.leer(); delete o._slots; delete o._finde; return o; })); }, true);

  form.addEventListener('sp:agregar', refrescarPresidentes); form.addEventListener('sp:quitar', refrescarPresidentes);

  // Borrador recuperado: se reconstruyen las tarjetas y las personas.
  form.addEventListener('ux:draft-restored', event => {
    const values = event.detail || [];
    const restaurar = () => {
      const sel = document.getElementById('sp-invitados'); SelectorPersonas.limpiar(sel);
      values.filter(v => v.name === 'invitados[]').forEach(v => { const u = usuariosDb.find(u => String(u.id) === String(v.value)); if (u) SelectorPersonas.agregar(sel, u); });
      (values.find(v => v.name === 'invitados_externos')?.value || '').split(',').filter(Boolean).forEach(v => SelectorPersonas.agregar(sel, {nombre: v, email: v, libre: true}));
      let datos = []; try { datos = JSON.parse(values.find(v => v.name === 'reuniones_json')?.value || '[]'); } catch {}
      cargar(datos.map(d => ({asunto: d.asunto, descripcion: d.descripcion, inicio: d.rango_inicio, fin: d.rango_fin, slots: d._slots || (d.horarios || []).map(h => h.inicio.replace(' ', 'T')), finde: d._finde !== false, presidente_id: d.presidente_id})));
      refrescarPresidentes();
      const p = values.find(v => v.name === 'presidente_id')?.value; if (selPres && p) selPres.value = [...selPres.options].some(o => o.value === p) ? p : '0';
    };
    window.SelectorPersonas ? restaurar() : window.addEventListener('load', restaurar);
  });

  // Resumen en el paso «Revisar»: lista de reuniones con su número de horas.
  // El asistente (ux.js) crea el paso «Revisar» después de este script: se engancha al cargar la página.
  window.addEventListener('load', () => { const review = form.querySelector('.ux-review'); if (review) new MutationObserver(() => {
    if (review.hidden) return; const dl = review.querySelector('dl'); if (!dl) return;
    const pres = selPres && selPres.value !== '0' ? selPres.selectedOptions[0].textContent : 'Tú';
    if (!selPres) dl.append(Object.assign(document.createElement('dt'), {textContent: 'Presidente'}), Object.assign(document.createElement('dd'), {textContent: pres}));
    dl.append(Object.assign(document.createElement('dt'), {textContent: 'Personas invitadas'}), Object.assign(document.createElement('dd'), {textContent: String(SelectorPersonas.valores(document.getElementById('sp-invitados')).length)}));
    tarjetas.forEach((t, i) => { const o = t.leer(); dl.append(Object.assign(document.createElement('dt'), {textContent: 'Reunión ' + (i + 1)}), Object.assign(document.createElement('dd'), {textContent: `${o.asunto || '(sin asunto)'} · ${o.rango_inicio} a ${o.rango_fin} · ${o.horarios.length} hora(s)`})); });
  }).observe(review, {attributes: true, attributeFilter: ['hidden']}); });

  nuevaTarjeta(copia ? {asunto: copia.asunto, descripcion: copia.descripcion} : {});
  sincronizar();
  window.addEventListener('load', () => {
    refrescarPresidentes();
    if (copia && puedeDesignar && selPres && [...selPres.options].some(o => o.value === String(copia.presidente_id))) selPres.value = String(copia.presidente_id);
  });
})();
</script>

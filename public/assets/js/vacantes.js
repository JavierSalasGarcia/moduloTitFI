/* Visor del observatorio de vacantes (/herramientas/vacantes). Solo lee: los datos llegan ya limpios y sin empresas. Todo se calcula aquí. */
(function () {
  'use strict';
  const raiz = document.getElementById('vac');
  if (!raiz) return;
  const $ = (s, p) => (p || raiz).querySelector(s), $$ = (s, p) => [...(p || raiz).querySelectorAll(s)];
  const el = (t, cls, txt) => { const n = document.createElement(t); if (cls) n.className = cls; if (txt !== undefined) n.textContent = txt; return n; };
  const svgEl = (t, at) => { const n = document.createElementNS('http://www.w3.org/2000/svg', t); for (const k in at) n.setAttribute(k, at[k]); return n; };
  const F = { fecha: 0, ent: 1, mun: 2, carreras: 3, smin: 4, smax: 5, nivel: 6, exp: 7, contrato: 8, jornada: 9, ingles: 10, situacion: 11, viaja: 12, incl: 13, titulo: 14, reqs: 15, fuente: 16 };
  const CENTRO = ['09', '13', '15', '17', '21', '22', '29'];
  const RAMPA = ['#DCE9DF', '#B5D0BC', '#86B093', '#4F8A63', '#2C5234'];
  const TIPOS = { software: 'Software', lenguaje: 'Lenguajes y tecnologías', norma: 'Normas, métodos y certificaciones', tecnica: 'Conocimientos técnicos', habilidad: 'Habilidades', idioma: 'Idiomas' };
  const nf = new Intl.NumberFormat('es-MX'), pesos = n => '$' + nf.format(Math.round(n));
  const pct = (a, b) => b ? Math.round(a * 100 / b) + ' %' : '—';
  const mediana = a => { if (!a.length) return 0; const s = [...a].sort((x, y) => x - y), m = s.length >> 1; return s.length % 2 ? s[m] : (s[m - 1] + s[m]) / 2; };
  let D = null, geoEstados = null; const geoMun = {};
  const estado = { vista: 'pais', sel: new Set(), tipo: 'software', metrica: 'n' };
  const base = raiz.dataset.base, datosUrl = raiz.dataset.datos;

  const campo = id => $('#vac-' + id);
  const valor = id => campo(id).value;

  function alcance() {
    if (estado.vista === 'centro') return CENTRO;
    if (estado.vista === 'metro') return $$('input[name="vac-metro"]:checked').map(x => x.value);
    if (estado.vista === 'estado') return [valor('estado')];
    return null;
  }
  const porMunicipio = () => estado.vista === 'metro' || estado.vista === 'estado';
  const region = v => porMunicipio() ? v[F.mun] : v[F.ent];
  const nombreRegion = c => c.length === 2 ? (D.estados[c] || [c])[0] : (D.municipios[c] || c);

  /** Filtra con todo menos la selección del mapa (para pintar el mapa) y con ella (para los tableros). */
  function filtrar() {
    const ents = alcance(), car = valor('carrera'), niv = valor('nivel'), exp = valor('experiencia'), req = valor('requisito'), ing = valor('ingles'),
      desde = valor('desde'), hasta = valor('hasta'), conSal = campo('salario').checked;
    const sinSel = D.v.filter(v => {
      if (ents && !ents.includes(v[F.ent])) return false;
      if (car && !v[F.carreras].split(',').includes(car)) return false;
      if (niv !== '' && v[F.nivel] !== +niv) return false;
      if (exp !== '' && v[F.exp] !== +exp) return false;
      if (req !== '' && !v[F.reqs].includes(+req)) return false;
      if (ing === 'si' && !D.dic.ingles[v[F.ingles]]) return false;
      if (ing === 'no' && D.dic.ingles[v[F.ingles]]) return false;
      if (desde && v[F.fecha] < desde) return false;
      if (hasta && v[F.fecha] > hasta) return false;
      if (conSal && !v[F.smin]) return false;
      return true;
    });
    const conSel = estado.sel.size ? sinSel.filter(v => estado.sel.has(region(v))) : sinSel;
    return { sinSel, conSel };
  }

  /* ---------- Mapa ---------- */
  async function geometria() {
    if (!porMunicipio()) {
      geoEstados = geoEstados || await (await fetch(base + 'estados.json')).json();
      return estado.vista === 'centro' ? geoEstados.filter(g => CENTRO.includes(g.c)) : geoEstados;
    }
    const ents = alcance(); let todo = [];
    for (const e of ents) {
      geoMun[e] = geoMun[e] || await (await fetch(base + 'mun_' + e + '.json')).json();
      todo = todo.concat(geoMun[e]);
    }
    return todo;
  }

  function metricas(filas) {
    const m = {};
    for (const v of filas) {
      const c = region(v); if (!c) continue;
      const r = m[c] || (m[c] = { n: 0, sal: [] }); r.n++;
      if (v[F.smin]) r.sal.push((v[F.smin] + (v[F.smax] || v[F.smin])) / 2);
    }
    return m;
  }
  function valorMetrica(r, g) {
    if (!r) return 0;
    if (estado.metrica === 'hab') return g.p ? r.n * 100000 / g.p : 0;
    if (estado.metrica === 'sal') return r.sal.length >= 3 ? mediana(r.sal) : 0;
    if (estado.metrica === 'part') { const t = D.todas_por_entidad[g.c]; return t ? r.n * 100 / t : 0; }
    return r.n;
  }
  const textoMetrica = x => estado.metrica === 'sal' ? pesos(x) : estado.metrica === 'hab' ? x.toFixed(1) : estado.metrica === 'part' ? x.toFixed(1) + ' %' : nf.format(x);

  async function pintarMapa(filas) {
    const caja = $('#vac-mapa'), g = await geometria(), m = metricas(filas);
    caja.textContent = '';
    if (!g.length) { caja.append(el('p', 'texto-suave', 'Elige al menos una entidad.')); return; }
    let x0 = 999, x1 = -999, y0 = 999, y1 = -999;
    for (const f of g) for (const a of f.g) for (const p of a) { if (p[0] < x0) x0 = p[0]; if (p[0] > x1) x1 = p[0]; if (p[1] < y0) y0 = p[1]; if (p[1] > y1) y1 = p[1]; }
    const k = Math.cos((y0 + y1) / 2 * Math.PI / 180), ancho = 1000, esc = ancho / ((x1 - x0) * k || 1), alto = Math.max(120, (y1 - y0) * esc);
    const svg = svgEl('svg', { viewBox: '0 0 ' + ancho + ' ' + Math.round(alto), role: 'group', 'aria-label': 'Mapa de vacantes. Cada región es un botón que se puede seleccionar.' });
    const valores = g.map(f => valorMetrica(m[f.c], f)).filter(x => x > 0).sort((a, b) => a - b);
    const cortes = [0.2, 0.4, 0.6, 0.8].map(q => valores.length ? valores[Math.min(valores.length - 1, Math.floor(q * valores.length))] : 0);
    const color = x => x <= 0 ? '#F4F4F1' : RAMPA[cortes.filter(c => x > c).length];
    const tip = $('#vac-tip');
    for (const f of g) {
      const d = f.g.map(a => 'M' + a.map(p => ((p[0] - x0) * k * esc).toFixed(1) + ' ' + ((y1 - p[1]) * esc).toFixed(1)).join('L') + 'Z').join('');
      const r = m[f.c], x = valorMetrica(r, f), n = r ? r.n : 0;
      const etiqueta = f.n + ': ' + nf.format(n) + (n === 1 ? ' vacante' : ' vacantes') + (estado.metrica !== 'n' && x ? ' · ' + textoMetrica(x) : '');
      const p = svgEl('path', { d, fill: color(x), tabindex: '0', role: 'button', 'aria-pressed': estado.sel.has(f.c) ? 'true' : 'false', 'aria-label': etiqueta, 'data-c': f.c });
      if (estado.sel.has(f.c)) p.classList.add('vac-sel');
      const alternar = () => { estado.sel.has(f.c) ? estado.sel.delete(f.c) : estado.sel.add(f.c); actualizar(); };
      p.addEventListener('click', alternar);
      p.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); alternar(); } });
      const mostrar = e => { tip.textContent = etiqueta; tip.hidden = false; const c = caja.getBoundingClientRect(), b = e.clientX !== undefined ? { x: e.clientX, y: e.clientY } : (q => ({ x: q.left + q.width / 2, y: q.top }))(p.getBoundingClientRect()); tip.style.left = Math.min(c.width - 180, Math.max(0, b.x - c.left + 12)) + 'px'; tip.style.top = (b.y - c.top - 34) + 'px'; };
      p.addEventListener('mousemove', mostrar); p.addEventListener('focus', mostrar);
      p.addEventListener('mouseleave', () => { tip.hidden = true; }); p.addEventListener('blur', () => { tip.hidden = true; });
      svg.append(p);
    }
    $$('.vac-sel', svg).forEach(p => svg.append(p));
    caja.append(svg);
    const ley = $('#vac-leyenda'); ley.textContent = '';
    ley.append(el('span', 'vac-ley-item')); ley.lastChild.append(Object.assign(el('i'), { style: 'background:#F4F4F1' }), document.createTextNode(' Sin vacantes'));
    if (valores.length) {
      const limites = [valores[0], ...cortes, valores[valores.length - 1]];
      RAMPA.forEach((c, i) => { if (i && limites[i] === limites[i + 1] && i < 4) return; const s = el('span', 'vac-ley-item'); const sw = el('i'); sw.style.background = c; s.append(sw, document.createTextNode(' ' + (i === 0 ? 'hasta ' + textoMetrica(limites[1]) : i === 4 ? 'más de ' + textoMetrica(limites[4]) : textoMetrica(limites[i]) + ' a ' + textoMetrica(limites[i + 1])))); ley.append(s); });
    }
  }

  /* ---------- Tableros ---------- */
  function barras(caja, pares, total, vacio, formato) {
    caja.textContent = '';
    if (!pares.length) { caja.append(el('p', 'texto-suave', vacio || 'Sin datos con estos filtros.')); return; }
    const max = Math.max(...pares.map(x => x[1])) || 1, lista = el('ol', 'vac-barras');
    for (const [nombre, n, extra] of pares) {
      const li = el('li'), b = el('span', 'vac-barra'), r = el('i');
      r.style.width = Math.max(2, n * 100 / max) + '%'; b.append(r);
      li.append(el('span', 'vac-nombre', nombre), b, el('span', 'vac-num', formato ? formato(n) : nf.format(n) + (total ? ' · ' + pct(n, total) : '') + (extra || '')));
      lista.append(li);
    }
    caja.append(lista);
  }
  function contar(filas, f) {
    const m = new Map();
    for (const v of filas) { const ks = f(v); for (const k of (Array.isArray(ks) ? ks : [ks])) if (k !== '' && k !== null && k !== undefined) m.set(k, (m.get(k) || 0) + 1); }
    return [...m.entries()].sort((a, b) => b[1] - a[1]);
  }
  const dic = (nombre, campoF, sinDato) => v => D.dic[nombre][v[campoF]] || sinDato;

  function tableros(filas) {
    const n = filas.length, sal = filas.filter(v => v[F.smin]).map(v => (v[F.smin] + (v[F.smax] || v[F.smin])) / 2);
    const conIngles = filas.filter(v => D.dic.ingles[v[F.ingles]]).length, lic = filas.filter(v => /Licenciatura|Maestr|Doctor/.test(D.dic.niveles[v[F.nivel]])).length;
    const exp = contar(filas.filter(v => D.dic.experiencias[v[F.exp]]), dic('experiencias', F.exp))[0];
    const k = $('#vac-kpis'); k.textContent = '';
    for (const [t, x, nota] of [['Vacantes', nf.format(n), estado.sel.size ? [...estado.sel].map(nombreRegion).join(', ') : 'con los filtros elegidos'],
      ['Salario mensual mediano', sal.length >= 3 ? pesos(mediana(sal)) : '—', nf.format(sal.length) + ' vacantes dicen el salario'],
      ['Piden inglés', pct(conIngles, n), nf.format(conIngles) + ' vacantes'], ['Piden licenciatura o posgrado', pct(lic, n), nf.format(lic) + ' vacantes'],
      ['Experiencia más pedida', exp ? exp[0] : '—', exp ? pct(exp[1], n) + ' de las vacantes' : '']]) {
      const c = el('div', 'vac-kpi'); c.append(el('span', 'vac-kpi-t', t), el('strong', '', x), el('small', '', nota)); k.append(c);
    }
    $('#vac-poca').hidden = n >= 30 || n === 0;

    // Requisitos por tipo
    const porReq = contar(filas, v => v[F.reqs]).map(([i, c]) => [D.requisitos[i][0], D.requisitos[i][1], c]);
    $$('#vac-tipos button').forEach(b => { const c = porReq.filter(r => r[0] === b.dataset.tipo).length; b.setAttribute('aria-pressed', b.dataset.tipo === estado.tipo ? 'true' : 'false'); b.textContent = TIPOS[b.dataset.tipo] + ' (' + c + ')'; });
    barras($('#vac-requisitos'), porReq.filter(r => r[0] === estado.tipo).slice(0, 20).map(r => [r[1], r[2]]), n, 'Ninguna vacante menciona requisitos de este tipo.');

    // Requisitos técnicos que aparecen juntos
    const tecnicos = new Set(D.requisitos.map((r, i) => r[0] !== 'habilidad' && r[0] !== 'idioma' ? i : -1).filter(i => i >= 0)), pares = new Map();
    for (const v of filas) { const r = v[F.reqs].filter(i => tecnicos.has(i)); for (let a = 0; a < r.length; a++) for (let b = a + 1; b < r.length; b++) { const key = r[a] + '|' + r[b]; pares.set(key, (pares.get(key) || 0) + 1); } }
    barras($('#vac-t-juntos'), [...pares.entries()].filter(p => p[1] >= 2).sort((a, b) => b[1] - a[1]).slice(0, 12).map(([key, c]) => [key.split('|').map(i => D.requisitos[+i][1]).join(' + '), c]), n, 'No hay pares de requisitos que se repitan con estos filtros.');

    // Carreras
    barras($('#vac-t-carreras'), contar(filas, v => v[F.carreras].split(',')).map(([c, x]) => [D.carreras[c] || c, x]), n);
    const salCar = Object.keys(D.carreras).map(c => { const s = filas.filter(v => v[F.smin] && v[F.carreras].split(',').includes(c)).map(v => (v[F.smin] + (v[F.smax] || v[F.smin])) / 2); return [D.carreras[c], s.length >= 3 ? mediana(s) : 0, s.length]; }).filter(x => x[1]).sort((a, b) => b[1] - a[1]);
    barras($('#vac-t-salcar'), salCar.map(x => [x[0] + ' (' + x[2] + ')', x[1]]), 0, 'Se necesitan al menos 3 vacantes con salario por carrera.', pesos);

    // Salarios por rango
    const rangos = [[0, 10000, 'Hasta $10,000'], [10000, 15000, '$10,001 a $15,000'], [15000, 20000, '$15,001 a $20,000'], [20000, 30000, '$20,001 a $30,000'], [30000, 40000, '$30,001 a $40,000'], [40000, 1e9, 'Más de $40,000']];
    barras($('#vac-t-salarios'), rangos.map(r => [r[2], sal.filter(s => s > r[0] && s <= r[1]).length]).filter(r => sal.length), sal.length, 'Ninguna vacante dice el salario.');

    barras($('#vac-t-nivel'), contar(filas, dic('niveles', F.nivel, 'No lo dice')), n);
    barras($('#vac-t-experiencia'), contar(filas, dic('experiencias', F.exp, 'No lo dice')), n);
    barras($('#vac-t-ingles'), contar(filas, v => D.dic.ingles[v[F.ingles]] ? 'Inglés ' + D.dic.ingles[v[F.ingles]].toLowerCase() : 'No lo pide'), n);
    barras($('#vac-t-contrato'), contar(filas, dic('contratos', F.contrato, 'No lo dice')), n);
    barras($('#vac-t-jornada'), contar(filas, dic('jornadas', F.jornada, 'No lo dice')), n);
    barras($('#vac-t-situacion'), contar(filas, dic('situaciones', F.situacion, 'No lo dice')), n);
    barras($('#vac-t-otros'), [['Pide disponibilidad para viajar', filas.filter(v => v[F.viaja]).length], ['Abierta a personas con discapacidad', filas.filter(v => v[F.incl]).length]].sort((a, b) => b[1] - a[1]), n);
    barras($('#vac-t-puestos'), contar(filas, v => D.dic.titulos[v[F.titulo]].toLowerCase().replace(/\s*\([^)]*\)/g, '').trim()).slice(0, 15).map(([t, c]) => [t.charAt(0).toUpperCase() + t.slice(1), c]), n);

    // Regiones (tabla equivalente al mapa)
    const m = metricas(filas), filasR = Object.entries(m).map(([c, r]) => [nombreRegion(c), r.n, r.sal.length >= 3 ? mediana(r.sal) : 0]).sort((a, b) => b[1] - a[1]);
    const tb = $('#vac-regiones tbody'); tb.textContent = '';
    $('#vac-regiones caption').textContent = porMunicipio() ? 'Vacantes por municipio' : 'Vacantes por entidad';
    for (const r of filasR.slice(0, 40)) { const tr = el('tr'); tr.append(el('td', '', r[0]), el('td', 'num', nf.format(r[1])), el('td', 'num', pct(r[1], n)), el('td', 'num', r[2] ? pesos(r[2]) : '—')); tb.append(tr); }
    if (!filasR.length) { const tr = el('tr'), td = el('td', 'texto-suave', 'Sin vacantes con estos filtros.'); td.colSpan = 4; tr.append(td); tb.append(tr); }

    // Por semana
    const semanas = contar(filas, v => { const d = new Date(v[F.fecha] + 'T12:00:00'); d.setDate(d.getDate() - ((d.getDay() + 6) % 7)); return d.toISOString().slice(0, 10); }).sort((a, b) => a[0] < b[0] ? -1 : 1).slice(-26);
    const cs = $('#vac-t-semanas'); cs.textContent = '';
    if (semanas.length) { const max = Math.max(...semanas.map(s => s[1])), w = el('div', 'vac-cols'); for (const [s, c] of semanas) { const col = el('div', 'vac-col'), b = el('i'); b.style.height = Math.max(3, c * 100 / max) + '%'; col.title = 'Semana del ' + s + ': ' + c + ' vacantes'; col.append(el('span', '', String(c)), b, el('small', '', s.slice(8) + '/' + s.slice(5, 7))); w.append(col); } cs.append(w); }
    else cs.append(el('p', 'texto-suave', 'Sin datos con estos filtros.'));

    estado.descarga = { porReq, n };
    contexto(filas);
  }

  /** Contexto de Data México: ocupados, egresados y empresas en la zona que se está viendo (a nivel de entidad). */
  function contexto(filas) {
    const C = D.contexto, caja = $('#vac-contexto');
    if (!C || !caja) return;
    caja.hidden = false;
    let ents = alcance();
    if (!porMunicipio() && estado.sel.size) ents = [...estado.sel];
    const suma = (nacional, porEnt) => { if (!ents) return nacional; let t = 0, hay = false; for (const e of ents) if (porEnt[e] !== undefined) { t += porEnt[e]; hay = true; } return hay ? t : null; };
    const num = x => x === null || x === undefined ? 'Sin dato' : nf.format(x);
    $('#vac-ctx-nota').textContent = (ents ? 'En ' + ents.map(e => (D.estados[e] || [e])[0]).join(', ') : 'En todo el país') + '. Personas ocupadas: promedio de ' + C.trimestres[0] + ' a ' + C.trimestres[1] + '. Empresas: ' + C.denue + '. No son vacantes: dicen cuánta gente trabaja y egresa en cada campo.';
    const car = valor('carrera'), tb = $('#vac-ctx-carreras tbody'); tb.textContent = '';
    for (const c of Object.keys(D.carreras)) {
      if (car && car !== c) continue;
      const o = C.ocupacion[c], g = C.egresados[c], tr = el('tr');
      tr.append(el('td', '', D.carreras[c]), el('td', 'num', nf.format(filas.filter(v => v[F.carreras].split(',').includes(c)).length)),
        el('td', 'num', o ? num(suma(o.nacional, o.entidades)) : 'Sin dato'), el('td', 'num', g ? num(suma(g.nacional, g.entidades)) : '—'),
        el('td', 'vac-ctx-ocup', o ? o.ocupaciones.join('; ') : ''));
      tb.append(tr);
    }
    const ts = $('#vac-ctx-sectores tbody'); ts.textContent = '';
    for (const s of Object.keys(C.sectores)) {
      const e = C.empresas[s] || {}, claves = ents || Object.keys(e), tr = el('tr');
      let emp = 0, per = 0; for (const k of claves) if (e[k]) { emp += e[k][0]; per += e[k][1]; }
      tr.append(el('td', '', C.sectores[s]), el('td', 'num', nf.format(emp)), el('td', 'num', nf.format(per))); ts.append(tr);
    }
  }

  async function actualizar() {
    const { sinSel, conSel } = filtrar();
    $('#vac-quitar').hidden = !estado.sel.size;
    $('#vac-seleccion').textContent = estado.sel.size ? 'Seleccionado: ' + [...estado.sel].map(nombreRegion).join(', ') + '.' : 'Haz clic en una región para ver solo sus vacantes; puedes elegir varias.';
    tableros(conSel);
    await pintarMapa(sinSel);
  }

  function cambiarVista(v) {
    estado.vista = v; estado.sel.clear();
    $$('#vac-vistas button').forEach(b => b.setAttribute('aria-pressed', b.dataset.vista === v ? 'true' : 'false'));
    $('#vac-op-metro').hidden = v !== 'metro'; $('#vac-op-estado').hidden = v !== 'estado';
    const part = $('#vac-metrica option[value="part"]'); part.disabled = porMunicipio(); if (porMunicipio() && estado.metrica === 'part') { estado.metrica = 'n'; campo('metrica').value = 'n'; }
    actualizar();
  }

  function descargar() {
    const d = estado.descarga; if (!d) return;
    const lineas = [['tipo', 'requisito', 'vacantes', 'porcentaje_de_las_vacantes_filtradas']].concat(d.porReq.map(r => [TIPOS[r[0]] || r[0], r[1], r[2], (r[2] * 100 / (d.n || 1)).toFixed(1)]));
    const csv = '\ufeff' + lineas.map(l => l.map(c => '"' + String(c).replace(/"/g, '""') + '"').join(',')).join('\r\n');
    const a = el('a'); a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' })); a.download = 'requisitos_vacantes.csv'; document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 2000);
  }

  fetch(datosUrl, { credentials: 'same-origin' }).then(r => r.json()).then(d => {
    D = d;
    if (!D.v || !D.v.length) { $('#vac-cargando').textContent = 'Todavía no hay datos del observatorio.'; return; }
    $('#vac-cargando').hidden = true; $('#vac-cuerpo').hidden = false;
    $$('#vac-vistas button').forEach(b => b.addEventListener('click', () => cambiarVista(b.dataset.vista)));
    $$('#vac-tipos button').forEach(b => b.addEventListener('click', () => { estado.tipo = b.dataset.tipo; actualizar(); }));
    $$('#vac-filtros select, #vac-filtros input').forEach(c => c.addEventListener('change', () => { if (c.id === 'vac-estado' || c.name === 'vac-metro') estado.sel.clear(); if (c.id === 'vac-metrica') estado.metrica = c.value; actualizar(); }));
    $('#vac-metrica').addEventListener('change', e => { estado.metrica = e.target.value; actualizar(); });
    $('#vac-quitar').addEventListener('click', () => { estado.sel.clear(); actualizar(); });
    $('#vac-limpiar').addEventListener('click', () => { $$('#vac-filtros select').forEach(s => { if (s.id !== 'vac-estado') { s.value = ''; s.dispatchEvent(new Event('change', { bubbles: true })); } }); $$('#vac-filtros input[type=date]').forEach(i => { i.value = ''; }); campo('salario').checked = false; estado.sel.clear(); actualizar(); });
    $('#vac-descargar').addEventListener('click', descargar);
    cambiarVista('pais');
  }).catch(() => { $('#vac-cargando').textContent = 'No se pudieron cargar los datos. Vuelve a intentarlo en un momento.'; });
})();

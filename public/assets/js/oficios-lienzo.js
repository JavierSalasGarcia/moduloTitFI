/*
 * Lienzo del oficio de la Subdirección: solo negritas y cursivas; las tablas se pegan con Ctrl+V (sin controles para crearlas o editarlas).
 * Más el selector de destinatarios reutilizables. El servidor vuelve a limpiar todo el HTML (Consejos\Services\Html::limpiar).
 */
(function () {
  'use strict';
  var ed = document.getElementById('lienzo');
  var campo = document.getElementById('cuerpo_html');
  if (!ed || !campo) return;
  var BLOQUES = { P: 1, DIV: 1, UL: 1, OL: 1, TABLE: 1, H1: 1, H2: 1, H3: 1, H4: 1, H5: 1, H6: 1, BLOCKQUOTE: 1, PRE: 1, LI: 1 };
  var DESCARTAR = { SCRIPT: 1, STYLE: 1, HEAD: 1, TITLE: 1, META: 1, LINK: 1, XML: 1, OBJECT: 1, IFRAME: 1, SVG: 1, IMG: 1, CANVAS: 1, NOSCRIPT: 1, TEMPLATE: 1 };
  var esc = function (s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); };

  function inline(n) {
    var s = '';
    n.childNodes.forEach(function (h) {
      if (h.nodeType === 3) { s += esc(h.nodeValue.replace(/ /g, ' ').replace(/\s+/g, ' ')); return; }
      if (h.nodeType !== 1 || DESCARTAR[h.tagName]) return;
      if (h.tagName === 'BR') { s += '<br>'; return; }
      if (BLOQUES[h.tagName]) { s += inline(h) + '<br>'; return; }
      var d = inline(h); if (!d.replace(/<[^>]*>/g, '').trim()) { s += d; return; }
      var st = (h.getAttribute('style') || '').toLowerCase();
      if (h.tagName === 'I' || h.tagName === 'EM' || st.indexOf('italic') > -1) d = '<i>' + d + '</i>';
      if (h.tagName === 'B' || h.tagName === 'STRONG' || /font-weight:\s*(bold|[6-9]00)/.test(st)) d = '<b>' + d + '</b>';
      s += d;
    });
    return s;
  }

  function bloques(n) {
    var out = '', pend = '';
    var vaciar = function () { if (pend.replace(/<[^>]*>/g, '').trim()) out += '<p>' + pend.trim() + '</p>'; pend = ''; };
    n.childNodes.forEach(function (h) {
      if (h.nodeType === 3) { pend += esc(h.nodeValue.replace(/ /g, ' ').replace(/\s+/g, ' ')); return; }
      if (h.nodeType !== 1 || DESCARTAR[h.tagName]) return;
      var t = h.tagName;
      if (t === 'TABLE') {
        vaciar(); var f = '';
        h.querySelectorAll('tr').forEach(function (tr) {
          if (tr.closest('table') !== h) return;
          var c = '';
          tr.querySelectorAll(':scope > td, :scope > th').forEach(function (td) {
            var tg = td.tagName.toLowerCase(), at = '';
            ['colspan', 'rowspan'].forEach(function (a) { var v = parseInt(td.getAttribute(a), 10); if (v > 1) at += ' ' + a + '="' + Math.min(v, 30) + '"'; });
            c += '<' + tg + at + '>' + (bloques(td) || '') + '</' + tg + '>';
          });
          if (c) f += '<tr>' + c + '</tr>';
        });
        if (f) out += '<table><tbody>' + f + '</tbody></table>';
      } else if (t === 'UL' || t === 'OL') {
        vaciar();
        h.querySelectorAll(':scope > li').forEach(function (li) { var c = inline(li).trim(); if (c.replace(/<[^>]*>/g, '').trim()) out += '<p>' + c + '</p>'; });
      } else if (BLOQUES[t]) {
        vaciar();
        if (Array.prototype.some.call(h.children, function (x) { return BLOQUES[x.tagName]; })) out += bloques(h);
        else { var c2 = inline(h).trim(); if (c2.replace(/<[^>]*>/g, '').trim()) out += (/^H\d$/.test(t) ? '<p><b>' + c2 + '</b></p>' : '<p>' + c2 + '</p>'); }
      } else { pend += inline({ childNodes: [h] }); }
    });
    vaciar(); return out;
  }

  function limpiarPegado(html) {
    var m = html.match(/<!--StartFragment-->([\s\S]*?)<!--EndFragment-->/);
    var doc = new DOMParser().parseFromString(m ? m[1] : html, 'text/html');
    return bloques(doc.body);
  }

  ed.addEventListener('paste', function (ev) {
    var cd = ev.clipboardData; if (!cd) return;
    var html = cd.getData('text/html'), txt = cd.getData('text/plain');
    ev.preventDefault();
    var limpio = html ? limpiarPegado(html) : '';
    if (!limpio.replace(/<[^>]*>/g, '').trim() && !/<table/.test(limpio)) limpio = txt.split(/\r?\n/).filter(function (l) { return l.trim(); }).map(function (l) { return '<p>' + esc(l.trim()) + '</p>'; }).join('');
    document.execCommand('insertHTML', false, limpio);
  });
  ed.addEventListener('drop', function (e) { e.preventDefault(); });
  ed.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && (e.key === 'u' || e.key === 'U')) e.preventDefault(); });

  document.querySelectorAll('[data-cmd]').forEach(function (b) {
    b.addEventListener('mousedown', function (e) { e.preventDefault(); });
    b.addEventListener('click', function () { ed.focus(); document.execCommand(b.dataset.cmd); });
  });

  // ---- destinatario y copias: el nombre se busca con el buscador universal de personas y llena cargo y correo
  var form = document.getElementById('form-oficio');
  var urlPersonas = form.dataset.urlPersonas, urlSugerencia = form.dataset.urlSugerencia;

  /** Typeahead sobre el campo de nombre; al elegir a alguien registrado llama alElegir(persona, sugerencia). */
  function buscadorNombre(entrada, lista, alElegir) {
    var temporizador = null, seq = 0;
    function cerrar() { lista.hidden = true; lista.textContent = ''; }
    function mostrar(personas) {
      lista.textContent = '';
      personas.forEach(function (p) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'dest-op';
        b.textContent = p.nombre; var c = document.createElement('small'); c.textContent = p.email; b.append(c);
        b.addEventListener('click', function () {
          cerrar();
          fetch(urlSugerencia + p.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); })
            .then(function (sug) { alElegir(p, sug && sug.ok ? sug : null); }).catch(function () { alElegir(p, null); });
        });
        lista.append(b);
      });
      lista.hidden = !personas.length;
    }
    entrada.addEventListener('input', function () {
      clearTimeout(temporizador); var q = entrada.value.trim();
      if (q.length < 2) { cerrar(); return; }
      var mia = ++seq;
      temporizador = setTimeout(function () {
        fetch(urlPersonas + '?q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
          .then(function (d) { if (mia === seq) mostrar(d.personas || []); }).catch(function () {});
      }, 220);
    });
    entrada.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
    document.addEventListener('click', function (e) { if (e.target !== entrada && !lista.contains(e.target)) cerrar(); });
  }

  var nombre = document.getElementById('dest-nombre'), cargo = document.getElementById('dest-cargo'), correo = document.getElementById('dest-correo');
  var aviso = document.getElementById('dest-aviso');
  function avisoCorreo() { aviso.hidden = correo.value.trim() !== '' || !!document.querySelector('#imp-filas .ccp-fila'); }
  correo.addEventListener('input', avisoCorreo); avisoCorreo();
  buscadorNombre(nombre, nombre.parentNode.querySelector('.dest-lista'), function (p, sug) {
    nombre.value = sug ? sug.nombre : p.nombre; correo.value = p.email || '';
    if (sug && sug.cargo && !cargo.value.trim()) cargo.value = sug.cargo;
    avisoCorreo(); cargo.focus();
  });

  // c.c.p.: filas de nombre y cargo (solo se imprimen)
  var filas = document.getElementById('ccp-filas'), cont = 0;
  function filaCcp(d) {
    var k = 'k' + (++cont);
    var f = document.createElement('div'); f.className = 'ccp-fila';
    var pos = document.createElement('div'); pos.className = 'dest-pos';
    var n = document.createElement('input'); n.type = 'text'; n.name = 'ccp[' + k + '][nombre]'; n.maxLength = 160; n.autocomplete = 'off';
    n.placeholder = 'Nombre (escribe para buscar)'; n.value = d.nombre || ''; n.setAttribute('aria-label', 'Nombre de la copia');
    var l = document.createElement('div'); l.className = 'dest-lista'; l.hidden = true; pos.append(n, l);
    var c = document.createElement('input'); c.type = 'text'; c.name = 'ccp[' + k + '][cargo]'; c.maxLength = 250; c.placeholder = 'Cargo'; c.value = d.cargo || ''; c.setAttribute('aria-label', 'Cargo de la copia');
    var x = document.createElement('button'); x.type = 'button'; x.className = 'btn btn-mini'; x.textContent = 'Quitar'; x.addEventListener('click', function () { f.remove(); });
    buscadorNombre(n, l, function (p, sug) { n.value = sug ? sug.nombre : p.nombre; if (sug && sug.cargo && !c.value.trim()) c.value = sug.cargo; c.focus(); });
    f.append(pos, c, x); filas.append(f); return n;
  }
  (JSON.parse(filas.dataset.iniciales || '[]')).forEach(filaCcp);
  document.getElementById('ccp-agregar').addEventListener('click', function () { filaCcp({}).focus(); });

  // Implicados: a quién le llega el oficio firmado (no se imprime). Al elegir a alguien se toma su correo; si se escribe a mano, queda el que se escriba.
  var imp = document.getElementById('imp-filas');
  function avisoImplicados() {
    var n = Array.prototype.filter.call(imp.children, function (f) { var i = f.querySelectorAll('input'), sin = i[0].value.trim() && !i[1].value.trim(); i[1].style.borderColor = sin ? '#b45309' : ''; return sin; }).length;
    avisoCorreo();
    document.getElementById('imp-aviso').textContent = n ? (n === 1 ? '1 persona sin correo' : n + ' personas sin correo') : '';
  }
  function filaImplicado(d) {
    var k = 'implicados[i' + (++cont) + ']', f = document.createElement('div'); f.className = 'ccp-fila';
    function campoDe(tipo, nombre, valor) { var i = document.createElement('input'); i.type = tipo; i.name = k + '[' + nombre + ']'; i.value = valor || ''; i.autocomplete = 'off'; return i; }
    var pos = document.createElement('div'); pos.className = 'dest-pos';
    var n = campoDe('text', 'nombre', d.nombre), c = campoDe('email', 'correo', d.correo), u = campoDe('hidden', 'usuario', d.usuario || ''), p = campoDe('hidden', 'profesor', d.profesor || '');
    n.maxLength = 160; n.placeholder = 'Nombre (escribe para buscar)'; n.setAttribute('aria-label', 'Nombre de la persona implicada');
    c.maxLength = 190; c.placeholder = 'Sin correo'; c.setAttribute('aria-label', 'Correo de la persona implicada');
    var l = document.createElement('div'); l.className = 'dest-lista'; l.hidden = true; pos.append(n, l);
    var x = document.createElement('button'); x.type = 'button'; x.className = 'btn btn-mini'; x.textContent = 'Quitar'; x.addEventListener('click', function () { f.remove(); avisoImplicados(); });
    buscadorNombre(n, l, function (q, sug) { n.value = sug ? sug.nombre : q.nombre; c.value = q.email || ''; u.value = q.id; p.value = (sug && sug.profesor_id) || ''; avisoImplicados(); });
    c.addEventListener('input', function () { u.value = ''; p.value = ''; });
    f.addEventListener('input', avisoImplicados);
    f.append(pos, c, x, u, p); imp.append(f); return n;
  }
  if (imp) {
    JSON.parse(imp.dataset.iniciales || '[]').forEach(filaImplicado); avisoImplicados();
    document.getElementById('imp-agregar').addEventListener('click', function () { filaImplicado({}).focus(); });
  }

  form.addEventListener('submit', function (e) {
    campo.value = ed.innerHTML;
    if (correo.value.trim() === '' && !confirm('El destinatario no tiene correo electrónico: al firmar, este oficio no se le enviará y tendrás que hacérselo llegar por otro medio. ¿Guardar así?')) { e.preventDefault(); correo.focus(); }
  });
})();

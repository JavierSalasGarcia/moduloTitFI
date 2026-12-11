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

  // ---- destinatarios y copias (c.c.p.): se cargan del buscador pero cada dato se edita en el oficio
  var caja = document.getElementById('dest-chips');
  var cajaCcp = document.getElementById('ccp-chips');
  var urlBuscar = ed.dataset.urlDestinatarios;
  var csrf = ed.dataset.csrf;
  var contador = 0;

  function campoTexto(nombre, valor, etiqueta, clase) {
    var c = document.createElement('input'); c.type = 'text'; c.name = nombre; c.value = valor || ''; c.maxLength = 250;
    c.placeholder = etiqueta; c.setAttribute('aria-label', etiqueta); if (clase) c.className = clase;
    return c;
  }
  /** Fila de un destinatario (modo 'dest') o de una copia (modo 'ccp'): arriba lo que se imprime, abajo el envío a la bandeja. */
  function chip(d, modo) {
    var ccp = modo === 'ccp', cont = ccp ? cajaCcp : caja;
    if (d.id && cont.querySelector('li[data-id="' + d.id + '"]')) return;
    if (!ccp && !d.id) return;
    var k = ccp ? 'k' + (++contador) : d.id;
    var pre = ccp ? 'ccp[' + k + ']' : null;
    var li = document.createElement('li'); li.className = 'dest-fila'; if (d.id) li.setAttribute('data-id', d.id);
    var of = document.createElement('div'); of.className = 'dest-fila-of';
    var t1 = document.createElement('small'); t1.textContent = 'Así aparece en el oficio';
    function par(etq, nombre, valor, ph) {
      var l = document.createElement('label'); l.append(document.createTextNode(etq));
      var i = document.createElement('input'); i.type = 'text'; i.name = nombre; i.value = valor || ''; i.maxLength = 250; i.placeholder = ph;
      l.append(i); return l;
    }
    var x = document.createElement('button'); x.type = 'button'; x.className = 'dest-quitar'; x.textContent = 'Quitar'; x.setAttribute('aria-label', 'Quitar a ' + d.nombre);
    x.addEventListener('click', function () { li.remove(); });
    of.append(t1, par('Nombre', ccp ? pre + '[nombre]' : 'dest_nombre[' + k + ']', d.nombre, 'Nombre con su grado'),
      par('Cargo', ccp ? pre + '[cargo]' : 'dest_cargo[' + k + ']', d.cargo, 'Cargo en este oficio'), x);
    if (!ccp) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'destinatarios[]'; h.value = d.id; of.append(h); }
    else if (d.id) { var hi = document.createElement('input'); hi.type = 'hidden'; hi.name = pre + '[id]'; hi.value = d.id; of.append(hi); }
    var env = document.createElement('div'); env.className = 'dest-fila-env';
    var t2 = document.createElement('small'); t2.textContent = 'Envío'; t2.style.flexBasis = '100%';
    var etq = document.createElement('label');
    var cb = document.createElement('input'); cb.type = 'checkbox'; cb.name = ccp ? pre + '[bandeja]' : 'dest_bandeja[' + k + ']'; cb.value = '1';
    cb.checked = d.bandeja !== false && (!ccp || !!d.id);
    if (ccp && !d.id) cb.disabled = true;
    etq.append(cb, document.createTextNode(ccp && !d.id ? 'Solo texto: se imprime, sin envío' : 'Enviarlo también a su bandeja de Oficios'));
    env.append(t2, etq);
    li.append(of, env); cont.append(li);
  }
  (JSON.parse(caja.dataset.iniciales || '[]')).forEach(function (d) { chip(d, 'dest'); });
  (JSON.parse(cajaCcp.dataset.iniciales || '[]')).forEach(function (c) { chip({ id: c.catalogo_id || 0, nombre: c.nombre, cargo: c.cargo, dependencia: c.dependencia, bandeja: !!c.bandeja }, 'ccp'); });

  /** Agrega al catálogo un profesor del directorio que aún no está, ya enlazado a su registro. */
  function agregarProfesor(d, alTerminar) {
    var fd = new URLSearchParams();
    fd.set('_csrf', csrf); fd.set('nombre', d.nombre); fd.set('cargo', d.cargo || ''); fd.set('dependencia', d.dependencia || ''); fd.set('profesor_id', d.profesor_id);
    fetch(document.getElementById('dest-nuevo').dataset.url, { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json(); }).then(function (x) { if (x.ok) { alTerminar(x.destinatario); } else { alert(x.error || 'No se pudo agregar.'); } })
      .catch(function () { alert('No se pudo agregar.'); });
  }
  /** Buscador de personas del catálogo, grupos y directorio. */
  function buscador(entrada, lista, modo, permiteGrupos) {
    var temporizador = null;
    function mostrar(r) {
      lista.textContent = '';
      r.forEach(function (d) {
        if (!permiteGrupos && d.tipo === 'grupo') return;
        var b = document.createElement('button'); b.type = 'button'; b.className = 'dest-op';
        b.textContent = d.nombre + (d.cargo ? ' — ' + d.cargo : '') + (d.dependencia ? ' (' + d.dependencia + ')' : '');
        if (d.tipo === 'grupo') b.textContent = '👥 ' + b.textContent;
        b.addEventListener('click', function () {
          lista.hidden = true;
          if (d.id) { chip(d, modo); entrada.value = ''; entrada.focus(); return; }
          agregarProfesor(d, function (nuevo) { chip(nuevo, modo); entrada.value = ''; entrada.focus(); });
        });
        lista.append(b);
      });
      lista.hidden = !lista.childNodes.length;
    }
    function cargar() {
      fetch(urlBuscar + '?q=' + encodeURIComponent(entrada.value.trim()), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (d) { mostrar(d.destinatarios || []); }).catch(function () {});
    }
    entrada.addEventListener('input', function () { clearTimeout(temporizador); temporizador = setTimeout(cargar, 200); });
    entrada.addEventListener('focus', cargar);
    document.addEventListener('click', function (e) { if (!lista.contains(e.target) && e.target !== entrada) lista.hidden = true; });
  }
  var buscar = document.getElementById('dest-buscar');
  buscador(buscar, document.getElementById('dest-lista'), 'dest', true);
  var buscarCcp = document.getElementById('ccp-buscar');
  buscador(buscarCcp, document.getElementById('ccp-lista'), 'ccp', false);
  function ccpTexto() {
    var t = buscarCcp.value.trim(); if (!t) return;
    chip({ id: 0, nombre: t, cargo: '' }, 'ccp'); buscarCcp.value = ''; document.getElementById('ccp-lista').hidden = true;
  }
  document.getElementById('ccp-texto').addEventListener('click', ccpTexto);
  buscarCcp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); ccpTexto(); } });

  var nuevo = document.getElementById('dest-nuevo');
  var msg = document.getElementById('dest-nuevo-msg');
  var libre = document.getElementById('dest-nuevo-libre');
  var destino = 'dest', elegido = { usuario: 0, correo: '' };
  function cerrarNuevo() {
    nuevo.querySelectorAll('.sp-x').forEach(function (x) { x.click(); });
    nuevo.querySelectorAll('input[type=text][name=nombre]').forEach(function (i) { i.value = ''; });
    libre.style.display = 'none'; elegido = { usuario: 0, correo: '' }; nuevo.hidden = true; msg.textContent = '';
  }
  function crear(datos) {
    var fd = new URLSearchParams(); fd.set('_csrf', csrf);
    Object.keys(datos).forEach(function (k) { if (datos[k]) fd.set(k, datos[k]); });
    return fetch(nuevo.dataset.url, { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json(); }).then(function (d) { if (!d.ok) throw new Error(d.error || 'No se pudo agregar.'); return d.destinatario; });
  }
  // Persona elegida con SelectorPersonas: con cuenta se agrega de inmediato; un correo sin cuenta pide su nombre.
  nuevo.addEventListener('sp:agregar', function (e) {
    var p = e.detail || {}; msg.textContent = '';
    if (p.libre) { elegido = { usuario: 0, correo: p.email || '' }; libre.style.display = 'grid'; libre.querySelector('input').focus(); return; }
    elegido = { usuario: p.id || 0, correo: '' };
    if (!elegido.usuario) return;
    fetch(nuevo.dataset.sugerencia + elegido.usuario, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (s) {
      if (!s.ok) throw new Error('No se pudo leer a la persona.');
      return crear({ nombre: s.nombre, cargo: s.cargo, dependencia: s.dependencia, usuario_id: elegido.usuario, profesor_id: s.profesor_id });
    }).then(function (dd) { chip(dd, destino); cerrarNuevo(); }).catch(function (er) { msg.textContent = er.message; });
  });
  nuevo.addEventListener('sp:quitar', function () { elegido = { usuario: 0, correo: '' }; libre.style.display = 'none'; });
  [document.getElementById('dest-nuevo-abrir'), document.getElementById('ccp-nuevo-abrir')].forEach(function (b) {
    b.addEventListener('click', function () {
      var antes = nuevo.hidden || destino !== b.getAttribute('data-destino');
      destino = b.getAttribute('data-destino'); b.after(nuevo);
      nuevo.hidden = !antes; if (antes) nuevo.querySelector('input').focus(); else cerrarNuevo();
    });
  });
  document.getElementById('dest-nuevo-guardar').addEventListener('click', function () {
    msg.textContent = '';
    crear({ nombre: libre.querySelector('input').value, correo: elegido.correo }).then(function (dd) { chip(dd, destino); cerrarNuevo(); })
      .catch(function (er) { msg.textContent = er.message; });
  });

  document.getElementById('form-oficio').addEventListener('submit', function (e) {
    campo.value = ed.innerHTML;
    var alu = document.getElementById('alumnos-activo');
    if (!caja.querySelector('input[name="destinatarios[]"]') && !(alu && alu.checked)) { e.preventDefault(); alert('Elige al menos un destinatario o dirige el oficio al alumnado.'); buscar.focus(); }
  });
})();

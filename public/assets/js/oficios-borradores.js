/* Borradores compartidos de oficios (docs/OFICIOS.md): guardado automático sin pisar a la otra persona, cambios, filas y columnas de las tablas,
 * y sondeo de la lista. El pegado, las negritas y el buscador de personas son de oficios-lienzo.js. */
(function () {
  'use strict';
  var bd = document.getElementById('bd'); if (!bd) return;
  var id = bd.dataset.id, base = bd.dataset.base, token = bd.dataset.token, huella = bd.dataset.huella;
  var form = document.getElementById('form-oficio'), ed = document.getElementById('lienzo'), est = document.getElementById('bd-estado');
  var $ = function (x) { return document.getElementById(x); };

  // ---- la lista conserva su posición al pasar de un oficio a otro
  var CLAVE = 'bd-lista-y';
  function items() { return document.querySelector('.bd-items'); }
  function enVista() { var a = items() && items().querySelector('[aria-current]'); if (a) { var c = items(), r = a.getBoundingClientRect(), q = c.getBoundingClientRect(); if (r.top < q.top || r.bottom > q.bottom) c.scrollTop += r.top - q.top - 60; } }
  try { items().scrollTop = +sessionStorage.getItem(CLAVE) || 0; } catch (e) { /* sin almacenamiento */ }
  enVista();
  window.addEventListener('pagehide', function () { try { sessionStorage.setItem(CLAVE, items().scrollTop); } catch (e) { /* igual */ } });

  function post(url, cuerpo) {
    cuerpo.set('_csrf', bd.dataset.csrf);
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: cuerpo }).then(function (r) { return r.json().catch(function () { throw new Error('No hubo respuesta del servidor.'); }).then(function (d) { d.codigo = r.status; return d; }); });
  }

  // ---- guardado automático
  var guardado = '', visto = '', quieto = 0, enCurso = null, conflicto = null, error = '', salir = false, ultimaTecla = 0;
  function datos() { var f = new FormData(form); f.set('cuerpo_html', ed.innerHTML); return f; }
  function foto() { return form ? new URLSearchParams(datos()).toString() : ''; }
  function pendiente() { return !!form && foto() !== guardado; }
  function decir(t, mal) { if (est) { est.textContent = t; est.className = 'bd-estado' + (mal ? ' mal' : ''); } }
  function crecer() { form.querySelectorAll('textarea').forEach(function (t) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; }); }

  function guardar() {
    if (!form || conflicto) return Promise.resolve(!conflicto);
    if (enCurso) return enCurso.then(function () { return guardar(); });
    if (!pendiente()) return Promise.resolve(true);
    var mia = foto(), f = datos(); f.set('token', token); decir('Guardando…');
    enCurso = post(form.action, f).then(function (d) {
      if (d.ok) { token = d.token; guardado = mia; error = ''; hoja(d.hoja); decir('Guardado a las ' + d.hora); return true; }
      if (d.conflicto) { chocar(d); return false; }
      error = mia; decir('Sin guardar: ' + (d.error || 'intenta de nuevo'), true); return false;
    }).catch(function () { error = ''; decir('Sin conexión: se guardará en cuanto regrese', true); return false; }).then(function (ok) { enCurso = null; return ok; });
    return enCurso;
  }
  function hoja(h) {
    $('h-fecha').textContent = h.fecha; $('h-numero').textContent = h.numero; $('h-lema').textContent = h.lema;
    var c = $('h-firmas'); c.textContent = '';
    h.firmantes.forEach(function (x) { var d = document.createElement('div'), s = document.createElement('small'); s.textContent = x.cargo; d.append(x.nombre, document.createElement('br'), s); c.append(d); });
  }
  function boton(t, fn, principal) { var b = document.createElement('button'); b.type = 'button'; b.className = 'btn' + (principal ? ' btn-primario' : ''); b.textContent = t; b.addEventListener('click', fn); return b; }
  /** La otra persona guardó antes: nada se pierde; quien escribe decide. */
  function chocar(d) {
    conflicto = d; decir('Sin guardar', true);
    var c = $('bd-conflicto'), p = document.createElement('p'), dif = document.createElement('div'), acc = document.createElement('div');
    p.style.margin = '0'; p.textContent = d.quien + (d.editable ? ' cambió este oficio mientras lo editabas. Lo tuyo sigue aquí, sin guardar. En verde, lo que tienes tú; tachado, lo que dice su versión.' : ' ya lo movió de borrador. Copia lo que necesites de tu texto antes de recargar.');
    dif.className = 'dif'; dif.innerHTML = d.diferencia; acc.className = 'acc';
    if (d.editable) acc.append(boton('Guardar lo mío', function () { token = d.token; cerrar(); guardar(); }, true));
    acc.append(boton(d.editable ? 'Quedarme con su versión' : 'Recargar', function () { if (confirm('Se descarta lo que escribiste desde el último guardado. ¿Continuar?')) { salir = true; location.reload(); } }));
    function cerrar() { conflicto = null; c.hidden = true; }
    c.textContent = ''; c.append(p, dif, acc); c.hidden = false; c.scrollIntoView({ block: 'center' });
  }

  if (form) {
    crecer(); guardado = visto = foto();
    form.addEventListener('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); guardar(); }, true);
    form.addEventListener('input', function () { ultimaTecla = Date.now(); crecer(); });
    setInterval(function () {   // se compara lo que hay en pantalla: también cuenta lo que llena el buscador o cambian los botones
      var a = foto();
      if (a !== visto) { visto = a; quieto = Date.now(); crecer(); if (!conflicto && !enCurso) decir('Escribiendo…'); return; }
      if (a !== guardado && a !== error && !conflicto && !enCurso && Date.now() - quieto > 1200) guardar();
    }, 500);
    window.addEventListener('beforeunload', function (e) { if (!salir && (pendiente() || enCurso)) { e.preventDefault(); e.returnValue = ''; } });
    // Cualquier enlace de esta pantalla espera a que se guarde.
    bd.addEventListener('click', function (e) {
      var a = e.target.closest('a[href]'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey || (!pendiente() && !enCurso)) return;
      var v = a.target === '_blank' ? window.open('about:blank', '_blank') : null;
      e.preventDefault(); guardar().then(function (ok) { if (v) { if (ok) v.location = a.href; else v.close(); } else if (ok || confirm('Hay cambios sin guardar. ¿Salir sin guardarlos?')) { salir = true; location.href = a.href; } });
    });
  }
  var env = $('bd-enviar');
  if (env) env.addEventListener('submit', function (e) {
    e.preventDefault();
    guardar().then(function (ok) {
      if (!ok) { alert('Primero hay que resolver lo que falta por guardar.'); return; }
      var sin = '', filas = $('imp-filas') ? Array.prototype.map.call($('imp-filas').children, function (f) { var i = f.querySelectorAll('input'); return [i[0].value.trim(), i[1].value.trim()]; }).filter(function (p) { return p[0]; }) : [];
      var faltan = filas.filter(function (p) { return !p[1]; }).map(function (p) { return p[0]; });
      if (faltan.length) sin = 'Sin correo, así que no les llegará por ese medio: ' + faltan.join(', ') + '. ';
      else if (form && !filas.length && $('dest-correo').value.trim() === '') sin = 'El destinatario no tiene correo: habrá que entregárselo por otro medio. ';
      if (confirm(sin + 'Tomará su número de oficio y pasará a firma. ¿Enviar?')) { salir = true; env.submit(); }
    });
  });

  // ---- cambios: versiones y comparación
  var panel = $('bd-cambios'), abre = $('bd-cambios-abrir'), version = 0;
  function cambios(v) {
    return fetch(base + '/cambios' + (v ? '?v=' + v : ''), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      var c = $('bd-vers'); c.textContent = ''; version = d.version;
      d.versiones.forEach(function (x) { var b = boton((x.original ? 'Original · ' : '') + x.quien + ' · ' + x.en, function () { cambios(x.id); }); if (x.id === d.version) { b.setAttribute('aria-current', 'true'); b.style.borderColor = '#2c5234'; b.style.fontWeight = '700'; } c.append(b); });
      if (d.html) $('bd-dif').innerHTML = d.html; else $('bd-dif').textContent = d.versiones.length ? 'Así estaba antes del primer cambio.' : 'Nadie lo ha cambiado desde que se creó.';
      $('bd-recuperar').hidden = !form || d.actual || !d.version;
    });
  }
  if (abre) abre.addEventListener('click', function () { var a = panel.hidden; (a ? guardar().then(function () { return cambios(); }) : Promise.resolve()).then(function () { panel.hidden = !a; abre.setAttribute('aria-expanded', String(a)); }); });
  if ($('bd-recuperar')) $('bd-recuperar').addEventListener('click', function () {
    if (!confirm('El oficio volverá a decir lo que decía en esa versión. Lo actual queda en Cambios. ¿Continuar?')) return;
    var f = new FormData(); f.set('v', version); f.set('token', token);
    post(base + '/cambios/recuperar', f).then(function (d) { if (d.ok) { salir = true; location.reload(); } else alert(d.error); });
  });

  // ---- tablas: agregar y quitar filas y columnas, también con celdas combinadas
  var barra = $('bd-tabla');
  function celda() { var s = getSelection(), n = s.anchorNode; n = n && (n.nodeType === 1 ? n : n.parentNode); var c = n && n.closest ? n.closest('td,th') : null; return c && ed.contains(c) ? c : null; }
  function malla(t) {
    var g = [];
    Array.prototype.forEach.call(t.rows, function (tr, r) {
      g[r] = g[r] || []; var c = 0;
      Array.prototype.forEach.call(tr.cells, function (x) {
        while (g[r][c]) c++;
        for (var i = 0; i < x.rowSpan && r + i < t.rows.length; i++) { g[r + i] = g[r + i] || []; for (var j = 0; j < x.colSpan; j++) g[r + i][c + j] = x; }
        c += x.colSpan;
      });
    });
    return g;
  }
  function nueva(x, filas, cols) { var n = document.createElement(x.tagName); n.innerHTML = '<br>'; if (filas > 1) n.rowSpan = filas; if (cols > 1) n.colSpan = cols; return n; }
  function unicas(l) { return l.filter(function (x, i) { return x && l.indexOf(x) === i; }); }
  var ops = {
    fila: function (t, g, r, c, x) {
      r += x.rowSpan - 1; var tr = document.createElement('tr');
      unicas(g[r]).forEach(function (y) { if (g[r + 1] && g[r + 1].indexOf(y) > -1) y.rowSpan++; else tr.append(nueva(y, 1, y.colSpan)); });
      t.rows[r].after(tr);
    },
    columna: function (t, g, r, c, x) {
      c += x.colSpan - 1;
      unicas(g.map(function (f) { return f[c]; })).forEach(function (y) { var f = g.find(function (z) { return z[c] === y; }); if (f[c + 1] === y) y.colSpan++; else y.after(nueva(y, y.rowSpan, 1)); });
    },
    'quitar-fila': function (t, g, r) {
      unicas(g[r]).forEach(function (y) {
        if (y.rowSpan < 2) return;
        if (y.parentNode === t.rows[r]) {   // empieza aquí y sigue abajo: baja a la fila siguiente
          var i = g[r].indexOf(y), despues = null; for (var k = i + y.colSpan; k < g[r + 1].length; k++) if (g[r + 1][k].parentNode === t.rows[r + 1]) { despues = g[r + 1][k]; break; }
          t.rows[r + 1].insertBefore(y, despues);
        }
        y.rowSpan--;
      });
      t.rows[r].remove(); if (!t.rows.length) t.remove();
    },
    'quitar-columna': function (t, g, r, c) {
      unicas(g.map(function (f) { return f[c]; })).forEach(function (y) { if (y.colSpan > 1) y.colSpan--; else y.remove(); });
      Array.prototype.slice.call(t.rows).forEach(function (f) { if (!f.cells.length) f.remove(); }); if (!t.rows.length) t.remove();
    }
  };
  if (barra) {
    document.addEventListener('selectionchange', function () { barra.hidden = !celda(); });
    barra.querySelectorAll('button').forEach(function (b) {
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', function () {
        var x = celda(); if (!x) return; var t = x.closest('table'), g = malla(t), r = x.parentNode.rowIndex; ops[b.dataset.tabla](t, g, r, g[r].indexOf(x), x);
        barra.hidden = !celda();
      });
    });
  }

  // ---- lo que hace la otra persona
  function refrescarLista() {
    return fetch(location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
      var n = new DOMParser().parseFromString(h, 'text/html').getElementById('bd-lista'), v = $('bd-lista'); if (!n) return;
      if (v.contains(document.activeElement) && document.activeElement.name === 'q') return;   // está buscando: se actualiza después
      var y = items().scrollTop; v.replaceWith(n); items().scrollTop = y; return true;
    });
  }
  function sondear() {
    if (document.hidden) return;
    var mio = token, h0 = huella;
    fetch(bd.dataset.estado + (id ? '?id=' + id : ''), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { if (!r.ok) throw new Error(); return r.json(); }).then(function (d) {
      var p = $('bd-presentes'); if (p && d.presentes) { p.hidden = !d.presentes.length; p.textContent = d.presentes.join(' y ') + (d.presentes.length > 1 ? ' también lo tienen abierto.' : ' también lo tiene abierto.'); }
      if (id && d.token && d.token !== mio && mio === token && !enCurso && !conflicto) {
        if (!pendiente() && Date.now() - ultimaTecla > 8000) { salir = true; location.reload(); return; }
        if (!pendiente() && est) decir((d.quien || 'Otra persona') + ' lo acaba de cambiar; se actualizará en unos segundos');
      }
      if (d.huella !== h0) refrescarLista().then(function (ok) { if (ok) huella = d.huella; });
    }).catch(function () {});
  }
  setInterval(sondear, 10000);
  document.addEventListener('visibilitychange', sondear);
})();

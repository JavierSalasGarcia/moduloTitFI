/* Firma con área delimitada (Titulación): muestra el PDF con PDF.js, deja marcar, mover y redimensionar el recuadro de la firma,
 * captura el garabato (OficioTrazo) o lo recibe del celular por QR, y llena el formulario con el área en puntos PDF
 * (página desde 0; x, y desde la esquina superior izquierda). */
(function (global) {
  'use strict';
  var MIN_W = 60, MIN_H = 22;

  var MM = 72 / 25.4;

  /* Recuadro de las posiciones fijas de Firmas (FirmaAutografaPdf: bloque de 62 × 27 mm que se apila hacia arriba). */
  function fija(a, paginas) {
    var p = a.pagina === 'primera' ? 0 : paginas.length - 1, pg = paginas[p], w = 62 * MM, h = 27 * MM;
    var x = a.posicion === 'abajo_izquierda' ? 12 * MM : (a.posicion === 'abajo_centro' ? (pg.w - w) / 2 : pg.w - w - 12 * MM);
    return { p: p, x: x, y: Math.max(10 * MM, pg.h - 58 * MM - (a.nivel || 0) * h), w: w, h: h, nombre: a.nombre };
  }
  function seEnciman(a, b) { return a.p === b.p && a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h; }

  /* Visor de un PDF con el recuadro de la firma. o = {visor, msg, texto(t), pdf, worker, sugerida, ocupadas, mover}
   * sugerida: recuadro en puntos o 'auto' (abajo a la derecha, sin encimarse con las firmas anteriores).
   * fijo: el recuadro ya está asignado y no se mueve (acuerdos de evaluación).
   * mover: la página se desplaza con el dedo; el recuadro se arrastra o se lleva con un toque a otro lugar.
   * agregar: botón «Firmar también en otro lugar»; con él, la misma firma puede ir en varios recuadros del documento (máximo 20).
   * Devuelve {area(), areas()}: página desde 0 y x, y, w, h en puntos; areas() trae todos los recuadros. */
  function montarVisor(o) {
    var lib = global.pdfjsLib || global['pdfjs-dist/build/pdf'];
    var visor = o.visor, msg = o.msg, texto = o.texto;
    var paginas = [], area = null, caja = null;   // area y caja: el recuadro activo
    var lugares = [], MAX = 20;                    // {a: área, c: caja} de cada recuadro

    function guardarActivo() { lugares.forEach(function (l) { if (l.c === caja) l.a = area; }); }
    function activar(el) {
      if (el === caja) return;
      guardarActivo();
      lugares.forEach(function (l) { if (l.c === el) { area = l.a; caja = l.c; } });
      marcar();
    }
    function marcar() {
      lugares.forEach(function (l) {
        l.c.style.borderWidth = lugares.length > 1 && l.c === caja ? '3px' : '2px';
        var x = l.c.querySelector('.quitar'); if (x) x.hidden = lugares.length < 2;
      });
      if (o.agregar) o.agregar.disabled = lugares.length >= MAX;
    }
    function quitar(el) {
      if (lugares.length < 2) return;
      guardarActivo();
      lugares = lugares.filter(function (l) { return l.c !== el; });
      el.remove();
      var u = lugares[lugares.length - 1]; area = u.a; caja = u.c;
      marcar(); pintarCaja();
    }
    // Otro recuadro del mismo tamaño, a la mitad de lo que se está viendo y sin encimarse con los que ya hay.
    function agregar() {
      if (!area || lugares.length >= MAX) return;
      guardarActivo();
      var centro = visor.getBoundingClientRect(), medio = centro.top + centro.height / 2, p = area.p, dist = Infinity;
      paginas.forEach(function (pg, i) {
        var r = pg.capa.getBoundingClientRect(), d = medio < r.top ? r.top - medio : (medio > r.bottom ? medio - r.bottom : 0);
        if (d < dist) { dist = d; p = i; }
      });
      var pg = paginas[p], r = pg.capa.getBoundingClientRect(), w = Math.min(area.w, pg.w), h = Math.min(area.h, pg.h);
      var y0 = Math.max(0, Math.min((medio - r.top) / pg.esc - h / 2, pg.h - h)), nuevo = null;
      var aire = 30 / pg.esc;   // separación para que la esquina de un recuadro no tape la «×» de otro
      for (var n = 0; n < 60 && !nuevo; n++) {
        var y = y0 + (n % 2 ? -1 : 1) * Math.ceil(n / 2) * (h + aire) / 2, c = { p: p, x: (pg.w - w) / 2, y: y, w: w, h: h };
        if (y >= 0 && y <= pg.h - h && !lugares.some(function (l) { return seEnciman(l.a, { p: p, x: c.x - aire, y: c.y - aire, w: w + 2 * aire, h: h + 2 * aire }); })) nuevo = c;
      }
      area = nuevo || { p: p, x: (pg.w - w) / 2, y: y0, w: w, h: h }; caja = null;
      pintarCaja();
    }
    if (o.agregar) o.agregar.addEventListener('click', agregar);

    function pintarCaja() {
      if (!area || !paginas[area.p]) return;
      var pg = paginas[area.p];
      if (!caja) {
        caja = document.createElement('div');
        caja.setAttribute('role', 'img'); caja.setAttribute('aria-label', 'Área de tu firma');
        caja.style.cssText = 'position:absolute;border:2px solid #2C5234;background:rgba(44,82,52,.12);cursor:move;touch-action:none;box-sizing:border-box';
        var et = document.createElement('span');
        et.textContent = 'Tu firma';
        et.style.cssText = 'position:absolute;left:4px;top:2px;font:600 11px sans-serif;color:#2C5234;pointer-events:none';
        var asa = document.createElement('span');
        asa.className = 'asa';
        asa.style.cssText = 'position:absolute;right:-7px;bottom:-7px;width:14px;height:14px;background:#2C5234;border-radius:3px;cursor:nwse-resize' + (o.mover ? ';right:-11px;bottom:-11px;width:22px;height:22px' : '');
        caja.appendChild(et);
        if (o.fijo) caja.style.cursor = 'default'; else { caja.appendChild(asa); manipular(caja); }
        if (o.agregar) {
          var x = document.createElement('button'), esta = caja;
          x.type = 'button'; x.className = 'quitar'; x.textContent = '×'; x.hidden = true;
          x.setAttribute('aria-label', 'Quitar este lugar de tu firma');
          x.style.cssText = 'position:absolute;right:-12px;top:-12px;width:26px;height:26px;padding:0;border:0;border-radius:50%;background:#b91c1c;color:#fff;font:700 17px/26px sans-serif;cursor:pointer';
          x.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
          x.addEventListener('click', function (e) { e.stopPropagation(); quitar(esta); });
          caja.appendChild(x);
        }
        lugares.push({ a: area, c: caja }); marcar();
      }
      if (caja.parentNode !== pg.capa) pg.capa.appendChild(caja);
      caja.style.left = (area.x * pg.esc) + 'px'; caja.style.top = (area.y * pg.esc) + 'px';
      caja.style.width = (area.w * pg.esc) + 'px'; caja.style.height = (area.h * pg.esc) + 'px';
      guardarActivo();
      texto(lugares.length > 1 ? 'Tu firma va en ' + lugares.length + ' lugares: ' + enPaginas() + '. Mueve cada recuadro a su sitio; con la «×» quitas el que sobre.' : o.fijo ? 'Tu firma va en la página ' + (area.p + 1) + ' de ' + paginas.length + ', en el recuadro con tu nombre.' : o.mover ? 'Tu firma va en la página ' + (area.p + 1) + ' de ' + paginas.length + '. Arrastra el recuadro, cambia su tamaño desde la esquina o toca otro lugar para llevarlo ahí.'
        : 'Área marcada en la página ' + (area.p + 1) + '. Puedes moverla, cambiarle el tamaño desde la esquina o arrastrar otra en cualquier página.');
    }

    function enPaginas() {
      var ps = lugares.map(function (l) { return l.a.p + 1; }).filter(function (p, i, t) { return t.indexOf(p) === i; }).sort(function (a, b) { return a - b; });
      return ps.length === 1 ? 'página ' + ps[0] : 'páginas ' + ps.slice(0, -1).join(', ') + ' y ' + ps[ps.length - 1];
    }

    function limitar() {
      var pg = paginas[area.p];
      area.w = Math.max(MIN_W, Math.min(area.w, pg.w)); area.h = Math.max(MIN_H, Math.min(area.h, pg.h));
      area.x = Math.max(0, Math.min(area.x, pg.w - area.w)); area.y = Math.max(0, Math.min(area.y, pg.h - area.h));
    }

    function manipular(el) {
      var ini = null;
      el.addEventListener('pointerdown', function (e) {
        e.preventDefault(); e.stopPropagation(); activar(el); el.setPointerCapture(e.pointerId);
        ini = { x: e.clientX, y: e.clientY, a: { x: area.x, y: area.y, w: area.w, h: area.h }, redim: e.target.className === 'asa' };
      });
      el.addEventListener('pointermove', function (e) {
        if (!ini) return;
        var esc = paginas[area.p].esc, dx = (e.clientX - ini.x) / esc, dy = (e.clientY - ini.y) / esc;
        if (ini.redim) { area.w = ini.a.w + dx; area.h = ini.a.h + dy; } else { area.x = ini.a.x + dx; area.y = ini.a.y + dy; }
        limitar(); pintarCaja();
      });
      function fin() { ini = null; }
      el.addEventListener('pointerup', fin); el.addEventListener('pointercancel', fin);
    }

    // Arrastrar sobre una página dibuja un recuadro nuevo.
    function dibujable(pg, i) {
      if (o.fijo) return;
      var ini = null;
      if (o.mover) {
        pg.capa.addEventListener('click', function (e) {
          if (!area || (e.target !== pg.capa && e.target !== pg.canvas)) return;
          var r = pg.capa.getBoundingClientRect();
          area = { p: i, x: (e.clientX - r.left) / pg.esc - area.w / 2, y: (e.clientY - r.top) / pg.esc - area.h / 2, w: area.w, h: area.h };
          limitar(); pintarCaja();
        });
        return;
      }
      pg.capa.addEventListener('pointerdown', function (e) {
        if (e.target !== pg.capa && e.target !== pg.canvas) return;
        e.preventDefault(); pg.capa.setPointerCapture(e.pointerId);
        var r = pg.capa.getBoundingClientRect();
        ini = { x: (e.clientX - r.left) / pg.esc, y: (e.clientY - r.top) / pg.esc };
        area = { p: i, x: ini.x, y: ini.y, w: MIN_W, h: MIN_H };
      });
      pg.capa.addEventListener('pointermove', function (e) {
        if (!ini) return;
        var r = pg.capa.getBoundingClientRect(), x = (e.clientX - r.left) / pg.esc, y = (e.clientY - r.top) / pg.esc;
        area = { p: i, x: Math.min(ini.x, x), y: Math.min(ini.y, y), w: Math.abs(x - ini.x), h: Math.abs(y - ini.y) };
        if (area.w >= 4 && area.h >= 4) { var copia = { p: i, x: area.x, y: area.y, w: Math.max(area.w, 1), h: Math.max(area.h, 1) }; area = copia; pintarCaja(); }
      });
      function fin() {
        if (!ini) return;
        ini = null;
        if (area.w < MIN_W || area.h < MIN_H) { area.w = Math.max(area.w, 160); area.h = Math.max(area.h, 46); }
        limitar(); pintarCaja();
      }
      pg.capa.addEventListener('pointerup', fin); pg.capa.addEventListener('pointercancel', fin);
    }

    function ocupada(pg, a) {
      var d = document.createElement('div');
      d.style.cssText = 'position:absolute;border:1px dashed #64748b;background:rgba(100,116,139,.18);pointer-events:none;box-sizing:border-box';
      d.style.left = (a.x * pg.esc) + 'px'; d.style.top = (a.y * pg.esc) + 'px'; d.style.width = (a.w * pg.esc) + 'px'; d.style.height = (a.h * pg.esc) + 'px';
      var s = document.createElement('span');
      s.textContent = a.texto || 'Firmó ' + (a.nombre || '');
      s.style.cssText = 'position:absolute;left:3px;top:1px;font:10px sans-serif;color:#334155;max-width:calc(100% - 6px);max-height:100%;overflow:hidden';
      d.appendChild(s); pg.capa.appendChild(d);
    }

    function redondo(a) { return { p: a.p, x: +a.x.toFixed(1), y: +a.y.toFixed(1), w: +a.w.toFixed(1), h: +a.h.toFixed(1) }; }
    var api = { area: function () { return area ? redondo(area) : null; }, areas: function () { guardarActivo(); return lugares.map(function (l) { return redondo(l.a); }); } };
    if (!lib) { msg.textContent = 'No se pudo cargar el visor de PDF. Recarga la página.'; return api; }
    lib.GlobalWorkerOptions.workerSrc = o.worker;
    lib.getDocument({ url: o.pdf, withCredentials: true }).promise.then(function (doc) {
      msg.remove();
      var ancho = Math.max(o.mover ? 200 : 320, visor.clientWidth - 24), cadena = Promise.resolve();
      for (var n = 1; n <= doc.numPages; n++) {
        (function (n) {
          cadena = cadena.then(function () { return doc.getPage(n); }).then(function (page) {
            var base = page.getViewport({ scale: 1 }), esc = Math.min(1.6, ancho / base.width), vp = page.getViewport({ scale: esc });
            var capa = document.createElement('div');
            capa.style.cssText = 'position:relative;margin:0 auto 10px;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.2);' + (o.mover ? 'cursor:pointer' : 'touch-action:none;cursor:crosshair');
            capa.style.width = vp.width + 'px'; capa.style.height = vp.height + 'px';
            var canvas = document.createElement('canvas'), dpr = Math.min(2, global.devicePixelRatio || 1);
            canvas.width = Math.floor(vp.width * dpr); canvas.height = Math.floor(vp.height * dpr);
            canvas.style.width = vp.width + 'px'; canvas.style.height = vp.height + 'px'; canvas.style.display = 'block';
            capa.appendChild(canvas); visor.appendChild(capa);
            var pg = { capa: capa, canvas: canvas, esc: esc, w: base.width, h: base.height };
            paginas[n - 1] = pg;
            dibujable(pg, n - 1);
            return page.render({ canvasContext: canvas.getContext('2d'), viewport: vp, transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : null }).promise;
          });
        })(n);
      }
      return cadena;
    }).then(function () {
      var ocupadas = (o.ocupadas || []).map(function (a) { return a.posicion ? fija(a, paginas) : a; });
      ocupadas.forEach(function (a) { if (paginas[a.p]) ocupada(paginas[a.p], a); });
      var sugerida = o.sugerida;
      if (sugerida === 'auto') {
        ['abajo_derecha', 'abajo_centro', 'abajo_izquierda'].some(function (pos) {
          for (var n = 0; n < 6; n++) {
            var c = fija({ pagina: 'ultima', posicion: pos, nivel: n }, paginas);
            if (!ocupadas.some(function (a) { return seEnciman(a, c); })) { sugerida = c; return true; }
          }
          return false;
        });
        if (sugerida === 'auto') sugerida = fija({ pagina: 'ultima', posicion: 'abajo_derecha', nivel: 0 }, paginas);
      }
      if (sugerida && paginas[sugerida.p]) {
        area = { p: sugerida.p, x: sugerida.x, y: sugerida.y, w: sugerida.w, h: sugerida.h };
        limitar(); pintarCaja();
        visor.scrollTop = Math.max(0, caja.offsetTop + paginas[area.p].capa.offsetTop - 120);
      } else {
        texto('Arrastra sobre el documento para marcar el recuadro de tu firma.');
      }
    }).catch(function () { msg.textContent = 'No se pudo mostrar el documento. Ábrelo en otra pestaña y recarga esta página.'; if (!msg.parentNode) visor.insertBefore(msg, visor.firstChild); });
    return api;
  }

  function iniciar(o) {
    var estado = document.getElementById('area-estado'), form = document.getElementById('form-firma'), error = document.getElementById('firma-error'), sondeo = null;
    var visorPdf = montarVisor({ visor: document.getElementById('visor'), msg: document.getElementById('visor-msg'), texto: function (t) { estado.textContent = t; },
      pdf: o.pdf, worker: o.worker, sugerida: o.sugerida, ocupadas: o.ocupadas });

    // Garabato aquí o desde el celular.
    var pad = global.OficioTrazo ? global.OficioTrazo.montar(document.getElementById('pad-firma'), {}) : null;
    var vista = document.getElementById('vista-celular');
    document.getElementById('pad-borrar').addEventListener('click', function () { if (pad) pad.limpiar(); vista.hidden = true; });
    var celular = document.getElementById('pad-celular');
    if (celular) celular.addEventListener('click', function () {
      var cajaQr = document.getElementById('caja-qr'), est = document.getElementById('qr-estado');
      var c = new URLSearchParams(); c.set('_csrf', o.csrf);
      fetch(o.base + '/trazo-enlace', { method: 'POST', credentials: 'same-origin', body: c, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
        .then(function (r) { return r.json(); }).then(function (d) {
          if (!d.ok) throw new Error(d.error || 'No se pudo generar el código.');
          cajaQr.hidden = false; cajaQr.style.display = 'flex';
          document.getElementById('qr').innerHTML = d.qr;
          est.textContent = 'Escanea el código con tu celular, dibuja tu firma y envíala. El enlace es de un solo uso y dura 10 minutos.';
          if (sondeo) clearInterval(sondeo);
          var hasta = Date.now() + d.segundos * 1000;
          sondeo = setInterval(function () {
            if (Date.now() > hasta) { clearInterval(sondeo); est.textContent = 'El código venció. Genera otro.'; return; }
            fetch(o.base + '/trazo-estado?t=' + d.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
              if (r.recibido) { clearInterval(sondeo); if (pad) pad.cargar(r.png); cajaQr.style.display = 'none'; }   // llega al mismo lienzo: se puede guardar o borrar
            });
          }, 2500);
        }).catch(function (e) { error.textContent = e.message; });
    });
    Array.prototype.forEach.call(form.querySelectorAll('input[name="metodo"]'), function (r) {
      r.addEventListener('change', function () { document.getElementById('bloque-garabato').hidden = r.value !== 'autografa' || !r.checked; });
    });

    form.addEventListener('submit', function (e) {
      error.textContent = '';
      var area = visorPdf.area();
      if (!area) { e.preventDefault(); error.textContent = 'Marca en el documento el área donde va tu firma.'; return; }
      var metodo = (form.querySelector('input[name="metodo"]:checked') || {}).value;
      if (metodo === 'autografa') {
        if (pad && !pad.vacio()) { document.getElementById('trazo-png').value = pad.png(); }
        else { e.preventDefault(); error.textContent = 'Dibuja tu firma (garabato) aquí o desde tu celular.'; return; }
      }
      ['p', 'x', 'y', 'w', 'h'].forEach(function (k) { document.getElementById('area-' + k).value = area[k]; });
      form.querySelector('button[type="submit"]').disabled = true;
    });
  }
  global.FirmaArea = { iniciar: iniciar, visor: montarVisor };
})(window);

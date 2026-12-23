/* Lienzo para capturar el garabato de la firma autógrafa (dedo, lápiz táctil o ratón).
 * OficioTrazo.montar(canvas, {onCambio}) → {limpiar(), vacio(), png()}. El fondo queda transparente; el servidor recolorea y recorta. */
(function (global) {
  'use strict';
  function montar(canvas, opc) {
    opc = opc || {};
    var ctx = canvas.getContext('2d');
    var trazos = [], actual = null, dibujando = false, guardada = null;   // guardada: imagen del garabato guardado, si se cargó
    canvas.style.touchAction = 'none';

    var medida = '';
    function ajustar() {
      var r = canvas.getBoundingClientRect(), d = Math.max(1, Math.min(3, global.devicePixelRatio || 1));
      if (!r.width) return;
      medida = Math.round(r.width) + 'x' + Math.round(r.height);
      canvas.width = Math.round(r.width * d); canvas.height = Math.round(r.height * d);
      ctx.setTransform(d, 0, 0, d, 0, 0);
      redibujar();
    }
    function punto(e) {
      var r = canvas.getBoundingClientRect();
      return { x: e.clientX - r.left, y: e.clientY - r.top, t: e.timeStamp, p: e.pressure > 0 && e.pointerType !== 'mouse' ? e.pressure : 0.5 };
    }
    function grosor(a, b) {
      var dt = Math.max(1, b.t - a.t), v = Math.hypot(b.x - a.x, b.y - a.y) / dt;   // px/ms: más rápido = más fino
      return Math.max(1.4, Math.min(4.2, 4.4 - v * 2.2)) * (0.7 + b.p * 0.6);
    }
    function segmento(a, b, c) {
      ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0a0a0a';
      ctx.lineWidth = grosor(a, b);
      ctx.beginPath();
      var m1 = { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }, m2 = c ? { x: (b.x + c.x) / 2, y: (b.y + c.y) / 2 } : b;
      ctx.moveTo(m1.x, m1.y); ctx.quadraticCurveTo(b.x, b.y, m2.x, m2.y); ctx.stroke();
    }
    function redibujar() {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      if (guardada) {
        var r = canvas.getBoundingClientRect(), k = 0.92 * Math.min(r.width / guardada.width, r.height / guardada.height);
        ctx.drawImage(guardada, (r.width - guardada.width * k) / 2, (r.height - guardada.height * k) / 2, guardada.width * k, guardada.height * k);
      }
      trazos.forEach(function (t) {
        if (t.length === 1) { ctx.fillStyle = '#0a0a0a'; ctx.beginPath(); ctx.arc(t[0].x, t[0].y, 1.6, 0, 7); ctx.fill(); }
        for (var i = 1; i < t.length; i++) segmento(t[i - 1], t[i], t[i + 1]);
      });
    }
    function cambio() { if (opc.onCambio) opc.onCambio(trazos.length === 0 && !guardada); }

    canvas.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      e.preventDefault(); canvas.setPointerCapture(e.pointerId);
      dibujando = true; actual = [punto(e)]; trazos.push(actual); redibujar(); cambio();
    });
    canvas.addEventListener('pointermove', function (e) {
      if (!dibujando) return;
      e.preventDefault();
      var evs = e.getCoalescedEvents ? e.getCoalescedEvents() : [e];
      (evs.length ? evs : [e]).forEach(function (ev) {
        var n = punto(ev), a = actual[actual.length - 1];
        if (Math.hypot(n.x - a.x, n.y - a.y) < 0.8) return;
        actual.push(n);
        if (actual.length > 2) segmento(actual[actual.length - 3], actual[actual.length - 2], actual[actual.length - 1]);
      });
    });
    function fin(e) { if (!dibujando) return; dibujando = false; actual = null; redibujar(); }
    canvas.addEventListener('pointerup', fin); canvas.addEventListener('pointercancel', fin);
    canvas.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    global.addEventListener('resize', ajustar);
    // El lienzo puede estar en una pestaña o bloque oculto al montarse: se ajusta al mostrarse.
    if (global.ResizeObserver) new ResizeObserver(function () {
      var r = canvas.getBoundingClientRect();
      if (r.width && Math.round(r.width) + 'x' + Math.round(r.height) !== medida) ajustar();
    }).observe(canvas);
    ajustar();

    var api = {
      limpiar: function () { trazos = []; actual = null; guardada = null; redibujar(); cambio(); },
      deshacer: function () { if (trazos.length) trazos.pop(); else guardada = null; redibujar(); cambio(); },
      vacio: function () { return trazos.length === 0 && !guardada; },
      png: function () { return canvas.toDataURL('image/png'); },
      reajustar: ajustar,
      cargar: function (src, listo) {
        var im = new Image();
        im.onload = function () { trazos = []; guardada = im; redibujar(); cambio(); if (listo) listo(); };
        im.src = src;
      }
    };
    if (!opc.sinGuardado && !document.querySelector('[data-sin-garabato-guardado]')) garabatoGuardado(canvas, api, opc);
    return api;
  }

  /* Garabato guardado (toda persona con cuenta; no al firmar por ausencia ni por enlace sin cuenta, que marcan la página
   * con data-sin-garabato-guardado): solo aparece si el servidor lo permite a esta sesión (GET /firmas/mi-garabato). Carga solo el guardado; permite guardar el que se acaba de dibujar o quitarlo. */
  function garabatoGuardado(canvas, api, opc) {
    var base = (document.body && document.body.getAttribute('data-base')) || '/';
    if (base.slice(-1) !== '/') base += '/';
    fetch(base + 'firmas/mi-garabato', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !d.ok) return;
        var csrf = d.csrf, tieneGuardado = !!d.png;
        var barra = document.createElement('div');
        barra.className = 'trazo-guardado';
        barra.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:6px 0;font-size:13px';
        var msg = document.createElement('span');
        function boton(texto, fn) {
          var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-mini'; b.textContent = texto;
          b.addEventListener('click', fn); return b;
        }
        function pedir(ruta, cuerpo) {
          var f = new URLSearchParams(); f.set('_csrf', csrf); if (cuerpo) f.set('png', cuerpo);
          return fetch(base + 'firmas/mi-garabato' + ruta, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: f }).then(function (r) { return r.json(); });
        }
        var usar = boton('Usar mi garabato guardado', function () {
          api.cargar(d.png, function () { msg.textContent = 'Se cargó tu garabato guardado.'; });
        });
        var guardar = boton(opc.perfil ? 'Guardar mi garabato' : 'Guardar este garabato para próximas firmas', function () {
          if (api.vacio()) { msg.textContent = 'Primero dibuja tu garabato.'; return; }
          pedir('', api.png()).then(function (r) {
            if (r.ok) { d.png = api.png(); tieneGuardado = true; usar.style.display = ''; quitar.style.display = ''; msg.textContent = 'Listo: ya no tendrás que dibujarlo otra vez.'; }
            else msg.textContent = r.error || 'No se pudo guardar.';
          }).catch(function () { msg.textContent = 'No se pudo guardar.'; });
        });
        var quitar = boton('Quitar el garabato guardado', function () {
          pedir('/quitar').then(function () { tieneGuardado = false; d.png = null; usar.style.display = 'none'; quitar.style.display = 'none'; if (opc.perfil) api.limpiar(); msg.textContent = 'Se quitó tu garabato guardado.'; });
        });
        usar.style.display = tieneGuardado ? '' : 'none'; quitar.style.display = tieneGuardado ? '' : 'none';
        barra.appendChild(usar); barra.appendChild(guardar); barra.appendChild(quitar); barra.appendChild(msg);
        canvas.insertAdjacentElement('afterend', barra);
        if (tieneGuardado && api.vacio()) api.cargar(d.png, function () { msg.textContent = 'Se cargó tu garabato guardado; límpialo si quieres dibujar otro.'; });
      })
      .catch(function () { /* sin sesión o sin permiso: no se ofrece */ });
  }

  /* Relevo al celular: el botón muestra un QR de un solo uso; lo que se dibuja en el celular llega a este mismo lienzo, así que se puede
   * revisar, borrar, guardar y usar igual que si se hubiera dibujado aquí.
   * o = {boton, pad, csrf, enlace?, estado?}; sin rutas propias usa el relevo personal (/firmas/mi-garabato/…). */
  function celular(o) {
    var base = (document.body && document.body.getAttribute('data-base')) || '/';
    if (base.slice(-1) !== '/') base += '/';
    var enlace = o.enlace || base + 'firmas/mi-garabato/enlace', estado = o.estado || base + 'firmas/mi-garabato/estado', sondeo = null;
    var caja = document.createElement('div');
    caja.className = 'trazo-celular'; caja.hidden = true;
    caja.style.cssText = 'display:none;border:1px solid #dfe6e0;border-radius:10px;padding:12px;gap:14px;align-items:center;flex-wrap:wrap;margin:8px 0';
    var qr = document.createElement('div'); qr.className = 'trazo-qr'; qr.style.cssText = 'width:170px;height:170px;flex:none';
    var lado = document.createElement('div'); lado.style.cssText = 'flex:1;min-width:180px';
    var tit = document.createElement('strong'); tit.textContent = 'Escanea con tu celular';
    var exp = document.createElement('p'); exp.style.margin = '4px 0'; exp.textContent = 'Se abre una hoja para firmar. El enlace sirve una sola vez y vence en 10 minutos.';
    var est = document.createElement('p'); est.className = 'trazo-celular-estado'; est.style.margin = '4px 0'; est.setAttribute('role', 'status'); est.setAttribute('aria-live', 'polite');
    lado.appendChild(tit); lado.appendChild(exp); lado.appendChild(est); caja.appendChild(qr); caja.appendChild(lado);
    o.boton.parentNode.insertAdjacentElement('afterend', caja);
    function ver(conQr) { caja.hidden = false; caja.style.display = 'flex'; qr.style.display = tit.style.display = exp.style.display = conQr ? '' : 'none'; }
    o.boton.addEventListener('click', function () {
      var c = new URLSearchParams(); c.set('_csrf', o.csrf); clearInterval(sondeo);
      fetch(enlace, { method: 'POST', credentials: 'same-origin', body: c, headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' } })
        .then(function (r) { return r.json(); }).then(function (d) {
          if (!d.ok) throw new Error(d.error || 'No se pudo generar el código.');
          qr.innerHTML = d.qr; qr.firstChild.style.cssText = 'width:100%;height:100%';
          ver(true); est.textContent = 'Esperando tu firma…';
          var vence = Date.now() + d.segundos * 1000, ocupado = false;
          sondeo = setInterval(function () {
            if (Date.now() > vence) { clearInterval(sondeo); est.textContent = 'El enlace venció. Genera otro.'; return; }
            if (ocupado) return;
            ocupado = true;
            fetch(estado + '?t=' + d.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
              ocupado = false;
              if (!r.recibido) return;
              clearInterval(sondeo);
              o.pad.cargar(r.png, function () { ver(false); est.textContent = 'Firma recibida: ya está en el recuadro. Revísala antes de continuar.'; if (o.alRecibir) o.alRecibir(); });
            }).catch(function () { ocupado = false; });
          }, 2000);
        }).catch(function (e) { ver(false); est.textContent = e.message; });
    });
  }
  global.OficioTrazo = { montar: montar, celular: celular };
})(window);

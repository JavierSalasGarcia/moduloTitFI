/* Lienzo para capturar el garabato de la firma autógrafa (dedo, lápiz táctil o ratón).
 * OficioTrazo.montar(canvas, {onCambio}) → {limpiar(), vacio(), png()}. El fondo queda transparente; el servidor recolorea y recorta. */
(function (global) {
  'use strict';
  function montar(canvas, opc) {
    opc = opc || {};
    var ctx = canvas.getContext('2d');
    var trazos = [], actual = null, dibujando = false;
    canvas.style.touchAction = 'none';

    function ajustar() {
      var r = canvas.getBoundingClientRect(), d = Math.max(1, Math.min(3, global.devicePixelRatio || 1));
      if (!r.width) return;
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
      trazos.forEach(function (t) {
        if (t.length === 1) { ctx.fillStyle = '#0a0a0a'; ctx.beginPath(); ctx.arc(t[0].x, t[0].y, 1.6, 0, 7); ctx.fill(); }
        for (var i = 1; i < t.length; i++) segmento(t[i - 1], t[i], t[i + 1]);
      });
    }
    function cambio() { if (opc.onCambio) opc.onCambio(trazos.length === 0); }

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
    ajustar();

    return {
      limpiar: function () { trazos = []; actual = null; redibujar(); cambio(); },
      deshacer: function () { trazos.pop(); redibujar(); cambio(); },
      vacio: function () { return trazos.length === 0; },
      png: function () { return canvas.toDataURL('image/png'); },
      reajustar: ajustar
    };
  }
  global.OficioTrazo = { montar: montar };
})(window);

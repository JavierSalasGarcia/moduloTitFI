/*
  Motor de las láminas animadas (común a todos los videos). La dirección #A-3 muestra la lámina A en el paso 3.
  · data-p="n": el elemento aparece desde el paso n; el del paso actual entra con animación (clase .nuevo).
  · .pop con style="--i:n": entra en cascada dentro de su bloque.
  · La sección recibe data-paso="n" y la clase pN, para mover piezas con CSS.
  · A mano: flechas derecha e izquierda.
*/
(function () {
  // <div class="cuad" data-cuadros="30"> se llena con 30 cuadros que entran uno tras otro.
  document.querySelectorAll('[data-cuadros]').forEach(function (e) {
    for (var i = 0; i < +e.dataset.cuadros; i++) { var c = document.createElement('i'); c.className = 'pop'; c.style.setProperty('--i', i); e.appendChild(c); }
  });
  var orden = [].map.call(document.querySelectorAll('.lamina'), function (s) { return s.dataset.l; });
  function maximo(l) { var m = 1; document.querySelectorAll('.lamina[data-l="' + l + '"] [data-p]').forEach(function (e) { m = Math.max(m, +e.dataset.p); }); return m; }
  function pintar() {
    var h = (location.hash || '#A-1').slice(1).split('-'), l = h[0], p = parseInt(h[1] || '1', 10);
    document.querySelectorAll('.lamina').forEach(function (s) {
      var esta = s.dataset.l === l; s.classList.toggle('ver', esta);
      if (esta) { s.dataset.paso = p; s.className = s.className.replace(/\bp\d+\b/g, '').trim() + ' p' + p; }
    });
    document.querySelectorAll('.lamina[data-l="' + l + '"] [data-p]').forEach(function (e) {
      var n = +e.dataset.p; e.classList.toggle('on', n <= p); e.classList.remove('nuevo');
      if (n === p) { void e.offsetWidth; e.classList.add('nuevo'); }
    });
  }
  window.addEventListener('hashchange', pintar); pintar();
  document.addEventListener('keydown', function (ev) {
    var h = (location.hash || '#A-1').slice(1).split('-'), l = h[0], p = parseInt(h[1] || '1', 10), i = orden.indexOf(l);
    if (ev.key === 'ArrowRight') { if (p < maximo(l)) p++; else if (i < orden.length - 1) { l = orden[i + 1]; p = 1; } }
    else if (ev.key === 'ArrowLeft') { if (p > 1) p--; else if (i > 0) { l = orden[i - 1]; p = maximo(l); } }
    else return;
    location.hash = l + '-' + p;
  });
})();

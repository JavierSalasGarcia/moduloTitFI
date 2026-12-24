/*
  Motor de las láminas animadas (común a todos los videos). La dirección #A-3 muestra la lámina A en el paso 3.
  · data-p="n": el elemento aparece desde el paso n; el del paso actual entra con animación (clase .nuevo).
  · .pop con style="--i:n": entra en cascada dentro de su bloque.
  · La sección recibe data-paso="n" y la clase pN, para mover piezas con CSS.
  · data-h="n": se quita después del paso n. --paso: número del paso, para calcular posiciones en CSS.
  · A mano: flechas derecha e izquierda.
*/
(function () {
  // Escudos, pie y filete: se agregan solos a la lámina que no los traiga escritos.
  var ID = '../../../public/assets/img/identidad/';
  document.querySelectorAll('.lamina').forEach(function (s) {
    if (s.querySelector('.identidad')) return;
    s.insertAdjacentHTML('beforeend', '<div class="identidad"><img src="' + ID + 'escudo-uaemex.png" alt=""><img src="' + ID + 'escudo-fi.png" alt=""></div>' +
      '<div class="pie">TRAZA FI · FACULTAD DE INGENIERÍA · ADMINISTRACIÓN 2026-2030</div><img class="fi360" src="' + ID + 'fi360.png" alt=""><div class="filete"></div>');
  });
  // Fondo oscuro: los escudos en su versión para fondo oscuro, sin placa.
  document.querySelectorAll('.identidad img').forEach(function (i) { i.src = i.src.replace(/(escudo-(?:uaemex|fi))\.png$/, '$1-negativo.png'); });
  // Dibujos comunes: <svg><use href="#p"/></svg>, con el color de quien los usa. p es el avatar.
  // Las personas son peones con volumen, sin cara (modo oscuro): cuerpo y cabeza en claro sobre el color de cada papel.
  var CARA = '<ellipse cx="42" cy="70" rx="24" ry="5" fill="#000" opacity=".28"/><path d="M22 68c0-6 5-8 8-12 3-5 4-10 5-16h14c1 6 2 11 5 16 3 4 8 6 8 12z" fill="#F4F7EC"/><path d="M44 40h5c1 6 2 11 5 16 3 4 8 6 8 12H48c2-9-1-18-4-28z" fill="#000" opacity=".2"/><rect x="31" y="36" width="22" height="6" rx="3" fill="#F4F7EC"/><circle cx="42" cy="25" r="13" fill="#F4F7EC"/><path d="M47 13a13 13 0 0 1-9 24.400 15 15 0 0 0 9-24.400z" fill="#000" opacity=".18"/>';
  var SIMBOLOS = {
    p: CARA,
    candado: '<rect x="24" y="40" width="36" height="28" rx="3" fill="#fff"/><path d="M31 40v-9a11 11 0 0 1 22 0v9" class="t"/>',
    abierto: '<rect x="24" y="40" width="36" height="28" rx="3" fill="#fff"/><path d="M31 40V27a11 11 0 0 1 21-4" class="t"/>',
    tel: '<rect x="28" y="16" width="28" height="52" rx="4" class="t"/><path d="M38 61h8" class="t"/>',
    correo: '<rect x="18" y="26" width="48" height="33" rx="2" class="t"/><path d="M19 28l23 18 23-18" class="t"/>',
    campana: '<path d="M24 56h36c-5-5-5-10-5-17a13 13 0 0 0-26 0c0 7 0 12-5 17zM37 62a5 5 0 0 0 10 0" class="t"/>',
    cal: '<rect x="20" y="24" width="44" height="42" rx="2" class="t"/><path d="M20 36h44M31 18v10M53 18v10M31 46h6M47 46h6M31 56h6" class="t"/>',
    hoja: '<path d="M26 16h24l10 10v42H26zM34 34h18M34 44h18M34 54h12" class="t"/>',
    lista: '<path d="M22 28h5M22 42h5M22 56h5M34 28h28M34 42h28M34 56h28" class="t"/>',
    reloj: '<circle cx="42" cy="42" r="24" class="t"/><path d="M42 27v16l10 6" class="t"/>',
    sello: '<path d="M22 43l13 13 27-29" class="t"/>',
    firma: '<path d="M18 52c8-22 15-26 15-14s-8 20 2 10 10-8 11 0 8 4 18-4M18 64h48" class="t"/>'
  };
  var propio = document.getElementById('p');      // el avatar escrito en un archivo anterior también pasa a peón
  [propio, document.getElementById('ps')].forEach(function (e) { if (e) e.innerHTML = '<rect x="3" y="3" width="78" height="78" rx="6" fill="currentColor"/>' + CARA; });
  var FALTAN = Object.keys(SIMBOLOS).filter(function (k) { return !document.getElementById(k); });
  if (FALTAN.length) {
    document.body.insertAdjacentHTML('afterbegin', '<svg width="0" height="0" style="position:absolute"><style>.t{fill:none;stroke:#fff;stroke-width:4;stroke-linecap:round;stroke-linejoin:round}</style><defs>' +
      FALTAN.map(function (k) { return '<symbol id="' + k + '" viewBox="0 0 84 84"><rect x="3" y="3" width="78" height="78" rx="6" fill="currentColor"/>' + SIMBOLOS[k] + '</symbol>'; }).join('') + '</defs></svg>');
  }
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
      if (esta) { s.dataset.paso = p; s.style.setProperty('--paso', p); s.className = s.className.replace(/\bp\d+\b/g, '').trim() + ' p' + p; }
    });
    document.querySelectorAll('.lamina[data-l="' + l + '"] [data-p]').forEach(function (e) {
      var n = +e.dataset.p; e.classList.toggle('on', n <= p); e.classList.remove('nuevo');
      if (e.dataset.h) e.classList.toggle('fin', p > +e.dataset.h);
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

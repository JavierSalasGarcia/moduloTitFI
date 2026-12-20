/* Generador de QR (Herramientas). Todo se calcula aquí, en el navegador: no hay peticiones, almacenamiento ni registro de lo capturado. */
(function () {
  'use strict';
  var raiz = document.getElementById('qr-herramienta');
  if (!raiz || typeof qrcode !== 'function') return;
  qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];

  var $ = function (id) { return document.getElementById('qr-' + id); };
  var val = function (id) { return $(id).value.trim(); };
  var Falta = function (mensaje, campo) { this.mensaje = mensaje; this.campo = campo; };   // dato con error: se explica en pantalla
  var vacio = {};                                                                          // aún no hay datos suficientes

  /* ── Contenido de cada tipo ── */
  function enlace(texto, campo) {
    var t = /^[a-z][a-z0-9+.-]*:\/\//i.test(texto) ? texto : 'https://' + texto;
    var u, mal = new Falta('Revisa la dirección: debe parecerse a https://ejemplo.com', campo);
    try { u = new URL(t); } catch (x) { throw mal; }
    if (!/^https?:$/.test(u.protocol) || /\s/.test(texto) || !/^[^.]+(\.[^.]+)+$/.test(u.hostname)) throw mal;
    return t;
  }
  function telefono(texto, campo) {
    var d = texto.replace(/\D/g, '');
    if (/[^\d\s()+.\-]/.test(texto)) throw new Falta('El teléfono solo debe llevar números.', campo);
    if (texto.charAt(0) === '+') { if (d.length >= 8 && d.length <= 15) return '+' + d; }
    else if (d.length === 10) return '+52' + d;
    throw new Falta('Escribe los 10 dígitos del teléfono; si es de otro país, empieza con + y su clave.', campo);
  }
  function correo(texto, campo) {
    if (!/^[^\s@,;:?&]+@[^\s@,;:?&]+\.[^\s@,;:?&]{2,}$/.test(texto)) throw new Falta('Revisa el correo: debe parecerse a nombre@ejemplo.com', campo);
    return texto;
  }
  var escWifi = function (t) { return t.replace(/([\\;,:"])/g, '\\$1'); };
  var escTarjeta = function (t) { return t.replace(/\\/g, '\\\\').replace(/([;,])/g, '\\$1').replace(/\r?\n/g, '\\n'); };
  var fecha = function (v) { return v.replace(/[-:]/g, '').slice(0, 13) + '00'; };
  var dos = function (n) { return (n < 10 ? '0' : '') + n; };

  var contenido = {
    url: function () { var t = val('url'); return t ? enlace(t, 'url') : vacio; },
    texto: function () { return val('texto') ? $('texto').value : vacio; },
    wifi: function () {
      var red = $('wifi-red').value, tipo = $('wifi-tipo').value, clave = $('wifi-clave').value;   // sin recortar: los espacios cuentan
      if (!red.trim() || (tipo !== 'nopass' && !clave)) return vacio;
      if (tipo === 'WPA' && clave.length < 8) throw new Falta('La contraseña de una red WPA tiene al menos 8 caracteres.', 'wifi-clave');
      return 'WIFI:T:' + tipo + ';S:' + escWifi(red) + ';' + (tipo === 'nopass' ? '' : 'P:' + escWifi(clave) + ';') + ($('wifi-oculta').checked ? 'H:true;' : '') + ';';
    },
    contacto: function () {
      var n = val('c-nombre');
      if (!n) return vacio;
      var l = ['BEGIN:VCARD', 'VERSION:3.0', 'N:;' + escTarjeta(n) + ';;;', 'FN:' + escTarjeta(n)];
      if (val('c-org')) l.push('ORG:' + escTarjeta(val('c-org')));
      if (val('c-cargo')) l.push('TITLE:' + escTarjeta(val('c-cargo')));
      if (val('c-tel')) l.push('TEL;TYPE=CELL:' + telefono(val('c-tel'), 'c-tel'));
      if (val('c-correo')) l.push('EMAIL:' + correo(val('c-correo'), 'c-correo'));
      if (val('c-web')) l.push('URL:' + enlace(val('c-web'), 'c-web'));
      if (val('c-dir')) l.push('ADR:;;' + escTarjeta(val('c-dir')) + ';;;;');
      return l.concat('END:VCARD').join('\r\n');
    },
    whatsapp: function () {
      if (!val('w-tel')) return vacio;
      return 'https://wa.me/' + telefono(val('w-tel'), 'w-tel').slice(1) + (val('w-texto') ? '?text=' + encodeURIComponent(val('w-texto')) : '');
    },
    evento: function () {
      var i = $('e-inicio').value, f = $('e-fin').value;
      if (!val('e-titulo') || !i) return vacio;
      if (f && f <= i) throw new Falta('El evento debe terminar después de empezar.', 'e-fin');
      if (!f) { var d = new Date(i); d.setHours(d.getHours() + 1); f = d.getFullYear() + '-' + dos(d.getMonth() + 1) + '-' + dos(d.getDate()) + 'T' + dos(d.getHours()) + ':' + dos(d.getMinutes()); }
      var l = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'BEGIN:VEVENT', 'SUMMARY:' + escTarjeta(val('e-titulo')), 'DTSTART:' + fecha(i), 'DTEND:' + fecha(f)];
      if (val('e-lugar')) l.push('LOCATION:' + escTarjeta(val('e-lugar')));
      if (val('e-notas')) l.push('DESCRIPTION:' + escTarjeta(val('e-notas')));
      return l.concat('END:VEVENT', 'END:VCALENDAR').join('\r\n');
    },
    ubicacion: function () {
      var t = val('lugar');
      if (!t) return vacio;
      if (/^https?:\/\//i.test(t)) return enlace(t, 'lugar');
      var c = t.match(/^(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/);
      if (c && (Math.abs(c[1]) > 90 || Math.abs(c[2]) > 180)) throw new Falta('Revisa las coordenadas: primero la latitud (hasta 90) y luego la longitud (hasta 180).', 'lugar');
      return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(c ? c[1] + ',' + c[2] : t);
    },
    correo: function () {
      if (!val('m-para')) return vacio;
      var p = [];
      if (val('m-asunto')) p.push('subject=' + encodeURIComponent(val('m-asunto')));
      if (val('m-cuerpo')) p.push('body=' + encodeURIComponent(val('m-cuerpo').replace(/\r?\n/g, '\r\n')));
      return 'mailto:' + correo(val('m-para'), 'm-para') + (p.length ? '?' + p.join('&') : '');
    },
    telefono: function () { return val('t-tel') ? 'tel:' + telefono(val('t-tel'), 't-tel') : vacio; },
    sms: function () { return val('s-tel') ? 'SMSTO:' + telefono(val('s-tel'), 's-tel') + ':' + val('s-texto') : vacio; }
  };

  /* ── Dibujo: la misma geometría (en módulos) sirve para la vista previa, el SVG y el PNG ── */
  var logo = null;      // {datos, imagen, ancho, alto}
  var actual = null;    // último código válido
  var turnoLogo = 0;

  function codificar(texto, nivel, minimo) {
    var q = qrcode(0, nivel); q.addData(texto, 'Byte'); q.make();
    if (q.getModuleCount() < minimo) { q = qrcode((minimo - 17) / 4, nivel); q.addData(texto, 'Byte'); q.make(); }
    return q;
  }
  function geometria(texto) {
    var q = codificar(texto, logo ? 'H' : $('nivel').value, logo ? 29 : 21);
    var n = q.getModuleCount(), m = Number($('margen').value), w = n + 2 * m, puntos = $('forma').value === 'puntos';
    var hueco = null;
    if (logo) {                                            // ocupa cerca del 6 % del código; la corrección H recupera hasta 30 %
      var razon = logo.ancho / logo.alto, an = Math.min(Math.sqrt(0.055 * n * n * razon), 0.36 * n), al = an / razon;
      if (al > 0.3 * n) { al = 0.3 * n; an = al * razon; }
      hueco = { x: w / 2 - an / 2, y: w / 2 - al / 2, an: an, al: al };
    }
    var tapado = function (f, c) {
      return hueco && c + m + 1 > hueco.x - 0.5 && c + m < hueco.x + hueco.an + 0.5 && f + m + 1 > hueco.y - 0.5 && f + m < hueco.y + hueco.al + 0.5;
    };
    var esquina = function (f, c) { return (f < 7 && (c < 7 || c >= n - 7)) || (f >= n - 7 && c < 7); };
    var d = '';
    for (var f = 0; f < n; f++) {
      for (var c = 0; c < n; c++) {
        if (!q.isDark(f, c) || tapado(f, c)) continue;
        if (puntos && !esquina(f, c)) { d += 'M' + (c + m + 0.04).toFixed(2) + ' ' + (f + m + 0.5) + 'a.46 .46 0 1 0 .92 0a.46 .46 0 1 0 -.92 0z'; continue; }
        var ini = c;
        while (c + 1 < n && q.isDark(f, c + 1) && !tapado(f, c + 1) && !(puntos && !esquina(f, c + 1))) c++;
        d += 'M' + (ini + m) + ' ' + (f + m) + 'h' + (c - ini + 1) + 'v1h-' + (c - ini + 1) + 'z';
      }
    }
    var leyenda = val('leyenda'), letra = leyenda ? Math.min(w * 0.085, w * 0.9 / (leyenda.length * 0.56)) : 0;
    return { n: n, w: w, d: d, hueco: hueco, leyenda: leyenda, letra: letra, alto: w + (leyenda ? letra * 1.7 : 0), color: $('color').value, fondo: $('transparente').checked ? '' : $('fondo').value };
  }
  var xml = function (t) { return t.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var FUENTE = "'DM Sans', 'Segoe UI', Arial, sans-serif";
  function svg(g) {
    return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 ' + g.w + ' ' + g.alto + '" width="1024" height="' + Math.round(1024 * g.alto / g.w) + '">'
      + (g.fondo ? '<rect width="' + g.w + '" height="' + g.alto + '" fill="' + g.fondo + '"/>' : '')
      + '<path d="' + g.d + '" fill="' + g.color + '"' + ($('forma').value === 'cuadros' ? ' shape-rendering="crispEdges"' : '') + '/>'
      + (g.hueco ? '<image x="' + g.hueco.x + '" y="' + g.hueco.y + '" width="' + g.hueco.an + '" height="' + g.hueco.al + '" href="' + logo.datos + '" xlink:href="' + logo.datos + '"/>' : '')
      + (g.leyenda ? '<text x="' + g.w / 2 + '" y="' + (g.w + g.letra * 0.65) + '" font-size="' + g.letra + '" font-family="' + FUENTE + '" font-weight="600" text-anchor="middle" fill="' + g.color + '">' + xml(g.leyenda) + '</text>' : '')
      + '</svg>';
  }
  function png(g, lado) {
    var lienzo = document.createElement('canvas'), x = lienzo.getContext('2d');
    var e = Math.max(1, Math.floor(lado / g.w)), borde = Math.floor((lado - e * g.w) / 2);   // módulos de píxeles enteros: bordes nítidos
    lienzo.width = lado; lienzo.height = lado + Math.round((g.alto - g.w) * e);
    if (g.fondo) { x.fillStyle = g.fondo; x.fillRect(0, 0, lienzo.width, lienzo.height); }
    x.setTransform(e, 0, 0, e, borde, borde);
    x.fillStyle = g.color; x.fill(new Path2D(g.d));
    if (g.hueco) { x.imageSmoothingQuality = 'high'; x.drawImage(logo.imagen, g.hueco.x, g.hueco.y, g.hueco.an, g.hueco.al); }
    if (g.leyenda) {                                                                         // en píxeles: las letras de tamaño fraccionario no son fiables
      x.setTransform(1, 0, 0, 1, 0, 0);
      x.font = '600 ' + g.letra * e + 'px ' + FUENTE; x.textAlign = 'center';
      x.fillText(g.leyenda, lado / 2, borde + (g.w + g.letra * 0.65) * e, lado * 0.94);
    }
    return new Promise(function (ok, mal) { lienzo.toBlob(function (b) { if (b) ok(b); else mal(new Error('png')); }, 'image/png'); });
  }

  /* ── Avisos ── */
  function luz(h) {
    var v = [1, 3, 5].map(function (i) { var c = parseInt(h.slice(i, i + 2), 16) / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); });
    return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
  }
  function avisos(g) {
    var r = [], a = luz(g.color), b = luz(g.fondo || '#ffffff');
    if (a > b) r.push('El código es más claro que el fondo y muchos celulares no lo leerán. Usa un código oscuro sobre un fondo claro.');
    else if ((b + 0.05) / (a + 0.05) < 4.5) r.push('Los colores se parecen mucho y puede costar leerlo. Oscurece el código o aclara el fondo.');
    if (!g.fondo) r.push('Con fondo transparente, colócalo siempre sobre un color claro y liso.');
    if ($('margen').value === '2') r.push('Con margen delgado, deja espacio libre alrededor al colocarlo.');
    if (g.n >= 73) r.push('Tiene mucha información y los cuadros son pequeños. Imprímelo grande o acorta el contenido.');
    return r;
  }

  var vista = $('vista'), botones = ['png', 'svg', 'copiar', 'compartir'].map($);
  var tipo = function () { return raiz.querySelector('input[name="qr-tipo"]:checked').value; };
  function estado(t, mal) { $('estado').textContent = t; $('estado').classList.toggle('qr-mal', !!mal); }
  function sinCodigo(texto) {
    var p = document.createElement('p');
    actual = null; p.textContent = texto; vista.replaceChildren(p);
    vista.classList.remove('qr-cuadricula');
    vista.setAttribute('aria-label', 'Aún no hay código'); $('avisos').replaceChildren();
    botones.forEach(function (b) { b.disabled = true; });
  }
  function pintar() {
    raiz.querySelectorAll('[aria-invalid]').forEach(function (n) { n.removeAttribute('aria-invalid'); });
    $('wifi-clave').disabled = $('wifi-tipo').value === 'nopass';
    $('fondo').disabled = $('transparente').checked;
    $('nivel').disabled = !!logo;
    try {
      var t = contenido[tipo()]();
      if (t === vacio) { estado(''); return sinCodigo('Aquí aparecerá tu QR en cuanto escribas los datos.'); }
      actual = geometria(t);
    } catch (x) {
      if (x instanceof Falta) { $(x.campo).setAttribute('aria-invalid', 'true'); estado(x.mensaje, true); return sinCodigo('Corrige el dato marcado para ver tu QR.'); }
      estado('El contenido es demasiado largo para un QR. Acórtalo' + (logo ? ' o quita la imagen del centro' : '') + '.', true);
      return sinCodigo('No cabe en un código QR.');
    }
    vista.innerHTML = svg(actual);
    vista.setAttribute('aria-label', 'Código QR listo');
    vista.classList.toggle('qr-cuadricula', !actual.fondo);
    estado('Listo para descargar.');
    $('avisos').replaceChildren.apply($('avisos'), avisos(actual).map(function (a) { var li = document.createElement('li'); li.textContent = a; return li; }));
    botones.forEach(function (b) { b.disabled = false; });
  }
  var espera = 0;
  function programar() { clearTimeout(espera); espera = setTimeout(pintar, 150); }

  /* ── Imagen del centro ── */
  function ponerLogo(direccion) {
    var turno = ++turnoLogo, img = new Image();
    img.onload = function () {
      if (turno !== turnoLogo) return;
      var k = Math.min(1, 800 / Math.max(img.naturalWidth, img.naturalHeight)), l = document.createElement('canvas');   // se reduce para que el SVG no pese de más
      l.width = Math.max(1, Math.round(img.naturalWidth * k)); l.height = Math.max(1, Math.round(img.naturalHeight * k));
      l.getContext('2d').drawImage(img, 0, 0, l.width, l.height);
      logo = { datos: l.toDataURL('image/png'), imagen: l, ancho: l.width, alto: l.height };
      pintar();
    };
    img.onerror = function () { if (turno === turnoLogo) { logo = null; pintar(); estado('No se pudo abrir esa imagen. Prueba con otra en PNG o JPG.', true); } };
    img.src = direccion;
  }
  function leerArchivo() {
    var a = $('archivo').files[0], turno = ++turnoLogo;
    logo = null; pintar();
    if (!a) return;
    if (!/^image\/(png|jpeg|webp)$/.test(a.type)) { estado('La imagen debe ser PNG, JPG o WebP.', true); return; }
    var r = new FileReader();
    r.onload = function () { if (turno === turnoLogo) ponerLogo(r.result); };
    r.readAsDataURL(a);
  }
  function elegirLogo() {
    var v = $('logo').value;
    turnoLogo++; logo = null;
    $('archivo-campo').hidden = v !== 'propia';
    if (v === 'propia') return leerArchivo();
    pintar();
    if (v === 'fi') ponerLogo(raiz.dataset.escudo);
  }

  /* ── Descargar, copiar y compartir ── */
  function nombre(ext) { var h = new Date(); return 'qr-' + tipo() + '-' + h.getFullYear() + dos(h.getMonth() + 1) + dos(h.getDate()) + '.' + ext; }
  function bajar(blob, ext) {
    var a = document.createElement('a'), u = URL.createObjectURL(blob);
    a.href = u; a.download = nombre(ext); document.body.append(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(u); }, 30000);
    estado('Descarga lista: ' + nombre(ext));
  }
  var lado = function () { return Number($('tamano').value); };
  // Se vuelve a dibujar antes de entregar: así nunca sale un código anterior al último dato escrito.
  function conActual(accion) { return function () { clearTimeout(espera); pintar(); if (actual) accion(actual); }; }
  $('png').addEventListener('click', conActual(function (g) {
    png(g, lado()).then(function (b) { bajar(b, 'png'); }, function () { estado('No se pudo crear la imagen. Prueba con un tamaño menor.', true); });
  }));
  $('svg').addEventListener('click', conActual(function (g) { bajar(new Blob([svg(g)], { type: 'image/svg+xml' }), 'svg'); }));
  if (navigator.clipboard && navigator.clipboard.write && window.ClipboardItem) {
    $('copiar').hidden = false;
    $('copiar').addEventListener('click', conActual(function (g) {
      navigator.clipboard.write([new ClipboardItem({ 'image/png': png(g, Math.min(lado(), 2048)) })]).then(
        function () { estado('Imagen copiada. Pégala en tu documento o mensaje.'); },
        function () { estado('Tu navegador no permitió copiar. Usa «Descargar PNG».', true); });
    }));
  }
  try {
    if (matchMedia('(pointer:coarse)').matches && navigator.canShare && navigator.canShare({ files: [new File([''], 'qr.png', { type: 'image/png' })] })) {
      $('compartir').hidden = false;
      $('compartir').addEventListener('click', conActual(function (g) {
        png(g, Math.min(lado(), 2048)).then(function (b) { return navigator.share({ files: [new File([b], nombre('png'), { type: 'image/png' })] }); })
          .catch(function (x) { if (x.name !== 'AbortError') estado('No se pudo compartir. Usa «Descargar PNG».', true); });
      }));
    }
  } catch (x) { /* navegador sin compartir archivos */ }

  $('mis-datos').addEventListener('click', function () {
    var d = JSON.parse(raiz.dataset.misDatos);
    $('c-nombre').value = d.nombre; $('c-correo').value = d.correo; $('c-org').value = d.org;
    pintar();
  });
  function cambiarTipo() { raiz.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== tipo(); }); pintar(); }
  raiz.addEventListener('input', programar);
  raiz.addEventListener('change', function (ev) {
    if (ev.target.name === 'qr-tipo') cambiarTipo();
    else if (ev.target === $('logo')) elegirLogo();
    else if (ev.target === $('archivo')) leerArchivo();
    else programar();
  });
  cambiarTipo();
})();

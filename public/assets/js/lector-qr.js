/* Lector de los QR de asistencia (docs/ACUERDOS_DE_EVALUACION.md). Usa el lector del navegador (BarcodeDetector) si existe; donde no lo hay,
 * como en iPhone, usa el decodificador propio de aquí: solo códigos versión 1 (21 × 21), que son los que imprime «Mi QR de asistencias».
 * Nada sale del teléfono: la imagen se lee en la página y solo se envía el código leído. */
(function (global) {
  'use strict';

  // ---------------------------------------------------------------- GF(256) y corrección de errores
  var EXP = [], LOG = [], i, v = 1;
  for (i = 0; i < 255; i++) { EXP[i] = v; LOG[v] = i; v <<= 1; if (v & 256) v ^= 285; }
  for (i = 255; i < 512; i++) EXP[i] = EXP[i - 255];
  function mul(a, b) { return a && b ? EXP[LOG[a] + LOG[b]] : 0; }
  function evaluar(p, x) { var r = 0, k; for (k = p.length - 1; k >= 0; k--) r = mul(r, x) ^ p[k]; return r; }   // p[k] es el coeficiente de x^k

  /* Corrige en su lugar los codewords (datos + corrección). Devuelve false si hay más errores de los que se pueden corregir. */
  function corregir(c, ec) {
    var n = c.length, sind = [], hay = false, k, j;
    for (k = 0; k < ec; k++) { var s = 0; for (j = 0; j < n; j++) s = mul(s, EXP[k]) ^ c[j]; sind.push(s); if (s) hay = true; }
    if (!hay) return true;
    var loc = [1], ant = [1], L = 0, m = 1, b = 1;       // Berlekamp-Massey
    for (k = 0; k < ec; k++) {
      var d = sind[k];
      for (j = 1; j <= L; j++) d ^= mul(loc[j] || 0, sind[k - j]);
      if (!d) { m++; continue; }
      var copia = loc.slice(), f = mul(d, EXP[255 - LOG[b]]);
      for (j = 0; j < ant.length; j++) loc[j + m] = (loc[j + m] || 0) ^ mul(f, ant[j]);
      for (j = 0; j < loc.length; j++) loc[j] = loc[j] || 0;
      if (2 * L <= k) { L = k + 1 - L; ant = copia; b = d; m = 1; } else m++;
    }
    if (L * 2 > ec) return false;
    var omega = [];
    for (k = 0; k < ec; k++) { var o = 0; for (j = 0; j <= k && j < loc.length; j++) o ^= mul(loc[j], sind[k - j]); omega.push(o); }
    var deriv = []; for (j = 1; j < loc.length; j++) deriv.push(j % 2 ? loc[j] : 0);
    var hallados = 0;
    for (j = 0; j < n; j++) {
      var inv = EXP[(255 - (n - 1 - j)) % 255];
      if (evaluar(loc, inv)) continue;
      var den = evaluar(deriv, inv); if (!den) return false;
      c[j] ^= mul(EXP[(n - 1 - j) % 255], mul(evaluar(omega, inv), EXP[255 - LOG[den]]));
      hallados++;
    }
    return hallados === L;
  }

  // ---------------------------------------------------------------- matriz de 21 × 21 → texto
  var EC = { 1: 7, 0: 10, 3: 13, 2: 17 };            // bits de nivel (L=01, M=00, Q=11, H=10) → codewords de corrección
  var FORMATOS = [];
  for (i = 0; i < 32; i++) { var r = i << 10, g; for (g = 14; g >= 10; g--) if (r >> g & 1) r ^= 0x537 << (g - 10); FORMATOS.push(((i << 10) | r) ^ 0x5412); }
  function distancia(a, b) { var x = a ^ b, n = 0; while (x) { n += x & 1; x >>= 1; } return n; }
  var MASCARAS = [
    function (f, c) { return (f + c) % 2 === 0; }, function (f) { return f % 2 === 0; }, function (f, c) { return c % 3 === 0; }, function (f, c) { return (f + c) % 3 === 0; },
    function (f, c) { return ((f >> 1) + Math.floor(c / 3)) % 2 === 0; }, function (f, c) { return f * c % 2 + f * c % 3 === 0; },
    function (f, c) { return (f * c % 2 + f * c % 3) % 2 === 0; }, function (f, c) { return ((f + c) % 2 + f * c % 3) % 2 === 0; }];
  var ALFA = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ $%*+-./:';

  function leerMatriz(m) {
    var a = 0, b = 0, k, f, c;
    for (k = 0; k <= 5; k++) a = a << 1 | m[8][k];
    a = a << 1 | m[8][7]; a = a << 1 | m[8][8]; a = a << 1 | m[7][8];
    for (k = 5; k >= 0; k--) a = a << 1 | m[k][8];
    for (k = 20; k >= 14; k--) b = b << 1 | m[k][8];
    for (k = 13; k <= 20; k++) b = b << 1 | m[8][k];
    var mejor = -1, dmin = 4;
    FORMATOS.forEach(function (x, n) { var d = Math.min(distancia(x, a), distancia(x, b)); if (d < dmin) { dmin = d; mejor = n; } });
    if (mejor < 0) return null;
    var masc = MASCARAS[mejor & 7], ec = EC[mejor >> 3], bits = [], arriba = true;
    for (c = 20; c > 0; c -= 2) {
      if (c === 6) c--;
      for (k = 0; k < 21; k++) {
        f = arriba ? 20 - k : k;
        for (var j = 0; j < 2; j++) {
          var cc = c - j;
          if (f === 6 || cc === 6 || (f < 9 && cc < 9) || (f < 9 && cc > 12) || (f > 12 && cc < 9)) continue;
          bits.push(m[f][cc] ^ (masc(f, cc) ? 1 : 0));
        }
      }
      arriba = !arriba;
    }
    var cw = [];
    for (k = 0; k + 8 <= bits.length; k += 8) cw.push(parseInt(bits.slice(k, k + 8).join(''), 2));
    if (cw.length !== 26 || !corregir(cw, ec)) return null;
    var datos = ''; cw.slice(0, 26 - ec).forEach(function (x) { datos += ('0000000' + x.toString(2)).slice(-8); });
    var pos = 0, texto = '';
    function toma(n) { var x = parseInt(datos.substr(pos, n) || '0', 2); pos += n; return x; }
    while (pos + 4 <= datos.length) {
      var modo = toma(4), n;
      if (modo === 0) break;
      if (modo === 2) {
        for (n = toma(9); n > 1; n -= 2) { var p = toma(11); if (p > 2024) return null; texto += ALFA[Math.floor(p / 45)] + ALFA[p % 45]; }
        if (n === 1) texto += ALFA[toma(6)] || '';
      } else if (modo === 4) { for (n = toma(8); n > 0; n--) texto += String.fromCharCode(toma(8)); }
      else return null;
    }
    return texto || null;
  }

  // ---------------------------------------------------------------- imagen → matriz
  /* Umbral local (media de una ventana), para que las sombras no estorben. */
  function binarizar(px, w, h) {
    var suma = new Float64Array((w + 1) * (h + 1)), gris = new Uint8Array(w * h), x, y, fila;
    for (y = 0; y < h; y++) for (x = 0, fila = 0; x < w; x++) {
      var q = (y * w + x) * 4, l = (px[q] * 77 + px[q + 1] * 150 + px[q + 2] * 29) >> 8;
      gris[y * w + x] = l; fila += l;
      suma[(y + 1) * (w + 1) + x + 1] = suma[y * (w + 1) + x + 1] + fila;
    }
    var lado = Math.max(12, Math.round(Math.min(w, h) / 6)), bin = new Uint8Array(w * h);
    for (y = 0; y < h; y++) for (x = 0; x < w; x++) {
      var x0 = Math.max(0, x - lado), x1 = Math.min(w, x + lado + 1), y0 = Math.max(0, y - lado), y1 = Math.min(h, y + lado + 1);
      var media = (suma[y1 * (w + 1) + x1] - suma[y0 * (w + 1) + x1] - suma[y1 * (w + 1) + x0] + suma[y0 * (w + 1) + x0]) / ((x1 - x0) * (y1 - y0));
      bin[y * w + x] = gris[y * w + x] < media * 0.92 ? 1 : 0;
    }
    return bin;
  }

  function proporcion(t) {        // 1:1:3:1:1
    var s = t[0] + t[1] + t[2] + t[3] + t[4]; if (s < 7) return false;
    var u = s / 7, tol = u * 0.6;
    return Math.abs(t[0] - u) < tol && Math.abs(t[1] - u) < tol && Math.abs(t[2] - 3 * u) < 3 * tol && Math.abs(t[3] - u) < tol && Math.abs(t[4] - u) < tol;
  }
  /* Recorre el patrón desde su centro en una dirección y devuelve [centro, largo] o null. */
  function cruzar(bin, w, h, x, y, dx, dy, max) {
    var t = [0, 0, 0, 0, 0], k = 0;
    function en(n) { var a = x + dx * n, b = y + dy * n; return a < 0 || b < 0 || a >= w || b >= h ? -1 : bin[b * w + a]; }
    while (en(k) === 1) { t[2]++; k--; }
    while (en(k) === 0 && t[1] <= max) { t[1]++; k--; }
    while (en(k) === 1 && t[0] <= max) { t[0]++; k--; }
    var ini = k + 1; k = 1;
    while (en(k) === 1) { t[2]++; k++; }
    while (en(k) === 0 && t[3] <= max) { t[3]++; k++; }
    while (en(k) === 1 && t[4] <= max) { t[4]++; k++; }
    if (!proporcion(t)) return null;
    return [(dx ? x : y) + ini + t[0] + t[1] + t[2] / 2 - 0.5, t[0] + t[1] + t[2] + t[3] + t[4]];
  }
  function esquinas(bin, w, h) {
    var r = [];
    for (var y = 0; y < h; y += 2) {
      var t = [0, 0, 0, 0, 0], color = 0, largo = 0;
      for (var x = 0; x <= w; x++) {
        var p = x < w ? bin[y * w + x] : 1 - color;
        if (p === color) { largo++; continue; }
        t.shift(); t.push(largo);
        if (color === 1 && proporcion(t)) {
          var cx = Math.round(x - t[4] - t[3] - t[2] / 2 - 0.5), ver = cruzar(bin, w, h, cx, y, 0, 1, t[2]);
          var hor = ver && cruzar(bin, w, h, cx, Math.round(ver[0]), 1, 0, t[2]);
          if (hor) {
            var tam = (ver[1] + hor[1]) / 14, c = null;
            r.forEach(function (e) { if (Math.abs(e.x - hor[0]) < tam * 2.5 && Math.abs(e.y - ver[0]) < tam * 2.5) c = e; });
            if (c) { c.x = (c.x * c.n + hor[0]) / (c.n + 1); c.y = (c.y * c.n + ver[0]) / (c.n + 1); c.t = (c.t * c.n + tam) / (c.n + 1); c.n++; }
            else r.push({ x: hor[0], y: ver[0], t: tam, n: 1 });
          }
        }
        color = p; largo = 1;
      }
    }
    return r.sort(function (a, b) { return b.n - a.n; }).slice(0, 9);
  }
  function dist(a, b) { return Math.hypot(a.x - b.x, a.y - b.y); }

  /* px: RGBA de w × h. Devuelve el texto del código o null. */
  function decodificar(px, w, h) {
    var bin = binarizar(px, w, h), e = esquinas(bin, w, h), ternas = [], a, b, c;
    for (a = 0; a < e.length; a++) for (b = a + 1; b < e.length; b++) for (c = b + 1; c < e.length; c++) {
      [[a, b, c], [b, a, c], [c, a, b]].forEach(function (o) {
        var v0 = e[o[0]], p = e[o[1]], q = e[o[2]], l1 = dist(v0, p), l2 = dist(v0, q), hip = dist(p, q);
        var t = (v0.t + p.t + q.t) / 3, error = Math.abs(l1 - l2) / Math.max(l1, l2) + Math.abs(hip * hip - l1 * l1 - l2 * l2) / (hip * hip) + (Math.max(v0.t, p.t, q.t) - Math.min(v0.t, p.t, q.t)) / t;
        if (error > 1.2 || (l1 + l2) / 2 / t < 8 || (l1 + l2) / 2 / t > 22) return;
        // En la imagen (y hacia abajo), de la esquina superior izquierda a la derecha y luego abajo se gira en sentido horario.
        ternas.push((p.x - v0.x) * (q.y - v0.y) - (p.y - v0.y) * (q.x - v0.x) > 0 ? [error, v0, p, q] : [error, v0, q, p]);
      });
    }
    ternas.sort(function (x, y) { return x[0] - y[0]; });
    // Con la hoja inclinada los tres patrones no bastan: se prueban algunas perspectivas que los dejan fijos.
    var P = [0, 0.05, -0.05, 0.1, -0.1, 0.18, -0.18], pruebas = [];
    for (a = 0; a < P.length; a++) for (b = 0; b < P.length; b++) pruebas.push([P[a], P[b]]);
    pruebas.sort(function (x, y) { return Math.abs(x[0]) + Math.abs(x[1]) - Math.abs(y[0]) - Math.abs(y[1]); });
    for (var n = 0; n < Math.min(4, ternas.length); n++) for (var pr = 0; pr < pruebas.length; pr++) {
      var s = ternas[n][1], d = ternas[n][2], i2 = ternas[n][3], pg = 1 + pruebas[pr][0], ph = 1 + pruebas[pr][1], m = [], fuera = false;
      for (var f = 0; f < 21 && !fuera; f++) {
        m.push([]);
        for (var k = 0; k < 21; k++) {
          var u = (k - 3) / 14, z = (f - 3) / 14, suma = 0;
          var c0 = 1 - u - z, den = c0 + pg * u + ph * z, X = (c0 * s.x + pg * u * d.x + ph * z * i2.x) / den, Y = (c0 * s.y + pg * u * d.y + ph * z * i2.y) / den;
          for (var yy = -1; yy <= 1; yy++) for (var xx = -1; xx <= 1; xx++) {
            var gx = Math.round(X + xx * s.t * 0.2), gy = Math.round(Y + yy * s.t * 0.2);
            if (gx < 0 || gy < 0 || gx >= w || gy >= h) { fuera = true; continue; }
            suma += bin[gy * w + gx];
          }
          m[f].push(suma > 4 ? 1 : 0);
        }
      }
      var txt = fuera ? null : leerMatriz(m);
      if (txt) return txt;
    }
    return null;
  }

  // ---------------------------------------------------------------- cámara
  /* o = {video, alLeer(texto), alFallar(mensaje)}; devuelve {detener()}. */
  function camara(o) {
    var vivo = true, flujo = null, lienzo = document.createElement('canvas'), nativo = null;
    function fin() { vivo = false; if (flujo) flujo.getTracks().forEach(function (t) { t.stop(); }); o.video.srcObject = null; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { o.alFallar('Este navegador no permite usar la cámara. Escribe el código o marca la lista.'); return { detener: fin }; }
    if ('BarcodeDetector' in global) {
      try { global.BarcodeDetector.getSupportedFormats().then(function (fs) { if (fs.indexOf('qr_code') >= 0) nativo = new global.BarcodeDetector({ formats: ['qr_code'] }); }).catch(function () {}); } catch (e) { nativo = null; }
    }
    function propio() {
      var v = o.video, esc = Math.min(1, 720 / Math.max(v.videoWidth, v.videoHeight)), w = Math.round(v.videoWidth * esc), h = Math.round(v.videoHeight * esc);
      lienzo.width = w; lienzo.height = h;
      var x = lienzo.getContext('2d', { willReadFrequently: true });
      x.drawImage(v, 0, 0, w, h);
      return decodificar(x.getImageData(0, 0, w, h).data, w, h);
    }
    function ciclo() {
      if (!vivo) return;
      var paso = Promise.resolve(null);
      if (o.video.readyState >= 2 && o.video.videoWidth) {
        paso = nativo ? nativo.detect(o.video).then(function (r) { return r.length ? r[0].rawValue : null; }, function () { nativo = null; return null; }) : Promise.resolve(propio());
      }
      paso.then(function (t) { if (t && vivo) o.alLeer(t); }).catch(function () {}).then(function () { if (vivo) setTimeout(ciclo, 140); });
    }
    navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } }).then(function (s) {
      if (!vivo) { s.getTracks().forEach(function (t) { t.stop(); }); return; }
      flujo = s; o.video.srcObject = s; o.video.setAttribute('playsinline', ''); o.video.muted = true;
      return o.video.play().then(ciclo);
    }).catch(function (e) {
      o.alFallar(e && e.name === 'NotAllowedError' ? 'No diste permiso para usar la cámara. Actívalo en los ajustes del navegador o escribe el código.' : 'No se pudo abrir la cámara. Escribe el código o marca la lista.');
    });
    return { detener: fin };
  }

  global.LectorQr = { decodificar: decodificar, camara: camara };
})(typeof window !== 'undefined' ? window : globalThis);

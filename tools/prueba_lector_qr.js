/* Prueba del lector de QR de asistencia: genera códigos con la misma biblioteca del sitio, los gira, inclina, ensucia y sombrea, y comprueba
 * que se lean. Uso: node tools/prueba_lector_qr.js */
const fs = require('fs'), path = require('path'), vm = require('vm');
const js = path.join(__dirname, '..', 'public', 'assets');
const ctx = { console, Math, Float64Array, Uint8Array }; ctx.globalThis = ctx; vm.createContext(ctx);
vm.runInContext(fs.readFileSync(path.join(js, 'vendor/qrcode/qrcode.js'), 'utf8') + ';globalThis.qrcode=qrcode;', ctx);
vm.runInContext(fs.readFileSync(path.join(js, 'js/lector-qr.js'), 'utf8'), ctx);
const ABC = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
let semilla = 7; const azar = () => (semilla = (semilla * 16807) % 2147483647) / 2147483647;
function escena(codigo, o) {
  const q = ctx.qrcode(1, 'Q'); q.addData(codigo, 'Alphanumeric'); q.make();
  const n = q.getModuleCount(), w = o.w, h = o.h, px = new Uint8Array(w * h * 4), c = Math.cos(o.giro), s = Math.sin(o.giro);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    let dx = x - o.cx, dy = y - o.cy; const p = 1 + o.persp * dx / w; dx /= p; dy /= p;
    const u = (dx * c + dy * s) / o.t / o.aplana + n / 2, v = (-dx * s + dy * c) / o.t + n / 2;
    let l = u >= -3 && v >= -3 && u < n + 3 && v < n + 3 ? (u >= 0 && v >= 0 && u < n && v < n && q.isDark(Math.floor(v), Math.floor(u)) ? 45 : 225) : 120 + 40 * Math.sin(x / 9) * Math.cos(y / 13);
    if (o.mancha && u > 13 && u < 15.5 && v > 13 && v < 15.5) l = 45;
    l = l * (1 - o.sombra * x / w) + (azar() - .5) * o.ruido;
    const k = (y * w + x) * 4; px[k] = px[k + 1] = px[k + 2] = Math.max(0, Math.min(255, l)); px[k + 3] = 255;
  }
  return px;
}
const casos = { frontal: {}, girado: { giro: 0.6 }, 'de cabeza': { giro: 3.0 }, lejos: { t: 4 }, cerca: { t: 14 }, inclinado: { aplana: 0.82, giro: 0.3 }, perspectiva: { persp: 0.25, giro: -0.2 }, sombra: { sombra: 0.6 }, ruido: { ruido: 60 }, manchado: { mancha: true, giro: 1.2 } };
let mal = 0;
for (const [nombre, x] of Object.entries(casos)) {
  let ok = 0, ms = 0; const N = 25;
  for (let i = 0; i < N; i++) {
    let codigo = ''; for (let k = 0; k < 12; k++) codigo += ABC[Math.floor(azar() * 32)];
    const o = Object.assign({ w: 640, h: 480, cx: 300 + azar() * 40, cy: 220 + azar() * 40, t: 8, giro: azar() * 0.1, aplana: 1, persp: 0, sombra: 0.1, ruido: 12 }, x), px = escena(codigo, o), t0 = Date.now();
    if (ctx.LectorQr.decodificar(px, o.w, o.h) === codigo) ok++;
    ms += Date.now() - t0;
  }
  if (ok < N * 0.9) mal++;
  console.log((ok < N * 0.9 ? 'FALLA ' : 'ok    ') + nombre.padEnd(12) + ok + '/' + N + '  ' + Math.round(ms / N) + ' ms');
}
const vacio = new Uint8Array(640 * 480 * 4).map(() => azar() * 255);
if (ctx.LectorQr.decodificar(vacio, 640, 480) !== null) { console.log('FALLA imagen sin código'); mal++; } else console.log('ok    imagen sin código');
process.exit(mal ? 1 : 0);

"""Explora pantallas del sitio local para escribir un guion (selectores, formularios, textos).

Uso: python tools/tutoriales/explorar.py <correo> <clave> orden1 orden2 ...

Órdenes:
  ir:ruta            abre la ruta (sin la diagonal inicial; «ir:» es el inicio)
  MENU               lista el menú lateral (grupos y opciones con su dirección)
  ver                resume títulos, botones, enlaces y campos visibles con un selector utilizable
  forms              cada formulario de main: action, campos (tipo, * obligatorio) y botones
  texto              texto visible de main
  clic:selector      clic y espera a que cargue
  escribir:selector=>texto   teclea como una persona (para buscadores y selectores de personas)
  llenar:selector=>texto     llena de golpe
  elegir:selector=>valor · marcar:selector · archivo:selector=>ruta · esperar:segundos
  js:expresión       evalúa JavaScript y lo imprime
  foto:nombre        captura la página completa en tutoriales_youtube/_trabajo/explorar/<nombre>.png

Solo cuentas ficticias de la base local; usa la misma dirección que el motor (TUTORIALES_BASE).
"""
import os
import sys

sys.stdout.reconfigure(encoding='utf-8', errors='replace')

from playwright.sync_api import sync_playwright

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import motor  # noqa: E402

B = motor.BASE
FOTOS = os.path.join(motor.TRABAJO, 'explorar')
VER = r"""() => {
 const vis = e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden'; };
 const out = [];
 document.querySelectorAll('main h1,main h2,main h3,main button,main a[href],main input,main select,main textarea,main summary,main [role=tab]').forEach(e => {
   if (!vis(e) && e.type !== 'hidden') return;
   if (e.type === 'hidden') return;
   const t = (e.innerText || e.value || e.placeholder || e.getAttribute('aria-label') || '').trim().replace(/\s+/g,' ').slice(0,70);
   let d = e.tagName.toLowerCase();
   if (e.id) d += '#' + e.id; else if (e.name) d += '[name=' + e.name + ']';
   if (e.type && d.startsWith('input')) d += '{' + e.type + '}';
   if (e.tagName === 'A') d += '(' + e.getAttribute('href').replace(/^https?:\/\/[^/]+/,'') + ')';
   if (e.tagName === 'SELECT') d += ' opciones=' + [...e.options].slice(0,6).map(o => o.text.trim()).join('|');
   out.push(d + ' «' + t + '»');
 });
 return out.join('\n');
}"""
FORMS = r"""() => [...document.querySelectorAll('main form')].map((f,i) => i + ' ' + (f.getAttribute('action')||'') + ' :: ' +
 [...f.elements].filter(e=>e.name&&e.name!='_csrf').map(e=>e.name+'{'+e.type+(e.required?'*':'')+(e.disabled?' dis':'')+'}').join(' ') +
 ' || ' + [...f.querySelectorAll('button')].map(b=>b.innerText.trim()).join(' | ')).join('\n')"""
MENU = r"""() => [...document.querySelectorAll('#menu-lateral summary, #menu-lateral a')].map(e =>
 (e.tagName=='SUMMARY'?'## ':'   ') + e.innerText.trim().replace(/\s+/g,' ') + (e.tagName=='A' ? ' (' + e.getAttribute('href') + ')' : '')).join('\n')"""

correo, clave, *ordenes = sys.argv[1:]
with sync_playwright() as pw:
    nav = None
    for canal in [os.environ.get('TUTORIALES_CANAL'), None, 'chrome', 'msedge']:   # el mismo orden que el motor
        try:
            nav = pw.chromium.launch(channel=canal) if canal else pw.chromium.launch()
            break
        except Exception:  # noqa: BLE001
            continue
    pg = nav.new_context(viewport={'width': 1280, 'height': 720}, locale='es-MX').new_page()
    pg.goto(B + 'login')
    pg.fill('#email-login', correo); pg.click('#btn-correo'); pg.fill('#clave-login', clave); pg.click('#btn-clave')
    pg.wait_for_url(lambda u: '/login' not in u, timeout=20000)
    for o in ordenes:
        cmd, _, arg = o.partition(':')
        try:
            if cmd == 'ir':
                pg.goto(B + arg); pg.wait_for_load_state('networkidle')
            elif cmd == 'MENU':
                print('===== menú'); print(pg.evaluate(MENU))
            elif cmd == 'ver':
                print('=====', pg.url.replace(B, '/')); print(pg.evaluate(VER))
            elif cmd == 'forms':
                print('===== formularios', pg.url.replace(B, '/')); print(pg.evaluate(FORMS))
            elif cmd == 'texto':
                print('===== texto', pg.url.replace(B, '/')); print(pg.locator('main').inner_text()[:6000])
            elif cmd == 'clic':
                pg.locator(arg).first.click(); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(400)
            elif cmd == 'escribir':
                s, v = arg.split('=>', 1); pg.locator(s).first.press_sequentially(v, delay=60); pg.wait_for_timeout(1200)
            elif cmd == 'llenar':
                s, v = arg.split('=>', 1); pg.locator(s).first.fill(v)
            elif cmd == 'elegir':
                s, v = arg.split('=>', 1); pg.locator(s).first.select_option(v)
            elif cmd == 'marcar':
                pg.locator(arg).first.check()
            elif cmd == 'archivo':
                s, v = arg.split('=>', 1); pg.locator(s).first.set_input_files(v)
            elif cmd == 'esperar':
                pg.wait_for_timeout(int(float(arg) * 1000))
            elif cmd == 'js':
                print(pg.evaluate(arg))
            elif cmd == 'foto':
                os.makedirs(FOTOS, exist_ok=True)
                pg.screenshot(path=os.path.join(FOTOS, arg + '.png'), full_page=True); print('foto', arg)
            else:
                print('orden desconocida:', o)
        except Exception as e:  # noqa: BLE001
            print('FALLÓ', o, '→', str(e).split('\n')[0])
    nav.close()

#!/usr/bin/env python3
"""Toma la captura de cada paso de las guías del manual (docs/MANUAL.md, «Capturas»).

Recorre los guiones de los tutoriales con el mismo motor que graba los videos (tools/tutoriales/motor.py), en el sitio
LOCAL con su base de pruebas, y después de cada paso narrado guarda la pantalla en
public/assets/manual/pasos/<clave>.jpg. La clave es la del párrafo en narraciones.json: si el texto de un paso cambia,
su clave cambia y el manual deja de mostrar la captura anterior hasta que se vuelve a tomar.

    python tools/manual_sitio/capturas.py                 todas las guías
    python tools/manual_sitio/capturas.py 6 21            solo las guías 6 y 21 (número de narraciones.py)
    python tools/manual_sitio/capturas.py --faltantes     solo las guías a las que les falta alguna captura
    python tools/manual_sitio/capturas.py --limpiar       borra capturas de pasos que ya no existen

Requisitos: los de los tutoriales (docs/TUTORIALES_VIDEO.md): sitio local en http://127.0.0.1:8090/, Playwright y PyYAML.
NUNCA contra producción. Igual que el ensayo de un guion, cambia la base local (corre sus `preparar`).
Después: git add public/assets/manual, commit y publicar; luego python tools/manual_sitio/generar.py para los PDF.
"""
import io
import json
import os
import sys
import time

if hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')

RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(RAIZ, 'tools', 'tutoriales'))
DESTINO = os.path.join(RAIZ, 'public', 'assets', 'manual', 'pasos')
GUIAS = os.path.join(RAIZ, 'app', 'Modules', 'Manual', 'datos', 'guias.json')
ANCHO = 1100          # ancho final de la imagen (px); se guarda en JPEG de calidad 72


# El rótulo de quien actúa va al pie del menú lateral: arriba taparía el encabezado y a la derecha, los botones.
ROTULO = '#tut-actor{left:14px!important;top:auto!important;right:auto!important;bottom:14px!important}'
# Espera a que termine lo que se está moviendo (cambio de página, tarjetas que entran), sin contar lo que se repite siempre.
QUIETA = """() => Promise.race([new Promise(r => setTimeout(r, 2500)), Promise.all(document.getAnimations()
    .filter(a => a.effect && a.effect.getComputedTiming().endTime !== Infinity).map(a => a.finished.catch(() => 0)))]).then(() => 1)"""


def asentar(pg):
    for _ in range(3):
        try:
            pg.wait_for_load_state('load', timeout=8000)
            pg.add_style_tag(content=ROTULO)
            pg.evaluate(QUIETA)
            return
        except Exception:  # noqa: BLE001 — la página cambió mientras se esperaba: se vuelve a esperar en la nueva
            time.sleep(0.3)


def sin_fundido(ruta):
    r = ruta.fetch()
    ruta.fulfill(response=r, body=r.text().replace('navigation: auto', 'navigation: none'))


def hacer(motor, g, accion, ctx):
    """Una acción, y la espera de la página que haya pedido: sin la voz no hay pausas, y un envío lento (generar o firmar un
    PDF) se cortaría con el paso siguiente."""
    vivas = getattr(g, 'cargas', None)
    if vivas is None:
        vivas = g.cargas = set()
        # Sin el fundido entre páginas: la captura saldría con las dos encimadas.
        g.ctx.route('**/app.css*', sin_fundido)
        principal = lambda r: r.is_navigation_request() and not r.frame.parent_frame  # noqa: E731
        g.ctx.on('request', lambda r: vivas.add(r) if principal(r) else None)
        g.ctx.on('requestfinished', lambda r: vivas.discard(r))
        g.ctx.on('requestfailed', lambda r: vivas.discard(r))
    try:
        motor.ejecutar(g, [accion], ctx)
    except Exception as e:  # noqa: BLE001
        if 'Execution context was destroyed' not in str(e):
            raise
        asentar(g.pg)
        motor.ejecutar(g, [accion], ctx)
    if set(accion) & {'clic', 'texto', 'menu', 'subir', 'ir'}:
        g.pg.wait_for_timeout(120)
        limite = time.monotonic() + 30
        while vivas and time.monotonic() < limite:
            g.pg.wait_for_timeout(60)
        vivas.clear()


def guardar(pg, clave):
    from PIL import Image
    im = Image.open(io.BytesIO(pg.screenshot(type='png'))).convert('RGB')
    if im.width > ANCHO:
        im = im.resize((ANCHO, round(im.height * ANCHO / im.width)), Image.LANCZOS)
    im.save(os.path.join(DESTINO, clave + '.jpg'), 'JPEG', quality=72, optimize=True)


def main():
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    guias = json.load(open(GUIAS, encoding='utf-8'))['guias']
    claves = {p['clave'] for g in guias for t in g['tramos'] for p in t['pasos']}
    os.makedirs(DESTINO, exist_ok=True)
    if '--limpiar' in sys.argv:
        n = 0
        for f in os.listdir(DESTINO):
            if f.endswith('.jpg') and f[:-4] not in claves:
                os.remove(os.path.join(DESTINO, f))
                n += 1
        print('Borradas %d capturas de pasos que ya no existen.' % n)
        return 0
    if '--faltantes' in sys.argv:
        guias = [g for g in guias if any(not os.path.isfile(os.path.join(DESTINO, p['clave'] + '.jpg')) for t in g['tramos'] for p in t['pasos'])]
    elif args:
        guias = [g for g in guias if g['numero'] in args]
    if not guias:
        print('Nada que capturar.')
        return 0

    import yaml
    from playwright.sync_api import sync_playwright
    import motor

    if '127.0.0.1' not in motor.BASE and 'localhost' not in motor.BASE:
        print('Solo contra el sitio local: TUTORIALES_BASE apunta a ' + motor.BASE)
        return 2
    motor.PAUSA = 0
    motor.ESCALA = 1          # una captura de 1280 px basta para el manual
    fallas = 0
    with sync_playwright() as pw:
        for guia in guias:
            ruta = os.path.join(motor.AQUI, 'guiones', guia['guion'] + '.yaml')
            guion = yaml.safe_load(open(ruta, encoding='utf-8'))
            motor.completar_guion(guion, ruta)
            hechas = 0
            for n, parte in enumerate(motor.partes_del_video(guion), 1):
                g = motor.Grabador(pw, os.path.join(motor.TRABAJO, 'manual', 'cuadros_%d' % os.getpid()))
                g.pausa = lambda s: time.sleep(min(float(s), 0.4))
                g.t0 = time.monotonic()
                ctx = parte['datos']
                accion = None
                try:
                    for accion in parte.get('antes', []):
                        hacer(motor, g, accion, ctx)
                    conservar = True
                    for p in parte['pasos']:
                        # La clave se calcula antes de ejecutar el paso, con los datos fijos del guion: igual que narraciones.py.
                        clave = motor.clave_voz(motor._con_datos(p['decir'], parte['datos']).strip()) if p.get('decir') else None
                        if not conservar:
                            g.quitar_resaltes()
                        conservar = not p.get('quitar_resaltes', True)
                        for accion in p.get('hacer', []):
                            hacer(motor, g, accion, ctx)
                        if clave and clave in claves:
                            time.sleep(0.35)
                            asentar(g.pg)
                            guardar(g.pg, clave)
                            hechas += 1
                except Exception as e:  # noqa: BLE001
                    fallas += 1
                    print('  FALLA guía %s, tramo %d · %s → %s' % (guia['numero'], n, accion, str(e).split('\n')[0][:240]))
                finally:
                    g.cerrar()
            print('Guía %s · %s: %d de %d capturas' % (guia['numero'], guia['titulo'], hechas, guia['pasos']))
    print('Capturas en ' + os.path.relpath(DESTINO, RAIZ) + ('' if not fallas else ' · %d tramos con falla (corrige el guion y repite con su número)' % fallas))
    return 1 if fallas else 0


if __name__ == '__main__':
    sys.exit(main())

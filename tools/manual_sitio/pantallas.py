#!/usr/bin/env python3
"""Captura UNA pantalla de cada opción del menú, por rol, para el manual (docs/MANUAL.md, «Capturas»).

A diferencia de `capturas.py` (que toma la pantalla de cada paso narrado de las guías), esto recorre el MENÚ completo
de cada rol y guarda su pantalla principal. Entra con una cuenta de ESE rol, así cada manual muestra solo lo que su
público ve: el de profesor no enseña opciones de administrador, el de alumno no ve las de la Subdirección, etc.

    python tools/manual_sitio/pantallas.py                 todos los roles del catálogo
    python tools/manual_sitio/pantallas.py titular profesor solo esos roles
    python tools/manual_sitio/pantallas.py --faltantes     solo las pantallas que aún no tienen captura

Las imágenes quedan en public/assets/manual/pantallas/<rol>/<slug>.jpg (una carpeta por rol porque la misma ruta se ve
distinta según el rol). El generador las coloca junto a cada opción en «Tu menú, opción por opción».

Requisitos (los de los tutoriales, docs/TUTORIALES_VIDEO.md): sitio LOCAL en marcha (TUTORIALES_BASE, por omisión
http://localhost:8090/) con su base de pruebas `plataforma_fi`, Playwright y Pillow. NUNCA contra producción.
La contraseña común de las cuentas de prueba locales se pasa en MANUAL_CLAVE (la pone `--preparar-cuentas`).
Después: git add public/assets/manual/pantallas, commit y publicar; luego python tools/manual_sitio/generar.py para los PDF.
"""
import io
import json
import os
import re
import sys
import time

if hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')

RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
BASE = os.environ.get('TUTORIALES_BASE', 'http://localhost:8090/').rstrip('/') + '/'
CLAVE = os.environ.get('MANUAL_CLAVE', '')
CATALOGO = os.path.join(RAIZ, 'tools', 'manual_sitio', 'catalogo.json')
DESTINO = os.path.join(RAIZ, 'public', 'assets', 'manual', 'pantallas')
ANCHO_VENTANA, ALTO_VENTANA, ANCHO_FINAL = 1280, 820, 1100   # ventana de escritorio; la imagen final se reduce a 1100 px

# Una cuenta de prueba por rol del menú. Son cuentas locales/ficticias; nunca cuentas de personas reales en producción.
CUENTAS = {
    'admin': 'admin.prueba.local@uaemex.mx',
    'titular': 'subacademica@fi.uaemex.mx',           # Subdirección Académica (el manual «subdireccion» usa este menú)
    'operativo': 'julia.ejemplo@uaemex.mx',
    'bibliotecario': 'prueba.libros.biblio@uaemex.mx',
    'profesor': 'profesor.manual.ejemplo@uaemex.mx',
    'coordinador': 'coordina.manual.ejemplo@uaemex.mx',
    'alumno': 'alumno.manual.ejemplo@uaemex.mx',
}


# Pantallas que muestran correos reales o enlaces no públicos de formularios: el repositorio es público, no se capturan.
EXCLUIR = {('titular', 'ingesta-grafo'), ('admin', 'seguridad-llaves-mcp'), ('admin', 'formularios'), ('titular', 'formularios'),
           # Su captura es la del guion 40 («Profesor Ejemplo NNNN», alumnos con XXXX): la cuenta del manual no tiene pagos.
           ('profesor', 'herramientas-mis-pagos-examenes')}


def slug(ruta):
    return re.sub(r'[^a-z0-9]+', '-', ruta.split('#')[0].lower()).strip('-') or 'inicio'


def rutas_de(catalogo, rol):
    vistas, rutas = set(), []
    for i in catalogo['roles'].get(rol, []):
        r = i['ruta'].split('#')[0]
        if r not in vistas:
            vistas.add(r)
            rutas.append(r)
    return rutas


def guardar(pg, rol, s):
    from PIL import Image
    carpeta = os.path.join(DESTINO, rol)
    os.makedirs(carpeta, exist_ok=True)
    im = Image.open(io.BytesIO(pg.screenshot(type='png'))).convert('RGB')
    if im.width > ANCHO_FINAL:
        im = im.resize((ANCHO_FINAL, round(im.height * ANCHO_FINAL / im.width)), Image.LANCZOS)
    im.save(os.path.join(carpeta, s + '.jpg'), 'JPEG', quality=72, optimize=True)


def es_error(pg):
    """True si la ruta cayó en «Página no encontrada» (404/403) o en un error de PHP, que expone rutas y usuarios de la
    base: no se captura."""
    try:
        t = pg.inner_text('body', timeout=3000)
    except Exception:
        return True
    if re.search(r'Fatal error|Uncaught |Stack trace|SQLSTATE|Parse error|(Warning|Notice|Deprecated): ', t):
        return True
    return 'Página no encontrada' in t and ('no existe en la plataforma' in t or '404' in t)


def entrar(pg, correo):
    pg.context.clear_cookies()
    pg.goto(BASE + 'login')
    pg.fill('#email-login', correo)
    pg.click('#btn-correo')
    pg.fill('#clave-login', CLAVE)
    pg.click('#btn-clave')
    pg.wait_for_url(lambda u: '/login' not in u, timeout=20000)


def main():
    if '127.0.0.1' not in BASE and 'localhost' not in BASE:
        print('Solo contra el sitio local: TUTORIALES_BASE apunta a ' + BASE)
        return 2
    if not CLAVE:
        print('Falta MANUAL_CLAVE (la contraseña común de las cuentas de prueba locales).')
        return 2
    catalogo = json.load(open(CATALOGO, encoding='utf-8'))
    pedidos = [a for a in sys.argv[1:] if not a.startswith('--')]
    roles = pedidos or list(CUENTAS)
    solo_faltantes = '--faltantes' in sys.argv

    from playwright.sync_api import sync_playwright
    fallas = 0
    with sync_playwright() as pw:
        nav = None
        for canal in [os.environ.get('TUTORIALES_CANAL'), None, 'chrome', 'msedge']:
            try:
                nav = pw.chromium.launch(channel=canal) if canal else pw.chromium.launch()
                break
            except Exception:
                continue
        if nav is None:
            print('No hay navegador para Playwright: instala Chrome o Edge, o «playwright install chromium».')
            return 2
        for rol in roles:
            correo = CUENTAS.get(rol)
            if not correo:
                print('Sin cuenta de prueba para el rol ' + rol)
                continue
            rutas = [r for r in rutas_de(catalogo, rol) if (rol, slug(r)) not in EXCLUIR]
            if solo_faltantes:
                rutas = [r for r in rutas if not os.path.isfile(os.path.join(DESTINO, rol, slug(r) + '.jpg'))]
            if not rutas:
                continue
            ctx = nav.new_context(viewport={'width': ANCHO_VENTANA, 'height': ALTO_VENTANA}, device_scale_factor=1,
                                  locale='es-MX', timezone_id='America/Mexico_City')
            pg = ctx.new_page()
            pg.set_default_timeout(20000)
            pg.on('dialog', lambda d: d.accept())
            hechas = 0
            omitidas = 0
            try:
                entrar(pg, correo)
            except Exception as e:
                print('  FALLA al entrar como %s (%s): %s' % (rol, correo, str(e).split(chr(10))[0][:160]))
                ctx.close()
                fallas += 1
                continue
            for ruta in rutas:
                try:
                    pg.goto(BASE + ruta.lstrip('/'), wait_until='networkidle', timeout=20000)
                    time.sleep(0.4)
                    if es_error(pg):
                        # Esta opción no aplica a este rol: no se guarda y se borra una captura vieja si la hubiera.
                        viejo = os.path.join(DESTINO, rol, slug(ruta) + '.jpg')
                        if os.path.isfile(viejo):
                            os.remove(viejo)
                        omitidas += 1
                        continue
                    guardar(pg, rol, slug(ruta))
                    hechas += 1
                except Exception as e:
                    fallas += 1
                    print('  FALLA %s · %s → %s' % (rol, ruta or '(inicio)', str(e).split(chr(10))[0][:160]))
            print('Rol %s (%s): %d de %d pantallas%s' % (rol, correo, hechas, len(rutas),
                  ('' if not omitidas else ' (%d no aplican a este rol)' % omitidas)))
            ctx.close()
        nav.close()
    print('Pantallas en ' + os.path.relpath(DESTINO, RAIZ) + ('' if not fallas else ' · %d con falla' % fallas))
    return 1 if fallas else 0


if __name__ == '__main__':
    sys.exit(main())

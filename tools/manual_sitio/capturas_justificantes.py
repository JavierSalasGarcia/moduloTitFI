#!/usr/bin/env python3
"""Capturas de los justificantes vistos por el alumnado: public/assets/manual/justificantes/ (tema justificar-faltas.md).

    TUTORIALES_BASE=http://localhost:8090/ python tools/manual_sitio/capturas_justificantes.py

En la base LOCAL, con las cuentas de ejemplo de los tutoriales: la alumna solicita, la coordinación niega, la alumna corrige y la
coordinación aprueba y firma. Nunca contra producción. Volver a correrlo si cambian las vistas de justificantes de Grupos.
"""
import datetime
import io
import os
import subprocess
import tempfile

import capturas_clases as C
from PIL import Image
from playwright.sync_api import sync_playwright

P = C.P
DEST = os.path.join(P.RAIZ, 'public', 'assets', 'manual', 'justificantes')
MARCELA = 'marcela.ejemplo@uaemex.mx'


def foto(pg, nombre, *sel):
    pg.add_style_tag(content='.barra-superior{position:static!important}*{transition:none!important;animation:none!important}')
    pg.wait_for_timeout(350)
    c = [pg.locator(s).first.evaluate('e=>{const r=e.getBoundingClientRect();return [r.left+scrollX,r.top+scrollY,r.right+scrollX,r.bottom+scrollY]}') for s in sel]
    x, y = min(i[0] for i in c), min(i[1] for i in c)
    caja = {'x': x, 'y': y, 'width': max(i[2] for i in c) - x, 'height': max(i[3] for i in c) - y}
    im = Image.open(io.BytesIO(pg.screenshot(full_page=True, clip=caja))).convert('RGB')
    im.save(os.path.join(DEST, nombre + '.jpg'), 'JPEG', quality=82, optimize=True)
    print(nombre, im.size)


def sesion(nav, correo):
    c = nav.new_context(viewport={'width': 1100, 'height': 900}, device_scale_factor=1, locale='es-MX', timezone_id='America/Mexico_City')
    pg = c.new_page()
    pg.on('dialog', lambda d: d.accept())
    P.entrar(pg, correo)
    return pg


def main():
    C.php('preparar.php', 'cuenta', C.PAULA, 'Paula Ejemplo', 'femenino', P.CLAVE, 'IME', 5)
    C.php('preparar.php', 'profesor', MARCELA, 'Marcela Ejemplo', 'femenino', 'Dra.', P.CLAVE)
    C.php('preparar_guiones.php', 'gui_coordina', MARCELA, 'IME')
    C.php('preparar_reuniones.php', 'rol', MARCELA, 'coordinador')
    C.gru('gru_justificantes', C.PAULA)
    hoy = datetime.date.today()
    pdf = os.path.join(tempfile.mkdtemp(), 'Constancia_del_congreso.pdf')
    subprocess.run([C.PHP, os.path.join(P.RAIZ, 'tools', 'tutoriales', 'archivo_ejemplo.php'), pdf, 'Constancia de participación', 'Paula Ejemplo'],
                   check=True, stdout=subprocess.DEVNULL, cwd=P.RAIZ)
    with sync_playwright() as pw:
        nav = pw.chromium.launch(channel='chrome')
        a, m = sesion(nav, C.PAULA), sesion(nav, MARCELA)
        a.goto(P.BASE + 'herramientas/mis-asistencias/justificante', wait_until='networkidle')
        a.check('main input[name=caso][value=externo]')
        a.fill('main input[name=evento]', 'Congreso Nacional de Ingeniería')
        a.fill('main input[name=inicio]', str(hoy - datetime.timedelta(days=5)))
        a.fill('main input[name=fin]', str(hoy - datetime.timedelta(days=4)))
        a.locator('main textarea').first.fill('Presenté un trabajo en el congreso.')
        a.set_input_files("main input[name='documentos[]']", pdf)
        foto(a, 'solicitud', "main form:has(input[name=caso])")
        a.click("main button:has-text('Enviar solicitud')")
        a.wait_for_load_state('networkidle')
        ruta = a.url
        num = ruta.rstrip('/').split('/')[-1]
        foto(a, 'revision', 'main section.card:has(.flash-alerta)')
        m.goto(P.BASE + 'oficios-justificantes/' + num, wait_until='networkidle')
        m.fill('main textarea[name=motivo]', 'La constancia no trae las fechas del congreso. Adjunta el programa o una constancia con las fechas.')
        m.click("main form[action$='/negar'] button")
        m.wait_for_load_state('networkidle')
        a.goto(ruta, wait_until='networkidle')
        foto(a, 'negado', 'main section.card:has(.flash-alerta)', "main form[action$='/corregir']")
        a.fill('main textarea[name=subsanacion]', 'Adjunto la constancia con las fechas.')
        a.set_input_files("main form[action$='/corregir'] input[type=file]", pdf)
        a.click("main button:has-text('Enviar corrección')")
        a.wait_for_load_state('networkidle')
        m.goto(P.BASE + 'oficios-justificantes/' + num, wait_until='networkidle')
        m.click("main form[action$='/aprobar'] button")
        m.wait_for_load_state('networkidle')
        # La coordinación firma el oficio con su garabato.
        m.wait_for_function("() => { const e = document.querySelector('#area-estado'); return !e || e.textContent.trim() !== ''; }")
        lienzo = m.locator('#pad-firma')
        lienzo.scroll_into_view_if_needed()
        m.wait_for_timeout(300)
        c = lienzo.bounding_box()
        puntos = [(.2, .6), (.3, .25), (.35, .7), (.5, .3), (.55, .7), (.75, .45)]
        m.mouse.move(c['x'] + c['width'] * puntos[0][0], c['y'] + c['height'] * puntos[0][1])
        m.mouse.down()
        for x, y in puntos[1:]:
            m.mouse.move(c['x'] + c['width'] * x, c['y'] + c['height'] * y, steps=6)
        m.mouse.up()
        m.click('#btn-autografa')
        m.wait_for_function("() => !document.querySelector('#pad-firma')")
        m.wait_for_load_state('networkidle')
        a.goto(ruta, wait_until='networkidle')
        foto(a, 'aprobado', 'main section.card:has(.flash-exito)')
        a.goto(P.BASE + 'herramientas/mis-asistencias', wait_until='networkidle')
        foto(a, 'lista', '#justificantes')
        nav.close()


if __name__ == '__main__':
    main()

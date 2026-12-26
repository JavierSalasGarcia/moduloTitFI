#!/usr/bin/env python3
"""Capturas de «Mis grupos» (profesorado) y «Mis asistencias» (alumnado), opción por opción: public/assets/manual/clases/.

    TUTORIALES_BASE=http://localhost:8090/ python tools/manual_sitio/capturas_clases.py

Prepara en la base LOCAL un semestre ficticio (preparar_grupos.php, `gru_semestre`), recorre las pantallas con las cuentas de
ejemplo de los tutoriales y recorta cada sección. Nunca contra producción. Volver a correrlo si cambia una vista del módulo Grupos.
Las usan los temas mis-clases.md, acuerdos-evaluacion.md y mis-asistencias.md.
"""
import io
import json
import os
import subprocess
import tempfile

import pantallas as P
from PIL import Image
from playwright.sync_api import sync_playwright

if '127.0.0.1' not in P.BASE and 'localhost' not in P.BASE:
    raise SystemExit('Solo contra el sitio local.')
PHP = os.environ.get('TUTORIALES_PHP', r'C:\xampp\php\php.exe' if os.name == 'nt' else 'php')
DEST = os.path.join(P.RAIZ, 'public', 'assets', 'manual', 'clases')
os.makedirs(DEST, exist_ok=True)
P.CLAVE = 'Tutorial-2026!'      # la de los guiones: cuentas ficticias de la base local
GAB, ALMA, PAULA = 'gabriel.ejemplo@uaemex.mx', 'alma.ejemplo@uaemex.mx', 'paula.ejemplo@uaemex.mx'
hechas = []


def php(script, *a):
    r = subprocess.run([PHP, os.path.join(P.RAIZ, 'tools', 'tutoriales', script), *map(str, a)], capture_output=True, text=True, encoding='utf-8', cwd=P.RAIZ)
    if r.returncode:
        raise SystemExit('%s %s: %s' % (script, ' '.join(map(str, a)), (r.stdout + r.stderr).strip()[-600:]))
    return json.loads(r.stdout.strip().splitlines()[-1])


def gru(*a):
    return php('preparar_grupos.php', *a)


def guardar(im, nombre):
    im = im.convert('RGB')
    if im.width > 1100:
        im = im.resize((1100, round(im.height * 1100 / im.width)), Image.LANCZOS)
    im.save(os.path.join(DEST, nombre + '.jpg'), 'JPEG', quality=80, optimize=True)
    hechas.append(nombre)


def foto(pg, nombre, *sel, alto=0):
    """Recorta la unión de los elementos (con un margen); `alto` limita la altura en px de página."""
    pg.add_style_tag(content='*{scroll-behavior:auto!important}.barra-superior{position:static!important}')
    pg.wait_for_timeout(350)
    if P.es_error(pg):
        raise SystemExit(nombre + ': ' + pg.inner_text('body')[:300])
    c = [pg.locator(s).first.evaluate('e=>{const r=e.getBoundingClientRect();return [r.left+scrollX,r.top+scrollY,r.right+scrollX,r.bottom+scrollY]}') for s in sel]
    m = 10
    x, y, x2, y2 = min(i[0] for i in c) - m, min(i[1] for i in c) - m, max(i[2] for i in c) + m, max(i[3] for i in c) + m
    if alto:
        y2 = min(y2, y + alto)
    x, y = max(0, x), max(0, y)
    guardar(Image.open(io.BytesIO(pg.screenshot(full_page=True, clip={'x': x, 'y': y, 'width': x2 - x, 'height': y2 - y}))), nombre)


def pdf(pg, ruta, nombre, parte=1.0):
    """Primera página (o su parte de arriba) de un PDF del sitio."""
    import pymupdf
    r = pg.request.get(P.BASE + ruta)
    d = pymupdf.open(stream=r.body(), filetype='pdf')
    x = d[0].get_pixmap(dpi=120)
    im = Image.frombytes('RGB', (x.width, x.height), x.samples)
    guardar(im.crop((0, 0, im.width, round(im.height * parte))), nombre)


def preparar():
    php('preparar.php', 'profesor', GAB, 'Gabriel Ejemplo', 'masculino', 'Dr.', P.CLAVE)
    php('preparar.php', 'profesor', ALMA, 'Alma Ejemplo', 'femenino', 'Dra.', P.CLAVE)
    php('preparar.php', 'cuenta', PAULA, 'Paula Ejemplo', 'femenino', P.CLAVE, 'IME', 5)
    gru('gru_semestre_fin', PAULA)
    gru('gru_limpiar', GAB)
    gru('gru_limpiar', ALMA)
    d = {}
    d.update(gru('gru_grupo', ALMA, 'Dinámica', '04', 'alumnos', 'd'))
    d.update(gru('gru_grupo', GAB, 'Transferencia de calor', '03', 'alumnos', 't', PAULA))
    d.update(gru('gru_clases', GAB, '03', 'sin_horario'))
    d.update(gru('gru_grupo', GAB, 'Mecánica de fluidos', '02', 'solicitudes', 'b', PAULA))
    d.update(gru('gru_grupo', GAB, 'Termodinámica', '01', 'alumnos', 'g', PAULA))
    d.update(gru('gru_clases', GAB, '01', 'parcial'))
    d.update(gru('gru_semestre', GAB, '01', PAULA))
    return d


def profesor(nav, d):
    c = nav.new_context(viewport={'width': 1180, 'height': 900}, device_scale_factor=1.5, locale='es-MX', timezone_id='America/Mexico_City')
    p = c.new_page()
    p.on('dialog', lambda x: x.accept())
    P.entrar(p, GAB)
    ir = lambda r: p.goto(P.BASE + r, wait_until='networkidle')
    g, b, t = d['g_id'], d['b_id'], d['t_id']

    ir('herramientas/asistencias')
    foto(p, 'mis-grupos', '.mg-lista', '#disponibilidad')
    ir('acuerdos-evaluacion/nuevo')
    p.locator('.ux-combo input').first.click()
    p.keyboard.type('termo', delay=40)
    p.wait_for_timeout(300)
    foto(p, 'agregar-grupo', 'form.formulario', '.ux-combo-lista:not([hidden])', alto=460)

    # Código, solicitudes, asistencia y alumnos
    ir('acuerdos-evaluacion/%s' % b)
    foto(p, 'solicitudes', '#alumnos form', '#alumnos h3')
    foto(p, 'codigo', '.gr-cod >> xpath=ancestor::section')
    ir('acuerdos-evaluacion/%s/codigo' % b)
    foto(p, 'qr-grupo', '.cg')
    ir('acuerdos-evaluacion/%s' % g)
    p.evaluate("()=>document.querySelector('#asistencia details').open=true")
    foto(p, 'asistencia', '#asistencia')
    p.evaluate("()=>{document.querySelector('#asistencia details').open=false;document.querySelector('#sesiones').open=true}")
    foto(p, 'sesiones', '#asistencia', alto=560)
    foto(p, 'alumnos', '#alumnos')
    foto(p, 'justificantes-grupo', '#justificantes')
    pdf(p, 'acuerdos-evaluacion/%s/asistencia/relacion' % g, 'relacion', .62)

    # Una sesión: tema, escáner y lista
    ir('herramientas/asistencia/%s' % d['s_id'])
    p.fill('#es-tema input[name=nota]', 'Quedó pendiente un ejercicio.')
    foto(p, 'sesion-tema', '#tema')
    foto(p, 'sesion-lista', '.es-msg >> xpath=ancestor::section', '#es-lista >> xpath=ancestor-or-self::section')
    # Reporte de Teams
    f = os.path.join(tempfile.gettempdir(), 'reporte_teams_ejemplo.csv')
    open(f, 'w', encoding='utf-8').write(d['teams_csv'])
    ir('acuerdos-evaluacion/%s' % g)
    p.evaluate("()=>document.querySelector('#asistencia details').open=true")
    p.set_input_files('input[name=reporte]', f)
    p.click('text=Revisar reporte')
    p.wait_for_load_state('networkidle')
    foto(p, 'teams', 'form[action$="/teams/guardar"] >> xpath=ancestor::section', 'section.card >> nth=-1')
    os.remove(f)

    # Acuerdo de evaluación
    ir('acuerdos-evaluacion/%s/acuerdo' % g)
    foto(p, 'acuerdo-formas', '#f-ac')
    p.check('input[name=modo][value=plataforma]')
    for i, (r, x, v) in enumerate((('Exámenes parciales', 'Dos parciales, con el mismo valor', '50'), ('Tareas y ejercicios', 'Una serie por unidad', '20'), ('Proyecto', 'Reporte y presentación en equipo', '30'))):
        p.locator('[name="rubro[]"]').nth(i).fill(r)
        p.locator('[name="descripcion[]"]').nth(i).fill(x)
        p.locator('[name="valor[]"]').nth(i).fill(v)
    foto(p, 'acuerdo-rubros', '[data-para=plataforma]', '#ac-enviar')
    p.click('#ac-enviar')
    p.wait_for_load_state('networkidle')
    gru('gru_firmas', GAB, '01', 7, PAULA)
    ir('acuerdos-evaluacion/%s/acuerdo/ver' % g)
    p.evaluate("()=>document.querySelectorAll('#acuerdo details').forEach(x=>x.open=true)")
    foto(p, 'acuerdo-firmas', '#acuerdo')

    # Planeación didáctica
    ir('clases/%s/planeacion' % t)
    foto(p, 'horario', '#horario')
    ir('clases/%s/planeacion' % g)
    p.evaluate("()=>document.getElementById('pl-tablero').scrollLeft=0")
    foto(p, 'planeacion', '#planeacion')
    foto(p, 'descargas', '.barra-acciones')
    p.locator('.pl-col >> nth=0').locator('.pl-tar:not(.sigue)').last.click()
    foto(p, 'planeacion-mover', '#pl-elegido', '#pl-tablero')
    p.locator('.pl-col >> nth=1').locator('text=Pasar aquí').click()
    foto(p, 'planeacion-guardar', '.pl-barra-acc', '#pl-guardar')
    p.click('#pl-guardar button')
    p.wait_for_load_state('networkidle')
    foto(p, 'planeacion-propia', '.pl-barra-acc', 'form[action$="/planeacion/restaurar"]')
    foto(p, 'examenes-finales', '#examenes')
    p.evaluate("()=>document.querySelector('#avance details').open=true")
    foto(p, 'avance', '#avance', alto=620)
    p.evaluate("()=>document.querySelector('#horario details').open=true")
    foto(p, 'horario-cambiar', '#horario')
    pdf(p, 'clases/%s/planeacion/pdf' % g, 'planeacion-pdf', .7)
    pdf(p, 'clases/%s/reporte' % g, 'avance-pdf', .7)

    # Evidencias, ruta con avance, borrar y disponibilidad
    ir('clases/%s/evidencias' % g)
    p.check('#ev-papel')
    p.fill('[name=descripcion_papel]', 'Exámenes parciales en papel')
    p.fill('[name=enlace]', 'https://ejemplo.sharepoint.com/evidencias-termodinamica')
    p.evaluate('()=>document.activeElement.blur()')
    foto(p, 'evidencias', 'form[action$="/evidencias"] >> xpath=ancestor::section')
    ir('herramientas/asistencias/%s' % g)
    foto(p, 'ruta', '[role=status]', '.rt')
    p.evaluate("()=>document.getElementById('borrar').open=true")
    foto(p, 'borrar', '#borrar')
    ir('clases/disponibilidad')
    p.locator('.ux-combo input').first.click()
    p.keyboard.type('termodin', delay=40)
    p.keyboard.press('ArrowDown')
    p.keyboard.press('Enter')
    p.click('#dp-agregar')
    p.locator('[name="definitividad[]"]').first.check()
    for k in ('1-07', '1-09', '3-07', '3-09', '2-17', '4-17'):
        p.locator('input[value="%s"] + span' % k).click()
    foto(p, 'disponibilidad', 'form[action$="clases/disponibilidad"]')
    c.close()


def alumna(nav, d):
    c = nav.new_context(viewport={'width': 1100, 'height': 900}, device_scale_factor=1.5, locale='es-MX', timezone_id='America/Mexico_City')
    p = c.new_page()
    P.entrar(p, PAULA)
    ir = lambda r: p.goto(P.BASE + r, wait_until='networkidle')
    ir('acuerdos-evaluacion/unirse')
    p.fill('input[name=codigo]', d['d_codigo'])
    foto(p, 'al-codigo', 'form[action$="/unirse"]')
    p.click('text=Continuar')
    p.wait_for_load_state('networkidle')
    foto(p, 'al-unirse', 'form[action$="/unirse"] >> xpath=ancestor::section')
    p.click('text=Pedir unirme a este grupo')
    p.wait_for_load_state('networkidle')
    ir('herramientas/mis-asistencias')
    foto(p, 'al-materias', '.barra-acciones', '.rejilla-deptos')
    ir('herramientas/mi-qr')
    foto(p, 'al-qr', '.mq')
    m = 'acuerdos-evaluacion/materia/%s' % d['g_id']
    ir(m)
    foto(p, 'al-acuerdo', 'h3:has-text("Acuerdo de evaluación") >> xpath=ancestor::section')
    p.locator('#examenes input[name=calificacion]').first.fill('8.5')
    p.locator('#examenes form button').first.click()
    p.wait_for_load_state('networkidle')
    ir(m)
    foto(p, 'al-examenes', '#examenes')
    foto(p, 'al-temas', '#programacion', alto=620)
    foto(p, 'al-asistencias', 'h3:has-text("Mis asistencias") >> xpath=ancestor::section', alto=620)
    ir('calendario?mes=' + d.get('c_mes', ''))
    foto(p, 'al-calendario', '[data-calendar-month]')
    c.close()


def main():
    d = preparar()
    with sync_playwright() as pw:
        nav = pw.chromium.launch(channel=os.environ.get('TUTORIALES_CANAL', 'chrome'))
        try:
            profesor(nav, d)
            alumna(nav, d)
        finally:
            nav.close()
            gru('gru_semestre_fin', PAULA)
    print('%d capturas en %s' % (len(hechas), os.path.relpath(DEST, P.RAIZ)))


if __name__ == '__main__':
    main()

"""Recorre de punta a punta la titulación de licenciatura en la copia local y toma las capturas de los manuales
(docs/manuales/titulacion/img + _capturas.json). Un pasante distinto por opción; cada recorrido hace lo que haría cada persona:
el pasante captura, sube, firma con su garabato y envía a validación; Titulación valida, devuelve y coteja; el comité revisa a doble
ciego; la asesoría, la Coordinación, los sinodales, la Jefatura, la Subdirección y la Dirección firman lo suyo.

Uso (con la copia local preparada por semilla_manuales.php y las variables MANUAL_* de lib.py):
    python tools/manual_titulacion/recorrido.py                 # las 11 opciones, «dejar» y «consultas»
    python tools/manual_titulacion/recorrido.py tesis egel      # solo esas opciones
    python tools/manual_titulacion/recorrido.py dejar           # borrar, pausar, retomar y «una modalidad activa»
    python tools/manual_titulacion/recorrido.py consultas       # listas y seguimiento (al final, con trámites ya avanzados)

Lo particular de cada recorrido: «tesis» (dos vueltas del comité y un documento devuelto), «residencia» (coasesor y aval de los
Consejos), «articulo» (carta de excepción del Repositorio), «egel» y «tesis» (además, desde el celular). Las opciones usan pasantes
distintos: pueden correr a la vez si cada proceso tiene su propia carpeta MANUAL_IMG.
"""
import datetime
import os
import re
import subprocess
import sys
import tempfile
import time

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
from lib import IMG, LOG, STORAGE, Sesion, correos, crear_pdf, sync_playwright, tam  # noqa: E402

PHP = os.environ.get('PHP', 'php')
OPCIONES = ['aprovechamiento', 'egel', 'creditos', 'articulo', 'ensayo', 'memoria', 'aplicacion', 'autoempleo', 'residencia', 'tesina', 'tesis']
SIN_TRABAJO = {'aprovechamiento', 'egel', 'creditos'}
MOVIL = {'tesis', 'egel'}
# Nombre y número de cuenta, los de semilla_manuales.php.
PASANTES = {
    'aprovechamiento': ('Alicia Ejemplo Morales', '2011001'), 'egel': ('Eduardo Ejemplo Rangel', '2011002'),
    'creditos': ('Carla Ejemplo Benítez', '2011003'), 'articulo': ('Arturo Ejemplo Delgado', '2011004'),
    'ensayo': ('Elisa Ejemplo Navarro', '2011005'), 'memoria': ('Mateo Ejemplo Guerrero', '2011006'),
    'aplicacion': ('Andrea Ejemplo Campos', '2011007'), 'autoempleo': ('Aurelio Ejemplo Sandoval', '2011008'),
    'residencia': ('Regina Ejemplo Montiel', '2011010'), 'tesina': ('Tadeo Ejemplo Estrada', '2011011'),
    'tesis': ('Teresa Ejemplo Hinojosa', '2011009'),
}
TITULOS = {
    'articulo': 'Detección temprana de fallas en motores de inducción con aprendizaje profundo',
    'ensayo': 'La ética del dato en los sistemas de recomendación educativos',
    'memoria': 'Implantación de una plataforma de monitoreo de redes en una empresa de logística',
    'aplicacion': 'Automatización del inventario de un almacén regional con lectores RFID',
    'autoempleo': 'Desarrollo y operación de un despacho de software para comercios locales',
    'residencia': 'Modelado de la demanda eléctrica de un campus universitario',
    'tesina': 'Revisión de técnicas de compresión de modelos de lenguaje para dispositivos embebidos',
    'tesis': 'Sistema de visión por computadora para clasificar residuos reciclables',
}
SINODALES = [('Sergio Ejemplo Cárdenas', 'Dr.', 'masculino', 'prueba.sinodal1@uaemex.mx'),
             ('Laura Ejemplo Quintero', 'Dra.', 'femenino', 'prueba.sinodal2@uaemex.mx'),
             ('Tomás Ejemplo Rendón', 'M. en I.', 'masculino', 'prueba.sinodal3@uaemex.mx'),
             ('Pablo Ejemplo Andrade', 'Dr.', 'masculino', 'prueba.evaluador1@uaemex.mx'),
             ('Ana Ejemplo Ferrer', 'M. en C.', 'femenino', 'prueba.evaluador2@uaemex.mx')]
REVISORES = ['prueba.evaluador1@uaemex.mx', 'prueba.evaluador2@uaemex.mx', 'prueba.evaluador3@uaemex.mx']
JEFA, SUB, DIR = 'prueba.jefatura.titulacion@uaemex.mx', 'prueba.subdirector.academico@uaemex.mx', 'prueba.director@uaemex.mx'
ENC, COORD, ASESOR = 'prueba.encargada.comision@uaemex.mx', 'prueba.coordinador.computacion@uaemex.mx', 'prueba.asesor@uaemex.mx'
COASESORA = 'prueba.coasesor@uaemex.mx'
OBS_DEVUELTO = 'El PDF está incompleto: falta la segunda página. Escanéalo completo, a color, y vuelve a subirlo.'
# Documentos que solo aplican en ciertos casos: el pasante de ejemplo pulsa «No me aplica».
CONDICIONALES = re.compile(r'/(const_autenticacion|const_ingles|cv_art5|dictamen_consejos|registro_dgp|carta_presentacion|oficio_prorroga)$')
VALORES = {
    'carrera': 'computacion', 'plan': 'ICO-2019', 'anio_ingreso': '2019', 'anio_egreso': '2024', 'telefono': '7220000000', 'acentos': 'Sí',
    'ocupacion': 'Desarrollo de software', 'fecha_nacimiento': '2001-05-17', 'vez': 'primera', 'testimonio': 'satisfactorio', 'resultado': 'unanimidad',
    'fecha_examen': '2026-11-14', 'hora': '11:00', 'lugar': 'Sala de exámenes profesionales', 'area': 'Computación y sistemas',
    'asesor': 'Raúl Ejemplo Medina', 'asesor_correo': ASESOR, 'asesor_grado': 'Dr.', 'asesor_genero': 'masculino',
    'periodo': 'Enero de 2024 a noviembre de 2026', 'programa': 'Maestría en Ciencias de Datos, Universidad de Ejemplo',
    'revista': 'Revista de Ejemplo de Ingeniería Aplicada', 'indice': 'Scielo (dirección de la revista en el índice)',
    'investigador': 'Dr. Bruno Ejemplo Salinas', 'proyecto': 'Eficiencia energética en campus universitarios', 'clave_proyecto': 'EJ-2026-014',
    'fecha_inicio': '2026-03-02', 'fecha_fin': '2026-10-30', 'unidad': 'Despacho Ejemplo de Software, domicilio fiscal de ejemplo',
    'planteamiento': 'La separación manual de residuos es lenta y poco uniforme. Se propone apoyar la clasificación con un sistema automático de bajo costo.',
    'justificacion': 'Una clasificación oportuna reduce el volumen que llega al relleno sanitario y facilita el reciclaje en la Facultad.',
    'hipotesis': 'Un modelo entrenado con imágenes locales clasifica los residuos con una exactitud mayor al 90 %.',
    'objetivo': 'Desarrollar y evaluar un prototipo que resuelva el problema planteado con equipo disponible en la Facultad.',
    'metodologia': 'Recopilación de datos, diseño del prototipo, pruebas de laboratorio y evaluación con indicadores definidos.',
    'referencias': 'Ejemplo, A. (2024). Fundamentos del tema. Editorial de Ejemplo.\nEjemplo, B. (2025). Métodos aplicados. Revista de Ejemplo, 12(3), 45-60.',
    'capitulado': 'Introducción\nMarco teórico\nDiseño del sistema\nPruebas y resultados\nConclusiones',
    'razones': 'El trabajo requiere la experiencia de la coasesora en análisis de series de tiempo, que complementa la del asesor.',
    'domicilio': 'Calle de Ejemplo 10, Colonia Ejemplo, Toluca, México, C. P. 50000', 'medio': 'Revista de Ejemplo de Ingeniería Aplicada',
    'folio_medio': 'EJ-0815', 'fecha_libre': '2027-12-01',
}
TEXTO = 'Texto de ejemplo: aquí describes con tus palabras lo que pide el formato, de forma clara y breve.'

FORMS_JS = """() => [...document.querySelectorAll('form')].map((f,i) => ({
  i, action: f.getAttribute('action') || '',
  els: [...f.elements].filter(e => e.name && e.name !== '_csrf').map(e => ({tag: e.tagName, type: e.type, name: e.name, req: e.required, dis: e.disabled, val: e.value,
    max: e.maxLength, opts: e.tagName === 'SELECT' ? [...e.options].filter(o => !o.disabled).map(o => o.value) : []}))
})).filter(f => f.action.includes('titulacion'))"""


# ------------------------------------------------------------------------------------------------ utilidades

class Fotos:
    """Numera las capturas y evita repetir la misma pantalla: <opción>_<actor>_<n>_<tema>. El generador las toma por tema."""

    def __init__(self, op):
        self.op, self.n, self.vistos = op, {}, set()

    def una_vez(self, k):
        if k in self.vistos:
            return False
        self.vistos.add(k)
        return True

    def tomar(self, s, actor, tema, pie, **kw):
        if self.op == 'nulo' or not self.una_vez((actor, tema)):
            return None
        self.n[actor] = self.n.get(actor, 0) + 1
        # El encabezado fijo tapa los recortes largos y las listas de sugerencias tapan los campos.
        if s.pg.locator('[data-prof]').count():
            s.pg.wait_for_timeout(700)
        s.pg.add_style_tag(content='header, .topbar, .barra-superior { position: static !important; }')
        s.pg.evaluate("() => { if (document.activeElement) document.activeElement.blur(); document.querySelectorAll('.prof-lista, .sp-lista, .tit-prof-lista').forEach(l => { l.hidden = true; l.style.display = 'none'; }); }")
        if not s.movil:
            kw['alto_max'] = min(kw.get('alto_max', 1050), 1050)   # más alta, en la página del manual no se lee
        return s.foto(f'{self.op}_{actor}_{self.n[actor]:02d}_{tema}', pie, actor=actor, opcion=self.op, extra={'tarea': tema}, **kw)


class Elenco:
    def __init__(self, pw):
        self.pw, self.s = pw, {}

    def __call__(self, email):
        if email not in self.s:
            self.s[email] = Sesion(self.pw, email)
        return self.s[email]

    def cerrar(self):
        for x in self.s.values():
            x.cerrar()


PIES_BOTON = {
    'confirmar': 'Confirmas que tu trabajo está concluido y que tu asesor lo avala.',
    'generar_voto_aprobatorio': 'La plataforma genera el voto y pide la firma a tu asesor y a tus revisores.',
    'generar_solicitud_coasesoria': 'La plataforma genera la solicitud y pide la firma a tu asesor y a tu coasesor.',
    'generar_carta_ri': 'La plataforma llena la carta del Repositorio Institucional; al generarla pasas a firmarla.',
}


def formularios(pg):
    return pg.evaluate(FORMS_JS)


def enviar(s, loc):
    loc.click()
    s.pg.wait_for_load_state('networkidle')


def exigir(s, que):
    """Detiene el recorrido si la plataforma contestó con un error."""
    e = s.pg.locator('.flash-error')
    if e.count():
        raise RuntimeError(f'{que}: {e.first.inner_text().strip()}')


def valor(el, ctx):
    k = re.search(r'\[(\w+)\]', el['name'])
    k = k.group(1) if k else el['name']
    v = ctx.get(k) or VALORES.get(k)
    if el['tag'] == 'SELECT' and v not in el['opts']:
        v = None
    if v is None and el['req']:
        if el['tag'] == 'SELECT':
            v = next((o for o in el['opts'] if o), '')
        else:
            v = {'date': datetime.date.today().isoformat(), 'time': '11:00', 'email': 'ejemplo@ejemplo.com'}.get(el['type'], TEXTO)
            v = v[:el['max']] if el['max'] and el['max'] > 0 else v
    return v


def llenar(s, fo, ctx):
    """Llena un formulario de formularios() con los valores de ejemplo, sin enviarlo."""
    form = s.pg.locator('form').nth(fo['i'])
    if any(e['name'].startswith('crono_a[') for e in fo['els']):
        form.evaluate("""f => ['Revisión de la literatura', 'Diseño y desarrollo', 'Pruebas y redacción'].forEach((t, i) => {
            f.querySelector('[name="crono_a[' + i + ']"]').value = t;
            f.querySelectorAll('[name="crono_b[' + i + '][]"]').forEach((c, j) => { c.checked = j >= i * 2 && j < i * 2 + 2; }); })""")
    for el in fo['els']:
        if el['dis'] or el['type'] in ('hidden', 'submit', 'button', 'file', 'radio') or el['name'].startswith('crono_'):
            continue
        loc = form.locator(f'[name="{el["name"]}"]').first
        if el['type'] == 'checkbox':
            if el['req']:
                loc.check()
            continue
        v = valor(el, ctx)
        if v is None or v == '':
            continue
        if el['tag'] == 'SELECT':
            loc.select_option(v)
        else:
            loc.fill(str(v))
    # El buscador de profesores pone sugerencias después de escribir.
    s.pg.wait_for_timeout(250)
    return form


def firmar_aqui(s, f, actor, tema, pie):
    """Pantalla de firma: espera al documento, dibuja el garabato y firma."""
    if not s.pg.locator('#form-firma').count():
        return False
    s.garabato()
    s.pg.locator('#visor').evaluate('v => { v.style.maxHeight = "270px"; v.closest("section").id = "manual-firma"; }')
    # El documento, a la altura del recuadro de la firma.
    s.pg.evaluate("() => { const v = document.querySelector('#visor'), c = v.querySelector('[aria-label=\"Área de tu firma\"]'); if (c) v.scrollTop += c.getBoundingClientRect().top - v.getBoundingClientRect().top - 110; }")
    s.pg.wait_for_timeout(300)
    f.tomar(s, actor, tema, pie, recorte='#manual-firma')
    enviar(s, s.pg.locator('#form-firma button[type=submit]'))
    exigir(s, 'Firma de ' + actor)
    return True


def en_menu(s):
    """Abre los grupos del menú lateral que contienen la página actual."""
    s.pg.evaluate("() => document.querySelectorAll('aside details, nav details').forEach(d => { if (d.querySelector('.activo, [aria-current]')) d.open = true; })")


# ------------------------------------------------------------------------------------------------ pasante

def iniciar(a, f, op, movil=None):
    """De la lista de opciones a la confirmación de inicio. Devuelve el id del trámite."""
    via = 'Sin trabajo escrito' if op in SIN_TRABAJO else 'Con trabajo escrito'
    a.ir('titulacion/licenciatura')
    a.pg.locator('details.tit-via', has_text=via).first.evaluate('d => d.open = true')
    f.tomar(a, 'pasante', 'entrada', f'Abres «{via}» y eliges la opción.', resaltar=f'a.tit-opc[href$="/modalidad/{op}"]', con_menu=True)
    if movil:
        movil.ir('titulacion/licenciatura')
        movil.pg.locator('details.tit-via', has_text=via).first.evaluate('d => d.open = true')
        f.tomar(movil, 'pasante', 'movil_entrada', 'Desde el celular: las opciones se abren con un toque.', resaltar=f'a.tit-opc[href$="/modalidad/{op}"]')
    a.ir(f'titulacion/licenciatura/modalidad/{op}')
    f.tomar(a, 'pasante', 'informativa', 'La página de la opción, antes de iniciar: qué necesitas, cómo será tu trámite y su manual.', completa=True, alto_max=1500)
    if a.pg.locator('input[name=variante]').count():
        a.pg.check('input[name=variante][value=pagando_menos]')
    a.pg.check('input[name=acepto]')
    sel = f'form[action$="/modalidad/{op}"]'
    f.tomar(a, 'pasante', 'iniciar', 'Aceptas el aviso de privacidad y pulsas «Iniciar mi trámite».', resaltar=sel)
    enviar(a, a.pg.locator(sel + ' button[type=submit]'))
    f.tomar(a, 'pasante', 'confirmar_inicio', 'La plataforma te pide confirmar: hasta aquí no se ha creado nada.', resaltar='.tit-confirma')
    if a.pg.locator('.tit-confirma input[name=entiendo]').count():
        a.pg.check('.tit-confirma input[name=entiendo]')
    enviar(a, a.pg.locator('.tit-confirma button[type=submit]').first)
    exigir(a, 'Inicio')
    return int(re.search(r'tramite/(\d+)', a.pg.url).group(1))


def etapa_de(accion):
    return accion.rsplit('/', 1)[-1]


def capturar_etapa(a, tid, ctx, f, etapa):
    """Llena el formulario de datos de la etapa en curso, una vez (o de nuevo, para la versión corregida del protocolo)."""
    for fo in formularios(a.pg):
        if fo['action'].endswith('/captura/' + etapa):
            form = llenar(a, fo, ctx)
            pies = {'datos': 'Tus datos se capturan una sola vez; con ellos se llenan todos los formatos.', 'protocolo': 'El protocolo se escribe aquí mismo; el asesor se busca por nombre o correo.',
                    'sustentacion': 'La estructura capitular: un capítulo por renglón.', 'revision': 'La solicitud de revisión del trabajo escrito.'}
            form.evaluate("f => f.id = 'manual-form'")
            f.tomar(a, 'pasante', 'captura_' + etapa, pies.get(etapa, 'Los datos de esta etapa.'), recorte='#manual-form')
            enviar(a, form.locator('button[type=submit]').first)
            exigir(a, 'Captura de ' + etapa)
            return True
    return False


def subir_todo(a, tid, ctx, f):
    """Sube, desde «Documentos que te faltan», todos los PDF que no son condicionales; devuelve cuántos."""
    n = 0
    base = f'titulacion/licenciatura/tramite/{tid}'
    while True:
        a.ir(base)
        dev = a.pg.locator('#checklist .tit-obs').count()
        if dev:
            f.tomar(a, 'pasante', 'devuelto', 'Un documento devuelto: arriba y en la lista ves qué corregir y por qué.', resaltar='.tit-devuelto')
        pend = [fo for fo in formularios(a.pg) if '/documento/' in fo['action'] and any(e['name'] == 'volver' for e in fo['els'])
                and not CONDICIONALES.search(fo['action']) and (etapa_de(fo['action']) != 'evidencia_embargo' or ctx.get('excepcion'))]
        pend = [fo for fo in pend if (fo['action'], bool(dev)) not in ctx['subidos']]
        if not pend:
            return n
        form = a.pg.locator('form').nth(pend[0]['i'])
        form.locator('input[type=file]').set_input_files(crear_pdf())
        ctx['subidos'].add((pend[0]['action'], bool(dev)))
        f.tomar(a, 'pasante', 'checklist', '«Documentos que te faltan»: subes cada PDF cuando lo tienes, en el orden que quieras.', recorte='#checklist')
        enviar(a, form.locator('button[type=submit]').first)
        exigir(a, 'Subida de ' + pend[0]['action'])
        n += 1


def pasante(a, tid, ctx, f, op):
    """Hace todo lo que hoy le toca al pasante. Devuelve cuántas acciones hizo."""
    base = f'titulacion/licenciatura/tramite/{tid}'
    hechas = 0
    for _ in range(40):
        a.ir(base)
        if a.pg.locator('.tit-siguiente').count() and not a.pg.locator('.tit-siguiente.espera').count():
            f.tomar(a, 'pasante', 'siguiente', '«Tu siguiente paso» dice siempre qué hacer y te lleva ahí.', completa=True, alto_max=1300)
        # 1. Firmar lo que ya está generado.
        mia = a.pg.locator('a[href*="titulacion/firma/mia/"]')
        if mia.count():
            enviar(a, mia.first)
            firmar_aqui(a, f, 'pasante', 'firmar', 'Marcas en el documento el recuadro de tu firma, dibujas tu garabato y pulsas «Firmar».')
            hechas += 1
            continue
        fs = formularios(a.pg)
        acciones = {fo['action']: fo for fo in fs}
        # 2. Datos de la etapa.
        cap = next((x for x in acciones if '/captura/' in x), None)
        if cap and cap not in ctx['capturadas']:
            ctx['capturadas'].add(cap)
            if capturar_etapa(a, tid, ctx, f, etapa_de(cap)):
                hechas += 1
                continue
        # 3. Datos de los formatos adicionales que piden la coasesoría y las cartas del Repositorio.
        adic = [x for x in ('coasesoria', 'carta_ri', 'carta_excepcion_ri') if any(y.endswith('/adicional/' + x) for y in acciones) and x not in ctx['adicionales']
                and (x != 'coasesoria' or ctx.get('coasesor')) and (x != 'carta_excepcion_ri' or ctx.get('excepcion'))]
        if adic and op not in SIN_TRABAJO and ctx.get('tema_aprobado'):
            x = adic[0]
            ctx['adicionales'].add(x)
            fo = next(v for k, v in acciones.items() if k.endswith('/adicional/' + x))
            a.abrir_detalles(f'form[action$="/adicional/{x}"]')
            form = llenar(a, fo, ctx)
            f.tomar(a, 'pasante', 'adicional_' + x, '«Solicitudes y formatos adicionales»: aquí capturas lo que pide este formato.', resaltar=f'form[action$="/adicional/{x}"]')
            enviar(a, form.locator('button[type=submit]').first)
            exigir(a, 'Formato adicional ' + x)
            hechas += 1
            continue
        # 4. Generar y firmar los formatos, confirmar el desarrollo.
        gen = [fo for fo in fs if '/generar/' in fo['action'] or '/confirmar/' in fo['action']]
        if ctx.get('excepcion'):
            gen = [x for x in gen if not x['action'].endswith('/carta_ri') or any(e['name'] == 'formato' for e in x['els'])]
        if gen:
            form = a.pg.locator('form').nth(gen[0]['i'])
            clave = 'confirmar' if '/confirmar/' in gen[0]['action'] else 'generar_' + etapa_de(gen[0]['action'])
            form.evaluate("f => { f.id = 'manual-boton'; const d = f.closest('.tit-doc'); if (d) d.id = 'manual-doc'; }")
            f.tomar(a, 'pasante', clave, PIES_BOTON.get(clave, 'La plataforma llena el formato con tus datos; al generarlo pasas a firmarlo.'), resaltar='#manual-boton button')
            enviar(a, form.locator('button[type=submit]').first)
            exigir(a, clave)
            # Al generar se abre la pantalla de firma cuando el pasante firma primero.
            if firmar_aqui(a, f, 'pasante', 'firmar', 'Marcas en el documento el recuadro de tu firma, dibujas tu garabato y pulsas «Firmar».'):
                pass
            hechas += 1
            continue
        # 5. Lo que no le aplica.
        na = [fo for fo in fs if '/noaplica/' in fo['action'] and CONDICIONALES.search(fo['action']) and (tid, fo['action']) not in ctx['subidos']]
        if na:
            ctx['subidos'].add((tid, na[0]['action']))
            form = a.pg.locator('form').nth(na[0]['i'])
            form.evaluate("f => { f.id = 'manual-na'; }")
            f.tomar(a, 'pasante', 'no_aplica', 'Los documentos que solo aplican en ciertos casos se descartan con «No me aplica».', resaltar='#manual-na')
            enviar(a, form.locator('button[type=submit]').first)
            hechas += 1
            continue
        # 6. PDF que faltan y «Enviar a validación».
        if ctx.get('sube', True):
            n = subir_todo(a, tid, ctx, f)
            hechas += n
        env = a.pg.locator(f'form[action$="/tramite/{tid}/enviar"] button')
        if env.count():
            f.tomar(a, 'pasante', 'enviar', 'Lo subido espera en «Subidos, sin enviar» hasta que pulsas «Enviar a validación».', resaltar=f'form[action$="/tramite/{tid}/enviar"] button')
            enviar(a, env.first)
            exigir(a, 'Enviar a validación')
            f.tomar(a, 'pasante', 'en_validacion', 'Ya enviados: Titulación los revisa; mientras, llevas tus originales a cotejo.', recorte='#checklist')
            hechas += 1
            continue
        return hechas
    return hechas


def agendar(a, tid, f, op, desde=None):
    """Elige fecha, lugar, hora y sínodo del examen que está en turno."""
    a.ir(f'titulacion/licenciatura/tramite/{tid}')
    fo = a.pg.locator('#form-agenda')
    if not fo.count():
        return False
    previo = 'examen previo' in fo.inner_text().lower() or a.pg.locator('#etapa-revision').count() > 0
    minimo = datetime.date.fromisoformat(fo.locator('[data-fecha]').get_attribute('min'))
    d = max(minimo, desde or minimo)
    for _ in range(40):
        if d.weekday() < 5:
            fo.locator('[data-fecha]').fill(d.isoformat())
            fo.locator('[data-fecha]').dispatch_event('change')
            a.pg.wait_for_timeout(700)
            lug = fo.locator('[data-lugar] option:not([disabled])').evaluate_all('o => o.map(x => x.value).filter(v => v)')
            if lug:
                fo.locator('[data-lugar]').select_option(lug[0])
                horas = fo.locator('[data-hora] option').evaluate_all('o => o.map(x => x.value).filter(v => v)')
                if horas:
                    fo.locator('[data-hora]').select_option(horas[0])
                    break
        d += datetime.timedelta(days=1)
    else:
        raise RuntimeError('Sin horarios libres')
    for i, (nombre, grado, genero, correo) in enumerate(SINODALES):
        for campo, v in (('nombre', nombre), ('grado', grado), ('email', correo)):
            if fo.locator(f'input[name="s[{i}][{campo}]"]').count():
                fo.locator(f'input[name="s[{i}][{campo}]"]').fill(v)
        fo.locator(f'select[name="s[{i}][genero]"]').select_option(genero)
    a.pg.wait_for_timeout(500)
    f.tomar(a, 'pasante', 'agenda_previo' if previo else 'agenda_definitivo', 'Eliges fecha, lugar y hora, y propones a tu ' + ('sínodo.' if previo else 'jurado.'), recorte='#form-agenda')
    enviar(a, fo.locator('button[type=submit]').first)
    exigir(a, 'Agenda')
    f.tomar(a, 'pasante', 'agendado', 'Solicitud enviada: el Coordinador de Docencia ratifica o modifica tu propuesta.', completa=True, alto_max=1300)
    return True


# ------------------------------------------------------------------------------------------------ Titulación

def titulacion(j, tid, ctx, f, op):
    """Valida, devuelve una vez, coteja y registra los hitos del Departamento."""
    hechas = 0
    for _ in range(90):
        j.ir(f'titulacion/gestion/{tid}')
        val = j.pg.evaluate("""() => [...document.querySelectorAll('.tit-doc')].filter(d => [...d.querySelectorAll('h4 .tit-chip')].some(c => c.textContent.trim() === 'Por validar'))
            .map(d => ({id: d.id, nombre: d.querySelector('h4').childNodes[0].textContent.trim(), forma: !!d.querySelector('button[value=aprobado]')})).filter(x => x.forma)""")
        val = [x for x in val if 'aval de coasesoría' not in x['nombre']]   # la resuelven los Consejos
        if val:
            f.tomar(j, 'responsable_titulacion', 'expediente', 'El expediente: cada documento con su estado, su PDF y los botones para resolverlo.', completa=True, alto_max=1500)
            x = next((v for v in val if ctx['devuelve'] and re.search('nacimiento|bachillerato', v['nombre'], re.I)), None) or val[0]
            doc = j.pg.locator('[id="' + x['id'] + '"]')
            if ctx['devuelve'] and re.search('nacimiento|bachillerato', x['nombre'], re.I):
                ctx['devuelve'] = False
                doc.locator('input[name=comentario]').fill(OBS_DEVUELTO)
                f.tomar(j, 'responsable_titulacion', 'devolver', 'Devolver: escribes qué debe corregir y pulsas «Devolver».', resaltar='[id="' + x['id'] + '"]')
                enviar(j, doc.locator('button[value=rechazado]'))
            else:
                f.tomar(j, 'responsable_titulacion', 'validar', 'Validar: abres el PDF y pulsas «Formato correcto y legible».', resaltar='[id="' + x['id'] + '"]')
                enviar(j, doc.locator('button[value=aprobado]'))
            exigir(j, 'Validación de ' + x['nombre'])
            hechas += 1
            continue
        cot = j.pg.locator('form[action*="/cotejo/"] button:has-text("Cotejado con el original")')
        if cot.count() and ctx.get('coteja', True):
            cot.first.evaluate("b => b.closest('.tit-doc').setAttribute('data-manual-doc', '1')")
            f.tomar(j, 'responsable_titulacion', 'cotejo', 'Cotejo: con el original a la vista, pulsas «Cotejado con el original».', resaltar='[data-manual-doc]')
            enviar(j, cot.first)
            exigir(j, 'Cotejo')
            f.tomar(j, 'responsable_titulacion', 'cotejado', 'El documento queda «Original cotejado», con quién y cuándo.', completa=False)
            hechas += 1
            continue
        hito = next((fo for fo in formularios(j.pg) if '/hito/' in fo['action'] and fo['action'] not in ctx['hitos']), None)
        if hito:
            ctx['hitos'].add(hito['action'])
            clave = etapa_de(hito['action'])
            form = llenar(j, hito, {'fecha': ctx['fecha_toma'] if clave == 'fecha' else None, 'acta': ctx['acta']})
            form.evaluate("f => f.id = 'manual-form'")
            f.tomar(j, 'responsable_titulacion', 'hito_' + clave, {'resultado': 'Registras el resultado, la fecha y el número de acta.', 'fecha': 'Fijas fecha, hora y lugar de la toma de protesta.'}.get(clave, 'Registras lo que le toca al Departamento en esta etapa.'), resaltar='#manual-form')
            enviar(j, form.locator('button[type=submit]').first)
            exigir(j, 'Hito ' + clave)
            hechas += 1
            continue
        return hechas
    return hechas


def turnar(j, folio, f):
    """Protocolos recibidos: si la licenciatura no se turnó sola a su comité, Titulación la turna."""
    j.ir('titulacion/protocolos')
    f.tomar(j, 'responsable_titulacion', 'protocolos', '«Protocolos recibidos»: cada protocolo con su comité y sus revisiones.', con_menu=True)
    b = j.pg.locator('section.tarjeta, article', has_text=folio).locator('button:has-text("Turnar a la comisión")')
    if b.count():
        enviar(j, b.first)
        return 1
    return 0


def firmar_bandeja(s, f, actor, tema, pie):
    s.ir('titulacion/firmas')
    if not s.pg.locator('input[name="ids[]"]').count():
        return 0
    f.tomar(s, actor, tema, pie, completa=True, alto_max=1300)
    enviar(s, s.pg.locator('button:has-text("Firmar todos los pendientes")').first)
    if 'Selecciona al menos' not in s.texto():   # otro recorrido simultáneo ya firmó lo pendiente
        exigir(s, 'Firma en bandeja')
    return 1


# ------------------------------------------------------------------------------------------------ enlaces de correo

def actor_de(correo):
    c = correo.split('@')[0].replace('prueba.', '')
    return {'asesor': 'asesor', 'coasesor': 'coasesor', 'coordinador.computacion': 'coordinador_carrera'}.get(c, 'sinodal')


PIES_FIRMA = {'protocolo_firmado': 'el protocolo', 'revision_firmada': 'la solicitud de revisión', 'voto_aprobatorio': 'el voto aprobatorio'}


def enlaces(e, desde, folio, f, vistos):
    """Atiende cada enlace personal que la plataforma mandó por correo en este trámite, con la cuenta de quien lo recibió."""
    n = 0
    for para, bloque in correos(LOG, desde):
        if folio not in bloque or not para.startswith('prueba.') or para.startswith('prueba.pasante'):
            continue
        for ruta in re.findall(r'/titulacion/(?:firma|jurado|sinodal)/t/[\w-]+', bloque):
            if ruta in vistos:
                continue
            vistos.add(ruta)
            s, actor, tipo = e(para), actor_de(para), ruta.split('/')[2]
            if tipo == 'firma' and actor in ('asesor', 'coasesor') and (actor, 'por_firmar') not in f.vistos:
                s.ir('firmas')
                f.tomar(s, actor, 'por_firmar', '«Firmas de documentos», sección «Por firmar»: aquí se junta todo lo que espera tu firma.', con_menu=True)
            s.ir(ruta)
            if tipo == 'firma':
                asunto = re.sub(r'[^a-z]+', '_', s.pg.locator('h1, section.tarjeta h2').first.inner_text().split('·')[0].lower().translate(str.maketrans('áéíóúñ', 'aeioun'))).strip('_')
                n += firmar_aqui(s, f, actor, asunto, 'Lees el documento, marcas el recuadro de tu firma, dibujas tu garabato y pulsas «Firmar».')
                continue
            boton = s.pg.locator('form[action$="/firmar"] button[type=submit]')
            if not boton.count():
                continue
            if tipo == 'jurado':
                f.tomar(s, actor, 'asignar', 'Ratificas el sínodo propuesto o cambias a quien consideres, y pulsas «Firmar asignación».', completa=True, alto_max=1500)
            else:
                f.tomar(s, actor, 'citacion', 'Tu oficio de citación: lo abres, descargas el trabajo y pulsas «Firmar de recibido».')
            enviar(s, boton.first)
            exigir(s, 'Enlace ' + tipo)
            f.tomar(s, actor, 'asignado' if tipo == 'jurado' else 'acuse', 'Asignación firmada: la plataforma prepara el oficio de cada sinodal.' if tipo == 'jurado' else 'Acuse firmado: la fecha del examen aparece en tu calendario.')
            n += 1
    return n


# ------------------------------------------------------------------------------------------------ comité de protocolos

def ruta_de(s, lista, folio, patron):
    """Enlace del renglón o tarjeta que contiene el folio."""
    s.ir(lista)
    return s.pg.evaluate("""([folio, patron]) => { const re = new RegExp(patron); for (const a of document.querySelectorAll('main a')) { const h = a.getAttribute('href') || '';
        if (!re.test(h)) continue; let n = a; while (n && n.tagName !== 'MAIN') { if (n.matches('section, article, tr, .tarjeta')) { if (n.innerText.includes(folio)) return h; } n = n.parentElement; } } return null; }""", [folio, patron])


def comite(e, folio, f, ctx):
    n = 0
    en = e(ENC)
    href = ruta_de(en, 'titulacion/comision', folio, r'/comision/\d+$')
    if not href:
        return 0
    f.tomar(en, 'comision_protocolos', 'bandeja', '«Mi comité de revisión»: los protocolos en curso y el estado de cada revisión.', con_menu=True)
    en.ir(href)
    vuelta = ctx.setdefault('vuelta', 1)
    # Enviar a revisión con la propuesta sorteada.
    asig = en.pg.locator('form[action$="/asignar"]')
    if vuelta == 1 and not ctx.get('asignado') and asig.count():
        if not asig.locator('input[name="miembros[]"]:checked').count():
            for c in asig.locator('input[name="miembros[]"]:not([disabled])').all()[:3]:
                c.check()
        f.tomar(en, 'comision_protocolos', 'asignar', 'La plataforma sortea una propuesta de revisores; la apruebas, la editas o pides otro sorteo, y pulsas «Enviar a revisión».', resaltar='#revisores')
        enviar(en, asig.locator('button[type=submit]').first)
        exigir(en, 'Enviar a revisión')
        f.tomar(en, 'comision_protocolos', 'asignado', 'Enviado a revisión: cada revisor con su fecha límite, el recordatorio y la opción de retirarlo.', resaltar='#revisores')
        ctx['asignado'] = True
        n += 1
    if vuelta == 1:
        for i, m in enumerate(REVISORES + [ENC]):
            rv = e(m)
            hr = ruta_de(rv, 'titulacion/revision', folio, r'/revision/\d+$')
            if not hr:
                continue
            f.tomar(rv, 'comision_protocolos', 'lista_revisor', '«Protocolos por revisar»: solo ves el folio, el tema y tu fecha límite.', con_menu=True)
            rv.ir(hr)
            form = rv.pg.locator('#form-revision')
            if not form.count():
                continue
            aprueba = not (ctx.get('dos_vueltas') and i == 0)
            form.locator(f'input[name=propuesta][value={"aprobado" if aprueba else "no_aprobado"}]').check()
            form.locator('input[name=requiere_coord][value=no]').check()
            form.locator('textarea[name=forma]').fill('Redacción clara. Conviene unificar el formato de las referencias y numerar las secciones.')
            form.locator('textarea[name=fondo]').fill('El objetivo y la metodología son congruentes.' if aprueba else 'Falta precisar cómo se medirá el resultado: conviene incluir los indicadores y el criterio para comprobar la hipótesis.')
            f.tomar(rv, 'comision_protocolos', 'revision', 'Tu revisión: propuesta, observaciones de forma y de fondo, y anexos si los necesitas.', completa=True, alto_max=1500)
            enviar(rv, form.locator('button[formaction$="/firmar"]'))
            exigir(rv, 'Firma de la revisión')
            n += 1
    # Resolver la vuelta.
    en.ir(href)
    dic = en.pg.locator('#form-dictamen')
    if dic.count():
        aprueba = vuelta > 1 or not ctx.get('dos_vueltas')
        dic.locator(f'input[name=dictamen][value={"aprobado" if aprueba else "no_aprobado"}]').check()
        en.pg.wait_for_timeout(300)
        tema = 'dictamen_correccion' if vuelta > 1 else ('dictamen_aprueba' if aprueba else 'dictamen_observa')
        f.tomar(en, 'comision_protocolos', tema, 'Versión corregida: puedes resolverla tú o mandarla a otra vuelta de revisión.' if vuelta > 1 else 'Con las revisiones firmadas, integras las observaciones, eliges el resultado y pulsas «Enviar».', recorte='#mensaje')
        enviar(en, dic.locator('button[type=submit]').last)
        exigir(en, 'Dictamen')
        f.tomar(en, 'comision_protocolos', 'resuelta' if aprueba else 'devuelta', 'Vuelta resuelta: el dictamen y, si se aprobó, el protocolo registrado.', completa=False)
        ctx['vuelta'] = vuelta + 1
        if aprueba:
            ctx['tema_aprobado'] = True
        else:
            ctx['capturadas'] = {x for x in ctx['capturadas'] if not x.endswith('/protocolo')}
        n += 1
    return n


# ------------------------------------------------------------------------------------------------ una opción completa

def contexto(op):
    nombre, cuenta = PASANTES.get(op, ('Lucía Ejemplo Herrera', '2011020'))
    c = {'nombre': nombre, 'cuenta': cuenta, 'correo_inst': f'prueba.pasante.{op}@alumno.uaemex.mx', 'correo_pers': op + '.ejemplo@ejemplo.com',
         'titulo': TITULOS.get(op, 'Tablero de indicadores para el seguimiento de egresados'), 'capturadas': set(), 'subidos': set(), 'adicionales': set(), 'hitos': set(),
         'acta': str(51200 + (OPCIONES.index(op) if op in OPCIONES else 30)), 'fecha_toma': '2027-02-10', 'devuelve': op in ('tesis', 'egel'), 'dos_vueltas': op == 'tesis', 'excepcion': op == 'articulo'}
    c['descripcion'] = c['resumen'] = 'El trabajo describe el problema, la solución desarrollada y los resultados obtenidos en condiciones reales de operación.'
    if op == 'residencia':
        c.update(coasesor='Julia Ejemplo Paredes', coasesor_correo=COASESORA, coasesor_grado='Dra.', coasesor_genero='femenino')
    return c


def avalar(tid, f, e):
    """La copia local no espera la sesión de los Consejos: registra el caso y su aprobación (solo sobre la base de los manuales)."""
    subprocess.run([PHP, os.path.join(AQUI, 'avalar.php'), str(tid)], check=True, cwd=os.path.dirname(STORAGE))


def correr(p, op):
    e, f, ctx = Elenco(p), Fotos(op), contexto(op)
    a, j, sd, dr = e(ctx['correo_inst']), e(JEFA), e(SUB), e(DIR)
    m = Sesion(p, ctx['correo_inst'], ancho=390, alto=844, movil=True) if op in MOVIL else None
    desde, vistos, agendas, avalado = tam(LOG), set(), 0, False
    tid = iniciar(a, f, op, m)
    folio = re.search(r'Folio\s+(\S+)', a.texto()).group(1)
    print(op, 'trámite', tid, folio, flush=True)
    parado = 0
    for r in range(60):
        x = pasante(a, tid, ctx, f, op)
        if agendas < 2 and agendar(a, tid, f, op, datetime.date(2027, 3, 1) if agendas else None):
            agendas += 1
            x += 1
        j.ir('titulacion/gestion')
        f.tomar(j, 'responsable_titulacion', 'bandeja', '«Validar trámites»: busca, filtra y abre el expediente de cada pasante.', con_menu=True)
        y = titulacion(j, tid, ctx, f, op)
        k = 0
        if op not in SIN_TRABAJO and not ctx.get('tema_aprobado'):
            k = turnar(j, folio, f) + comite(e, folio, f, ctx)
        z = firmar_bandeja(j, f, 'responsable_titulacion', 'firmas_jefatura', 'El Vo. Bo. de la Jefatura: cada documento se abre con «Ver»; se firma el seleccionado o todos.')
        z += firmar_bandeja(sd, f, 'subdirector', 'firmas', 'Cada documento se abre con «Ver»; se firma el seleccionado o todos.')
        z += firmar_bandeja(dr, f, 'subdirector', 'firmas_director', 'La Dirección firma en su propia bandeja lo que le corresponde.')
        c = enlaces(e, desde, folio, f, vistos)
        if op == 'residencia' and not avalado and 'Consejos' in a.texto() and k + c == 0 and ctx.get('tema_aprobado'):
            a.ir(f'titulacion/licenciatura/tramite/{tid}?etapa=desarrollo')
            if a.pg.locator('#doc-solicitud_coasesoria').count() and 'Falta' not in a.pg.locator('#doc-solicitud_coasesoria').inner_text() and 'Generar' not in a.pg.locator('#doc-solicitud_coasesoria').inner_text():
                f.tomar(a, 'pasante', 'coasesoria_enviada', 'La solicitud de aval ya está con la Subdirección Académica: aquí ves su folio y su avance.', completa=True, alto_max=1300)
                avalar(tid, f, e)
                a.ir(f'titulacion/licenciatura/tramite/{tid}?etapa=desarrollo')
                f.tomar(a, 'pasante', 'coasesoria_avalada', 'Los H.H. Consejos avalaron la coasesoría: ya puedes solicitar la fecha de tu examen previo.', completa=True, alto_max=1300)
                avalado = True
                c += 1
        print(op, 'ronda', r, 'pasante', x, 'titulación', y, 'comité', k, 'firmas', z, 'enlaces', c, flush=True)
        if m and r == 2:
            m.ir(f'titulacion/licenciatura/tramite/{tid}')
            f.tomar(m, 'pasante', 'movil_tramite', 'Desde el celular: tu trámite y tu siguiente paso.', alto_max=1700)
        parado = 0 if (x or y or k or z or c) else parado + 1
        if parado:
            break
    a.ir(f'titulacion/licenciatura/tramite/{tid}')
    ok = 'Completaste todas las etapas' in a.texto()
    if not ok:
        a.foto(f'_alto_{op}', 'Dónde se detuvo', completa=True)
        e.cerrar()
        return tid, False
    f.tomar(a, 'pasante', 'concluido', 'Trámite concluido, con el resultado registrado.')
    a.ir('titulacion/estado')
    f.tomar(a, 'pasante', 'estado', '«Estado de mi trámite»: en qué va, qué sigue y a quién le toca.', con_menu=True)
    verificar(j, tid, f)
    if m:
        m.cerrar()
    e.cerrar()
    return tid, True


def verificar(j, tid, f):
    """Verificación final y carpeta comprimida para Servicios Escolares."""
    j.ir('titulacion/expedientes')
    f.tomar(j, 'responsable_titulacion', 'expedientes', '«Expedientes a Servicios Escolares»: los trámites concluidos por verificar y exportar.', con_menu=True)
    j.ir(f'titulacion/expedientes/{tid}')
    for sel in j.pg.locator('select[name^="m["]').all():
        op = sel.locator('option').evaluate_all('o => o.map(x => x.value)')
        texto = sel.evaluate("s => (s.closest('tr, li, div') || s).innerText")
        sel.select_option('no_aplica' if 'no_aplica' in op and re.search('sólo si|solo si|si el bachillerato', texto) else 'ok')
    f.tomar(j, 'responsable_titulacion', 'verificacion', 'Cada renglón del formato de integración: «Entregado y revisado» o «No aplica».', completa=True, alto_max=1500)
    enviar(j, j.pg.locator('button:has-text("Guardar lista")').first)
    enviar(j, j.pg.locator('button:has-text("Hago constar")').first)
    exigir(j, 'Verificación final')
    b = 'button:has-text("Exportar este expediente")'
    f.tomar(j, 'responsable_titulacion', 'exportar', 'Expediente verificado: se descarga la carpeta comprimida para Servicios Escolares.', resaltar=b)
    with tempfile.TemporaryDirectory() as tmp:
        with j.pg.expect_download() as d:
            j.pg.click(b)
        z = os.path.join(tmp, 'expediente.zip')
        d.value.save_as(z)
        import zipfile
        print('ZIP', d.value.suggested_filename, zipfile.ZipFile(z).namelist(), flush=True)


# ------------------------------------------------------------------------------------------------ borrar, pausar y retomar

def dejar(p):
    f, nulo, e = Fotos('dejar'), Fotos('nulo'), Elenco(p)
    ctx = contexto('dejar')
    ctx['correo_inst'] = 'licenciatura@alumno.uaemex.mx'
    ctx['sube'] = False
    a = e(ctx['correo_inst'])
    # 1. Inicia una opción y la borra (nadie intervino).
    tid = iniciar(a, nulo, 'aprovechamiento')
    a.ir(f'titulacion/licenciatura/tramite/{tid}/dejar')
    a.pg.check('input[name=entiendo]')
    f.tomar(a, 'pasante', 'borrar', 'Si nadie más intervino, el trámite se borra; la pantalla dice qué se pierde y pide confirmarlo.', resaltar='.tit-confirma')
    enviar(a, a.pg.locator('.tit-confirma button[type=submit]').first)
    # 2. Inicia tesis y su asesor firma el protocolo: ya no se puede borrar.
    desde = tam(LOG)
    tid = iniciar(a, nulo, 'tesis')
    folio = re.search(r'Folio\s+(\S+)', a.texto()).group(1)
    pasante(a, tid, ctx, nulo, 'tesis')
    enlaces(e, desde, folio, nulo, set())
    a.ir(f'titulacion/licenciatura/tramite/{tid}')
    a.pg.locator('details.tit-dejar').first.evaluate('d => d.open = true')
    f.tomar(a, 'pasante', 'dejar_pliegue', 'Al final de tu trámite: «¿Elegiste otra modalidad o quieres dejar este trámite?».', resaltar='details.tit-dejar')
    # 3. Una sola modalidad activa.
    a.ir('titulacion/licenciatura/modalidad/egel')
    a.pg.check('input[name=variante][value=pagando_menos]')
    a.pg.check('input[name=acepto]')
    enviar(a, a.pg.locator('form[action$="/modalidad/egel"] button[type=submit]'))
    a.pg.check('input[name=entiendo]')
    f.tomar(a, 'pasante', 'una_activa', 'Solo puedes tener una opción activa: antes de iniciar otra se explica qué pasará con la que tienes.', resaltar='.tit-confirma')
    enviar(a, a.pg.locator('.tit-confirma button[type=submit]').first)
    # 4. En pausa y retomar.
    a.ir('titulacion/licenciatura')
    a.pg.locator('#abandonadas').evaluate('d => d.open = true')
    f.tomar(a, 'pasante', 'abandonadas', 'El trámite en pausa conserva todo; desde aquí lo retomas.', resaltar='#abandonadas')
    enviar(a, a.pg.locator('#abandonadas form button[type=submit]').first)
    if a.pg.locator('input[name=entiendo]').count():
        a.pg.check('input[name=entiendo]')
        enviar(a, a.pg.locator('.tit-confirma button[type=submit]').first)
    a.ir(f'titulacion/licenciatura/tramite/{tid}/dejar')
    f.tomar(a, 'pasante', 'pausa', 'Si otras personas ya intervinieron, el trámite no se borra: queda en pausa y se conserva todo.', resaltar='.tit-confirma')
    e.cerrar()


# ------------------------------------------------------------------------------------------------ listas y seguimiento

def consultas(p):
    """Pantallas de consulta, con los trámites de los otros recorridos ya avanzados."""
    f, e = Fotos('consultas'), Elenco(p)
    for correo, actor, ruta, tema, pie in [
        (ASESOR, 'asesor', 'titulacion/asesorados', 'asesorados', '«Mis asesorados»: en qué va cada uno y qué te toca.'),
        (COASESORA, 'coasesor', 'titulacion/asesorados', 'asesorados', '«Mis asesorados»: en qué va cada uno y qué te toca.'),
        (ASESOR, 'asesor', 'titulacion/pendientes', 'pendientes', '«Mis pendientes»: lo que te toca atender en Titulación.'),
        (COORD, 'coordinador_carrera', 'titulacion/pendientes', 'pendientes', '«Mis pendientes»: las asignaciones de sínodo que esperan tu firma.'),
        (JEFA, 'responsable_titulacion', 'titulacion/trazabilidad', 'trazabilidad', '«Seguimiento y rezagos»: dónde está cada trámite y cuántos días hábiles lleva ahí.'),
        (ENC, 'comision_protocolos', 'titulacion/trazabilidad', 'trazabilidad', '«Seguimiento y rezagos»: los protocolos de tu licenciatura con su semáforo.'),
        (SUB, 'subdirector', 'titulacion/trazabilidad', 'trazabilidad', '«Seguimiento y rezagos»: dónde está cada trámite y cuántos días hábiles lleva ahí.'),
        (JEFA, 'responsable_titulacion', 'titulacion/protocolos?estado=todos', 'protocolos_recibidos', '«Protocolos», pestaña «Recibidos»: cada uno con su comité y el semáforo de sus revisiones.'),
        (JEFA, 'responsable_titulacion', 'titulacion/protocolos/todos', 'protocolos_todos', '«En curso y registrados»: la consulta de los protocolos, con su estado y sus revisiones.'),
    ]:
        s = e(correo)
        s.ir(ruta)
        en_menu(s)
        f.tomar(s, actor, tema, pie, con_menu=True)
    # Desde su expediente, la asesoría ayuda a llenar y a subir.
    s = e(ASESOR)
    s.ir('titulacion/asesorados')
    ab = s.pg.locator('main a[href*="/titulacion/licenciatura/tramite/"]')
    if ab.count():
        enviar(s, ab.first)
        f.tomar(s, 'asesor', 'expediente', 'El expediente de tu asesorado: puedes llenar datos y subir PDF; firmar y enviar es suyo.', completa=True, alto_max=1300)
    e.cerrar()


def marcadores():
    """Si aún no hay PDF publicados en la copia local, deja un PDF de muestra para que las páginas ofrezcan su manual en las capturas."""
    import shutil
    actores = ['asesor', 'coasesor', 'comision_protocolos', 'coordinador_carrera', 'sinodal', 'responsable_titulacion', 'subdirector', 'servicios_escolares']
    for ruta in [f'{x}/consolidado.pdf' for x in actores] + [f'pasante/{o}.pdf' for o in OPCIONES]:
        destino = os.path.join(STORAGE, 'manuales', 'licenciatura', ruta)
        if not os.path.exists(destino):
            os.makedirs(os.path.dirname(destino), exist_ok=True)
            shutil.copy(crear_pdf(), destino)


if __name__ == '__main__':
    marcadores()
    pedidos = sys.argv[1:] or OPCIONES + ['dejar', 'consultas']
    t0, mal = time.time(), 0
    with sync_playwright() as p:
        for x in pedidos:
            if x in ('dejar', 'consultas'):
                {'dejar': dejar, 'consultas': consultas}[x](p)
                print(x, 'listo', round(time.time() - t0), 's', flush=True)
                continue
            tid, ok = correr(p, x)
            mal += not ok
            print(x, tid, 'CONCLUIDO' if ok else 'DETENIDO', round(time.time() - t0), 's', flush=True)
    sys.exit(1 if mal else 0)

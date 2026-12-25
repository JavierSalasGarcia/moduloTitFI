"""Recorre de punta a punta la evaluación de grado (módulo Posgrado) y toma las capturas de los manuales
(docs/manuales/posgrado/img + _capturas.json). Usa el arnés de tools/manual_titulacion/lib.py.

Recorridos:
  completo   maestría, modalidad Tesis: comité y protocolo que registra la Coordinación, examen previo y los cuatro momentos del
             definitivo con todas las personas (egresado, director, codirectora, sínodo con y sin cuenta, un externo cuya firma
             UAEMéx no alcanza y la actualiza, Coordinación, Auxiliar de Estudios Avanzados y supervisión), garabato de firma,
             «Mis asesorados», «Seguimiento y rezagos» y «Mi perfil».
  modalidad  trabajo terminal, proyecto terminal y tesis por artículos (doctorado): lo propio de cada modalidad.
  dejar      borrar un trámite sin intervención, pausar uno con intervención, «un solo trámite activo» y retomar.

Uso: python tools/manual_posgrado/recorrido.py [completo] [modalidad] [dejar]      (sin argumentos: los tres)
Requiere la copia local preparada con tools/manual_titulacion/semilla_manuales.php y las variables MANUAL_* de lib.py. Los
recorridos usan egresados distintos: pueden correr a la vez si cada uno tiene su propia carpeta MANUAL_IMG.
"""
import datetime
import os
import re
import subprocess
import sys

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(os.path.dirname(AQUI), 'manual_titulacion'))
from lib import LOG_POS, RAIZ, STORAGE, Sesion, correos, crear_pdf, sync_playwright, tam  # noqa: E402

IMG = os.environ.get('MANUAL_IMG') or os.path.join(RAIZ, 'docs', 'manuales', 'posgrado', 'img')
PHP = os.environ.get('PHP', 'php')
AUXILIAR = 'marisol.ejemplo@uaemex.mx'
COORD = 'rocio.ejemplo@uaemex.mx'
ADMIN = 'admin.local@uaemex.mx'
SUBD = 'prueba.subdirector.academico@uaemex.mx'
DIRECTOR = ('Dr.', 'Darío Ejemplo Ponce', 'dario.ejemplo@uaemex.mx')
CODIRECTORA = 'celia.ejemplo@uaemex.mx'
CON_CUENTA = 'saul.ejemplo@uaemex.mx'
EXTERNO = 'hector.zamora@ejemplo.edu.mx'
# (nombre con grado, tipo, correo): cinco propietarios y dos suplentes.
SINODO = [
    ('Dr. Darío Ejemplo Ponce', 'director', DIRECTOR[2]),
    ('Dr. Saúl Ejemplo Bravo', 'nab', CON_CUENTA),
    ('Dra. Inés Ejemplo Gil', 'nab', 'ines.ejemplo@uaemex.mx'),
    ('Dr. Tobías Ejemplo Aguilar', 'profesor', 'tobias.ejemplo@uaemex.mx'),
    ('Dra. Paulina Ejemplo Soto', 'nab', 'paulina.ejemplo@uaemex.mx'),
    ('Dr. Abel Ejemplo Montes', 'nab', 'abel.ejemplo@uaemex.mx'),
    ('Dr. Héctor Ejemplo Zamora', 'externo', EXTERNO),
]
INGRESO = {c: f'{1994 + 3 * n}-08-16' for n, (_, _, c) in enumerate(SINODO)}
MMT = 'Maestría en Movilidad y Transporte'
DCI = 'Doctorado en Ciencias de la Ingeniería'
EGRESADOS = {
    'tesis': ('marco.ejemplo@alumno.uaemex.mx', 'Marco Ejemplo Juárez', '1820456', MMT,
              'Modelo de asignación de rutas para el transporte público del Valle de Toluca'),
    'trabajo_terminal': ('ivan.ejemplo@alumno.uaemex.mx', 'Iván Ejemplo Ledesma', '1820511', MMT,
                         'Plan de movilidad peatonal para el centro histórico de una ciudad media'),
    'proyecto_terminal': ('paula.ejemplo@alumno.uaemex.mx', 'Paula Ejemplo Sierra', '1820533', MMT,
                          'Sistema de información para el mantenimiento de una flota de autobuses'),
    'articulos': ('dora.ejemplo@alumno.uaemex.mx', 'Dora Ejemplo Valdés', '1620117', DCI,
                  'Materiales compuestos de bajo costo para sensores de presión flexibles'),
    'pausa': ('hugo.ejemplo@alumno.uaemex.mx', 'Hugo Ejemplo Barrera', '1820599', MMT,
              'Indicadores de accesibilidad del transporte público'),
}
MOD_NOMBRE = {'tesis': 'Tesis', 'trabajo_terminal': 'Trabajo terminal de grado', 'proyecto_terminal': 'Proyecto terminal',
              'articulos': 'Tesis por artículos especializados o capítulo para libro', 'pausa': 'Tesis'}


class Fotos:
    """Numera y nombra las capturas: <modalidad>_<actor>_<n>_<tema>. El generador las toma por «tarea» (el tema)."""

    def __init__(self, mod):
        self.mod, self.n, self.vistos = mod, {}, set()

    def una_vez(self, k):
        if k in self.vistos:
            return False
        self.vistos.add(k)
        return True

    def tomar(self, s, actor, tema, pie, momento='', **kw):
        self.n[actor] = self.n.get(actor, 0) + 1
        return s.foto(f'{self.mod}_{actor}_{self.n[actor]:02d}_{tema}', pie, actor=actor, opcion=self.mod, etapa=str(momento),
                      extra={'tarea': tema}, **kw)


def ses(p, email=None, **kw):
    return Sesion(p, email, img=IMG, **kw)


def clic(s, sel):
    s.abrir_detalles(sel)
    s.pg.locator(sel).first.click()
    s.pg.wait_for_load_state('networkidle')


def error_de(s):
    e = s.pg.locator('.flash-error')
    return e.first.inner_text().strip() if e.count() else ''


def exigir(s, que):
    """Detiene el recorrido si la plataforma contestó con un error."""
    e = error_de(s)
    if e:
        raise RuntimeError(f'{que}: {e}')


def cerrar_sugerencias(pg):
    """Las sugerencias de personas llegan después de escribir: se cierran para que no tapen la captura."""
    pg.wait_for_timeout(700)
    pg.locator('.sp-lista').evaluate_all('ls => ls.forEach(l => { l.hidden = true; })')


def documento_listo(s):
    """En la pantalla de firma, espera a que se dibuje el documento con su recuadro sugerido."""
    s.pg.locator('#visor canvas').first.wait_for()
    s.pg.wait_for_function("() => document.querySelector('#area-estado').textContent.trim() !== ''")
    s.pg.wait_for_timeout(400)


def tid_de(s):
    return int(re.search(r'tramite/(\d+)', s.pg.url).group(1))


def adelantar(tid, hito):
    """La copia local no espera a que llegue el día del examen: pone la fecha de esa programación en hoy."""
    subprocess.run([PHP, os.path.join(AQUI, 'adelantar.php'), str(tid), hito], check=True, cwd=os.path.dirname(STORAGE))


# ------------------------------------------------------------------------------------------------ egresado

def iniciar(e, f=None, movil=None):
    if f:
        e.ir('posgrado')
        f.tomar(e, 'egresado', 'entrada', '«Obtención de grado»: los dos exámenes, los momentos y, al final, las modalidades.', con_menu=True)
        e.ir('posgrado/modalidad/' + f.mod)
        f.tomar(e, 'egresado', 'informativa', f'Página de la modalidad «{MOD_NOMBRE[f.mod]}», antes de iniciar: su manual y cómo será tu trámite.', resaltar='#manual')
        if movil:
            movil.ir('posgrado/modalidad/' + f.mod)
            f.tomar(movil, 'egresado', 'movil_modalidad', 'Desde el celular: la página de la modalidad y su manual.')
    e.ir('posgrado')
    e.pg.locator('input[name=acepto]').first.evaluate("i => { const d = i.closest('details'); if (d) d.open = true; }")
    e.pg.locator('input[name=acepto]').first.check()
    if f:
        f.tomar(e, 'egresado', 'comenzar', 'Ten a la mano lo que se enlista, acepta el aviso de privacidad y pulsa «Comenzar mi trámite de grado».', resaltar='#comenzar')
    clic(e, 'form[action$="/posgrado/iniciar"] button[type=submit]')
    return None if e.pg.locator('input[name=entiendo]').count() else tid_de(e)


def datos(e, tid, mod, f=None, con_comite=False):
    email, nombre, cuenta, programa, titulo = EGRESADOS[mod]
    e.ir(f'posgrado/tramite/{tid}')
    if f:
        f.tomar(e, 'egresado', 'siguiente_datos', 'Arriba está siempre tu siguiente paso, uno solo; aquí, «Capturar mis datos».', 1, resaltar='.pos-paso')
    pg = e.pg
    e.abrir_detalles('form[action$="/datos"]')
    pg.locator('#momento-1, #datos').evaluate_all('ds => ds.forEach(d => d.open = true)')
    val = {'nombre': nombre, 'cuenta': cuenta, 'periodo_inicio': '2024A', 'telefono': '7221234567', 'correo': email,
           'ocupacion': 'Analista de movilidad urbana', 'titulo': titulo, 'ultima_calificacion': (datetime.date.today() - datetime.timedelta(days=70)).isoformat()}
    if not con_comite:
        val.update({'director_grado': DIRECTOR[0], 'director_nombre': DIRECTOR[1], 'director_correo': DIRECTOR[2]})
    for k, v in val.items():
        loc = pg.locator(f'form[action$="/datos"] [name="c[{k}]"]')
        if loc.count() and loc.first.is_editable():
            loc.first.fill(v)
    pg.keyboard.press('Escape')
    pg.locator('[name="c[programa_id]"]').select_option(label=programa)
    pg.locator('[name="c[modalidad]"]').select_option('tesis' if mod == 'pausa' else mod)
    pg.locator('input[name="c[acentos]"][value=si]').check()
    cerrar_sugerencias(pg)
    if f:
        f.tomar(e, 'egresado', 'datos_programa', 'Tus datos: eliges tu programa de la lista; el nivel sale de él.', 1, resaltar='[name="c[programa_id]"]')
        f.tomar(e, 'egresado', 'datos', f'Más abajo eliges la modalidad («{MOD_NOMBRE[mod]}») y escribes la fecha de registro de tu última calificación.', 1, resaltar='[name="c[modalidad]"]')
    clic(e, 'form[action$="/datos"] button[type=submit]')
    exigir(e, 'datos')
    if f and con_comite:
        pg.locator('#momento-1, #datos').evaluate_all('ds => ds.forEach(d => d.open = true)')
        f.tomar(e, 'egresado', 'comite_registrado', 'Si la Coordinación ya registró tu comité, tu director, codirector y tutor aparecen solos y no los capturas.', 1, resaltar='#datos .pos-nota, [name="c[director_nombre]"]')


def subir(e, tid, zona, f=None, corregir=False):
    """Sube los PDF pendientes de una zona (requisitos del previo o del definitivo); con corregir, solo los devueltos."""
    hechos = 0
    for _ in range(40):
        e.ir(f'posgrado/tramite/{tid}')
        filas = [x for x in e.pg.locator(f'{zona} li.pos-doc:has(form[enctype="multipart/form-data"])').all()
                 if (x.locator('.pos-obs').count() if corregir else x.locator('button:text-is("Subir PDF")').count()) and x.get_attribute('id') != 'prev-reporte_previo']
        if not filas:
            return hechos
        fila = '#' + filas[0].get_attribute('id')
        e.abrir_detalles(fila + ' form')
        e.pg.locator(fila + ' input[type=file]').set_input_files(crear_pdf())
        if f and corregir:
            f.tomar(e, 'egresado', 'corregir', 'Documento devuelto: lees la observación, eliges el PDF corregido y pulsas «Reemplazar».', 1, resaltar=fila)
        elif f and f.una_vez('subir'):
            f.tomar(e, 'egresado', 'subir', 'Cada requisito tiene su renglón: eliges el PDF y pulsas «Subir PDF». El orden es el que tú quieras.', 0, resaltar=fila)
        clic(e, fila + ' form[enctype="multipart/form-data"] button[type=submit]')
        exigir(e, 'subir ' + fila)
        hechos += 1
    return hechos


def enviar(e, tid, f=None, tema='enviar', pie='', momento=''):
    e.ir(f'posgrado/tramite/{tid}')
    sel = f'form[action$="/tramite/{tid}/enviar"] button'
    if not e.pg.locator(sel).count():
        return
    if f:
        f.tomar(e, 'egresado', tema, pie, momento, resaltar='#checklist')
    clic(e, sel)
    exigir(e, 'enviar a validación')


def llenar_sinodo(e, accion):
    pg = e.pg
    e.abrir_detalles(f'form[action$="{accion}"]')
    for n, (nom, tipo, correo) in enumerate(SINODO):
        caja = pg.locator(f'form[action$="{accion}"] [data-miembro]').nth(n)
        caja.locator('[data-tipo]').select_option(tipo)
        if tipo == 'nab':
            caja.locator('[data-nab]').select_option(correo)
        elif tipo != 'director':
            caja.locator('input[type=text]').fill(nom)
            pg.keyboard.press('Escape')
            caja.locator('input[type=email]').fill(correo)
    cerrar_sugerencias(pg)


def poner_fecha(e, accion, dias, hora):
    """Fecha hábil unos días después de la mínima que marca el formulario."""
    form = e.pg.locator(f'form[action$="{accion}"]')
    d = datetime.date.fromisoformat(form.locator('input[name=fecha]').get_attribute('min')) + datetime.timedelta(days=dias)
    while d.weekday() >= 5:
        d += datetime.timedelta(days=1)
    form.locator('input[name=fecha]').fill(d.isoformat())
    form.locator('input[name=hora]').fill(hora)
    return d


# ------------------------------------------------------------------------------------------------ firmas

def enlaces_de(desde, asunto_con, para=None):
    out = []
    for dest, bloque in correos(LOG_POS, desde):
        asunto = bloque.split('\n', 2)[1].strip() if '\n' in bloque else ''
        if (para and dest != para) or asunto_con not in asunto.lower():
            continue
        out += [(dest, r) for r in re.findall(r'/posgrado/firma/t/[\w-]{43}', bloque)[:1]]
    return out


def firmar_aqui(s, f=None, actor='', tema='', pie='', momento='', vigencia=None, ingreso=None, recuadro=False, hecho=False):
    """Firma el documento de la página abierta: preguntas, vigencia, «He leído», recuadro sugerido y garabato."""
    pg = s.pg
    if not pg.locator('#form-firma').count():
        return False
    for g in pg.locator('#form-firma .pos-pregunta').all():
        g.locator('input[value=si]').check()
    for campo, v in (('vigencia', vigencia or '2028-06-30'), ('ingreso', ingreso or '2005-08-16')):
        loc = pg.locator(f'#form-firma input[type=date][name={campo}]')
        if loc.count():
            loc.fill(v)
    pg.locator('#form-firma input[name=leido]').check()
    if f and tema and pg.locator('#form-firma .pos-pregunta').count():
        f.tomar(s, actor, tema + '_preguntas', pie, momento, resaltar='#form-firma .pos-fieldset')
    s.garabato()
    if f and recuadro:
        f.tomar(s, actor, tema + '_recuadro', 'El recuadro verde marca dónde irá tu firma. Ya viene uno sugerido en tu línea: puedes moverlo o cambiarlo de tamaño.', momento, resaltar='#visor')
    if f and tema:
        f.tomar(s, actor, tema, 'Dibujas tu garabato en el recuadro (con el mouse o con el dedo) y pulsas el botón del final.' if pg.locator('.pos-pregunta').count() else pie, momento, resaltar='#bloque-garabato')
    clic(s, '#form-firma button[type=submit]')
    if 'no alcanza' not in error_de(s):  # ese aviso no impide la firma: el visto bueno queda registrado
        exigir(s, 'firmar')
    if f and hecho:
        f.tomar(s, actor, tema + '_hecho', 'Listo: queda la fecha de tu firma y puedes descargar el documento firmado.', momento)
    return True


def firmar_todos(anon, desde, asunto, f=None, saltar=(), **kw):
    """Firman por su enlace, sin cuenta, todas las personas a las que llegó ese correo."""
    for dest, ruta in enlaces_de(desde, asunto):
        if dest in saltar:
            continue
        anon.ir(ruta)
        firmar_aqui(anon, ingreso=INGRESO.get(dest), **kw)


def coordinacion_firma(c, f=None, tema='', pie='', momento='', detalle=False):
    """La Coordinación firma, uno por uno, todo lo que tiene pendiente."""
    for n in range(20):
        c.ir('posgrado/firmas')
        b = c.pg.locator('.pos-tabla-firmas a.btn-primario')
        if not b.count():
            return n
        if f and n == 0 and tema:
            f.tomar(c, 'coordinacion', tema, pie, momento, resaltar='.pos-tabla-firmas')
        c.ir(b.first.get_attribute('href'))
        primera = f if (f and n == 0 and detalle) else None
        firmar_aqui(c, primera, 'coordinacion', 'firma', 'Dibujas tu garabato y pulsas «Firmar». Regresas a la lista para abrir el siguiente.', momento, recuadro=bool(primera))
    raise RuntimeError('Coordinación: demasiadas firmas')


# ------------------------------------------------------------------------------------------------ Auxiliar

def aux_decidir(a, tid, decision, f=None, tema='', pie='', momento='', saltar=()):
    """Aplica «validado» o «cotejado» a cada documento que lo admite."""
    for n in range(40):
        a.ir(f'posgrado/gestion/{tid}')
        filas = [x.get_attribute('id') for x in a.pg.locator(f'li.pos-doc:has(input[name=decision][value={decision}])').all()]
        filas = [x for x in filas if x not in saltar]
        if not filas:
            return n
        fila = '#' + filas[0]
        form = f'{fila} form:has(input[name=decision][value={decision}])'
        a.abrir_detalles(form)
        if a.pg.locator(form + ' input[name=qr]').count():
            a.pg.locator(form + ' input[name=qr]').check()
        if f and tema and f.una_vez(tema):
            f.tomar(a, 'apoyo_grado', tema, pie, momento, resaltar=fila)
        clic(a, form + ' button[type=submit]')
        exigir(a, f'{decision} {fila}')
    raise RuntimeError(decision + ': demasiadas vueltas')


def aux_devolver(a, tid, clave, f, momento):
    a.ir(f'posgrado/gestion/{tid}')
    fila = '#req-' + clave
    form = f'{fila} form:has(input[name=decision][value=devuelto])'
    a.abrir_detalles(form)
    a.pg.locator(form + ' textarea').fill('Falta el reverso. Escanea los dos lados en un solo PDF.')
    f.tomar(a, 'apoyo_grado', 'devolver', 'Para devolver, escribes qué debe corregir el egresado y pulsas «Devolver».', momento, resaltar=fila)
    clic(a, form + ' button[type=submit]')
    exigir(a, 'devolver')


def aux_emitir(a, tid, clave, f=None, pie='', momento=''):
    a.ir(f'posgrado/gestion/{tid}')
    sel = f'form[action$="/emitir/{clave}"]'
    if not a.pg.locator(sel).count():
        raise RuntimeError('No se puede emitir ' + clave)
    if f:
        a.abrir_detalles(sel)
        f.tomar(a, 'apoyo_grado', 'emitir_' + clave, pie, momento, resaltar=sel)
    clic(a, sel + ' button[type=submit]')
    exigir(a, 'emitir ' + clave)


# ------------------------------------------------------------------------------------------------ recorrido completo

def comite(c, f):
    """La Coordinación registra al egresado con su comité y sube el protocolo registrado."""
    _, nombre, cuenta, programa, _ = EGRESADOS['tesis']
    c.ir('posgrado/comites')
    pg = c.pg
    pg.locator('select[name=programa_id]').select_option(label=programa)
    pg.fill('input[name=cuenta]', cuenta)
    pg.fill('input[name=nombre]', nombre)
    for sp, texto in (('sp-asesor', 'Darío Ejemplo'), ('sp-coasesor', 'Celia Ejemplo')):
        caja = pg.locator(f'#{sp} input[type=text], #{sp} input[type=search], input#{sp}').first
        caja.click()
        caja.press_sequentially(texto, delay=30)
        pg.locator('[role=option]:visible').first.click()
    f.tomar(c, 'coordinacion', 'comite', '«Posgrado: comités y protocolos»: eliges el programa y capturas a la persona y a su comité de tesis.', 0, resaltar='#registro')
    clic(c, '#registro button[type=submit]')
    exigir(c, 'comité')
    pg.locator('table.tabla input[type=file]').first.set_input_files(crear_pdf())
    clic(c, 'form[action$="/protocolo"] button[type=submit]')
    exigir(c, 'protocolo')
    f.tomar(c, 'coordinacion', 'protocolo', 'Al subir aquí el protocolo registrado, deja de pedírsele al egresado en su examen previo.', 0, resaltar='table.tabla')


def previo(p, tid, f, e, a, c, d, anon):
    e.ir(f'posgrado/tramite/{tid}')
    subir(e, tid, '#momento-0', f)
    enviar(e, tid, f, 'enviar_previo', '«Documentos que te faltan»: subir no es enviar. Cuando estén listos, pulsa «Enviar a validación».', 0)
    aux_decidir(a, tid, 'validado', f, 'validar_previo', 'Requisitos del examen previo: abres el PDF y pulsas «Formato correcto y legible».', 0)
    # Propuesta de fecha y sínodo.
    e.ir(f'posgrado/tramite/{tid}')
    llenar_sinodo(e, '/previo')
    fecha = poner_fecha(e, '/previo', 5, '11:00')
    e.pg.locator('form[action$="/previo"] select[name=modelo]').select_option(index=1)
    e.pg.locator('form[action$="/previo"] input[name=modalidad][value=presencial]').check()
    f.tomar(e, 'egresado', 'previo_sinodo', 'Sínodo del examen previo: al elegir el tipo «Director de tesis» o «Miembro del NAB», el nombre y el correo se llenan solos.', 0, resaltar='form[action$="/previo"] .pos-fieldset')
    f.tomar(e, 'egresado', 'previo_fecha', 'Fecha, hora, modelo de tesis y modalidad. Con «Guardar y enviar a firma» sale el correo a cada quien.', 0, resaltar='form[action$="/previo"] button[name=enviar]')
    desde = tam(LOG_POS)
    clic(e, 'form[action$="/previo"] button[name=enviar]')
    exigir(e, 'propuesta del previo')
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'recordatorios', '«Quién falta y recordatorios»: a cada persona pendiente le puedes mandar un recordatorio.', 0, resaltar='#recordatorios')
    # El director firma con su cuenta; el sínodo, por su enlace.
    d.ir('posgrado/firmas')
    f.tomar(d, 'director', 'mis_firmas', 'Con cuenta en Traza FI, tus firmas de posgrado también están en «Firmas pedidas a tu correo».', 0, resaltar='.pos-firmantes')
    for i in range(3):
        d.ir('posgrado/firmas')
        h = d.pg.locator('.pos-firmantes a.btn-primario')
        if not h.count():
            break
        d.ir(h.first.get_attribute('href'))
        es_vb = d.pg.locator('#form-firma .pos-pregunta').count() > 0
        firmar_aqui(d, None if es_vb else f, 'director', 'solicitud_previo', 'Dibujas tu garabato y pulsas «Firmar».', 0, recuadro=not es_vb, hecho=not es_vb)
    firmar_todos(anon, desde, 'visto bueno', saltar=(DIRECTOR[2],))
    # La Auxiliar programa; la Coordinación firma; el sínodo acusa.
    a.ir(f'posgrado/gestion/{tid}')
    form = 'form[action$="/previo/programar"]'
    a.pg.locator(form + ' input[name=lugar]').fill('la Sala de Usos Múltiples de la Coordinación de Estudios Avanzados')
    f.tomar(a, 'apoyo_grado', 'programar_previo', 'Con los requisitos validados y todas las firmas, confirmas fecha, hora y lugar del examen previo.', 0, resaltar=form)
    desde = tam(LOG_POS)
    clic(a, form + ' button[type=submit]')
    exigir(a, 'programar el previo')
    coordinacion_firma(c, f, 'pendientes_previo', '«Por firmar como Coordinación de Estudios Avanzados»: las invitaciones y el acuse del examen previo.', 0, detalle=True)
    firmar_todos(anon, desde, 'invitaci')
    a.ir(f'posgrado/gestion/{tid}')
    if a.pg.locator('form[action$="/previo/resultado"] button[type=submit][disabled]').count():
        raise RuntimeError('Faltan acuses del previo')
    adelantar(tid, 'programacion_previo')
    a.ir(f'posgrado/gestion/{tid}')
    form = 'form[action$="/previo/resultado"]:not(:has(input[name=externo]))'
    a.pg.locator(form + ' input[name=libro]').check()
    a.pg.locator(form + ' textarea').fill('El sínodo pidió ampliar la discusión de resultados.')
    f.tomar(a, 'apoyo_grado', 'registrar_previo', 'Después del examen, revisas el Libro de Exámenes Previos y lo registras. Con eso se abre el examen definitivo.', 0, resaltar=form)
    clic(a, form + ' button[type=submit]')
    exigir(a, 'registrar el previo')


def completo(p):
    f = Fotos('tesis')
    email = EGRESADOS['tesis'][0]
    e = ses(p, email)
    m = ses(p, email, ancho=390, alto=844, movil=True)
    a, c, d, anon = ses(p, AUXILIAR), ses(p, COORD), ses(p, DIRECTOR[2]), ses(p)
    comite(c, f)
    tid = iniciar(e, f, movil=m)
    print('posgrado completo: trámite', tid, flush=True)
    datos(e, tid, 'tesis', f, con_comite=True)
    previo(p, tid, f, e, a, c, d, anon)
    print('  examen previo registrado', flush=True)

    # Momento 1: voto, formato de datos y requisitos.
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'siguiente_voto', 'Con el examen previo registrado, tu siguiente paso es pedir el voto aprobatorio.', 1, resaltar='.pos-paso')
    e.abrir_detalles('form[action$="/voto"]')
    f.tomar(e, 'egresado', 'voto', 'Al pulsar «Pedir el voto aprobatorio», tu director (y tu codirector y tutor, si tienes) recibe su enlace para firmar.', 1, resaltar='#req-voto_aprobatorio')
    desde = tam(LOG_POS)
    clic(e, 'form[action$="/voto"] button[type=submit]')
    exigir(e, 'voto')
    e.ir(f'posgrado/tramite/{tid}')
    e.abrir_detalles('form[action$="/firmar-datos"]')
    clic(e, 'form[action$="/firmar-datos"] button[type=submit]')
    firmar_aqui(e, f, 'egresado', 'firmar_datos', 'Dibujas tu garabato y pulsas «Firmar».', 1, recuadro=True)
    for n, (dest, ruta) in enumerate(enlaces_de(desde, 'voto')):
        anon.ir(ruta)
        if dest == DIRECTOR[2]:
            documento_listo(anon)
            f.tomar(anon, 'director', 'enlace', 'El enlace de tu correo abre el documento sin pedirte cuenta: de quién es, qué firmas y el PDF completo.', 1)
            firmar_aqui(anon, f, 'director', 'voto', 'Marcas «He leído el documento», dibujas tu garabato y pulsas «Firmar».', 1)
        else:
            firmar_aqui(anon)
    subir(e, tid, '#requisitos')
    e.ir(f'posgrado/tramite/{tid}')
    # «Mis asesorados» del director.
    d.ir('posgrado/asesorados')
    f.tomar(d, 'director', 'asesorados', '«Mis asesorados»: en qué va cada egresado cuya tesis diriges o codiriges y qué falta de su expediente.', 1, con_menu=True)
    d.ir(f'posgrado/tramite/{tid}')
    f.tomar(d, 'director', 'expediente', 'Al abrir un expediente puedes ayudar a capturar los datos y a subir los PDF; lo que hagas queda en la bitácora con tu nombre.', 1)
    enviar(e, tid, f, 'enviar', 'Con los PDF arriba, pulsas «Enviar a validación». La misma lista te dice qué falta y qué originales debes llevar a cotejo.', 1)
    m.ir(f'posgrado/tramite/{tid}')
    f.tomar(m, 'egresado', 'movil_tramite', 'Tu siguiente paso y los momentos, en el celular.', 1)
    a.ir('posgrado/gestion')
    f.tomar(a, 'apoyo_grado', 'bandeja', '«Validar trámites de grado»: la bandeja, con los trámites por momento y lo que está por validar.', con_menu=True)
    a.ir(f'posgrado/gestion/{tid}')
    f.tomar(a, 'apoyo_grado', 'expediente', 'El expediente: a quién le toca, los momentos y cada requisito con su estado.', 1)
    aux_devolver(a, tid, 'certificado_parcial', f, 1)
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'devuelto', 'Si te devuelven un documento, tu siguiente paso te lleva a la observación.', 1, resaltar='.pos-paso')
    subir(e, tid, '#requisitos', f, corregir=True)
    enviar(e, tid)
    aux_decidir(a, tid, 'validado', f, 'validar', 'En cada documento, «Formato correcto y legible» lo valida; «Cotejado con el original» se registra aparte.', 1)
    aux_decidir(a, tid, 'cotejado', f, 'cotejar', 'Con el original a la vista, pulsas «Cotejado con el original». No se sella ni se piden copias.', 1)
    for _ in range(10):
        a.ir(f'posgrado/gestion/{tid}')
        b = a.pg.locator('form[action*="/fisico/"]:has(input[name=accion][value=marcar]) button')
        if not b.count():
            break
        if f.una_vez('fisico'):
            fila = '#' + b.first.evaluate("x => x.closest('li').id")
            f.tomar(a, 'apoyo_grado', 'fisico', 'Las fotografías se entregan en persona: al recibirlas pulsas «Marcar como recibido».', 1, resaltar=fila)
        clic(a, 'form[action*="/fisico/"]:has(input[name=accion][value=marcar]) button')
    aux_emitir(a, tid, 'no_adeudo', f, 'Emites la constancia de no adeudo de mobiliario y equipo; queda en firma de la Coordinación.', 1)
    coordinacion_firma(c)
    a.ir(f'posgrado/gestion/{tid}')
    f.tomar(a, 'apoyo_grado', 'cotejo', 'Con todo validado y cotejado, confirmas la fecha de la última calificación y emites el oficio de cotejo.', 1, resaltar='form[action$="/cotejo"]')
    clic(a, 'form[action$="/cotejo"] button[type=submit]')
    exigir(a, 'cotejo')
    coordinacion_firma(c, f, 'pendientes_cotejo', 'El oficio de cotejo, dirigido al director de tesis. Al firmarlo, el egresado puede proponer su sínodo.', 1)
    print('  cotejo firmado', flush=True)

    # Momento 2: sínodo, fecha y vistos buenos.
    s = ses(p, CON_CUENTA)
    s.ir('perfil')
    s.pg.locator('input[name=fise_vigencia]').fill('2028-04-30')
    clic(s, 'form[action$="/perfil/firma-uaemex"] button[value=guardar]')
    s.ir('perfil')
    f.tomar(s, 'sinodal', 'perfil', '«Mi perfil»: la vigencia de tu firma electrónica UAEMéx, que se captura una sola vez.', '', resaltar='#firma-uaemex')
    garabato_perfil(s, f, 'sinodal')
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'siguiente_sinodo', 'Con el oficio de cotejo firmado, propones tu sínodo y la fecha del examen definitivo.', 2, resaltar='.pos-paso')
    e.abrir_detalles('form[action$="/sinodo"]')
    fecha = poner_fecha(e, '/sinodo', 7, '11:00')
    f.tomar(e, 'egresado', 'sinodo', 'El sínodo aparece con quienes integraron tu examen previo; puedes cambiarlo. Cada persona necesita su correo.', 2, resaltar='form[action$="/sinodo"] .pos-fieldset')
    f.tomar(e, 'egresado', 'fecha', 'Eliges fecha, hora y modalidad, y pulsas «Guardar y enviar a firma».', 2, resaltar='form[action$="/sinodo"] button[name=enviar]')
    desde = tam(LOG_POS)
    clic(e, 'form[action$="/sinodo"] button[name=enviar]')
    exigir(e, 'sínodo')
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'esperando', 'Mientras firman, ves quién falta; puedes reenviar el enlace o corregir un correo mal escrito.', 2, resaltar='#firmas-m2')
    for _, ruta in enlaces_de(desde, 'solicitud', DIRECTOR[2]):
        anon.ir(ruta)
        firmar_aqui(anon, f, 'director', 'solicitud', 'La solicitud de evaluación de grado se firma igual: «He leído el documento», garabato y «Firmar».', 2)
    firmar_todos(anon, desde, 'visto bueno', saltar=(CON_CUENTA, EXTERNO))
    # El externo: sin cuenta, con una vigencia que no alcanza.
    corta = (fecha + datetime.timedelta(days=10)).isoformat()
    ruta = enlaces_de(desde, 'visto bueno', EXTERNO)[-1][1]
    anon.ir(ruta)
    documento_listo(anon)
    f.tomar(anon, 'sinodal', 'enlace', 'El enlace de tu correo abre el visto bueno sin pedirte cuenta: egresado, título, fecha propuesta y PDF.', 2)
    firmar_aqui(anon, f, 'sinodal', 'visto_bueno', 'Contestas las tres preguntas y escribes la vigencia de tu firma electrónica UAEMéx.', 2, vigencia=corta, recuadro=True)
    anon.ir(ruta)
    f.tomar(anon, 'sinodal', 'vigencia_no_alcanza', 'Si la vigencia no cubre un mes después del examen, la página lo avisa y te deja actualizarla ahí mismo.', 2, resaltar='#vigencia')
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'vigencia_aviso', 'Tú también ves a quién le falta renovar su firma electrónica UAEMéx.', 2, resaltar='#firmas-m2')
    anon.abrir_detalles('form[action$="/vigencia"]')
    anon.pg.locator('form[action$="/vigencia"] input[name=vigencia]').fill('2028-03-31')
    clic(anon, 'form[action$="/vigencia"] button[type=submit]')
    exigir(anon, 'vigencia')
    # El sinodal con cuenta: su vigencia sale del perfil y su garabato guardado se carga solo.
    s.ir('posgrado/firmas')
    f.tomar(s, 'sinodal', 'mis_firmas', 'Con cuenta, tus firmas de posgrado están en «Firmas pedidas a tu correo»; pulsa «Revisar y firmar».', 2, resaltar='.pos-firmantes')
    s.ir(s.pg.locator('.pos-firmantes a.btn-primario').first.get_attribute('href'))
    documento_listo(s)
    s.pg.locator('#form-firma input[name=leido]').scroll_into_view_if_needed()
    f.tomar(s, 'sinodal', 'vigencia_fija', 'Si tu perfil ya tiene la vigencia y alcanza, no la vuelves a escribir.', 2, resaltar='#form-firma .pos-fieldset >> nth=1')
    s.pg.locator('#pad-celular').click()
    s.pg.locator('#caja-qr svg').wait_for()
    f.tomar(s, 'sinodal', 'qr', '«Firmar desde mi celular (QR)»: escaneas el código, firmas con el dedo en el teléfono y tu firma llega a esta página.', 2, resaltar='#bloque-garabato')
    firmar_aqui(s, ingreso=INGRESO[CON_CUENTA])
    # La Auxiliar: externos, formato 26 y programación.
    a.ir(f'posgrado/gestion/{tid}')
    f.tomar(a, 'apoyo_grado', 'externos', 'Con sinodales externos, confirmas que están dados de alta en Servicios Escolares.', 2, resaltar='#externos')
    clic(a, 'form[action$="/externos"] button[type=submit]')
    a.ir(f'posgrado/gestion/{tid}')
    a.abrir_detalles('form[action$="/revision"]')
    for x in a.pg.locator('form[action$="/revision"] input[type=checkbox]').all():
        x.check()
    f.tomar(a, 'apoyo_grado', 'revision', 'Formato 26: Traza FI marca lo que ya consta; tú completas las casillas y lo mandas a firma de la Coordinación.', 2, resaltar='form[action$="/revision"]')
    clic(a, 'form[action$="/revision"] button[type=submit]')
    exigir(a, 'formato 26')
    coordinacion_firma(c, f, 'pendientes_revision', 'El formato de revisión para autorización de evaluación de grado (26): sin tu firma no se puede programar el examen.', 2)
    a.ir(f'posgrado/gestion/{tid}')
    form = 'form[action$="/programacion"]'
    a.pg.locator(form + ' input[name=lugar]').fill('el Auditorio 120 de la Facultad de Ingeniería')
    f.tomar(a, 'apoyo_grado', 'programar', 'Programación: fecha, hora, lugar y la fecha de ingreso a la UAEMéx que declaró cada integrante.', 2, resaltar=form)
    clic(a, form + ' button[type=submit]')
    exigir(a, 'programación')
    print('  examen definitivo programado', flush=True)

    # Momento 3: invitaciones y acuses.
    aux_emitir(a, tid, 'invitaciones', f, 'Emites las invitaciones, el acuse y la notificación al director; quedan en firma de la Coordinación.', 3)
    aux_emitir(a, tid, 'acuse')
    aux_emitir(a, tid, 'notificacion')
    desde = tam(LOG_POS)
    coordinacion_firma(c, f, 'pendientes_invitaciones', 'Invitaciones, acuse y notificación del examen definitivo. Al firmarlas, cada integrante recibe la suya por correo.', 3)
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'acuses', 'Momento 3: ves quién ya acusó de recibido su invitación. Entrega tu trabajo final a cada integrante.', 3, resaltar='.pos-paso')
    for dest, ruta in enlaces_de(desde, 'invitaci'):
        anon.ir(ruta)
        if dest == EXTERNO:
            documento_listo(anon)
            f.tomar(anon, 'sinodal', 'invitacion', 'Tu invitación al sínodo: abre tu oficio en PDF.', 3)
            firmar_aqui(anon, f, 'sinodal', 'acuse', 'Marcas «He leído el documento», dibujas tu garabato y pulsas «Acusar de recibido».', 3, hecho=True)
        else:
            firmar_aqui(anon)

    # Momento 4: resultado, folio, constancias y expediente.
    adelantar(tid, 'programacion')
    a.ir(f'posgrado/gestion/{tid}')
    form = 'form[action$="/resultado"]:has(input[name=resultado])'
    a.pg.locator(form + ' input[name=resultado][value=unanimidad]').check()
    f.tomar(a, 'apoyo_grado', 'resultado', 'Después del examen registras el resultado y quiénes integraron el jurado.', 4, resaltar=form)
    clic(a, form + ' button[type=submit]')
    exigir(a, 'resultado')
    e.ir(f'posgrado/tramite/{tid}')
    e.pg.locator('form[action$="/sicde"] input[name=folio_sicde]').fill('EJEMPLO-004517')
    f.tomar(e, 'egresado', 'sicde', 'Aprobado el examen, registras tu grado en el SICDE (48 horas) y escribes aquí el folio de seguimiento.', 4, resaltar='form[action$="/sicde"]')
    clic(e, 'form[action$="/sicde"] button[type=submit]')
    for k in ('constancias_revisores', 'constancias_direccion', 'integracion'):
        aux_emitir(a, tid, k, f if k == 'constancias_revisores' else None, 'Emites las constancias del sínodo y de dirección, y el formato de integración de expediente.', 4)
    coordinacion_firma(c, f, 'pendientes_cierre', 'Al cierre: constancias del sínodo y de dirección, y el formato de integración de expediente.', 4)
    a.ir(f'posgrado/gestion/{tid}')
    form = 'form[action$="/expediente"]'
    f.tomar(a, 'apoyo_grado', 'expediente_cierre', 'Con el folio y todo firmado, marcas el expediente como integrado y el trámite concluye.', 4, resaltar=form)
    clic(a, form + ' button[type=submit]')
    exigir(a, 'expediente')
    e.ir(f'posgrado/tramite/{tid}')
    f.tomar(e, 'egresado', 'concluido', 'Trámite concluido: tus oficios y constancias quedan aquí para descargarlos.', 4)
    c.ir('posgrado/firmas')
    c.pg.locator('details.pos-momento').evaluate_all('ds => ds.forEach(d => d.open = true)')
    f.tomar(c, 'coordinacion', 'firmadas', '«Firmados recientemente por la Coordinación»: qué se firmó, cuándo y quién.', '', resaltar='details.pos-momento')
    print('  concluido', flush=True)

    # Pantallas de seguimiento, configuración, estado y supervisión.
    a.ir('posgrado/seguimiento')
    f.tomar(a, 'apoyo_grado', 'seguimiento', '«Seguimiento y rezagos»: cuántos días hábiles lleva detenido cada trámite y a quién le toca.', '')
    a.ir('posgrado/configuracion')
    f.tomar(a, 'apoyo_grado', 'configuracion', '«Configuración»: quién firma los oficios, contacto, vigencia de los enlaces y reglas del sínodo por programa.', '')
    garabato_perfil(c, f, 'coordinacion')
    for correo, tema in ((ADMIN, 'admin'), (SUBD, 'subdireccion')):
        v = ses(p, correo)
        v.ir('posgrado/gestion')
        f.tomar(v, 'supervision', 'bandeja_' + tema, 'La bandeja vista por la administración.' if tema == 'admin' else 'La misma bandeja, vista por la Subdirección Académica en modo de consulta.', '', con_menu=tema == 'admin')
        if tema == 'subdireccion':
            v.ir(f'posgrado/gestion/{tid}')
            f.tomar(v, 'supervision', 'tramite', 'El expediente en consulta: se lee todo, pero no hay botones para validar, emitir ni firmar.', '')
            v.ir('posgrado/seguimiento')
            f.tomar(v, 'supervision', 'seguimiento', '«Seguimiento y rezagos»: en verde, ámbar o rojo según los días hábiles sin avance.', '')
            v.ir('posgrado/firmas')
            f.tomar(v, 'supervision', 'firmas', '«Posgrado: firmas» en consulta: lo que espera la firma de la Coordinación.', '')
        v.cerrar()
    # Aviso de vencimiento de la firma UAEMéx.
    s.ir('perfil')
    s.pg.locator('input[name=fise_vigencia]').fill((datetime.date.today() + datetime.timedelta(days=20)).isoformat())
    clic(s, 'form[action$="/perfil/firma-uaemex"] button[value=guardar]')
    s.ir('perfil')
    f.tomar(s, 'sinodal', 'perfil_vence', 'Cuando a tu firma le falta un mes o menos, tu perfil lo avisa para que la renueves.', '', resaltar='#firma-uaemex')
    for x in (e, m, a, c, d, s, anon):
        x.cerrar()


def garabato_perfil(s, f, actor):
    """Guarda el garabato en «Mi perfil» → «Mi garabato de firma»."""
    s.ir('perfil')
    s.pg.locator('#mi-garabato canvas').wait_for()
    s.garabato(lienzo='#mi-garabato canvas')
    f.tomar(s, actor, 'garabato_guardado', '«Mi garabato de firma», en «Mi perfil»: lo dibujas una vez, aquí o desde tu celular, y se carga solo cada vez que firmas.', '', resaltar='#mi-garabato')
    s.pg.locator('#mi-garabato button:has-text("Guardar mi garabato")').click()
    s.pg.locator('#mi-garabato :text("ya no tendrás que dibujarlo")').first.wait_for()


# ------------------------------------------------------------------------------------------------ modalidades

def modalidad(p, mod):
    f = Fotos(mod)
    e = ses(p, EGRESADOS[mod][0])
    tid = iniciar(e, f)
    datos(e, tid, mod, f)
    e.ir(f'posgrado/tramite/{tid}')
    if mod == 'articulos':
        for clave, pie in (('prev-articulo_previo', 'En tesis por artículo, el examen previo pide además la primera hoja del artículo.'),
                           ('req-articulo_aceptado', 'En doctorado, el examen definitivo pide la evidencia de artículo aceptado o capítulo de libro.')):
            if e.pg.locator('#' + clave).count():
                e.pg.locator('#momento-0, #momento-1').evaluate_all('ds => ds.forEach(d => d.open = true)')
                f.tomar(e, 'egresado', clave.replace('-', '_'), pie, 1, resaltar='#' + clave)
    e.cerrar()
    print('posgrado', mod, 'trámite', tid, flush=True)


# ------------------------------------------------------------------------------------------------ borrar, pausar, retomar

def dejar(p):
    f = Fotos('comun')
    e, a = ses(p, EGRESADOS['pausa'][0]), ses(p, AUXILIAR)
    tid = iniciar(e)
    e.ir(f'posgrado/tramite/{tid}')
    e.pg.locator('details.pos-dejar').last.evaluate("d => { d.open = true; d.id = 'manual-dejar'; }")
    f.tomar(e, 'egresado', 'dejar_pliegue', 'Al final de tu trámite: «¿Elegiste otra modalidad o quieres dejar este trámite?».', '', resaltar='#manual-dejar')
    e.ir(f'posgrado/tramite/{tid}/dejar')
    e.pg.locator('input[name=entiendo]').check()
    f.tomar(e, 'egresado', 'borrar', 'Si nadie más intervino, el trámite se borra definitivamente; la pantalla lo explica y pide confirmarlo.', '', resaltar='form[action$="/dejar"]')
    clic(e, 'form[action$="/dejar"] button[type=submit]')
    # Uno en el que la Auxiliar ya validó: queda en pausa.
    tid = iniciar(e)
    datos(e, tid, 'pausa')
    subir(e, tid, '#momento-0')
    enviar(e, tid)
    aux_decidir(a, tid, 'validado')
    e.ir('posgrado')
    e.pg.locator('details.pos-dejar').first.evaluate('d => d.open = true')
    e.pg.locator('details.pos-dejar input[name=acepto]').check()
    clic(e, 'details.pos-dejar button[type=submit]')
    e.pg.locator('input[name=entiendo]').check()
    f.tomar(e, 'egresado', 'una_activa', 'Solo un trámite activo: antes de comenzar otro, la plataforma explica qué pasará con el que tienes. Este quedará en pausa.', '', resaltar='main form')
    clic(e, 'main form:has(input[name=entiendo]) button[type=submit]')
    e.ir('posgrado')
    e.pg.locator('#abandonadas').evaluate('d => d.open = true')
    f.tomar(e, 'egresado', 'abandonadas', '«Abandonadas»: el trámite en pausa conserva todo y se retoma desde aquí.', '', resaltar='#abandonadas')
    clic(e, '#abandonadas form button[type=submit]')
    e.pg.locator('input[name=entiendo]').check()
    f.tomar(e, 'egresado', 'retomar', 'Al retomar, confirmas qué pasará con el trámite que tienes activo.', '', resaltar='main form')
    clic(e, 'main form:has(input[name=entiendo]) button[type=submit]')
    exigir(e, 'retomar')
    e.cerrar()
    a.cerrar()
    print('posgrado dejar', tid, flush=True)


if __name__ == '__main__':
    que = sys.argv[1:] or ['completo', 'modalidad', 'dejar']
    with sync_playwright() as p:
        if 'completo' in que:
            completo(p)
        if 'modalidad' in que:
            for mod in ('trabajo_terminal', 'proyecto_terminal', 'articulos'):
                modalidad(p, mod)
        if 'dejar' in que:
            dejar(p)

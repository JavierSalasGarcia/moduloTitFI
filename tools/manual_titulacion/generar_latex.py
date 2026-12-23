"""Genera las fuentes LaTeX de los manuales de Titulación de licenciatura en docs/manuales/titulacion/latex.

Son diecinueve: uno general por papel (asesor, coasesor, comision_protocolos, coordinador_carrera, sinodal, responsable_titulacion,
subdirector y servicios_escolares) y, solo para quien se titula, uno por opción:
  manuales/<actor>/consolidado.tex     el general de cada papel, completo por sí solo
  manuales/pasante/<opción>.tex        el del pasante en esa opción
  comun/                               piezas que comparten los del pasante, y el contacto

Entradas: catalogo.json (lo exporta exportar_catalogo.php) y las capturas de recorrido.py (docs/manuales/titulacion/img).
Uso: python tools/manual_titulacion/generar_latex.py        (regenera todo; los textos se corrigen en este archivo)
Se detiene si falta una captura que un manual pide.
"""
import glob
import json
import os
import shutil
import sys

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
from latex_comun import captura, capturas_movil, de, documento, escribir, lista, lista_t, manifiesto, que_vas_a_hacer, recuadro, t  # noqa: E402

RAIZ = os.path.dirname(os.path.dirname(AQUI))
SALIDA = os.path.join(RAIZ, 'docs', 'manuales', 'titulacion', 'latex')
IMG = os.path.join(RAIZ, 'docs', 'manuales', 'titulacion', 'img')
CAT = json.load(open(os.path.join(AQUI, 'catalogo.json'), encoding='utf-8'))
M = manifiesto(IMG)
USADAS, FALTAN = set(), set()

ACTORES = {
    'pasante': ('Manual del pasante', 'Pasante (estudiante o egresado que se titula)'),
    'asesor': ('Manual del asesor', 'Asesor(a) del trabajo escrito'),
    'coasesor': ('Manual del coasesor', 'Coasesor(a) del trabajo escrito'),
    'comision_protocolos': ('Manual del comité de revisión de protocolos', 'Responsable y revisores del comité de cada licenciatura'),
    'coordinador_carrera': ('Manual de la Coordinación de Docencia', 'Coordinador(a) de Docencia de la licenciatura'),
    'sinodal': ('Manual del sinodal', 'Integrantes del sínodo del examen previo y del jurado del definitivo'),
    'responsable_titulacion': ('Manual del Departamento de Titulación', 'Jefatura y personal de Apoyo a Titulación'),
    'subdirector': ('Manual de la Subdirección Académica', 'Subdirección Académica, su asistente y la Dirección'),
    'servicios_escolares': ('Guía de Servicios Escolares', 'Servicios Escolares de la Administración Central'),
}
CON_COASESOR = [op for op, m in CAT.items() if any('Coasesor' in c for e in m['etapas'] for c in e['campos'])]

CONTACTO = ('\\section{Contacto}\nApoyo a Titulación, Departamento de Evaluación Profesional y Grado de la Facultad de Ingeniería: '
            'de 9:00 a 15:00 y de 16:00 a 17:30 horas; correo titulacion\\_fi@uaemex.mx. '
            'Los datos vigentes aparecen en cada trámite, en el recuadro \\emph{¿Dudas?}.\n')

FIRMA_ELECTRONICA = 'La \\emph{firma electrónica} aparece deshabilitada: la Facultad aún no la autoriza. Mientras tanto, estos documentos se firman con garabato.'

# Notas del catálogo escritas antes de que la firma fuera con garabato.
LIMPIAR = [('lo firmas electrónicamente', 'lo firmas con tu garabato'),
           ('La plataforma lo genera con lo que escribiste; tu asesor lo firma por correo.', 'La plataforma lo genera con lo que escribiste; lo firmas tú y después tu asesor.')]


def limpio(s):
    for a, b in LIMPIAR:
        s = (s or '').replace(a, b)
    return s


def cap(actor, *temas, mod='tesis', si=False):
    """Las capturas de esos temas, en ese orden; si la opción no la tiene, la de Tesis. Un manual no sale con huecos: se anota lo que falte."""
    s = ''
    for tema in temas:
        c = []
        for m in dict.fromkeys((mod, 'tesis')):
            c = c or [(n, v) for n, v in de(M, f'{m}_{actor}_') if v.get('tarea') == tema]
        if not c:
            if not si:
                FALTAN.add(f'{mod}: {actor} {tema}')
            continue
        USADAS.add(c[0][0])
        s += captura(*c[0])
    return s


def sec(titulo, texto, nivel='section'):
    return f'\\{nivel}{{{t(titulo)}}}\n{texto}\n'


def sub(titulo, texto):
    return sec(titulo, texto, 'subsection')


def antes(entrar, tencuenta, algomal):
    return ('\\section{Antes de empezar}\n\\subsection*{Cómo entras}\n' + lista(entrar, enum=True)
            + recuadro('tencuenta', tencuenta) + recuadro('algosalemal', algomal))


def como_firmar(capturas):
    """La pantalla de firma, igual para el pasante, la asesoría y los revisores."""
    return sub('Cómo se firma un documento', lista([
        'Lee el documento completo; está en la misma página y también puedes abrirlo con \\boton{Abrir el documento en otra pestaña (PDF)}.',
        'Revisa el recuadro \\textbf{Tu firma}. La plataforma sugiere uno en tu línea: arrástralo para moverlo, cambia su tamaño desde la esquina o arrastra uno nuevo en otro lugar. Los recuadros grises son de quienes ya firmaron.',
        'Dibuja tu garabato en el lienzo, con el mouse o con el dedo. \\boton{Borrar} te deja repetirlo.',
        'Pulsa \\boton{Firmar}. Tu firma queda en el recuadro con tu nombre, la fecha y un código, y se registra la huella del documento.'], enum=True)
        + capturas
        + '\\textbf{Desde tu celular.} Si no tienes pantalla táctil, pulsa \\boton{Firmar desde mi celular (QR)}, escanea el código y dibuja con el dedo en el teléfono: el trazo aparece solo en la computadora. El código dura 10 minutos y sirve una sola vez.\n\n'
        + 'En estos documentos el garabato se dibuja cada vez. El que guardas en \\emph{Mi perfil} → \\emph{Mi garabato de firma} se usa en los documentos de \\emph{Firmas de documentos}.\n\n'
        + FIRMA_ELECTRONICA + '\n')


def opciones_general(extra=''):
    """Las opciones con trabajo escrito, para quien participa en el trámite de otra persona."""
    filas = []
    for op, m in CAT.items():
        if m['tipo'] == 'sin_trabajo':
            continue
        ext = '35' if op == 'ensayo' else '10' if op == 'articulo' else '60'
        filas.append(f"\\textbf{{{t(m['nombre'])}}}: mínimo {ext} cuartillas; similitud de hasta {'15' if op == 'ensayo' else '20'} \\%."
                     + (' Admite coasesor.' if op in CON_COASESOR else ''))
    return ('\\section{Lo que cambia según la opción}\nEl recorrido, las firmas y los plazos son los mismos en las opciones con trabajo escrito. Cada trabajo tiene un solo autor. '
            'Cambian la extensión, el porcentaje de similitud que se admite y si puede haber coasesor:\n' + lista(filas) + extra)


# ------------------------------------------------------------------------------------------------ pasante

def tabla_docs(docs):
    if not docs:
        return ''
    s = ('{\\small\\begin{longtable}{>{\\raggedright\\arraybackslash}p{0.42\\linewidth}>{\\raggedright\\arraybackslash}p{0.5\\linewidth}}\n\\toprule\n'
         '\\textbf{Documento} & \\textbf{Qué debes saber}\\\\\n\\midrule\n\\endhead\n')
    for d in docs:
        partes = [limpio(d.get('nota')), d.get('condicion')]
        if d.get('generado') and 'plataforma' not in (partes[0] or ''):
            partes.insert(0, 'Lo llena la plataforma con tus datos.')
        s += f"{t(d['nombre'])} & {t(' '.join(p for p in partes if p))}\\\\\\addlinespace[3pt]\n"
    return s + '\\bottomrule\n\\end{longtable}}\n'


def docs_etapa(op, clave, titulo='Documentos de esta etapa:'):
    e = next(e for e in CAT[op]['etapas'] if e['clave'] == clave)
    # Lo que se explica en su propia sección no se repite en la tabla.
    docs = [d for d in e['docs'] if 'aval de coasesoría' not in d['nombre'] and 'prórroga' not in d['nombre']]
    return f'\n{titulo}\n' + tabla_docs(docs) if docs else ''


def campos_etapa(op, clave):
    e = next(e for e in CAT[op]['etapas'] if e['clave'] == clave)
    return '\nDatos que capturas:\n\\begin{multicols}{2}\\small\n' + lista_t(e['campos']) + '\\end{multicols}\n' if e['campos'] else ''


def pasante_antes(con):
    tener = ['Arriba de tu trámite está siempre \\emph{Tu siguiente paso}, uno solo, con el botón que te lleva a él.',
             'Puedes subir tus documentos en el orden que quieras, conforme los tengas, aunque sean de una etapa posterior. Van en PDF escaneado, legible y a color, no en fotografía, y de máximo 5 MB.',
             'Los formatos se llenan con tus datos y se firman en la plataforma: no los imprimes ni recabas firmas.',
             'El libro que pide la Biblioteca de la Facultad puedes donarlo con anticipación: el registro no caduca.',
             'Solo puedes tener una opción activa.']
    if con:
        tener.insert(3, 'La Facultad recibe protocolos del 7 de enero al 20 de noviembre y el comité entrega su dictamen en un máximo de 20 días hábiles.')
        tener.insert(4, 'El trabajo es individual: tiene un solo autor.')
    mal = ['\\textbf{Te devolvieron un documento.} Aparece \\emph{Falta corregir un documento} con la observación. Elige el PDF corregido, súbelo en el mismo renglón y vuelve a pulsar \\boton{Enviar a validación}.',
           '\\textbf{No te deja iniciar.} Completa tu perfil: la licenciatura, el semestre y el número de cuenta son obligatorios, y la titulación se habilita desde 7.º semestre.']
    if con:
        mal += ['\\textbf{Tu asesor no encuentra el correo.} Usa \\boton{Reenviar el correo a quienes faltan}; revisa también que su dirección esté bien escrita. El enlace vence a los 14 días.',
                '\\textbf{Tu examen se aplazó.} Se reabre la etapa de la fecha y se vuelve a programar.']
    mal.append('\\textbf{Elegiste la opción equivocada.} Al final de tu trámite puedes borrarlo o dejarlo en pausa; lo explica la sección \\emph{Cambiar de opción}.')
    return antes(['Entra a Traza FI con tu correo institucional de alumno.',
                  'En el menú abre \\emph{Titulación de licenciatura} → \\emph{Mi trámite}. En la misma página está la pestaña \\emph{Estado de mi trámite}, que resume en qué vas y a quién le toca.'], tener, mal)


def pasante_inicio(op):
    m = CAT[op]
    c = lambda *x, **k: cap('pasante', *x, mod=op, **k)  # noqa: E731
    via = 'Sin trabajo escrito' if m['tipo'] == 'sin_trabajo' else 'Con trabajo escrito'
    art = '' if m['art'] == 'REP' else f" ({t(m['art'].replace(', REP', ''))} del Reglamento de Evaluación Profesional)"
    s = f"\\section{{La opción: {t(m['nombre'])}}}\n{t(m['resumen'])}{'' if not art else ' Fundamento: ' + art[2:-1] + '.'}\n" + sub('Qué necesitas', lista_t(m['requisitos']))
    s += sub('Conoce la opción y comienza',
             f"En \\emph{{Mi trámite}} abre \\emph{{{via}}} y elige \\emph{{{t(m['nombre'])}}}. Su página dice qué necesitas, cómo será tu trámite y ofrece este manual; abrirla no inicia nada.\n" + c('entrada', 'informativa')
             + ('Elige la convocatoria, acepta' if op == 'egel' else 'Acepta') + ' el aviso de privacidad y pulsa \\boton{Iniciar mi trámite}. La plataforma te pide confirmar: hasta que pulses \\boton{Sí, iniciar mi trámite} no se crea nada.\n' + c('iniciar', 'confirmar_inicio'))
    return s


def pasante_documentos(op, con):
    """Subir, enviar, cotejar y corregir: igual en todas las opciones."""
    c = lambda *x, **k: cap('pasante', *x, mod=op, **k)  # noqa: E731
    return ('\\section{Tus documentos}\n'
            + sub('Sube y envía', '\\emph{Documentos que te faltan} reúne todo lo de tu trámite, sin importar la etapa: lo que debes corregir, lo que falta subir, lo subido sin enviar, lo que se firma en la plataforma y lo que está en revisión.\n' + c('checklist')
                  + 'Subir un PDF no es enviarlo. Cuando tengas uno o varios, pulsa \\boton{Enviar a validación}; puedes enviar por partes. Si un documento es condicional y no es tu caso, usa \\boton{No me aplica}.\n' + c('enviar', 'no_aplica'))
            + sub('El cotejo de tus originales', 'Apoyo a Titulación compara con tu PDF los originales de tus certificados de licenciatura, servicio social y bachillerato, ' + {'aprovechamiento': 'y el de tu historial académico', 'creditos': 'el de tus estudios avanzados y, si te corresponde, el de la constancia de inglés'}.get(op, 'y, si te corresponde, el de la constancia de inglés') + '. Te los devuelve en el momento: no se sellan ni necesitas copias.\n\n'
                  'Puedes llevarlos en cualquier momento después de enviar los PDF, y también puede llevarlos un amigo o un familiar. El cotejo es obligatorio para programar tu ' + ('examen definitivo' if con else 'toma de protesta') + '.\n' + c('en_validacion'))
            + sub('Lo que entregas en persona', 'En Apoyo a Titulación:\n' + lista([
                'Fotografías de semitítulo: 3, en blanco y negro, fondo blanco, papel mate, de frente y con retoque.', 'Fotografías óvalo miñón: 6, en blanco y negro, fondo gris claro, papel mate, de frente y con retoque.',
                'Para la solicitud del EGEL, además, 3 fotografías óvalo miñón, en papel mate, de frente y con ropa clara; los hombres, con corbata.' if op == 'egel' else '',
                'Tus originales para cotejo.'])
                  + ('Entrega también a cada sinodal tu trabajo escrito en una memoria USB con su estuche; lo acuerdas con cada profesor.\n' if con else ''))
            + sub('Si te devuelven un documento', 'La observación aparece arriba de tu trámite y en el renglón del documento. Sube el PDF corregido ahí mismo y envíalo otra vez.\n' + cap('pasante', 'devuelto', mod=op)))


def pasante_sin(op):
    c = lambda *x, **k: cap('pasante', *x, mod=op, **k)  # noqa: E731
    s = '\\section{Tu trámite, etapa por etapa}\n' + sub('Tus datos', 'Los capturas una sola vez y con ellos se llenan todos los formatos. Escribe tu nombre como irá en tu título, con acentos, y elige tu plan de estudios de la lista.\n' + c('siguiente', 'captura_datos'))
    if op == 'aprovechamiento':
        s += sub('Solicitud de la opción', 'Preséntala dentro del primer año posterior a concluir tu plan de estudios. La plataforma la llena; pulsa \\boton{Generar y firmar}, fírmala y sube los demás documentos. Titulación la valida y la autoriza la Subdirección Académica.\n' + docs_etapa(op, 'solicitud') + c('generar_solicitud_firmada'))
    elif op == 'egel':
        s += sub('Solicitud para presentar el EGEL', 'Tramítala \\textbf{antes} de presentar el examen. Indica si es la primera vez, genera la solicitud y fírmala. Después te registras en el sitio de la Dirección de Estudios Profesionales (convocatoria «Pagando menos») o en la Facultad de Contaduría (convocatoria nacional).\n'
                 + docs_etapa(op, 'solicitud') + c('captura_solicitud', 'generar_solicitud_firmada'))
    else:
        s += sub('Solicitud de la opción', 'Preséntala \\textbf{antes} de inscribirte a los estudios avanzados. Escribe el programa y la institución, genera la solicitud y fírmala. La Coordinación de Docencia dictamina si los estudios son afines a tu licenciatura y la Subdirección Académica autoriza; recibes la carta de afinidad en tu trámite.\n'
                 + docs_etapa(op, 'solicitud') + c('captura_solicitud', 'generar_solicitud_firmada'))
    s += como_firmar(c('firmar'))
    if op == 'egel':
        s += sub('Registro y resultado del EGEL', 'Presenta tu examen en sede UAEM, captura la fecha y el testimonio que obtuviste y sube tus comprobantes.\n' + docs_etapa(op, 'ceneval') + c('captura_ceneval')
                 + recuadro('algosalemal', ['\\textbf{El resultado fue «Aún no satisfactorio».} Cuenta como evaluación aplazada. Después de seis meses puedes presentar el EGEL por segunda y última vez: pulsa \\boton{Presentar el EGEL por segunda vez} y firma la nueva solicitud.']))
    if op == 'creditos':
        s += sub('Estudios avanzados cursados', 'Al concluir, acredita el 100 \\% de los créditos (diplomado superior o especialidad) o el 75 \\% (maestría), cubiertos en los plazos mínimos.\n' + docs_etapa(op, 'estudios') + c('captura_estudios'))
    s += sub('Documentación para la toma de protesta', 'Sube cada documento conforme lo tengas; no hace falta esperar a llegar a esta etapa. La plataforma llena tu formato de datos personales para el título: genéralo y fírmalo.\n' + docs_etapa(op, 'protesta') + c('generar_datos_titulo'))
    s += sub('Fecha, hora y lugar de la toma de protesta', 'Con todo validado y cotejado, Titulación fija la fecha y te avisa. La comisión la integran siempre el Director, como presidente, y el Subdirector Académico, como secretario. El acta se firma en papel ese día.\n')
    return s


ESPECIFICO = {
    'articulo': 'Captura el título tentativo, la revista y el índice al que pertenece. El artículo se envía a la revista solo cuando tu asesor dio su voto aprobatorio.',
    'ensayo': 'Captura el tema, su descripción y su justificación. En esta opción no hay coasesor.',
    'memoria': 'Describe tu experiencia laboral y el periodo en que participaste. Ve tramitando la constancia de servicios de tu organización, dirigida al Director de la Facultad: la necesitarás al final.',
    'aplicacion': 'Plantea el problema que resolviste y cómo aplicaste lo aprendido en la carrera.',
    'autoempleo': 'Describe la unidad económica y tu participación, de al menos un año. No uses el nombre de la unidad económica en el título del reporte.',
    'residencia': 'Captura el proyecto de investigación, su clave de registro, las fechas de tu residencia y el profesor investigador responsable.',
    'tesina': 'Plantea la investigación documental o la traducción crítica que harás.',
    'tesis': 'Plantea el problema, la hipótesis, el objetivo y la metodología de tu investigación.',
}
FINALES = {
    'articulo': 'En esta opción se agregan la constancia de que la revista pertenece a los índices validados y la carta de recepción o publicación del artículo. El reporte de similitud solo se pide en la revisión, no aquí.',
    'memoria': 'En esta opción se agrega la constancia de servicios laborales: al menos dos años continuos, o un proyecto de principio a fin.',
    'autoempleo': 'En esta opción se agregan la carta de participación y la evidencia de la constitución legal de la unidad económica.',
    'residencia': 'En esta opción se agregan la constancia del SNI del profesor investigador, el oficio de registro del proyecto y la constancia de tu estancia de al menos seis meses.',
}


def pasante_con(op):
    c = lambda *x, **k: cap('pasante', *x, mod=op, **k)  # noqa: E731
    co = op in CON_COASESOR
    s = '\\section{Tu trámite, etapa por etapa}\n' + sub('Tus datos', 'Los capturas una sola vez y con ellos se llenan todos los formatos. Escribe tu nombre como irá en tu título, con acentos, y elige tu plan de estudios de la lista.\n' + c('siguiente', 'captura_datos'))
    s += sub('Protocolo y aprobación del tema', t(ESPECIFICO[op]) + ' Escribe el nombre o el correo de tu asesor y elígelo de las sugerencias; si no está registrado, captura sus datos completos.\n' + campos_etapa(op, 'protocolo') + c('captura_protocolo')
             + 'Pulsa \\boton{Generar el protocolo y firmarlo}. Firmas tú primero; después le llega el correo a tu asesor' + (' y, si lo registraste, a tu coasesor' if co else '') + '. Con todas las firmas, el protocolo pasa solo al comité de revisión de tu licenciatura.\n' + c('generar_protocolo_firmado')
             + recuadro('tencuenta', ['La revisión es de doble ciego: tus revisores no ven tu nombre ni el de tu asesoría, y tú no sabrás quiénes son. No escribas nombres dentro del texto.',
                                      'Si eres de una institución incorporada, sube además la carta de presentación; la generas en \\emph{Solicitudes y formatos adicionales}. Si no, pulsa \\boton{No me aplica}.']))
    s += como_firmar(c('firmar'))
    s += sub('El dictamen del comité', 'El resultado te llega a \\emph{Notificaciones}, con las observaciones de \\emph{Revisor 1, 2…}. Si debes atenderlas, corrige el protocolo en la misma etapa y pulsa \\boton{Generar la versión corregida y firmarla}: tu asesor firma otra vez y vuelve al comité.\n\n'
             'Cuando se aprueba, recibes el protocolo registrado con su portada. El oficio de aprobación del tema lo firman la Jefatura de Evaluación Profesional y la Subdirección Académica. '
             'Si el dictamen se tarda, usa \\boton{Pedir informe de estatus del protocolo (firmado)}.\n')
    s += sub('Desarrollo del trabajo escrito', 'El tema es tuyo durante dos años a partir de la aprobación; puedes pedir una prórroga de hasta un año. Al terminar, y con el aval de tu asesor, confirma que concluiste.\n' + c('confirmar'))
    if co:
        s += sub('Si tienes coasesor: el aval de los H.H. Consejos', 'Con el protocolo aprobado y \\textbf{antes} de solicitar la fecha de tu examen previo, los H.H. Consejos Académico y de Gobierno deben avalar la coasesoría:\n'
                 + lista(['En \\emph{Solicitudes y formatos adicionales} abre \\emph{Solicitud para coasesorar el trabajo escrito}, escribe la justificación y guarda.',
                          'En la etapa \\emph{Desarrollo del trabajo escrito} pulsa \\boton{Generar y pedir la firma de mi asesor y coasesor}.',
                          'Con las dos firmas, la solicitud llega sola a la Subdirección Académica, que la ingresa a los Consejos. En tu trámite ves el número de caso, el acuerdo y el dictamen.'], enum=True)
                 + ('' if op == 'residencia' else 'Las pantallas de este apartado son de la opción \\emph{Reporte de residencia de investigación}.\n')
                 + cap('pasante', 'adicional_coasesoria', 'generar_solicitud_coasesoria', 'coasesoria_enviada', 'coasesoria_avalada', mod='residencia'))
    s += sub('Examen previo', 'Confirma el título, genera la solicitud de revisión y fírmala; tu asesor da su visto bueno. Sube tu trabajo en PDF, con el oficio de aprobación del tema al inicio, y el reporte de similitud de iThenticate, de no más de ' + ('15' if op == 'ensayo' else '20') + ' \\%.\n'
             + docs_etapa(op, 'revision') + c('captura_revision', 'generar_revision_firmada')
             + 'Con esos documentos validados eliges fecha, lugar y hora, y propones a tu sínodo: tres propietarios (presidente, secretario y vocal) y dos suplentes. La fecha va al menos 10 días hábiles después; se apartan 2 horas, entre las 9:00 y las 15:00.\n' + c('agenda_previo')
             + 'El Coordinador de Docencia ratifica o cambia tu propuesta y firma. Cada sinodal recibe su oficio y firma de recibido; si alguno se tarda, mándale un recordatorio desde tu trámite.\n' + c('agendado')
             + recuadro('tencuenta', ['Solo puedes apartar el espacio una vez por examen. Si necesitas cambiarlo, pídelo a Apoyo a Titulación.']
                        + (['Tu coasesor no puede formar parte del sínodo.'] if co else [])))
    s += sub('Voto aprobatorio y sustentación', 'Atiende las correcciones del examen previo y sigue este orden:\n'
             + lista(['Escribe la estructura capitular, un capítulo por línea y sin numerar. Con ella se genera el oficio que firma el Director.',
                      'Pulsa \\boton{Generar el voto y pedir las firmas}: lo firman tu asesor y tus revisores, cada uno desde su correo.',
                      'Con el voto completo, genera y firma tu solicitud de sustentación; tu asesor da su visto bueno.',
                      'Titulación registra la autorización de impresión.'], enum=True)
             + c('captura_sustentacion', 'generar_voto_aprobatorio', 'generar_sustentacion_firmada'))
    s += sub('Documentación para la evaluación profesional', t(FINALES.get(op, 'Sube cada documento conforme lo tengas; no hace falta esperar a llegar a esta etapa.')) + ' La plataforma llena tu solicitud de evaluación profesional, tu formato de datos para el título y tu carta del Repositorio Institucional: genéralos y fírmalos.\n' + docs_etapa(op, 'final') + c('generar_solicitud_eval', 'generar_datos_titulo'))
    s += sub('La carta del Repositorio Institucional', 'En \\emph{Solicitudes y formatos adicionales} captura tu domicilio en la carta de autorización; después genérala y fírmala con tu garabato.\n' + (c('adicional_carta_ri') if op == 'articulo' else c('adicional_carta_ri', 'generar_carta_ri'))
             + 'Si tu trabajo está en dictaminación o con embargo en una revista o editorial, genera en su lugar la \\textbf{carta de excepción}: indica el medio y la fecha en que termina el embargo, y sube la captura de pantalla que lo demuestra. Esta carta la revisa Titulación.\n'
             + (cap('pasante', 'adicional_carta_excepcion_ri', 'generar_carta_ri', mod='articulo') if op == 'articulo' else ''))
    s += sub('Examen definitivo', 'Con todos tus documentos validados y tus originales cotejados, eliges fecha, lugar y hora, y propones a tu jurado, igual que en el examen previo. El Coordinador de Docencia lo ratifica o modifica y cada integrante recibe su oficio.\n' + c('agenda_definitivo'))
    return s


def pasante_cierre(op, con):
    c = lambda *x, **k: cap('pasante', *x, mod=op, **k)  # noqa: E731
    s = '\\section{Al terminar}\nTitulación registra el resultado y tu trámite queda concluido. ' + ('Si el resultado es aplazado, se reabre la etapa de la fecha para volver a programar. ' if con else '') + 'Después verifica tu expediente y lo envía a Servicios Escolares para la expedición de tu título. ' \
        'En \\emph{Estado de mi trámite} ves en qué va.\n' + c('concluido', 'estado')
    movil = []
    mod = 'tesis' if con else 'egel'
    movil = [(n, v) for n, v in de(M, f'{mod}_pasante_') if v.get('movil')]
    if len(movil) < 2:
        FALTAN.add(f'{mod}: capturas de celular')
    USADAS.update(n for n, _ in movil)
    s += '\\section{Desde el celular}\nEl trámite funciona igual en el teléfono: tu siguiente paso arriba y las etapas plegadas. Ahí también firmas, con el dedo.' + ('' if op == mod else f" Estas pantallas son de la opción \\emph{{{t(CAT[mod]['nombre'])}}}.") + '\n' + capturas_movil(movil)
    return s


def pasante_dejar():
    d = lambda *x: cap('pasante', *x, mod='dejar')  # noqa: E731
    return ('\\section{Cambiar de opción: borrar, dejar en pausa y retomar}\nAl final de tu trámite está \\emph{¿Elegiste otra modalidad o quieres dejar este trámite?}. Lo que pasa depende de si alguien más ya intervino:\n'
            + lista(['\\textbf{Nadie más intervino y aún no has firmado ningún documento:} el trámite \\textbf{se borra} definitivamente.',
                     '\\textbf{Ya hay firmas o ya intervino alguien} (tu asesor firmó, el comité revisó, Titulación validó): el trámite \\textbf{queda en pausa} en \\emph{Abandonadas}. Conserva todo y nadie puede firmar ni revisar nada mientras tanto.'])
            + 'Antes de cualquier cambio la pantalla explica qué pasará y te pide confirmarlo. Lo mismo ocurre si inicias otra opción cuando ya tienes una activa.\n' + d('dejar_pliegue', 'borrar', 'pausa', 'una_activa')
            + 'Para volver a un trámite en pausa, ábrelo en \\emph{Abandonadas} y pulsa \\boton{Retomar}: sigue donde se quedó. Las pantallas de esta sección son de otras opciones; el procedimiento es el mismo.\n' + d('abandonadas'))


def pasante(op):
    m = CAT[op]
    con = m['tipo'] != 'sin_trabajo'
    que = (f"Te titulas por \\emph{{{t(m['nombre'])}}}. "
           + ('Escribes tu protocolo, lo revisa un comité, desarrollas tu trabajo, presentas el examen previo, reúnes tus documentos y presentas el examen definitivo. Tu asesor, tus sinodales y las autoridades firman en línea: no imprimes ni recabas firmas.' if con
              else 'Capturas tus datos, firmas tu solicitud en línea, subes tus documentos en PDF y te presentas a la toma de protesta.'))
    return (que_vas_a_hacer(que) + ('\\input{comun/pasante_antes_con}\n' if con else '\\input{comun/pasante_antes_sin}\n') + pasante_inicio(op) + (pasante_con(op) if con else pasante_sin(op))
            + pasante_documentos(op, con) + pasante_cierre(op, con) + '\\input{comun/pasante_dejar}\n')


# ------------------------------------------------------------------------------------------------ los demás papeles

ENTRAR_FIRMA = ['Abre el enlace del correo de Traza FI (por ejemplo, «Firma de protocolo» y el folio) e inicia sesión con ese mismo correo. Si aún no tienes cuenta, el enlace te lleva a crearla.',
                'También encuentras lo pendiente en \\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar}.']


def asesor():
    c = lambda *x, **k: cap('asesor', *x, **k)  # noqa: E731
    return (que_vas_a_hacer('Firmas en línea el protocolo de tu asesorado, el visto bueno de sus solicitudes y el voto aprobatorio, y ves en qué va su trámite. Cada firma te llega por correo; no imprimes, descargas ni subes nada.')
            + antes(ENTRAR_FIRMA + ['Tus asesorados están en \\emph{Me toca atender} → \\emph{Mis asesorados}.'],
                    ['Te toca firmar después del pasante: el correo sale cuando él ya firmó.', 'El enlace es personal y vence a los 14 días.',
                     'La revisión del protocolo es de doble ciego: ni tú ni tu asesorado sabrán quiénes lo revisaron.', 'Cada trabajo tiene un solo autor.'],
                    ['\\textbf{El enlace venció.} Pide al pasante que use \\boton{Reenviar el correo a quienes faltan}.',
                     '\\textbf{Un dato está mal.} No firmes: avisa al pasante para que lo corrija y genere otro documento.',
                     '\\textbf{El trámite está en pausa.} No se puede firmar hasta que el pasante lo retome.'])
            + '\\section{Tus firmas}\n' + sub('Encuentra lo que te toca', 'En \\emph{Por firmar} aparece cada documento con su origen y desde cuándo espera. Los de titulación están también en \\emph{Me toca atender} → \\emph{Mis pendientes}.\n' + c('por_firmar') + cap('asesor', 'pendientes', mod='consultas'))
            + como_firmar(c('firma_de_protocolo'))
            + '\\section{Qué firmas en cada etapa}\n'
            + sub('Protocolo', 'Con tu firma, el protocolo pasa al comité de revisión. Si el comité pide correcciones, el pasante genera otra versión y la firmas de nuevo. Al aprobarse recibes el protocolo registrado.\n')
            + sub('Solicitud de coasesoría', 'Solo si hay coasesor. La firman tú y el coasesor propuesto después de aprobado el protocolo; la dictaminan los H.H. Consejos Académico y de Gobierno y debe estar avalada antes de solicitar la fecha del examen previo.\n' + c('firma_de_la_solicitud_de_coasesoria', mod='residencia'))
            + sub('Solicitud de revisión', 'Es tu visto bueno para el examen previo: el trabajo está terminado y listo para que lo lea el sínodo.\n')
            + sub('Voto aprobatorio', 'Fírmalo cuando el pasante haya atendido las observaciones del examen previo. También lo firman los revisores.\n' + c('firma_del_voto_aprobatorio'))
            + sub('Solicitud de sustentación', 'Se habilita con el voto completo. Con tu visto bueno, Titulación registra la autorización de impresión.\n')
            + '\\section{Mis asesorados}\nVes en qué etapa va cada estudiante, qué falta y a quién le toca.\n' + cap('asesor', 'asesorados', mod='consultas')
            + 'Al abrir un expediente puedes llenar los datos de la etapa en curso y subir sus PDF. Firmar y enviar le corresponde al estudiante.\n' + cap('asesor', 'expediente', mod='consultas')
            + opciones_general())


def coasesor():
    c = lambda *x: cap('coasesor', *x, mod='residencia')  # noqa: E731
    nombres = ', '.join(t(CAT[o]['nombre']).lower() for o in CON_COASESOR)
    return (que_vas_a_hacer('Firmas en línea el protocolo y la solicitud para coasesorar el trabajo escrito, y ves en qué va el trámite. Tu participación necesita el aval de los H.H. Consejos Académico y de Gobierno.')
            + antes(ENTRAR_FIRMA + ['Tus coasesorados están en \\emph{Me toca atender} → \\emph{Mis asesorados}.'],
                    [f'Solo admiten coasesor estas opciones: {nombres}.', 'No puedes formar parte del sínodo ni del jurado del trabajo que coasesoras.',
                     'El enlace es personal y vence a los 14 días.', 'La revisión del protocolo es de doble ciego: no sabrás quiénes lo revisaron.'],
                    ['\\textbf{El enlace venció.} Pide al pasante que use \\boton{Reenviar el correo a quienes faltan}.',
                     '\\textbf{Un dato está mal.} No firmes: avisa al pasante para que lo corrija y genere otro documento.'])
            + '\\section{Tus firmas}\n' + sub('Encuentra lo que te toca', 'En \\emph{Por firmar} aparece cada documento con su origen y desde cuándo espera.\n' + c('por_firmar'))
            + como_firmar(c('firma_de_protocolo'))
            + '\\section{Qué firmas}\n'
            + sub('Protocolo', 'Lo firman el pasante, su asesor y tú. Con las tres firmas pasa al comité de revisión; si hay correcciones, firmas la nueva versión. Al aprobarse recibes el protocolo registrado.\n')
            + sub('Solicitud para coasesorar', 'Después de aprobado el protocolo, el pasante escribe la justificación y genera la solicitud, que firman el asesor y tú. La plataforma la envía a la Subdirección Académica, que la ingresa a los Consejos. Debe estar avalada antes de solicitar la fecha del examen previo.\n' + c('firma_de_la_solicitud_de_coasesoria'))
            + '\\section{Mis asesorados}\nVes en qué etapa va el estudiante, qué falta y a quién le toca. También puedes abrir su expediente para ayudarle a llenar datos y subir sus PDF; firmar y enviar le corresponde a él.\n' + cap('coasesor', 'asesorados', mod='consultas'))


def comision_protocolos():
    c = lambda *x, **k: cap('comision_protocolos', *x, **k)  # noqa: E731
    return (que_vas_a_hacer('El comité dictamina los protocolos de su licenciatura en revisión de doble ciego. El responsable envía cada protocolo a tres revisores y comunica el resultado; cada revisor escribe sus observaciones y firma.')
            + antes(['Responsable del comité: \\emph{Me toca atender} → \\emph{Mi comité de revisión}.', 'Revisores: \\emph{Me toca atender} → \\emph{Protocolos por revisar}, o el enlace personal que llega por correo.'],
                    ['Los revisores reciben una copia sin el nombre del pasante ni de su asesoría, y el pasante nunca conoce a sus revisores.',
                     'Cada revisor tiene 3 días hábiles en la primera vuelta y 7 en las siguientes. El dictamen completo no debe pasar de 20 días hábiles.',
                     'La Facultad recibe protocolos del 7 de enero al 20 de noviembre.'],
                    ['\\textbf{Un revisor no puede revisar.} El responsable pulsa \\boton{Retirar} y elige a otra persona.', '\\textbf{Un revisor se tarda.} La plataforma le envía recordatorios sola al vencer el plazo; el responsable también puede enviarlos.',
                     '\\textbf{El trámite está en pausa.} La revisión se detiene hasta que el pasante lo retome.'])
            + '\\section{Si eres responsable del comité}\n'
            + sub('Los protocolos de tu comité', 'El protocolo llega solo cuando firman el pasante y su asesoría. Ves cuáles están por enviar, los plazos de cada revisor y los que ya puedes resolver.\n' + c('bandeja'))
            + sub('Elige a los revisores', 'La plataforma propone a tres integrantes por sorteo, entre quienes llevan menos revisiones. Aprueba la propuesta con \\boton{Enviar a revisión}, cambia las casillas o pulsa \\boton{Sortear otra propuesta}. '
                  'Si tu comité no tiene integrantes fijos, escribe el nombre o el correo de cada profesor y elígelo de la lista.\n' + c('asignar'))
            + sub('Sigue los plazos', 'El semáforo está en verde mientras corre el plazo y en rojo cuando venció.\n' + c('asignado'))
            + sub('Resuelve la vuelta', 'Con las revisiones firmadas aparecen las observaciones de cada revisor. Edítalas si hace falta, agrega las tuyas, elige el resultado, revisa el mensaje para el pasante y pulsa \\boton{Enviar}.\n' + c('dictamen_observa', 'devuelta'))
            + sub('La versión corregida', 'Cuando el pasante corrige, puedes resolverla tú si atendió las observaciones, o enviarla a otra vuelta de revisión.\n' + c('dictamen_correccion')
                  + 'Al aprobar, la plataforma genera el dictamen y el protocolo registrado con su portada, y lo entrega al pasante, a su asesoría y a ti. El oficio de aprobación del tema pasa a firma de la Jefatura de Evaluación Profesional y de la Subdirección Académica.\n' + c('resuelta'))
            + '\\section{Si eres revisor}\n'
            + sub('Tu lista', 'Ves el folio, el título, la fecha límite y el semáforo.\n' + c('lista_revisor'))
            + sub('Revisa y firma', lista(['Pulsa \\boton{Abrir el protocolo (PDF)}.', 'Indica si se aprueba y si requiere revisión del coordinador.', 'Escribe tus recomendaciones de forma y de fondo. Puedes agregar anexos en PDF, Word u OpenDocument; no escribas tu nombre en ellos.',
                                              '\\boton{Guardar borrador} te deja seguir después; \\boton{Firmar y enviar} la termina.'], enum=True) + c('revision')
                  + 'Puedes leer y guardar borrador desde el enlace del correo, sin iniciar sesión. Para firmar necesitas tu cuenta verificada con ese mismo correo. La Subdirección Académica firma tu constancia de revisor.\n')
            + '\\section{Seguimiento y rezagos}\nMuestra en qué manos está cada protocolo y cuántos días hábiles lleva sin movimiento. Los revisores ven solo el folio.\n' + cap('comision_protocolos', 'trazabilidad', mod='consultas')
            + opciones_general())


def coordinador_carrera():
    c = lambda *x, **k: cap('coordinador_carrera', *x, **k)  # noqa: E731
    return (que_vas_a_hacer('Ratificas o cambias el sínodo que propone cada pasante de tu licenciatura y firmas la asignación. Lo haces dos veces por trámite: para el examen previo y para el definitivo.')
            + antes(['Abre el enlace del correo que pide asignar el sínodo e inicia sesión con ese mismo correo.', 'También está en \\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar} y en \\emph{Me toca atender} → \\emph{Mis pendientes}.'],
                    ['El sínodo tiene tres propietarios (presidente, secretario y vocal, en ese orden) y dos suplentes.', 'El coasesor no puede formar parte del sínodo.', 'La fecha, la hora y el lugar ya están apartados.'],
                    ['\\textbf{No encuentras el correo.} Pide a Apoyo a Titulación que lo reenvíe.', '\\textbf{Cambiaste a una persona.} Revisa bien su correo: ahí le llega su oficio.'])
            + '\\section{Asignar el sínodo}\n' + sub('Encuentra lo que te toca', cap('coordinador_carrera', 'pendientes', mod='consultas'))
            + sub('Ratifica o cambia', lista(['Consulta la fecha, el lugar y el trabajo escrito.', 'Revisa a las cinco personas. Para cambiar a una, escribe su nombre o su correo y elígela de las sugerencias; si no está registrada, captura sus datos.',
                                           'Pulsa \\boton{Firmar asignación}. Aquí no dibujas garabato.'], enum=True) + c('asignar')
                  + 'Con tu firma se generan los oficios de cada sinodal, que firma la Subdirección Académica.\n' + c('asignado'))
            + '\\section{Otras consultas}\n' + lista(['En \\emph{Titulación de licenciatura} → \\emph{Protocolos} consultas los protocolos en curso y registrados de tu licenciatura.',
                                                    'En \\emph{Seguimiento y rezagos} ves en qué manos está cada trámite y cuánto lleva sin movimiento.',
                                                    'En la opción \\emph{Créditos en estudios avanzados}, la Coordinación de Docencia dictamina si los estudios son afines a la licenciatura; Titulación registra el resultado en el expediente.'])
            + opciones_general())


def sinodal():
    c = lambda *x, **k: cap('sinodal', *x, **k)  # noqa: E731
    return (que_vas_a_hacer('Firmas de recibido tu oficio para cada examen, lees el trabajo escrito y, después del examen previo, firmas el voto aprobatorio. Todo te llega por correo con un enlace personal.')
            + antes(['Abre el enlace del correo de Traza FI e inicia sesión con ese mismo correo. Si aún no tienes cuenta, el enlace te lleva a crearla.', 'Lo pendiente también está en \\emph{Me toca atender} → \\emph{Mis pendientes} y en \\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar}.'],
                    ['Al firmar de recibido, el examen aparece en tu calendario de Traza FI.', 'Tus constancias están en \\emph{Trámites} → \\emph{Constancias firmadas}, cuando la autoridad las firma.'],
                    ['\\textbf{No puedes asistir.} Avisa cuanto antes a Apoyo a Titulación.', '\\textbf{El enlace del voto venció.} Pide al pasante que te lo reenvíe desde su trámite.'])
            + '\\section{Tu oficio}\nCuando la Subdirección Académica firma los oficios, recibes el tuyo. Ábrelo, revisa la fecha, la hora y el lugar, descarga el trabajo escrito y pulsa \\boton{Firmar de recibido}. En este documento no dibujas garabato.\n' + c('citacion', 'acuse')
            + '\\section{El voto aprobatorio}\nCuando el pasante atendió las observaciones del examen previo, te pide el voto. Lo firman el asesor y los revisores, cada quien por separado.\n\n'
            + como_firmar(c('firma_del_voto_aprobatorio'))
            + '\\section{El examen definitivo}\nRecibes otro oficio, con la fecha del examen definitivo y tu función en el jurado, y lo firmas de recibido igual que el primero. Si el resultado es aplazado, el examen se vuelve a programar y recibes un oficio nuevo.\n'
            + opciones_general())


def responsable_titulacion():
    c = lambda *x, **k: cap('responsable_titulacion', *x, **k)  # noqa: E731
    r = lambda *x: cap('responsable_titulacion', *x, mod='consultas')  # noqa: E731
    filas = []
    for m in CAT.values():
        filas.append(f"\\textbf{{{t(m['nombre'])}}}: {len(m['renglones'])} renglones en su formato de integración.")
    return (que_vas_a_hacer('Validas o devuelves los documentos de cada pasante, cotejas los originales, registras lo que le toca al Departamento, das el visto bueno de la Jefatura y, al final, verificas el expediente y lo exportas para Servicios Escolares.')
            + antes(['\\emph{Titulación de licenciatura} → \\emph{Validar trámites}. Sus pestañas llevan a \\emph{Expedientes a Servicios Escolares} y a \\emph{Accesos de egresados}.', '\\emph{Titulación de licenciatura} → \\emph{Protocolos}, con \\emph{Recibidos}, \\emph{En curso y registrados} y \\emph{Seguimiento y rezagos}.',
                     'La Jefatura firma desde \\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar}.'],
                    ['El pasante sube sus documentos en el orden que quiera, así que puedes validar los de una etapa que aún no empieza.', 'Al devolver, la observación es obligatoria; el pasante la ve arriba de su trámite.',
                     'La solicitud de revisión, la de sustentación, el voto aprobatorio y la carta de autorización del Repositorio se validan solos con la última firma. La carta de excepción sí la revisas, junto con su evidencia.',
                     'La solicitud de aval de coasesoría la resuelven los H.H. Consejos: su acuerdo se refleja solo.', 'Todo queda en la bitácora con tu nombre y la fecha.'],
                    ['\\textbf{Una etapa se completó por error o hay que cambiar una fecha.} Usa \\boton{Reabrir etapa}; al reabrir la de un examen se libera el espacio apartado.', '\\textbf{Marcaste un cotejo que no era.} Pulsa \\boton{Retirar cotejo}.',
                     '\\textbf{El Coordinador no ha firmado el sínodo.} Reenvíale el correo desde el expediente.', '\\textbf{El trámite está en pausa.} No se puede validar hasta que el pasante lo retome.'])
            + '\\section{La bandeja y el expediente}\n' + sub('Validar trámites', 'Busca por folio, nombre o correo y filtra por estado, opción o documentos por validar.\n' + c('bandeja'))
            + sub('El expediente', 'Cada etapa muestra los datos capturados y sus documentos. A un lado están el pasante, los mensajes y la bitácora. Con \\boton{Asignarme} quedas como responsable; en \\emph{Mensaje o nota} decides si lo ve el pasante; \\boton{Descargar todo el expediente (ZIP)} reúne los archivos.\n' + c('expediente'))
            + '\\section{Los documentos}\n' + sub('Valida', 'Abre el PDF y comprueba que sea el documento correcto, completo y legible.\n' + c('validar')) + sub('Devuelve', 'Escribe qué debe corregir y pulsa \\boton{Devolver}.\n' + c('devolver'))
            + sub('Coteja los originales', 'El pasante, o alguien de su confianza, lleva los originales en cualquier momento después de enviar los PDF. Compáralos en pantalla, pulsa \\boton{Cotejado con el original} y devuélvelos. No se sellan ni se piden copias. '
                  'Sin el cotejo completo no se programa el examen definitivo ni la toma de protesta.\n' + c('cotejo', 'cotejado'))
            + '\\section{Los protocolos}\nCuando firman el pasante y su asesoría, el protocolo pasa solo al comité de su licenciatura; si quedó \\emph{Por turnar}, túrnalo desde aquí. Desde esta página sigues el semáforo de cada revisión.\n' + r('protocolos_recibidos')
            + 'En \\emph{En curso y registrados} consultas los de todas las licenciaturas.\n' + r('protocolos_todos')
            + '\\section{Lo que registra el Departamento}\n'
            + sub('Dictamen de afinidad', 'Solo en \\emph{Créditos en estudios avanzados}: registra la fecha en que se autorizó, con el dictamen de la Coordinación de Docencia.\n' + c('hito_solicitud', mod='creditos'))
            + sub('Autorización de impresión', 'En las opciones con trabajo escrito, con la solicitud de sustentación firmada.\n' + c('hito_sustentacion'))
            + sub('Fecha de la toma de protesta', 'En las opciones sin trabajo escrito tú la fijas. La comisión es siempre el Director, como presidente, y el Subdirector Académico, como secretario.\n' + c('hito_fecha', mod='egel')
                  + 'En las opciones con trabajo escrito, el pasante elige fecha y lugar y el Coordinador de Docencia ratifica el sínodo; no registras nada.\n')
            + sub('Resultado', 'Registra el resultado, la fecha y el número de acta que asigna el sistema de actas. \\emph{Aplazado} reabre la etapa de la fecha para volver a programar.\n' + c('hito_resultado'))
            + '\\section{El visto bueno de la Jefatura}\nLa Jefatura firma los oficios de aprobación del tema antes que la Subdirección Académica. Abre cada uno con \\boton{Ver} y pulsa \\boton{Firmar seleccionados} o \\boton{Firmar todos los pendientes}. Aquí no se dibuja garabato: se estampa un sello con el nombre, el cargo, el folio y la huella del documento.\n' + c('firmas_jefatura')
            + '\\section{Expedientes a Servicios Escolares}\n' + sub('Verifica', 'Al concluir, el trámite aparece aquí. En cada renglón que se entrega en persona elige \\emph{Entregado y revisado} o \\emph{No aplica}; lo validado en la plataforma se marca solo. Después pulsa \\boton{Guardar lista} y haz constar que el expediente está completo.\n' + c('expedientes', 'verificacion'))
            + sub('Exporta', 'Descarga la carpeta de un expediente o, desde la lista, una sola carpeta comprimida con varios. Cada una trae los documentos en el orden del formato y un índice con la huella de cada archivo.\n' + c('exportar'))
            + '\\section{Seguimiento y rezagos}\nEl semáforo cuenta los días hábiles sin movimiento: verde al día, ámbar desde 10 y rojo desde 20. Cuando el protocolo está con Titulación o con el responsable del comité, los límites son 3 y 6.\n' + r('trazabilidad')
            + '\\section{El formato de integración de cada opción}\nCada opción tiene su propio formato; la verificación final lo muestra en su orden oficial:\n' + lista(filas))


def subdirector():
    c = lambda *x, **k: cap('subdirector', *x, **k)  # noqa: E731
    return (que_vas_a_hacer('Firmas los oficios, solicitudes y constancias de titulación que llevan tu nombre, uno por uno o varios a la vez. Puedes registrar a un asistente que firme por delegación. La Dirección firma en su propia bandeja lo que le corresponde.')
            + antes(['\\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar}; ahí se abre la bandeja de firmas de Titulación.', 'El avance de los trámites está en \\emph{Titulación de licenciatura} → \\emph{Protocolos} → \\emph{Seguimiento y rezagos}.'],
                    ['En esta bandeja no dibujas garabato: al firmar se estampa un sello con tu nombre y cargo, el folio y la huella del documento.', 'El oficio de aprobación del tema te llega cuando la Jefatura de Evaluación Profesional ya dio su visto bueno.',
                     'Si el Subdirector integra el sínodo, el oficio dirigido a él lo firma la Dirección.'],
                    ['\\textbf{Un documento tiene un error.} No lo firmes: avisa a Titulación para que se corrija y se genere de nuevo.', '\\textbf{Cambió quien firma y hay constancias pendientes.} Usa \\boton{Rehacer las constancias pendientes de firma}: conservan su número y su QR.'])
            + '\\section{Firmar}\nCada renglón dice qué documento es y de qué pasante. Léelo con \\boton{Ver}, marca los que quieras y pulsa \\boton{Firmar seleccionados}, o firma todos con \\boton{Firmar todos los pendientes}.\n' + c('firmas')
            + sub('Qué llega a esta bandeja', lista(['Oficio de aprobación de tema y modalidad.', 'Oficios a cada sinodal, para el examen previo y para el definitivo.', 'Oficio de autorización de impresión y, si se pide, el de prórroga del tema.', 'Solicitudes de evaluación profesional que autoriza la Subdirección.', 'Constancias de quienes revisaron, asesoraron o integraron el sínodo.']))
            + '\\section{Tu asistente y el piloto automático}\n' + lista(['\\textbf{Asistente.} Escribe su nombre o su correo en \\emph{Mi asistente}. Firma por delegación con su propia cuenta; el sello y la bitácora lo indican.',
                                                                        '\\textbf{Piloto automático.} Firma en tu nombre los formatos que elijas, solo dentro del periodo que indiques y con un retraso fijo. El sello lleva la leyenda «Firma automática programada» y puedes apagarlo en cualquier momento.'])
            + 'La \\emph{Bitácora de firmas}, al final de la página, conserva quién firmó y cuándo.\n'
            + '\\section{La Dirección}\nEl Director encuentra en su propia bandeja el oficio de estructura capitular de cada trabajo escrito y lo que va dirigido al Subdirector Académico. Se firma igual.\n' + c('firmas_director')
            + '\\section{Las solicitudes de coasesoría}\nCuando el asesor y el coasesor firman, la solicitud llega sola a la Subdirección Académica y queda registrada como caso de los H.H. Consejos Académico y de Gobierno. El acuerdo se refleja en el trámite del pasante. Debe resolverse antes de que solicite la fecha de su examen previo.\n'
            + '\\section{Seguimiento y rezagos}\nMuestra en qué manos está cada trámite. Verde al día, ámbar desde 10 días hábiles sin movimiento y rojo desde 20; cuando el protocolo está con Titulación o con el responsable del comité, 3 y 6.\n' + cap('subdirector', 'trazabilidad', mod='consultas'))


def servicios_escolares():
    r = lambda *x: cap('responsable_titulacion', *x)  # noqa: E731
    s = (que_vas_a_hacer('Recibes del Departamento de Titulación una carpeta comprimida con los expedientes ya verificados para iniciar la expedición del título. No necesitas cuenta ni entrar a la plataforma.')
         + '\\section{Antes de empezar}\n' + recuadro('tencuenta', ['Cada carpeta trae uno o varios expedientes, uno por pasante, con su folio y su nombre.', 'Lo que se entrega en papel (fotografías y acta de evaluación profesional) no viene en la carpeta.'])
         + recuadro('algosalemal', ['\\textbf{Falta un documento o una huella no coincide.} Avisa al Departamento de Titulación e indica el folio (TIT-…).'])
         + '\\section{Cómo se prepara el expediente}\nEl Departamento valida cada documento, coteja los originales y revisa renglón por renglón el formato de integración. Solo entonces exporta la carpeta.\n' + r('verificacion', 'exportar')
         + '\\section{Qué trae la carpeta}\n' + lista(['\\textbf{La relación de envío} (00\\_relacion\\_de\\_envio.txt): los expedientes que incluye el lote.', '\\textbf{Una carpeta por pasante}, con los PDF numerados en el orden del formato de integración.',
                                                    '\\textbf{El formato de integración y el formato de revisión}, llenados por la plataforma.', '\\textbf{El índice} (00\\_indice.txt): la lista de archivos con su huella SHA-256.'])
         + sub('Para qué sirve la huella', 'Es un código que cambia si el archivo se modifica. Si la huella que calculas coincide con la del índice, el archivo es el mismo que se exportó.\n')
         + '\\section{El formato de integración de cada opción}\nLos documentos llegan en este orden.\n')
    for m in CAT.values():
        s += f"\\subsection{{{t(m['nombre'])}}}\n{{\\small\n" + lista([t(x['texto']) + (' \\emph{(solo si aplica)}' if x['cond'] and 'aplica' not in x['texto'] else '') for x in m['renglones']], enum=True) + '}\n'
    return s


def generar():
    for d in ('actores', 'modalidades', 'consolidados', 'manuales', 'comun'):
        shutil.rmtree(os.path.join(SALIDA, d), ignore_errors=True)
    escribir(SALIDA, 'preambulo.tex', '% Manuales de Titulación de licenciatura. Generado por tools/manual_titulacion/generar_latex.py\n'
             '\\newcommand{\\nivelmanual}{Titulación de licenciatura}\n\\input{../../comun/preambulo}\n\\graphicspath{{../img/}{../../comun/}}\n')
    escribir(SALIDA, 'comun/contacto.tex', CONTACTO)
    escribir(SALIDA, 'comun/pasante_antes_con.tex', pasante_antes(True))
    escribir(SALIDA, 'comun/pasante_antes_sin.tex', pasante_antes(False))
    escribir(SALIDA, 'comun/pasante_dejar.tex', pasante_dejar())
    titulo, para = ACTORES['pasante']
    for op, m in CAT.items():
        escribir(SALIDA, f'manuales/pasante/{op}.tex', documento(titulo, para, m['nombre'], pasante(op) + '\\input{comun/contacto}\n'))
    for f in (asesor, coasesor, comision_protocolos, coordinador_carrera, sinodal, responsable_titulacion, subdirector, servicios_escolares):
        titulo, para = ACTORES[f.__name__]
        escribir(SALIDA, f'manuales/{f.__name__}/consolidado.tex', documento(titulo, para, 'Manual general', f() + '\\input{comun/contacto}\n'))


if __name__ == '__main__':
    generar()
    if FALTAN:
        raise SystemExit('Faltan capturas (corre recorrido.py):\n  ' + '\n  '.join(sorted(FALTAN)))
    print('Generado en', SALIDA, '·', len(glob.glob(os.path.join(SALIDA, 'manuales', '*', '*.tex'))), 'manuales ·', len(USADAS), 'de', len(M), 'capturas usadas')
    if set(M) - USADAS:
        print('Sin usar:', ', '.join(sorted(set(M) - USADAS)))

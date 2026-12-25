"""Genera las fuentes LaTeX de los manuales de Posgrado (evaluación de grado) en docs/manuales/posgrado/latex.

Son nueve: uno general por papel (director, sinodal, coordinacion, apoyo_grado, supervision) y, solo para quien se gradúa, uno por
modalidad. Mismo preámbulo que los de licenciatura (docs/manuales/comun/preambulo.tex):
  manuales/<actor>/consolidado.tex     el general de cada papel, completo por sí solo
  manuales/egresado/<modalidad>.tex    el del egresado
  comun/                               piezas que comparten los del egresado, y el contacto

Entradas: catalogo.json (lo exporta exportar_catalogo.php) y las capturas de recorrido.py (docs/manuales/posgrado/img).
Uso: python tools/manual_posgrado/generar_latex.py        (regenera todo; los textos se corrigen en este archivo)
Se detiene si falta una captura que un manual pide.
"""
import glob
import json
import os
import shutil
import sys

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(os.path.dirname(AQUI), 'manual_titulacion'))
from latex_comun import captura, capturas_movil, de, documento, escribir, lista, manifiesto, que_vas_a_hacer, recuadro, t  # noqa: E402

RAIZ = os.path.dirname(os.path.dirname(AQUI))
SALIDA = os.path.join(RAIZ, 'docs', 'manuales', 'posgrado', 'latex')
IMG = os.path.join(RAIZ, 'docs', 'manuales', 'posgrado', 'img')
CAT = json.load(open(os.path.join(AQUI, 'catalogo.json'), encoding='utf-8'))
MODS = CAT['modalidades']
M = manifiesto(IMG)
USADAS = set()

ACTORES = {
    'egresado': ('Manual del egresado', 'Egresado(a) de maestría, doctorado o especialidad'),
    'director': ('Manual del director de tesis', 'Director(a), codirector(a) y tutor(a) de tesis, con o sin cuenta'),
    'sinodal': ('Manual del sinodal', 'Integrantes del sínodo, con o sin cuenta, internos o externos'),
    'coordinacion': ('Manual de la Coordinación de Estudios Avanzados', 'Titular de la Coordinación de Estudios Avanzados'),
    'apoyo_grado': ('Manual de la Auxiliar de Estudios Avanzados', 'Auxiliar de Estudios Avanzados (valida, coteja, programa y emite)'),
    'supervision': ('Manual de supervisión', 'Administración de la plataforma y Subdirección Académica'),
}
MIN, SUG = CAT['dias_minimos'], CAT['dias_sugeridos']

CONTACTO = ('\\section{Contacto}\nAuxiliar de Estudios Avanzados, Coordinación de Estudios Avanzados de la Facultad de Ingeniería. '
            'El correo y el teléfono vigentes aparecen en cada trámite y al pie de los correos de Traza FI.\n')

FIRMA_ELECTRONICA = 'La \\emph{firma electrónica} aparece deshabilitada: la Facultad aún no la autoriza. Mientras tanto, todo se firma con garabato.'


def cap(actor, *temas, mod='tesis'):
    """Las capturas de esos temas, en ese orden. Falla si falta alguna: un manual no sale con huecos."""
    s = ''
    for tema in temas:
        c = [(n, v) for n, v in de(M, f'{mod}_{actor}_') if v.get('tarea') == tema]
        if not c:
            raise SystemExit(f'Falta la captura «{tema}» de {actor} ({mod}): corre recorrido.py')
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


def como_firmar(actor, tema, sesion=True, boton='Firmar'):
    """La pantalla de firma, igual para todos: recuadro en el documento y garabato."""
    pasos = ['Lee el documento completo; está en la misma página.',
             'Revisa el recuadro \\textbf{Tu firma}. Traza FI ya sugiere uno en tu línea: arrástralo para moverlo, cambia su tamaño desde la esquina o arrastra uno nuevo en otro lugar.',
             'Dibuja tu garabato en el lienzo, con el mouse o con el dedo. \\boton{Borrar} te deja repetirlo.',
             f'Marca \\boton{{He leído el documento}} y pulsa \\boton{{{boton}}}. Se registran la fecha, la hora y la huella del documento, y tu firma queda estampada en el recuadro.']
    otras = ''
    if sesion:
        otras = ('\\subsection*{Otras dos maneras de poner tu garabato}\n' + lista([
            '\\textbf{Desde tu celular.} Pulsa \\boton{Firmar desde mi celular (QR)}, escanea el código y firma con el dedo en el teléfono: el trazo aparece solo en la computadora. El código dura 10 minutos y sirve una sola vez.',
            '\\textbf{Con el que ya guardaste.} En \\emph{Mi perfil} → \\emph{Mi garabato de firma} lo dibujas una vez (ahí o desde tu celular) y lo guardas; también puedes hacerlo bajo el lienzo con \\boton{Guardar este garabato para próximas firmas}. Desde entonces se carga solo en cada documento. Se guarda cifrado y solo tú lo ves.'])
            + 'Estas dos opciones piden haber iniciado sesión; desde el enlace del correo, sin cuenta, dibujas tu garabato en la página. Si abres el enlace en el teléfono, firmas ahí mismo con el dedo.\n\n')
    return sub('Cómo se firma un documento', lista(pasos, enum=True) + cap(actor, tema + '_recuadro', tema) + otras + FIRMA_ELECTRONICA + '\n')


def modalidades_general():
    """Lo que cambia por modalidad, para quien participa en el trámite de otra persona."""
    filas = [f"\\textbf{{{t(d['nombre'])}}}: en los oficios el trabajo se nombra «{t(d['trabajo'])}»." for d in MODS.values()]
    return ('\\section{Lo que cambia según la modalidad}\nEl recorrido, las firmas y los plazos son los mismos en todas. Cambia cómo se nombra el trabajo en los oficios '
            'y la casilla que se marca en el formato de integración de expediente:\n' + lista(filas)
            + 'En \\emph{tesis por artículo}, el examen previo pide además la primera hoja del artículo, donde aparece la línea de autores. En \\textbf{doctorado}, sin importar la modalidad, '
              'se agregan el certificado y la cédula de maestría y la evidencia de artículo aceptado o capítulo de libro.\n')


# ------------------------------------------------------------------------------------------------ egresado

def requisitos_tex():
    por = {}
    for k, r in CAT['requisitos'].items():
        extra = {'doctorado': ' (solo doctorado)', 'art53': ' (si pasaron más de 6 meses)', 'art53_suficiencia': ' (si pasaron más de 24 meses)'}.get(r['aplica'], '')
        modo = {'fisico': ': se entregan en persona', 'firma': ': se firma en línea', 'generado': ': lo llena la plataforma'}.get(r['tipo'], '')
        por.setdefault(r['grupo'], []).append(t(r['nombre'] + extra + modo) + (' \\textcolor{uaemex}{\\textbf{(cotejo)}}' if r.get('cotejo') else ''))
    s = '\\needspace{8\\baselineskip}\\subsubsection*{Tus requisitos}\n\\begin{multicols}{2}\\small\n'
    for g, nombre in CAT['grupos'].items():
        if por.get(g):
            s += f'\\textbf{{{t(nombre)}}}\n' + lista(por[g])
    return s + '\\end{multicols}\nLos marcados con \\textcolor{uaemex}{\\textbf{(cotejo)}} son los originales que se comparan con tu PDF. Tu tesis y tu resumen se entregan solo en PDF.\n'


def egresado_antes():
    return antes(
        ['Entra a Traza FI con tu correo institucional de alumno.',
         'En el menú abre \\emph{Mi trámite de grado}. Cuando ya comenzaste, el grupo \\emph{Obtención de grado} tiene también \\emph{Estado de mi trámite de grado}, que resume en qué vas.'],
        ['El examen previo es obligatorio: mientras no quede registrado no puedes solicitar el examen definitivo.',
         f'Entre la entrega total de los requisitos y la fecha de cada examen debe haber al menos {MIN} días hábiles; se sugieren {SUG}.',
         'Si pasaron más de 6 meses desde el registro de tu última calificación, el Art. 53 del Reglamento de Estudios Avanzados pide la autorización de la Comisión Académica del Programa; después de 24 meses, además, el examen de suficiencia académica; pasados 48 meses ya no hay plazo.',
         'Los pagos solo valen para presentar el examen en el mismo año en que se expiden y se pagan.',
         'El libro que pide la Biblioteca puedes donarlo con anticipación: el registro no caduca.',
         'Solo puede haber un trámite activo.'],
        ['\\textbf{Te devolvieron un documento.} Tu siguiente paso te lleva a él: lee la observación, elige el PDF corregido, pulsa \\boton{Reemplazar} y vuelve a pulsar \\boton{Enviar a validación}.',
         '\\textbf{Tu director o un sinodal no encuentra el correo.} En la lista de firmas puedes reenviar su enlace o corregir su correo: le llega un enlace nuevo.',
         '\\textbf{Una firma electrónica UAEMéx no alcanza.} Pide a esa persona que la renueve en fise.uaemex.mx y actualice la fecha desde su mismo enlace.',
         '\\textbf{Cambiaste un nombre o la fecha después de enviar.} Los documentos se generan otra vez y todos vuelven a firmar; por eso revisa bien antes de enviar.',
         '\\textbf{Tu examen se aplazó.} El segundo momento se reabre: propones una nueva fecha y tu director y tu sínodo vuelven a firmar.'])


def egresado_modalidad(mod):
    d = MODS[mod]
    s = f"\\section{{La modalidad: {t(d['nombre'])}}}\n{t(d['descripcion'])}\n\n"
    if mod == 'articulos':
        s += ('En esta modalidad, el examen previo pide además la primera hoja del artículo a publicar, donde aparece la línea de autores. Si eres de \\textbf{doctorado}, se agregan la evidencia de artículo aceptado '
              'o capítulo de libro y el certificado y la cédula de maestría. Al proponer tu examen previo, en \\emph{Modelo de tesis} elige \\emph{Tesis por artículo}.\n\n')
    s += sub('Conoce la modalidad y comienza',
             'En \\emph{Mi trámite de grado} está la lista de modalidades; cada una abre su página, con este manual y un resumen de los momentos, sin iniciar nada. '
             'Para comenzar, acepta el aviso de privacidad y pulsa \\boton{Comenzar mi trámite de grado}. La modalidad la eliges después, con tus datos.\n'
             + cap('egresado', 'entrada', 'informativa', 'comenzar', mod=mod))
    s += sub('Captura tus datos',
             'Es lo primero que haces. Escribe tu nombre como irá en tu grado, con acentos, y elige tu programa de la lista; el nivel (maestría o doctorado) sale de tu elección y el plan de estudios, del SICDE. '
             'Anota el título igual que en tu constancia de registro de protocolo, la modalidad y la fecha en que se registró tu última calificación.\n'
             + cap('egresado', 'datos_programa', 'datos', mod=mod))
    if mod == 'articulos':
        s += cap('egresado', 'req_articulo_aceptado', mod=mod)
    return s


def egresado_proceso():
    e = lambda *x: cap('egresado', *x)  # noqa: E731
    s = ('\\section{Tu trámite, momento por momento}\nPrimero el examen previo y después los cuatro momentos del examen definitivo. Arriba de tu trámite está siempre \\emph{Tu siguiente paso}, uno solo, con el botón que te lleva a él. '
         'El recorrido es igual en todas las modalidades; las pantallas de esta sección son de la modalidad \\emph{Tesis}.\n' + e('siguiente_datos'))
    s += sub('Tu comité de tesis',
             'Normalmente la Coordinación ya registró a tu director y, si tienes, a tu codirector y a tu tutor: aparecen solos y fijos en tus datos. Si algo no es correcto, pídeselo a la Coordinación. '
             'Si aún no aparecen, escribe el nombre y el correo de tu director; el codirector y el tutor son opcionales.\n' + e('comite_registrado'))
    s += como_firmar('egresado', 'firmar_datos')
    s += sub('Examen previo: sube sus requisitos',
             'Son la constancia de registro de protocolo ante la Secretaría de Ciencias, la constancia de análisis de autenticidad, el folio del Sistema de Seguimiento de Egresados y, si tu tesis es por artículo, la primera hoja del artículo. '
             'Si la Coordinación ya subió tu protocolo registrado, no se te pide.\n\n'
             'Sube cada PDF en el orden que quieras. Subirlo no es enviarlo: queda como \\emph{Por enviar} hasta que pulses \\boton{Enviar a validación}. En \\emph{Documentos que te faltan} ves lo que falta subir, lo que falta enviar y lo que se entrega en persona.\n'
             + e('subir', 'enviar_previo'))
    s += sub('Examen previo: propón sínodo y fecha',
             'Con los requisitos del previo validados propones fecha, hora, modelo de tesis, modalidad (presencial o en línea) y a los siete integrantes: cinco propietarios y dos suplentes. '
             'Elige primero el \\emph{tipo} de cada integrante: con \\emph{Director de tesis} o \\emph{Miembro del NAB del programa}, su nombre y su correo se llenan solos.\n'
             + recuadro('tencuenta', ['Entre los propietarios puede haber a lo más un externo al NAB (Núcleo Académico Básico) y entre los suplentes, uno.',
                                      'En la Maestría y el Doctorado en Ciencias de la Ingeniería, el Doctorado en Ciencia, Tecnología Biomédica y Control y la Maestría en Inteligencia Artificial Aplicada solo puede estar entre los propietarios tu director o tu codirector, no los dos. En los demás programas pueden estar ambos. El formulario te lo indica para tu programa.',
                                      'Tu director o tu codirector también pueden capturar esta propuesta desde su cuenta.'])
             + e('previo_sinodo', 'previo_fecha')
             + 'Al enviar, tu director recibe la solicitud y cada integrante su visto bueno, con un enlace personal. Si alguien se tarda, mándale un recordatorio desde \\emph{Quién falta y recordatorios}: uno cada 12 horas por persona.\n' + e('recordatorios'))
    s += sub('Examen previo: preséntalo',
             'La Auxiliar de Estudios Avanzados programa el examen, la Coordinación firma las invitaciones y cada sinodal acusa de recibido al menos 2 días antes. Si es en línea, tu director graba la sesión y, a más tardar 3 días hábiles después, '
             'se sube en PDF el reporte final de observaciones firmado por el sínodo y él entrega la USB con la grabación en Estudios Avanzados.\n\n'
             'Cuando la Auxiliar registra tu previo se abre el examen definitivo. Si lo presentaste antes de usar Traza FI, sube sus requisitos y pídele que lo registre: solo ella puede hacerlo.\n')
    s += sub('Momento 1. Reúne tus requisitos',
             'Atiende las observaciones del previo y entonces:\n' + lista([
                 'Pide el voto aprobatorio. Lo firman en línea tu director y, si tienes, tu codirector y tu tutor.',
                 'Firma tu formato de datos con tu garabato.',
                 'Sube en PDF los demás requisitos, incluidos tu tesis final y tu resumen de no más de cinco cuartillas, y pulsa \\boton{Enviar a validación}. Puedes enviar por partes.',
                 'Lleva a Estudios Avanzados tus originales y tus fotografías.'], enum=True)
             + requisitos_tex() + e('siguiente_voto', 'voto', 'enviar', 'devuelto', 'corregir'))
    s += sub('El cotejo de tus originales',
             'La Auxiliar compara el original de tus certificados, tus cédulas y tus pagos con el PDF que enviaste y te los devuelve en el momento. No se sellan ni necesitas copias. '
             'Puedes llevarlos en cualquier momento del trámite después de enviar los PDF, y también puede llevarlos un amigo o un familiar.\n\n'
             'El cotejo es obligatorio para proponer tu sínodo y programar el examen definitivo: cuando todo está validado y cotejado, la Coordinación firma el oficio de cotejo y se abre el segundo momento. El acta de nacimiento no se coteja, porque se valida con su código QR.\n')
    s += sub('Momento 2. Propón sínodo y fecha',
             'El sínodo aparece con quienes integraron tu examen previo; puedes cambiarlo con las mismas reglas. Eliges fecha, hora, modalidad y modelo, y pulsas \\boton{Guardar y enviar a firma}. '
             'Tu director firma la solicitud de evaluación de grado y cada integrante su visto bueno.\n' + e('siguiente_sinodo', 'sinodo', 'fecha', 'esperando')
             + 'La firma electrónica UAEMéx de cada integrante (la que usan en el SICDE) debe seguir vigente un mes después del examen. Si alguna no alcanza, la plataforma te lo avisa y le pide renovarla.\n' + e('vigencia_aviso'))
    s += sub('Momento 3. Invitaciones al sínodo',
             'Antes de programar, la Auxiliar llena el formato de revisión para autorización de evaluación de grado y la Coordinación lo firma; tú no haces nada. Después se emiten las invitaciones y cada integrante acusa de recibido en línea. '
             'Entrega tu trabajo final a cada uno.\n' + e('acuses'))
    s += sub('Momento 4. Examen definitivo y cierre',
             'Presentas tu examen. Aprobado, tienes 48 horas para registrar tu grado en el SICDE y escribir aquí el folio de seguimiento. La Auxiliar emite las constancias e integra tu expediente; tus oficios y constancias quedan en tu trámite para descargarlos.\n' + e('sicde', 'concluido'))
    mov = [(n, v) for n, v in de(M, 'tesis_egresado_') if v.get('movil')]
    USADAS.update(n for n, _ in mov)
    s += '\\section{Desde el celular}\nEl trámite funciona igual en el teléfono: tu siguiente paso arriba y los momentos plegados.\n' + capturas_movil(mov)
    c = de(M, 'comun_egresado_')
    USADAS.update(n for n, _ in c)
    s += ('\\section{Cambiar de modalidad: borrar, dejar en pausa y retomar}\nAl final de tu trámite está \\emph{¿Elegiste otra modalidad o quieres dejar este trámite?}. '
          'Si nadie más ha intervenido, el trámite \\textbf{se borra}. Si ya intervino alguien (tu director firmó, la Auxiliar validó un documento), \\textbf{queda en pausa} en \\emph{Abandonadas}, conserva todo y lo retomas con \\boton{Retomar}. '
          'Antes de cualquier cambio la pantalla te explica qué pasará y te pide confirmarlo.\n' + ''.join(captura(n, v) for n, v in c))
    return s


# ------------------------------------------------------------------------------------------------ los demás papeles

def director():
    c = lambda *x: cap('director', *x)  # noqa: E731
    return (que_vas_a_hacer('Firmas en línea la solicitud de evaluación previa, el voto aprobatorio y la solicitud de evaluación de grado de tu egresado, y ves en qué va su trámite. Todo te llega por correo con un enlace personal: '
                            'puedes firmar sin tener cuenta y sin imprimir nada. Si eres \\textbf{codirector} o \\textbf{tutor}, te corresponde firmar el voto aprobatorio.')
            + antes(['Abre el enlace del correo de Traza FI (por ejemplo, «Voto aprobatorio» y el nombre del egresado). No necesitas cuenta.',
                     'Con cuenta, tus firmas también están en \\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar}, y tus egresados en \\emph{Mis asesorados}.'],
                    ['El enlace es personal: no lo compartas. El correo indica hasta cuándo sirve.',
                     'Si además integras el sínodo, recibes también el visto bueno y la invitación, y los firmas por separado.',
                     f'Las fechas de los dos exámenes deben quedar al menos a {MIN} días hábiles de la entrega total de requisitos; se sugieren {SUG}.',
                     'Verifica con tu egresado que las firmas electrónicas UAEMéx del sínodo sigan vigentes un mes después del examen.'],
                    ['\\textbf{El enlace venció.} Pide al egresado que te lo reenvíe desde su trámite.',
                     '\\textbf{Un dato está mal.} No firmes: avisa al egresado. Al corregirlo se genera otro documento y recibes un enlace nuevo.',
                     '\\textbf{El trámite está en pausa.} El enlace lo indica y no permite firmar hasta que el egresado lo retome.'])
            + '\\section{Tus firmas}\n'
            + sub('Abre el documento', 'El enlace te muestra de quién es el trámite, qué vas a firmar y el PDF completo.\n' + c('enlace')
                  + 'Si tienes cuenta con ese mismo correo, encuentras lo pendiente y lo ya firmado en \\emph{Firmas pedidas a tu correo}.\n' + c('mis_firmas'))
            + como_firmar('director', 'solicitud_previo') + c('solicitud_previo_hecho')
            + '\\section{El trámite de tu egresado}\n'
            + sub('Examen previo', 'Tu egresado, o tú desde \\emph{Mis asesorados}, propone fecha, hora y los siete integrantes del sínodo. Al enviarlo recibes el oficio de solicitud de evaluación previa para firmarlo; el sínodo da su visto bueno y la Auxiliar de Estudios Avanzados programa el examen.\n\n'
                  'Si el examen es en línea, tú programas la reunión y la grabas. A más tardar 3 días hábiles después se entrega el reporte final de observaciones firmado por el sínodo: el PDF se sube al trámite y la USB con la grabación se lleva a Estudios Avanzados.\n')
            + sub('Momento 1: voto aprobatorio', 'Cuando el egresado atendió las observaciones del previo, pide el voto. Lo firman el director y, si los hay, el codirector y el tutor; cada quien recibe su enlace y el voto queda completo cuando firman todos.\n' + c('voto'))
            + sub('Momento 2: solicitud de evaluación de grado', 'Con el cotejo hecho, el egresado propone el sínodo y la fecha del examen definitivo y recibes la solicitud para firmarla. Lee la fecha, la hora y los nombres antes de firmar.\n' + c('solicitud')
                  + recuadro('tencuenta', ['En la Maestría y el Doctorado en Ciencias de la Ingeniería, el Doctorado en Ciencia, Tecnología Biomédica y Control y la Maestría en Inteligencia Artificial Aplicada solo puede estar entre los propietarios el director o el codirector, no los dos.',
                                           'Un cambio de nombres o de fecha después de enviar genera documentos nuevos y todos vuelven a firmar.']))
            + sub('Momentos 3 y 4: examen y cierre', 'Recibes la notificación de la fecha del examen y, al cierre, la Coordinación firma tu constancia de dirección. Después del examen, sube la tesis al Repositorio Institucional en los tres días siguientes.\n')
            + '\\section{Mis asesorados}\nCon cuenta, el director y el codirector ven a cada uno de sus egresados: en qué momento va, qué falta y a quién le toca. Aparecen por el correo que quedó registrado en el trámite.\n' + c('asesorados')
            + 'Al abrir un expediente puedes capturar sus datos, subir sus PDF y proponer el examen previo. Pedir el voto, firmar su formato de datos y proponer el sínodo del examen definitivo le corresponden al egresado.\n' + c('expediente')
            + modalidades_general())


def sinodal():
    c = lambda *x: cap('sinodal', *x)  # noqa: E731
    return (que_vas_a_hacer('Das tu visto bueno a la fecha de cada examen contestando tres preguntas, y después acusas de recibido tu oficio de invitación. Lo haces dos veces: para el examen previo y para el definitivo. '
                            'Todo te llega por correo con un enlace personal; si no tienes cuenta en Traza FI, no la necesitas.')
            + antes(['Abre el enlace del correo de Traza FI: primero el del visto bueno y, días después, el de la invitación.',
                     'Con cuenta, también están en \\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar}.'],
                    ['Para el examen definitivo, la vigencia de tu firma electrónica UAEMéx (la que usas en el SICDE) debe cubrir al menos un mes después del examen. La consultas y la renuevas en fise.uaemex.mx, con 5 días naturales de anticipación.',
                     'Esa firma electrónica no es la que usas aquí: en Traza FI firmas con garabato.',
                     'Si eres externo a la UAEMéx, la Auxiliar de Estudios Avanzados confirma tu alta en Servicios Escolares antes de programar.'],
                    ['\\textbf{Contestaste «No» a una pregunta.} La Auxiliar revisa la propuesta con el egresado; el examen no se programa así.',
                     '\\textbf{El enlace venció.} Pide al egresado que te lo reenvíe desde su trámite.',
                     '\\textbf{Cambió la fecha o un integrante.} Tu firma anterior ya no cuenta: recibes un enlace nuevo.'])
            + '\\section{Dar tu visto bueno}\n'
            + sub('Abre el enlace', 'Ves al egresado, el título, la fecha propuesta y el documento completo.\n' + c('enlace'))
            + sub('Contesta y escribe tus fechas', lista(['Contesta las tres preguntas sobre la tesis: si está concluida, si te la entregaron y si puedes revisarla en el periodo indicado.',
                                                       'En el examen definitivo, escribe hasta cuándo está vigente tu firma electrónica UAEMéx.',
                                                       'Si trabajas en la UAEMéx, escribe la fecha en que ingresaste: con ella se asignan la presidencia del sínodo (mayor antigüedad) y la secretaría (menor antigüedad), según el Art. 65 del Reglamento de Estudios Avanzados. A los externos no se les pide.'], enum=True)
                  + c('visto_bueno_preguntas'))
            + como_firmar('sinodal', 'visto_bueno') + c('qr')
            + sub('Si tu firma electrónica UAEMéx no alcanza', 'Tu visto bueno queda registrado, pero la página te avisa. Renueva tu firma y escribe la nueva fecha en el mismo enlace; no vuelves a firmar.\n' + c('vigencia_no_alcanza'))
            + '\\section{Acusar de recibido tu invitación}\nCuando la Coordinación firma las invitaciones, recibes la tuya por correo. Ábrela, revisa fecha, hora y lugar, y acusa de recibido al menos 2 días antes del examen.\n' + c('invitacion', 'acuse', 'acuse_hecho')
            + '\\section{Si tienes cuenta en Traza FI}\n'
            + sub('Tus firmas', 'Lo pendiente y lo ya firmado está en un solo lugar.\n' + c('mis_firmas'))
            + sub('Tu garabato guardado', 'En \\emph{Mi perfil} → \\emph{Mi garabato de firma} lo dibujas una vez, ahí o desde tu celular, y se carga solo cada vez que firmas.\n' + c('garabato_guardado'))
            + sub('La vigencia de tu firma electrónica UAEMéx', 'Captúrala en \\emph{Mi perfil}. Si alcanza para el examen, en el visto bueno aparece fija y no la vuelves a escribir.\n' + c('perfil', 'vigencia_fija')
                  + 'Cuando le falta un mes o menos, tu perfil te avisa para que la renueves.\n' + c('perfil_vence'))
            + '\\section{Después del examen}\nFirma el acta en el SICDE, con tu firma electrónica UAEMéx, dentro de las 24 horas siguientes al examen definitivo. La Auxiliar de Estudios Avanzados emite tu constancia de revisor y la firma la Coordinación.\n'
            + modalidades_general())


def coordinacion():
    c = lambda *x: cap('coordinacion', *x)  # noqa: E731
    return (que_vas_a_hacer('Registras el comité de tesis y el protocolo de cada egresado, y firmas en línea los oficios y constancias que emite la Auxiliar de Estudios Avanzados. Cada documento se abre, se lee y se firma por separado.')
            + antes(['Tus firmas: \\emph{Trámites} → \\emph{Firmas de documentos} → \\emph{Por firmar}; ahí se abre \\emph{Por firmar como Coordinación de Estudios Avanzados}.',
                     'Los comités: \\emph{Obtención de grado} → \\emph{Posgrado: comités y protocolos}.',
                     'Los expedientes: \\emph{Obtención de grado} → \\emph{Validar trámites de grado}.'],
                    ['Firma la cuenta que está como titular de la Coordinación o la del correo indicado en \\emph{Configuración}.',
                     'Si integras el sínodo o diriges la tesis, los oficios dirigidos a ti los firma la Dirección de la Facultad.',
                     'Al firmar las invitaciones, cada integrante del sínodo recibe la suya por correo.'],
                    ['\\textbf{Un oficio tiene un error.} No lo firmes: pide a la Auxiliar que lo emita de nuevo.',
                     '\\textbf{Te equivocaste en un comité.} Ábrelo con \\boton{Editar} en la lista de egresados registrados.'])
            + '\\section{Comités y protocolos}\nRegistra a cada egresado con su programa, su número de cuenta y su comité: director, codirector y tutor, si los hay. Escribe parte del nombre o del correo y elige a la persona de la lista.\n' + c('comite')
            + 'Sube también el protocolo registrado ante la Secretaría de Ciencias. Con eso, el comité le aparece fijo al egresado y el protocolo ya no se le pide.\n' + c('protocolo')
            + '\\section{Firmar}\n'
            + sub('Tu lista de pendientes', 'Cada renglón dice qué documento es, de quién y desde cuándo espera. Con \\boton{Ver PDF} lo lees y con \\boton{Firmar} abres la pantalla de firma. Al terminar regresas a la lista para seguir con el siguiente.\n' + c('pendientes_previo'))
            + como_firmar('coordinacion', 'firma') + c('garabato_guardado')
            + '\\section{Qué firmas en cada momento}\n'
            + sub('Examen previo', 'Los oficios de invitación y el acuse de entrega. El examen ya tiene fecha y el visto bueno de todo el sínodo.\n')
            + sub('Momento 1: no adeudo y cotejo', 'La constancia de no adeudo de mobiliario y equipo, y el oficio de cotejo dirigido al director de tesis. Con el cotejo firmado, el egresado puede enviar su propuesta de sínodo.\n' + c('pendientes_cotejo'))
            + sub('Momento 2: formato de revisión', 'El formato de revisión para autorización de evaluación de grado (26), que la Auxiliar llena al revisar el SICDE y los documentos. Sin tu firma no se puede programar el examen definitivo.\n' + c('pendientes_revision'))
            + sub('Momento 3: invitaciones', 'Las invitaciones al sínodo, el acuse y la notificación al director de tesis.\n' + c('pendientes_invitaciones'))
            + sub('Momento 4: constancias e integración', 'Las constancias de revisores y de dirección, y el formato de integración de expediente.\n' + c('pendientes_cierre'))
            + sub('Lo que ya firmaste', 'Al final de la misma página está \\emph{Firmados recientemente por la Coordinación}.\n' + c('firmadas'))
            + modalidades_general())


def apoyo_grado():
    c = lambda *x: cap('apoyo_grado', *x)  # noqa: E731
    return (que_vas_a_hacer('Validas o devuelves los requisitos en PDF, cotejas los originales, programas los dos exámenes, llenas el formato de revisión, emites los oficios y constancias que firma la Coordinación, registras los resultados e integras el expediente.')
            + antes(['\\emph{Obtención de grado} → \\emph{Validar trámites de grado}. Las pestañas de la página llevan a \\emph{Seguimiento y rezagos} y a \\emph{Configuración}.'],
                    ['Un examen no se puede programar si faltan firmas, si alguien contestó «No» o si el formato de revisión está incompleto o sin firmar.',
                     f'La fecha debe quedar al menos a {MIN} días hábiles de la entrega total de requisitos; se sugieren {SUG}.',
                     'Que la firma electrónica UAEMéx de un sinodal no alcance no impide programar: queda un aviso urgente para que la renueve.',
                     'Todo lo que haces queda en la bitácora del trámite con tu nombre y la fecha.'],
                    ['\\textbf{El egresado debe corregir un dato ya firmado.} Usa \\boton{Anular firmas} y escribe la justificación: el documento se genera otra vez y se vuelve a firmar.',
                     '\\textbf{Un sinodal contestó «No».} Con \\boton{Devolver y cancelar las firmas} la propuesta regresa al egresado.',
                     '\\textbf{Un oficio salió con un error.} Corrige el dato y pulsa \\boton{Volver a emitir}.',
                     '\\textbf{Faltan acuses.} Puedes usar \\boton{Cerrar sin todos los acuses} con una justificación.'])
            + '\\section{La bandeja y el expediente}\nLa bandeja muestra los trámites por momento y lo que está por validar. Cada folio abre su expediente: a quién le toca, los momentos y cada requisito con su estado.\n' + c('bandeja', 'expediente')
            + '\\section{Examen previo}\n'
            + sub('Valida sus requisitos', 'Abre cada PDF y pulsa \\boton{Formato correcto y legible}. Si algo está mal, escribe la observación y pulsa \\boton{Devolver}. El protocolo que subió la Coordinación ya aparece validado.\n' + c('validar_previo'))
            + sub('Programa el examen', 'Con los requisitos validados, la solicitud firmada y el visto bueno de los siete integrantes, confirma fecha, hora y lugar. Las invitaciones y el acuse se emiten solos y quedan en firma de la Coordinación.\n' + c('programar_previo'))
            + sub('Registra el resultado', 'Después del examen, revisa el Libro de Exámenes Previos y regístralo. Si fue en línea, espera el reporte final de observaciones, que se entrega en 3 días hábiles, y recibe la USB con la grabación.\n' + c('registrar_previo')
                  + 'Para un previo presentado antes de Traza FI usa \\emph{Registrar un previo presentado antes de Traza FI}: valida sus requisitos y anota dónde consta. Solo tú puedes hacerlo.\n')
            + '\\section{Momento 1: requisitos y cotejo}\n'
            + sub('Valida o devuelve', 'Es la misma pantalla del previo. En el acta de nacimiento confirma además que tiene código QR y que se expidió hace 6 meses o menos.\n' + c('validar', 'devolver'))
            + sub('Coteja los originales', 'El egresado, o alguien de su confianza, lleva los originales en cualquier momento después de enviar los PDF. Compáralos en pantalla, pulsa \\boton{Cotejado con el original} y devuélvelos. No se sellan ni se piden copias. Si te equivocaste, usa \\boton{Retirar cotejo}.\n' + c('cotejar'))
            + sub('Entregas en persona y no adeudo', 'Las fotografías son lo único que se entrega físicamente: márcalas con \\boton{Marcar como recibido}. La tesis y el resumen se reciben solo en PDF. Emite además la constancia de no adeudo de mobiliario y equipo.\n' + c('fisico', 'emitir_no_adeudo'))
            + sub('Emite el oficio de cotejo', 'Con todo validado y cotejado, confirma en el certificado la fecha de la última calificación (de ella dependen los plazos del Art. 53) y pulsa \\boton{Registrar cotejo y emitir oficio}. Cuando la Coordinación lo firma, el egresado puede enviar su sínodo.\n' + c('cotejo'))
            + '\\section{Momento 2: revisión y programación}\n'
            + sub('Sinodales externos', 'Si hay externos, confirma que estén dados de alta en Servicios Escolares.\n' + c('externos'))
            + sub('Formato de revisión (26)', 'Se llena y se firma en línea. Tiene cinco casillas que revisas en el SICDE y cuatro documentales; Traza FI sugiere las que ya constan en el trámite. Para programar deben estar todas marcadas y el formato firmado por la Coordinación.\n' + c('revision'))
            + sub('Programa el examen definitivo', 'Confirma fecha, hora, lugar y la fecha de ingreso a la UAEMéx de cada integrante. La plataforma asigna la presidencia a quien tiene mayor antigüedad (o al Director de la Facultad, si integra el sínodo) y la secretaría a quien tiene menor, nunca a un externo al programa.\n' + c('programar'))
            + '\\section{Momento 3: invitaciones}\nEmite las invitaciones, el acuse y la notificación al director. Cuando la Coordinación los firma, cada integrante recibe su invitación y acusa de recibido en línea. Desde aquí descargas también la relación de pago de sinodales.\n' + c('emitir_invitaciones')
            + '\\section{Momento 4: resultado y cierre}\n'
            + sub('Registra el resultado', 'Indica el resultado y quiénes integraron el jurado. \\emph{Aplazado} reabre el segundo momento para reprogramar.\n' + c('resultado'))
            + sub('Constancias y expediente', 'El egresado captura el folio del SICDE. Emite las constancias de revisores y de dirección y el formato de integración y, con todo firmado, pulsa \\boton{Marcar expediente como integrado y concluir}.\n' + c('emitir_constancias_revisores', 'expediente_cierre'))
            + '\\section{Seguimiento y rezagos}\nCuenta los días hábiles sin avance de cada trámite y dice a quién le toca: verde al día, ámbar desde 10 días y rojo desde 20. Cuando la espera es tuya o de la Coordinación, los límites son 3 y 6.\n' + c('seguimiento')
            + '\\section{Configuración}\nAquí se cambian el nombre y el cargo de quien firma los oficios, los datos de contacto, la vigencia de los enlaces y las reglas del sínodo de cada programa: cuántos externos al NAB se admiten y si pueden integrarlo el director y el codirector a la vez.\n' + c('configuracion')
            + modalidades_general())


def supervision():
    c = lambda *x: cap('supervision', *x)  # noqa: E731
    return (que_vas_a_hacer('Consultas todo el módulo de obtención de grado: la bandeja, cada expediente, los rezagos y lo que espera la firma de la Coordinación. La Subdirección Académica solo consulta; la administración de la plataforma, además, puede operar la bandeja.')
            + antes(['\\emph{Obtención de grado} → \\emph{Validar trámites de grado}. La pestaña \\emph{Seguimiento y rezagos} está en la misma página.'],
                    ['En modo de consulta no aparecen los botones para validar, emitir o firmar.', 'Cada acción queda en la bitácora del trámite, con quién la hizo y cuándo.',
                     'Ni la administración ni la Subdirección firman por la Coordinación.'],
                    ['\\textbf{Un trámite no avanza.} Búscalo en \\emph{Seguimiento y rezagos}: ahí se ve cuántos días hábiles lleva detenido y a quién le toca.'])
            + '\\section{La bandeja}\nMuestra todos los trámites por momento, lo que está por validar y quién atiende cada uno.\n' + c('bandeja_admin', 'bandeja_subdireccion')
            + '\\section{El expediente de un trámite}\nEn cada expediente están los requisitos con su estado, las firmas, los oficios y constancias emitidos y la bitácora.\n' + c('tramite')
            + '\\section{Los momentos del trámite}\n' + lista([f"\\textbf{{{t(m['titulo'])}.}} {t(TEXTO_SUPERVISION[n])}" for n, m in enumerate(CAT['momentos'])], enum=False)
            + '\\section{Seguimiento y rezagos}\nCuenta los días hábiles sin avance: verde al día, ámbar desde 10 días y rojo desde 20. Cuando la espera es de la Auxiliar de Estudios Avanzados o de la Coordinación, los límites son 3 y 6.\n' + c('seguimiento')
            + '\\section{Las firmas de la Coordinación}\nCon el botón \\boton{Firmas} de la bandeja abres la página que muestra lo que espera la firma de la Coordinación y lo que firmó recientemente.\n' + c('firmas')
            + modalidades_general())


TEXTO_SUPERVISION = [
    'El egresado envía sus requisitos y propone sínodo y fecha; el director firma la solicitud y los siete integrantes su visto bueno. La Auxiliar programa y registra el resultado. Sin él no hay examen definitivo.',
    'Voto aprobatorio, formato de datos, requisitos en PDF, cotejo de los originales y oficio de cotejo.',
    'Sínodo y fecha del examen definitivo, vistos buenos, formato de revisión firmado por la Coordinación y programación.',
    'La Coordinación firma las invitaciones y cada integrante acusa de recibido.',
    'Resultado, folio del SICDE, constancias e integración del expediente.',
]


def generar():
    for d in ('actores', 'modalidades', 'consolidados', 'manuales', 'comun'):
        shutil.rmtree(os.path.join(SALIDA, d), ignore_errors=True)
    escribir(SALIDA, 'preambulo.tex', '% Manuales de Posgrado. Generado por tools/manual_posgrado/generar_latex.py\n'
             '\\newcommand{\\nivelmanual}{Posgrado: evaluación de grado}\n\\input{../../comun/preambulo}\n\\graphicspath{{../img/}{../../comun/}}\n')
    escribir(SALIDA, 'comun/contacto.tex', CONTACTO)
    escribir(SALIDA, 'comun/egresado_antes.tex', egresado_antes())
    escribir(SALIDA, 'comun/egresado_proceso.tex', egresado_proceso())
    titulo, para = ACTORES['egresado']
    for mod, d in MODS.items():
        cuerpo = que_vas_a_hacer(f"Obtienes tu grado en la modalidad \\emph{{{t(d['nombre'])}}}. Primero presentas tu examen previo; después reúnes tus requisitos en PDF, propones a tu sínodo y la fecha del examen definitivo, y lo presentas. "
                                 'Tu director, tu sínodo y la Coordinación firman en línea: no imprimes ni recabas firmas.')
        cuerpo += '\\input{comun/egresado_antes}\n' + egresado_modalidad(mod) + '\\input{comun/egresado_proceso}\n\\input{comun/contacto}\n'
        escribir(SALIDA, f'manuales/egresado/{mod}.tex', documento(titulo, para, d['nombre'], cuerpo))
    for a, f in (('director', director), ('sinodal', sinodal), ('coordinacion', coordinacion), ('apoyo_grado', apoyo_grado), ('supervision', supervision)):
        titulo, para = ACTORES[a]
        escribir(SALIDA, f'manuales/{a}/consolidado.tex', documento(titulo, para, 'Manual general', f() + '\\input{comun/contacto}\n'))


if __name__ == '__main__':
    generar()
    print('Generado en', SALIDA, '·', len(glob.glob(os.path.join(SALIDA, 'manuales', '*', '*.tex'))), 'manuales ·', len(USADAS), 'de', len(M), 'capturas usadas')
    if set(M) - USADAS:
        print('Sin usar:', ', '.join(sorted(set(M) - USADAS)))

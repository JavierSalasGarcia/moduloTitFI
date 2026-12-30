#!/usr/bin/env python3
"""Genera los manuales en PDF de TRAZAFI (docs/MANUAL.md) a partir de las mismas fuentes que la página /manual.

    python tools/manual_sitio/generar.py                 todos los PDF → docs/manuales/sitio/pdf/
    python tools/manual_sitio/generar.py alumno mcp      solo esos
    python tools/manual_sitio/generar.py --catalogo      antes, vuelve a exportar el menú por rol desde el servidor
    python tools/manual_sitio/generar.py --verificar     solo revisa que el contenido esté al día (no genera)
    python tools/manual_sitio/generar.py --publicar      además sube los PDF a storage/manuales/sitio/ (subir.py storage)

Fuentes: tools/manual_sitio/catalogo.json (menú por rol, exportado de los manifiestos), app/Modules/Manual/datos/guias.json
(guías, de los guiones de los tutoriales), app/Modules/Manual/contenido/*.md (temas) y contenido/funciones/*.md (notas),
y las capturas de public/assets/manual/. Requiere pandoc y xelatex. Fuente: DM Sans (la del sitio).
"""
import json
import os
import re
import subprocess
import sys
import time

RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
AQUI = os.path.dirname(os.path.abspath(__file__))
MODULO = os.path.join(RAIZ, 'app', 'Modules', 'Manual')
CAPTURAS = os.path.join(RAIZ, 'public', 'assets', 'manual')
ICONO_YT = os.path.join(AQUI, 'diseno', 'youtube.png').replace('\\', '/')
ICONO_PC = os.path.join(AQUI, 'diseno', 'computadora.png').replace('\\', '/')
ICONO_CEL = os.path.join(AQUI, 'diseno', 'celular.png').replace('\\', '/')
SALIDA = os.path.join(RAIZ, 'docs', 'manuales', 'sitio', 'pdf')
FUENTES = os.path.join(RAIZ, 'lib', 'fpdf', 'font', 'unifont')
ROLES = {'alumno': 'Alumnado', 'profesor': 'Profesorado', 'coordinador': 'Coordinaciones', 'operativo': 'Personal operativo',
         'titular': 'Titulares de área', 'bibliotecario': 'Biblioteca', 'admin': 'Administración de la plataforma'}
RESUMEN_ROL = 'Dónde está cada función, para qué sirve y cómo se usa.'
# PDF por actor de trámite → rol cuyo menú se usa para ubicar las funciones que menciona.
ACTORES = {'egresado': 'alumno', 'sinodal-externo': 'profesor', 'jefatura-titulacion': 'titular', 'subdireccion': 'titular', 'mcp': 'admin'}


# Funciones que dependen de un cargo: en estos PDF solo salen las que ese público sí llega a usar…
CON_CARGO = {
    'alumno': ['herramientas/mis-asistencias', 'titulacion/licenciatura', 'titulacion/libros', 'posgrado', 'posgrado/estado'],
    'profesor': ['acreditaciones', 'acreditaciones/seaes', 'acreditaciones/catalogo', 'acreditaciones/marcos', 'acreditaciones/mis', 'acreditaciones/tablero',
                 'plan-horario', 'metas', 'herramientas/asistencias', 'posgrado/asesorados', 'posgrado/comites', 'titulacion/pendientes'],
    'coordinador': ['acreditaciones', 'acreditaciones/seaes', 'acreditaciones/catalogo', 'acreditaciones/marcos', 'acreditaciones/mis', 'acreditaciones/tablero',
                    'consejos', 'plan-horario', 'metas', 'metas/tablero', 'formularios', 'herramientas/asistencias', 'posgrado/asesorados', 'posgrado/comites',
                    'titulacion/pendientes', 'titulacion/protocolos', 'reinscripciones/revision', 'padron/validar'],
    'bibliotecario': ['titulacion/libros'],
}
# … y en los de personal operativo y titulares salen todas menos estas (trámites propios de alumnos y funciones de una sola oficina,
# que están en el PDF de esa oficina, en el de la administración y en el manual en línea de quien las tiene).
SIN_CARGO = ['herramientas/mis-asistencias', 'titulacion/licenciatura', 'posgrado', 'herramientas/pagos-examenes', 'herramientas/mis-pagos-examenes', 'herramientas/voz-tutoriales', 'clases/administracion', 'registros',
             'seguridad/llaves-mcp', 'seguridad/mi-llave-mcp', 'perfil/whatsapp', 'reinscripciones/configuracion', 'reinscripciones/revision']


def leer(ruta):
    t = open(ruta, encoding='utf-8').read().replace('\r\n', '\n')
    meta = {}
    m = re.match(r'^---\n(.*?)\n---\n(.*)$', t, re.S)
    if m:
        for l in m.group(1).split('\n'):
            k = re.match(r'^([a-z_]+):\s*(.*)$', l)
            if k:
                meta[k.group(1)] = k.group(2).strip()
        t = m.group(2)
    return meta, t


def temas():
    r = {}
    for f in sorted(os.listdir(os.path.join(MODULO, 'contenido'))):
        if f.endswith('.md'):
            meta, cuerpo = leer(os.path.join(MODULO, 'contenido', f))
            r[f[:-3]] = (meta, cuerpo)
    return r


def exportar_catalogo():
    php = open(os.path.join(AQUI, 'exportar_catalogo.php'), encoding='utf-8').read().split('*/', 1)[1]
    tmp = os.path.join(AQUI, '_catalogo.tmp.php')
    open(tmp, 'w', encoding='utf-8').write(php)
    try:
        salida = subprocess.run([sys.executable, os.path.join(RAIZ, 'tools', 'subir', 'subir.py'), 'php', tmp], capture_output=True, text=True, encoding='utf-8', cwd=RAIZ).stdout
    finally:
        os.remove(tmp)
    datos = json.loads(salida[salida.index('{'):])
    for menu in datos['roles'].values():
        for i in menu:
            i.pop('llaves', None)
    with open(os.path.join(AQUI, 'catalogo.json'), 'w', encoding='utf-8', newline='\n') as f:
        json.dump(datos, f, ensure_ascii=False, indent=1)
    print('Catálogo exportado: ' + ', '.join('%s %d' % (r, len(m)) for r, m in datos['roles'].items()))


class Menu:
    def __init__(self, catalogo, rol):
        self.items = catalogo['roles'].get(rol, [])
        self.grupos = catalogo['grupos']

    def camino(self, ruta):
        ruta = ruta.split('#')[0]
        for i in self.items:
            propia = i['ruta'].split('#')[0] == ruta
            if propia or ruta in (i.get('rutas_centro') or []):
                g = self.grupos.get(i['grupo'], {}).get('etiqueta', i['grupo'])
                return ('Menú → ' if g == 'Inicio' else 'Menú → ' + g + ' → ') + i['titulo'] + ('' if propia else ' (una de sus pestañas)')
        return None


def tex(t):
    return t


# Capturas altas o angostas que a 92 % ocuparían la página completa.
ANCHOS = {'clases/qr-grupo': '45%', 'clases/al-qr': '40%', 'clases/al-codigo': '60%', 'clases/al-unirse': '60%', 'clases/planeacion': '62%', 'clases/planeacion-mover': '58%',
          'clases/alumnos': '78%', 'clases/disponibilidad': '80%', 'clases/evidencias': '80%', 'clases/relacion': '60%', 'clases/planeacion-pdf': '56%', 'clases/avance-pdf': '56%'}


def convertir(md, menu, faltantes):
    """Markdown del manual → Markdown de pandoc: resuelve {{menu:…}} y las capturas; baja un nivel los títulos."""
    def cam(m):
        c = menu.camino(m.group(1))
        return '**' + c + '**' if c else 'la opción correspondiente de tu menú (aparece según tu cargo)'
    lineas = []
    for l in md.split('\n'):
        m = re.match(r'^!\[(.*?)\]\(captura:([a-z0-9_/-]+)\)\s*$', l)
        if m:
            archivo = os.path.join(CAPTURAS, m.group(2) + '.jpg')
            if os.path.isfile(archivo):
                # Las de notificaciones y justificantes, más chicas y sin flotar: cada una va justo debajo de sus pasos.
                chica = {'notificaciones': '68%', 'justificantes': '50%'}.get(m.group(2).split('/')[0])
                lineas += ['', '![%s](%s){width=%s}' % (m.group(1), archivo.replace('\\', '/'), chica or ANCHOS.get(m.group(2)) or '92%') + ('\\' if chica else ''), '']
            else:
                faltantes.append(m.group(2))
            continue
        l = re.sub(r'\{\{menu:([A-Za-z0-9_/#-]*)\}\}', cam, l)
        l = re.sub(r'\]\((?!https?://)([a-z0-9][^)\s]*)\)', lambda k: '](https://fingenieria.mx/' + k.group(1) + ')', l)
        if l.startswith('#'):
            l = '#' + l
        lineas.append(l)
    return '\n'.join(lineas)


_tokens_cache = None


def tokens_video():
    """Mapa guía => token (desde producción, vía subir.py). El enlace del PDF usa el TOKEN, no el número:
    la ruta /ayuda/video/<token> redirige al video de YouTube y no se puede adivinar. {} si no hay acceso."""
    global _tokens_cache
    if _tokens_cache is not None:
        return _tokens_cache
    _tokens_cache = {}
    try:
        r = subprocess.run([sys.executable, os.path.join(RAIZ, 'tools', 'subir', 'subir.py'),
                            'php', '-e', 'return App\\Modules\\Manual\\Videos::mapa();'],
                           capture_output=True, text=True, encoding='utf-8', cwd=RAIZ, timeout=150)
        m = re.search(r'\{.*\}', r.stdout, re.S)
        if m:
            _tokens_cache = {str(k): str(v) for k, v in json.loads(m.group(0)).items()}
    except Exception as e:  # noqa: BLE001
        print('  Aviso: no se obtuvieron los tokens de video (%s); el PDF saldrá sin el distintivo.' % str(e)[:80])
    return _tokens_cache


def guia_md(g, faltantes):
    # Enlace estable al video (indirección por TOKEN): la dirección del sitio redirige al video de YouTube. Se
    # imprime siempre como un distintivo rojo con el icono de YouTube, visible a distancia; mientras no haya video,
    # el enlace muestra «video en preparación». Van los dos formatos para que la persona escoja: horizontal
    # (computadora, ?f=h) y vertical (celular, ?f=v).
    tok = tokens_video().get(str(g['numero']))
    t = ['', '## ' + g['titulo'], '', g['resumen'], '']
    if tok:
        url = 'https://fingenieria.mx/ayuda/video/' + tok
        boton = lambda f, icono, texto: (
            '\\href{' + url + '?f=' + f + '}{\\setlength{\\fboxsep}{5pt}\\colorbox[HTML]{FF0000}{\\textcolor{white}{'
            '\\raisebox{-1.6pt}{\\includegraphics[height=10pt]{' + ICONO_YT + '}}~~'
            '\\raisebox{-1.6pt}{\\includegraphics[height=10pt]{' + icono + '}}~~\\textbf{' + texto + '}}}}')
        t += ['`' + boton('h', ICONO_PC, 'Video para computadora') + '\\hspace{8pt}' + boton('v', ICONO_CEL, 'Video para celular') + '`{=latex}', '']
    for tramo in g['tramos']:
        if tramo['titulo']:
            t += ['### ' + tramo['titulo'], '']
        for n, p in enumerate(tramo['pasos'], 1):
            archivo = os.path.join(CAPTURAS, 'pasos', p['clave'] + '.jpg')
            if os.path.isfile(archivo):
                # Texto y captura en el mismo párrafo: `\\*` impide que un salto de página los separe.
                t += ['%d. %s`\\\\*[7pt]`{=latex}![](%s){width=88%%}`\\vspace{6pt}`{=latex}' % (n, p['texto'], archivo.replace('\\', '/')), '']
            else:
                t += ['%d. %s' % (n, p['texto']), '']
                faltantes.append('pasos/' + p['clave'])
    return '\n'.join(t)


def bloques(t, roles):
    """Quita los bloques «:::roles a,b … :::» que no son para estos roles (lo mismo que hace Manual::bloques)."""
    return re.sub(r'(?ms)^:::roles[ \t]+([a-z, ]+)\n(.*?)^:::[ \t]*(?:\n|\Z)', lambda m: m.group(2) if {x.strip() for x in m.group(1).split(',')} & set(roles) else '', t)


def nota(ruta, roles):
    slug = re.sub(r'[^a-z0-9]+', '-', ruta.split('#')[0].lower()).strip('-') or 'inicio'
    f = os.path.join(MODULO, 'contenido', 'funciones', slug + '.md')
    if not os.path.isfile(f):
        return ''
    t = bloques(open(f, encoding='utf-8').read().replace('\r\n', '\n'), roles).strip()
    return re.sub(r'(?m)^(- .*(?:\n {2,}\S.*)*)\n\n+(?=- )', r'\1\n', t)       # viñetas seguidas: sin renglón en blanco entre ellas


def funciones(clave, catalogo, meta=None):
    """Entradas del menú que lleva cada PDF: solo lo que ese público usa de verdad (docs/MANUAL.md, «Qué funciones lleva cada PDF»)."""
    if clave in ROLES:
        items = catalogo['roles'][clave]
        if clave in CON_CARGO:
            return [i for i in items if not i['condicional'] or i['ruta'].split('#')[0] in CON_CARGO[clave]]
        return [i for i in items if clave == 'admin' or not i['condicional'] or i['ruta'].split('#')[0] not in SIN_CARGO]
    pedidas = [x.strip() for x in (meta or {}).get('funciones', '').split(',') if x.strip()]
    items = catalogo['roles'][ACTORES[clave]]
    if pedidas == ['todas']:
        omite = [x.strip() for x in meta.get('omite', '').split(',')]
        return [i for i in items if i['ruta'].split('#')[0] not in omite]
    return [i for i in items if i['ruta'].split('#')[0] in pedidas]


def menu_md(catalogo, items, menu, faltantes, guias, rol, es_rol):
    t = ['', '# ' + ('Tu menú, opción por opción' if es_rol else 'Sus funciones, una por una'), '']
    marca = 'según tu programa' if rol == 'alumno' else 'según tu cargo'
    if any(i['condicional'] for i in items) and es_rol and rol == 'alumno':
        t += ['Las opciones marcadas con «según tu programa» aparecen cuando te corresponden, por ejemplo al poder iniciar tu titulación.', '']
    elif any(i['condicional'] for i in items) and es_rol:
        t += ['Las opciones marcadas con «según tu cargo» aparecen solo si tu puesto, tu programa o un encargo vigente las requieren.', '']
    if es_rol and rol not in ('admin', 'alumno'):
        t += ['Si un cargo o un encargo te da más opciones que las de este documento, el «Manual de uso» del sitio las explica: se arma con el menú de tu cuenta.', '']
    grupo = None
    for i in items:
        g = catalogo['grupos'].get(i['grupo'], {})
        if i['grupo'] != grupo:
            grupo = i['grupo']
            t += ['', '## ' + g.get('etiqueta', grupo), '', g.get('frase', ''), '']
        ruta = i['ruta'].split('#')[0]
        t += ['### ' + i['titulo'] + (' (' + marca + ')' if i['condicional'] and es_rol and not (rol == 'alumno' and ruta.startswith('herramientas/')) else ''), '',
              '*Dónde está: ' + (menu.camino(i['ruta']) or '') + '*`\\par\\nopagebreak`{=latex}', '']
        # Captura de la pantalla de esta opción, tomada con una cuenta de ESTE rol (pantallas.py): así cada manual
        # muestra solo lo que su público ve. Una carpeta por rol porque la misma ruta se ve distinta según el rol.
        s = re.sub(r'[^a-z0-9]+', '-', ruta.lower()).strip('-') or 'inicio'
        img = os.path.join(CAPTURAS, 'pantallas', rol, s + '.jpg')
        if os.path.isfile(img):
            t += ['![Pantalla de «' + i['titulo'] + '»](' + img.replace('\\', '/') + '){width=92%}', '']
        n = nota(i['ruta'], [rol])
        if i['descripcion'] and not n:
            t += [i['descripcion'], '']
        if n:
            t += [convertir(n, menu, faltantes), '']
        paso = [x['titulo'] for x in guias if ruta and ruta in x['rutas']]
        if paso:
            t += ['`\\nopagebreak`{=latex}*Paso a paso, con pantallas: ' + '; '.join('«' + p + '»' for p in paso) + ', en «Guías paso a paso».*', '']
    return '\n'.join(t)


def componer(clave, catalogo, guias, todos_temas):
    faltantes, meta = [], {}
    es_rol = clave in ROLES
    rol = clave if es_rol else ACTORES[clave]
    menu = Menu(catalogo, rol)
    titulo = 'Manual de Traza FI'
    partes = []
    propios = [(k, v) for k, v in todos_temas.items() if clave in [x.strip() for x in v[0].get('pdf', '').split(',')] or v[0].get('pdf') == 'siempre' or (es_rol and v[0].get('pdf') == 'todos')]
    # «siempre» entra en los 12 PDF; en los de actor va después del tema propio, que da el título y las funciones.
    propios.sort(key=lambda kv: (not es_rol and kv[1][0].get('pdf') == 'siempre', int(kv[1][0].get('orden', 50))))
    for k, (_, cuerpo) in propios:
        cuerpo = bloques(cuerpo, [rol])
        partes.append(convertir(cuerpo, menu, faltantes).replace('\n##', '\n#').replace('##', '#', 1) if False else convertir(cuerpo, menu, faltantes))
    if es_rol:
        subtitulo = ROLES[clave]
        mias = [g for g in guias if clave == 'admin' or (clave in g['roles'] and not g.get('condicion'))]
    else:
        meta = dict(propios[0][1][0]) if propios else {}
        subtitulo = meta.get('titulo', clave)
        numeros = [x.strip() for x in meta.get('guias', '').split(',') if x.strip()]
        mias = [g for n in numeros for g in guias if g['numero'] == n]
    titulos = [g['titulo'] for g in mias]
    mias = [dict(g, titulo=g['titulo'] + ' (' + g['modulo'] + ')') if titulos.count(g['titulo']) > 1 else g for g in mias]
    cuerpo = '\n\n'.join(p.replace('\n## ', '\n# ', 1) if p.lstrip().startswith('## ') else p for p in partes)
    # Los temas traen «# Título» (ya bajado a ##): cada tema es un capítulo.
    cuerpo = re.sub(r'(?m)^## ', '# ', cuerpo)
    cuerpo = re.sub(r'(?m)^### ', '## ', cuerpo)
    cuerpo = re.sub(r'(?m)^#### ', '### ', cuerpo)
    if mias:
        cuerpo += '\n\n# Guías paso a paso\n\nCada guía recorre una tarea completa. El texto es el mismo de los tutoriales en video.\n' + '\n'.join(guia_md(g, faltantes) for g in mias)
    items = funciones(clave, catalogo, meta)
    if items:
        cuerpo = cuerpo.replace('\n\n# Guías paso a paso\n', menu_md(catalogo, items, menu, faltantes, mias, rol, es_rol) + '\n\n# Guías paso a paso\n', 1) if mias \
            else cuerpo + '\n' + menu_md(catalogo, items, menu, faltantes, mias, rol, es_rol)
    resumen = RESUMEN_ROL if es_rol else meta.get('resumen', '')
    return cuerpo, faltantes, subtitulo, resumen


def diseno(archivo, subtitulo, resumen):
    t = open(os.path.join(AQUI, 'diseno', archivo), encoding='utf-8').read()
    esc = lambda x: re.sub(r'([&%$#_{}])', r'\\\1', x)
    for k, v in (('DISENO', os.path.join(AQUI, 'diseno').replace('\\', '/')), ('IDENTIDAD', os.path.join(RAIZ, 'public/assets/img/identidad').replace('\\', '/')),
                 ('SUBTITULO', esc(subtitulo)), ('RESUMEN', esc(resumen)), ('FECHA', time.strftime('%d/%m/%Y'))):
        t = t.replace('@' + k + '@', v)
    return t


def pdf(clave, md, subtitulo, resumen):
    os.makedirs(SALIDA, exist_ok=True)
    fuente = os.path.join(SALIDA, '_' + clave + '.md')
    destino = os.path.join(SALIDA, clave + '.pdf')
    # DM Sans no trae la flecha «→»: en el PDF el camino del menú se escribe con «›».
    # Tampoco los símbolos de algunos botones («✓ Publicar», «← Anterior»): en el PDF queda solo el texto del botón.
    md = re.sub(r'\s*→»', '»', re.sub(r'«[←✎✔✖✓]\s+', '«', md))
    sobran = sorted(set(re.findall('[←✎✔✖✓]', md)))
    if sobran:
        print('  aviso %s: la fuente no tiene %s' % (clave, ' '.join(sobran)))
    open(fuente, 'w', encoding='utf-8').write(md.replace('→', '›'))
    extras = []
    for n in ('estilo.tex', 'portada.tex'):
        extras.append(os.path.join(SALIDA, '_%s_%s' % (clave, n)))
        open(extras[-1], 'w', encoding='utf-8').write(diseno(n, subtitulo, resumen))
    orden = ['pandoc', fuente, '-f', 'markdown+lists_without_preceding_blankline', '-o', destino, '--pdf-engine=xelatex', '-H', extras[0], '-B', extras[1],
             '-V', 'lang=es-MX', '-M', 'pagetitle=Manual de Traza FI', '--toc', '--toc-depth=3', '-V', 'toc-title=Contenido', '-V', 'geometry:margin=2.2cm', '-V', 'fontsize=10.5pt',
             '-V', 'colorlinks=true', '-V', 'linkcolor=black', '-V', 'urlcolor=teal', '-V', 'documentclass=report', '-V', 'papersize=letter']
    if os.path.isfile(os.path.join(FUENTES, 'DMSans-Regular.ttf')):
        orden += ['-V', 'mainfont=DMSans-Regular.ttf', '-V',
                  'mainfontoptions=Path=%s/,BoldFont=DMSans-Bold.ttf,ItalicFont=DMSans-Italic.ttf,BoldItalicFont=DMSans-BoldItalic.ttf' % FUENTES.replace('\\', '/')]
    r = subprocess.run(orden, capture_output=True, text=True, encoding='utf-8', errors='replace', cwd=RAIZ)
    for f in [fuente] + extras:
        os.remove(f)
    if r.returncode:
        print('  ERROR %s: %s' % (clave, r.stderr.strip()[-600:]))
        return None
    return destino


def verificar(catalogo, guias, todos_temas):
    errores, avisos = [], []
    rutas = {i['ruta'].split('#')[0] for m in catalogo['roles'].values() for i in m} | {r for m in catalogo['roles'].values() for i in m for r in (i.get('rutas_centro') or [])}
    numeros = {g['numero'] for g in guias}
    for k, (meta, cuerpo) in todos_temas.items():
        for r in re.findall(r'\{\{menu:([A-Za-z0-9_/#-]*)\}\}', cuerpo):
            if r.split('#')[0] not in rutas:
                errores.append('%s.md menciona {{menu:%s}}, que ya no está en el menú de ningún rol' % (k, r))
        for n in [x.strip() for x in meta.get('guias', '').split(',') if x.strip()]:
            if n not in numeros:
                errores.append('%s.md pide la guía %s, que no existe' % (k, n))
    for g in guias:
        for r in g['rutas']:
            if r not in rutas:
                errores.append('La guía %s apunta a la ruta «%s», que ya no está en el menú (tools/manual_sitio/guias.py)' % (g['numero'], r))
        if not g['roles']:
            errores.append('La guía %s no tiene público' % g['numero'])
    vistas = {}
    for clave in list(ROLES) + list(ACTORES):
        meta = todos_temas.get('actor-' + clave, ({}, ''))[0]
        for i in funciones(clave, catalogo, meta):
            vistas.setdefault(i['ruta'].split('#')[0], []).append(clave)
        for r in [x.strip() for x in (meta.get('funciones', '') + ',' + meta.get('omite', '')).split(',') if x.strip() and x.strip() != 'todas']:
            if r not in rutas:
                errores.append('actor-%s.md pide la función «%s», que ya no está en el menú' % (clave, r))
    todas = [r for r in vistas if not nota(r, list(ROLES))]
    if todas:
        errores.append('Funciones sin explicación en contenido/funciones/: ' + ', '.join(sorted(r or '(inicio)' for r in todas)))
    slugs = {re.sub(r'[^a-z0-9]+', '-', r.lower()).strip('-') or 'inicio' for r in rutas}
    carpeta = os.path.join(MODULO, 'contenido', 'funciones')
    for f in sorted(os.listdir(carpeta)) if os.path.isdir(carpeta) else []:
        if f[:-3] not in slugs:
            errores.append('contenido/funciones/%s ya no corresponde a ninguna opción del menú' % f)
        t = open(os.path.join(carpeta, f), encoding='utf-8').read()
        errores += ['funciones/%s menciona {{menu:%s}}, que ya no está en el menú' % (f, r) for r in re.findall(r'\{\{menu:([A-Za-z0-9_/#-]*)\}\}', t) if r.split('#')[0] not in rutas]
        if t.count(':::roles') * 2 != len(re.findall(r'(?m)^:::', t)):
            errores.append('funciones/%s tiene un bloque «:::roles» sin cerrar' % f)
    # Manual personalizado: a nadie se le habla como si fuera de otro público (docs/MANUAL.md, «Texto por rol»).
    ajeno = re.compile(r'[Ss]i eres (?:profesor|alumn|personal|titular|coordina|bibliotec|administra)|[Ss]i coordinas|[Ss]i tu (?:cargo|puesto|función) |[Ss]i tienes un puesto')
    del_alumno = re.compile(r'\b[Tt]us? alumn[oa]s?\b|\bel alumno\b|según tu cargo|[Ss]i das clase|personas a tu cargo|[Tt]us estudiantes')
    for clave in list(ROLES) + list(ACTORES):
        md, seccion = componer(clave, catalogo, guias, todos_temas)[0], ''
        for l in md.split('\n'):
            seccion = l if l.startswith('#') else seccion
            m = ajeno.search(l) or (del_alumno.search(l) if clave == 'alumno' else None)
            if m:
                errores.append('%s.pdf habla a otro público en «%s»: …%s…' % (clave, seccion.strip('# '), l[max(0, m.start() - 30):m.end() + 50]))
    claves = [p['clave'] for g in guias for t in g['tramos'] for p in t['pasos']]
    hay = sum(os.path.isfile(os.path.join(CAPTURAS, 'pasos', c + '.jpg')) for c in claves)
    avisos.append('Capturas de pasos: %d de %d (python tools/manual_sitio/capturas.py --faltantes)' % (hay, len(claves)))
    for a in avisos:
        print('  aviso: ' + a)
    for e in errores:
        print('  ERROR: ' + e)
    print('Verificación: %d errores, %d avisos' % (len(errores), len(avisos)))
    return 1 if errores else 0


def main():
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    if '--catalogo' in sys.argv:
        exportar_catalogo()
    catalogo = json.load(open(os.path.join(AQUI, 'catalogo.json'), encoding='utf-8'))
    guias = json.load(open(os.path.join(MODULO, 'datos', 'guias.json'), encoding='utf-8'))['guias']
    todos_temas = temas()
    estado = verificar(catalogo, guias, todos_temas)
    if '--verificar' in sys.argv:
        return estado
    hechos = []
    for clave in args or list(ROLES) + list(ACTORES):
        md, faltantes, subtitulo, resumen = componer(clave, catalogo, guias, todos_temas)
        destino = pdf(clave, md, subtitulo, resumen)
        if destino:
            hechos.append((clave, destino))
            print('  %s.pdf · %d KB · %d capturas pendientes' % (clave, os.path.getsize(destino) // 1024, len(set(faltantes))))
    if '--publicar' in sys.argv:
        for clave, destino in hechos:
            subprocess.run([sys.executable, os.path.join(RAIZ, 'tools', 'subir', 'subir.py'), 'storage', destino, 'manuales/sitio/' + clave + '.pdf'], cwd=RAIZ)
    return estado


if __name__ == '__main__':
    sys.exit(main())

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
SALIDA = os.path.join(RAIZ, 'docs', 'manuales', 'sitio', 'pdf')
FUENTES = os.path.join(RAIZ, 'lib', 'fpdf', 'font', 'unifont')
ROLES = {'alumno': 'Alumnado', 'profesor': 'Profesorado', 'coordinador': 'Coordinaciones', 'operativo': 'Personal operativo',
         'titular': 'Titulares de área', 'bibliotecario': 'Biblioteca', 'admin': 'Administración de la plataforma'}
# PDF por actor de trámite → rol cuyo menú se usa para ubicar las funciones que menciona.
ACTORES = {'egresado': 'alumno', 'sinodal-externo': 'profesor', 'jefatura-titulacion': 'titular', 'subdireccion': 'titular', 'mcp': 'admin'}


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
                lineas += ['', '![%s](%s){width=92%%}' % (m.group(1), archivo.replace('\\', '/')), '']
            else:
                faltantes.append(m.group(2))
            continue
        l = re.sub(r'\{\{menu:([A-Za-z0-9_/#-]*)\}\}', cam, l)
        l = re.sub(r'\]\((?!https?://)([a-z0-9][^)\s]*)\)', lambda k: '](https://fingenieria.mx/' + k.group(1) + ')', l)
        if l.startswith('#'):
            l = '#' + l
        lineas.append(l)
    return '\n'.join(lineas)


def guia_md(g, faltantes):
    t = ['', '## ' + g['titulo'], '', g['resumen'], '', '*Para: ' + g['para'] + '.*', '']
    for tramo in g['tramos']:
        if tramo['titulo']:
            t += ['### ' + tramo['titulo'], '']
        for n, p in enumerate(tramo['pasos'], 1):
            t += ['%d. %s' % (n, p['texto']), '']
            archivo = os.path.join(CAPTURAS, 'pasos', p['clave'] + '.jpg')
            if os.path.isfile(archivo):
                t += ['    ![](%s){width=88%%}' % archivo.replace('\\', '/'), '']
            else:
                faltantes.append('pasos/' + p['clave'])
    return '\n'.join(t)


def nota(ruta):
    slug = re.sub(r'[^a-z0-9]+', '-', ruta.split('#')[0].lower()).strip('-') or 'inicio'
    f = os.path.join(MODULO, 'contenido', 'funciones', slug + '.md')
    return open(f, encoding='utf-8').read() if os.path.isfile(f) else ''


def menu_md(catalogo, rol, menu, faltantes):
    t = ['', '# Tu menú, opción por opción', '',
         'Las opciones marcadas con «según tu cargo» aparecen solo si tu puesto, tu programa o un encargo vigente las requieren.', '']
    grupo = None
    for i in catalogo['roles'][rol]:
        g = catalogo['grupos'].get(i['grupo'], {})
        if i['grupo'] != grupo:
            grupo = i['grupo']
            t += ['', '## ' + g.get('etiqueta', grupo), '', g.get('frase', ''), '']
        t += ['### ' + i['titulo'] + (' (según tu cargo)' if i['condicional'] else ''), '',
              '*Dónde está: ' + (menu.camino(i['ruta']) or '') + '*', '']
        if i['descripcion']:
            t += [i['descripcion'], '']
        n = nota(i['ruta'])
        if n:
            t += [convertir(n, menu, faltantes).replace('\n##', '\n####'), '']
    return '\n'.join(t)


def componer(clave, catalogo, guias, todos_temas):
    faltantes = []
    es_rol = clave in ROLES
    rol = clave if es_rol else ACTORES[clave]
    menu = Menu(catalogo, rol)
    titulo = 'Manual de Traza FI'
    partes = []
    propios = [(k, v) for k, v in todos_temas.items() if clave in [x.strip() for x in v[0].get('pdf', '').split(',')] or (es_rol and v[0].get('pdf') == 'todos')]
    propios.sort(key=lambda kv: int(kv[1][0].get('orden', 50)))
    for k, (meta, cuerpo) in propios:
        partes.append(convertir(cuerpo, menu, faltantes).replace('\n##', '\n#').replace('##', '#', 1) if False else convertir(cuerpo, menu, faltantes))
    if es_rol:
        subtitulo = ROLES[clave]
        mias = [g for g in guias if clave == 'admin' or (clave in g['roles'] and not g.get('condicion'))]
    else:
        meta = dict(propios[0][1][0]) if propios else {}
        subtitulo = meta.get('titulo', clave)
        numeros = [x.strip() for x in meta.get('guias', '').split(',') if x.strip()]
        mias = [g for n in numeros for g in guias if g['numero'] == n]
    cuerpo = '\n\n'.join(p.replace('\n## ', '\n# ', 1) if p.lstrip().startswith('## ') else p for p in partes)
    # Los temas traen «# Título» (ya bajado a ##): cada tema es un capítulo.
    cuerpo = re.sub(r'(?m)^## ', '# ', cuerpo)
    cuerpo = re.sub(r'(?m)^### ', '## ', cuerpo)
    cuerpo = re.sub(r'(?m)^#### ', '### ', cuerpo)
    if mias:
        cuerpo += '\n\n# Guías paso a paso\n\nCada guía recorre una tarea completa. El texto es el mismo de los tutoriales en video.\n' + '\n'.join(guia_md(g, faltantes) for g in mias)
    if es_rol:
        cuerpo += '\n' + menu_md(catalogo, rol, menu, faltantes)
    cabecera = '---\ntitle: "%s"\nsubtitle: "%s"\ndate: "Facultad de Ingeniería · UAEMéx · %s"\nlang: es-MX\n---\n\n' % (titulo, subtitulo, time.strftime('%d/%m/%Y'))
    return cabecera + cuerpo, faltantes


def pdf(clave, md):
    os.makedirs(SALIDA, exist_ok=True)
    fuente = os.path.join(SALIDA, '_' + clave + '.md')
    destino = os.path.join(SALIDA, clave + '.pdf')
    # DM Sans no trae la flecha «→»: en el PDF el camino del menú se escribe con «›».
    open(fuente, 'w', encoding='utf-8').write(md.replace('→', '›'))
    orden = ['pandoc', fuente, '-o', destino, '--pdf-engine=xelatex', '--toc', '--toc-depth=2', '-V', 'toc-title=Contenido', '-V', 'geometry:margin=2.2cm', '-V', 'fontsize=10.5pt',
             '-V', 'colorlinks=true', '-V', 'linkcolor=black', '-V', 'urlcolor=teal', '-V', 'documentclass=report', '-V', 'papersize=letter']
    if os.path.isfile(os.path.join(FUENTES, 'DMSans-Regular.ttf')):
        orden += ['-V', 'mainfont=DMSans-Regular.ttf', '-V',
                  'mainfontoptions=Path=%s/,BoldFont=DMSans-Bold.ttf,ItalicFont=DMSans-Italic.ttf,BoldItalicFont=DMSans-BoldItalic.ttf' % FUENTES.replace('\\', '/')]
    r = subprocess.run(orden, capture_output=True, text=True, cwd=RAIZ)
    os.remove(fuente)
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
    for rol in ROLES:
        cuerpo = todos_temas.get('rol-' + rol, ({}, ''))[1]
        sin = [i['titulo'] for i in catalogo['roles'][rol] if not i['condicional'] and i['ruta'] and '{{menu:%s}}' % i['ruta'].split('#')[0] not in cuerpo]
        if sin:
            avisos.append('rol-%s.md no menciona (sí salen en «Tu menú, opción por opción»): %s' % (rol, ', '.join(sin)))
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
        md, faltantes = componer(clave, catalogo, guias, todos_temas)
        destino = pdf(clave, md)
        if destino:
            hechos.append((clave, destino))
            print('  %s.pdf · %d KB · %d capturas pendientes' % (clave, os.path.getsize(destino) // 1024, len(set(faltantes))))
    if '--publicar' in sys.argv:
        for clave, destino in hechos:
            subprocess.run([sys.executable, os.path.join(RAIZ, 'tools', 'subir', 'subir.py'), 'storage', destino, 'manuales/sitio/' + clave + '.pdf'], cwd=RAIZ)
    return estado


if __name__ == '__main__':
    sys.exit(main())

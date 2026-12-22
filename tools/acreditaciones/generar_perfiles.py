#!/usr/bin/env python3
"""Genera los perfiles de organismos acreditadores (app/Modules/Acreditaciones/perfiles/*.json).

Lee los documentos oficiales descargados en output/acreditaciones/marcos/ (no se versionan: son de cada
organismo) y guarda solo la estructura: numeración y nombres de categorías, criterios, indicadores y
formatos, las reglas de captura de cada portal y la correspondencia con los criterios del SEAES.
Uso: python3 tools/acreditaciones/generar_perfiles.py   (requiere pdftotext y pandoc)
"""
import json, re, subprocess, sys, zipfile
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
SRC = RAIZ / 'output/acreditaciones/marcos'
DST = RAIZ / 'app/Modules/Acreditaciones/perfiles'
SEAES = ['CRS', 'ESG', 'INC', 'EXC', 'VAN', 'INSO', 'INT']


def texto(pdf: Path) -> list[str]:
    return subprocess.run(['pdftotext', '-layout', str(pdf), '-'], capture_output=True, text=True, check=True).stdout.split('\n')


def limpio(s: str) -> str:
    return re.sub(r'\s+', ' ', s).strip(' .')


# ---------------------------------------------------------------- CACEI
def cacei() -> dict:
    L = texto(SRC / 'cacei/marco_ing_2025.pdf')
    n = max(i for i, l in enumerate(L) if 'Tabla G.2' in l)
    marcas, posiciones = {}, []
    for l in L[n:n + 70]:
        m = re.search(r'(\d\.\d)\.? ', l)
        if m:
            p = [i for i, c in enumerate(l) if c == '✓']
            marcas[m.group(1)] = p
            posiciones += p
    cols = []
    for p in sorted(set(posiciones)):
        if cols and p - cols[-1][-1] <= 6:
            cols[-1].append(p)
        else:
            cols.append([p])
    if len(cols) != 7:
        sys.exit('CACEI: la tabla G.2 no dio 7 columnas')
    seaes = {k: [SEAES[i] for i, c in enumerate(cols) if any(p in c for p in v)] for k, v in marcas.items()}
    cats = [
        ('1', 'Estudiantes', ['Admisión', 'Revalidación, equivalencia y reconocimiento de otros estudios', 'Privacidad de los datos del estudiante', 'Integridad académica', 'Trayectoria escolar', 'Asesoría y tutoría', 'Titulación', 'Comportamientos apropiados']),
        ('2', 'Plan de estudios', ['Organización curricular', 'Problemas de ingeniería complejos', 'Experiencia en diseño', 'Flexibilidad curricular']),
        ('3', 'Objetivos educacionales', ['Definición y difusión', 'Valoración']),
        ('4', 'Atributos de egreso', ['Definición y difusión', 'Valoración', 'Logro']),
        ('5', 'Personal académico', ['Perfil', 'Suficiencia', 'Distribución de actividades sustantivas', 'Evaluación y desarrollo', 'Autoridad y responsabilidad del personal académico del plan de estudios', 'Selección, permanencia y retención']),
        ('6', 'Soporte institucional', ['Infraestructura y equipamiento', 'Liderazgo institucional', 'Recursos financieros']),
        ('7', 'Mejora continua', ['Definición y justificación de los grupos de interés del programa educativo', 'Proceso de mejora']),
        ('8', 'Área disciplinar', ['Actividades experimentales en el programa educativo', 'Contenidos de las áreas disciplinares del programa educativo']),
    ]
    de_formato = {'2.1.1': '2.1', '2.1.2': '2.1', '3.2.1': '3.2', '4.1.b': '4.1', '4.1.c': '4.1', '4.2.1': '4.2', '4.2.2': '4.2', '5.1.0': '5.1', '5.1.1': '5.1', '7.2.1': '7.2'}
    nombres = {'2.1.1': 'Programa del curso, asignatura o unidad de aprendizaje', '2.1.2': 'Organización curricular por eje', '3.2.1': 'Valoración de los objetivos educacionales', '4.1.b': 'Mapa de equivalencia de los atributos de egreso', '4.1.c': 'Mapa de contribución de los atributos a los objetivos educacionales', '4.2.1': 'Mapa de contribución de los cursos a los atributos de egreso', '4.2.2': 'Herramientas de valoración de los atributos por cursos', '5.1.0': 'Currículum vitae sintético', '5.1.1': 'Resumen del personal académico', '7.2.1': 'Plan de mejora'}
    campos = {}
    ced = SRC / 'cacei/cedulas'
    for f in sorted(ced.glob('*.docx')) + sorted(ced.glob('*.xlsx')):
        m = re.search(r'C[eé]dula (\d\.\d\.(?:\d|[a-z]))', f.name)
        if not m:
            continue
        if f.suffix == '.docx':
            t = subprocess.run(['pandoc', '-t', 'plain', '--wrap=none', str(f)], capture_output=True, text=True).stdout
            t = re.split(r'INSTRUCCIONES PARA EL LLENADO|Instrucciones de llenado', t)[0]
            celdas = re.split(r'[|\n]', t)
        else:
            import openpyxl
            celdas = []
            for hoja in openpyxl.load_workbook(f):
                if hoja.title.lower().startswith('instrucciones') or len(hoja.title) < 3:
                    continue
                for fila in hoja.iter_rows():
                    celdas += [str(c.value) for c in fila if isinstance(c.value, str)]
        vistos, lista = set(), []
        for c in celdas:
            c = re.sub(r'([a-záéíóú])-([a-záéíóú])', r'\1\2', limpio(re.sub(r'\(ver la pestaña[^)]*\)?', '', c)))
            m2 = re.match(r'^(\d{1,2}(?:\.[a-z])?)\.?\s+[A-ZÁÉÍÓÚÑ].+', c)
            if m2 and m2.group(1) not in vistos:
                vistos.add(m2.group(1))
                lista.append(c[:80])
        if f.suffix == '.xlsx':
            lista.sort(key=lambda x: (int(re.match(r'\d+', x).group()), x))
        campos[m.group(1)] = lista
    estructura = []
    for num, nombre, crits in cats:
        hijos = []
        for i, c in enumerate(crits, 1):
            k = f'{num}.{i}'
            hijos.append({'num': k, 'nombre': c, 'seaes': seaes.get(k, []), 'formatos': [f for f, cr in de_formato.items() if cr == k]})
        estructura.append({'num': num, 'nombre': nombre, 'hijos': hijos})
    return {
        'clave': 'cacei-mr2025', 'siglas': 'CACEI', 'organismo': 'Consejo de Acreditación de la Enseñanza de la Ingeniería', 'marco': 'Marco de Referencia 2025', 'version': 'DAC-02-v01-2024', 'aplica': 'Programas de ingeniería',
        'niveles': ['Categoría', 'Criterio'], 'estructura': estructura,
        'portal': {'nombre': 'Sistema Integral para la Gestión de la Acreditación', 'siglas': 'SIGA', 'limites': {'evidencia_mb': 50, 'nombre_archivo': 70},
                   'captura': ['Respuestas a las preguntas o aspectos a valorar del criterio', 'Un documento de argumentación por criterio, que cita cada evidencia por su nombre', 'Las evidencias del criterio en un solo archivo comprimido', 'Las cédulas del criterio, cuando las pide'],
                   'reglas': ['Cada evidencia pesa 50 MB como máximo.', 'El nombre de cada archivo tiene 70 caracteres como máximo.', 'Solo se incluyen evidencias citadas en la argumentación, con el mismo nombre.', 'Una evidencia validada ya no se puede reemplazar sin reabrir el criterio.', 'El avance se mide como porcentaje de evidencias validadas por criterio.']},
        'formatos': [{'clave': k, 'nombre': nombres[k], 'criterio': de_formato[k], 'tipo': 'xlsx' if k in ('2.1.2', '5.1.1') else 'docx', 'campos': campos.get(k, [])} for k in nombres],
        'ciclo': ['Registro de la solicitud', 'Revisión preliminar de la autoevaluación', 'Autoevaluación', 'Visita de evaluación', 'Predictamen y aclaraciones', 'Dictamen', 'Plan de mejora', 'Reporte de medio término'],
        'seaes_fuente': 'Tabla G.2 del manual del marco',
        'fuentes': [{'titulo': 'Manual del Marco de Referencia 2025', 'url': 'https://cacei.org.mx/nv/nvdocs/marco_ing_2025.pdf'}, {'titulo': 'Cédulas para la autoevaluación', 'url': 'https://cacei.org.mx/nv/nvdocs/ced_marco_ing_2025.zip'}, {'titulo': 'Manual del SIGA: llenado de la autoevaluación', 'url': 'https://cacei.org.mx/nv/nvdocs/man_auto.pdf'}, {'titulo': 'Manual del SIGA: llenado del plan de mejora', 'url': 'https://cacei.org.mx/nv/nvdocs/man_pmejora.pdf'}, {'titulo': 'Manual del SIGA: reporte de medio término', 'url': 'https://cacei.org.mx/nv/nvdocs/man_medt.pdf'}, {'titulo': 'Documentos de interés del CACEI', 'url': 'https://cacei.org.mx/nv/nv05/nv0503.html'}],
        'pendiente': ['Preguntas o aspectos a valorar de cada criterio, tal como aparecen en el SIGA.', 'Criterios del área disciplinar de cada familia de ingeniería.'],
    }


# ---------------------------------------------------------------- CONAIC
def conaic() -> dict:
    L = texto(SRC / 'conaic/1. Marco de Referencia integrado de CONAIC 2024.pdf')
    ini = max(i for i, l in enumerate(L) if l.startswith('DIMENSIÓN 1'))
    crit, orden = {}, []
    for i in range(ini, len(L)):
        m = re.match(r'^(\d{1,2}\.\d)\.?\s+(\S.*)$', L[i])
        if m and m.group(1) not in crit:
            nombre = m.group(2)
            if nombre.rstrip().endswith((' y su', ' de', ' del', ' la', ' y')) and L[i + 1].strip():
                nombre += ' ' + L[i + 1].strip()
            crit[m.group(1)] = limpio(nombre)
    for i in range(ini, len(L)):  # los que solo aparecen en el cuadro de cada categoría
        m = re.match(r'^\s{20,}(\d{1,2}\.\d)\.?\s+(\S.*)$', L[i])
        if m and m.group(1) not in crit:
            nombre = m.group(2) + ' ' + (L[i + 1].strip() if re.match(r'^\s{20,}[A-Za-zÁÉÍÓÚáéíóú]', L[i + 1]) else '')
            crit[m.group(1)] = limpio(nombre)
    cats = [('1', 'Plan de estudios', 1), ('2', 'Estudiantes', 1), ('3', 'Formación integral', 1), ('4', 'Gestión y operación', 1), ('5', 'Sistema interno de calidad', 1), ('6', 'Personal académico', 2), ('7', 'Servicios de apoyo para el aprendizaje', 2), ('8', 'Infraestructura y equipamiento', 2), ('9', 'Resultados de aprendizaje', 3), ('10', 'Resultados de gestión', 3)]
    dims = {1: 'Gestión del programa académico', 2: 'Recursos', 3: 'Resultados del programa académico'}
    fig = {'CRS': ['1.5', '10.1'], 'ESG': ['2.2', '3.1', '6.1'], 'INC': ['2.2', '7.8'], 'EXC': ['1.8', '4.1', '4.2', '4.3', '5.1', '7.4', '7.5', '7.6', '7.8', '8.1', '8.2', '9.1'], 'VAN': ['1.7', '2.5', '6.2', '6.7', '6.8', '7.5', '7.7', '9.1', '10.2', '10.5'], 'INSO': ['1.8', '2.5', '6.2', '6.5', '6.7', '6.8', '7.1', '9.1', '10.2', '10.5'], 'INT': ['6.2', '6.5', '7.8']}
    estructura = []
    for num, nombre, d in cats:
        ks = sorted((k for k in crit if k.split('.')[0] == num), key=lambda k: int(k.split('.')[1]))
        estructura.append({'num': num, 'nombre': nombre, 'grupo': f'Dimensión {d}. {dims[d]}', 'hijos': [{'num': k, 'nombre': crit[k], 'seaes': [s for s in SEAES if k in fig[s]], 'formatos': []} for k in ks]})
    return {
        'clave': 'conaic-mri2024', 'siglas': 'CONAIC', 'organismo': 'Consejo Nacional de Acreditación en Informática y Computación', 'marco': 'Marco de Referencia Integral 2024', 'version': 'Marzo de 2024', 'aplica': 'Programas de informática y computación',
        'niveles': ['Categoría', 'Criterio'], 'estructura': estructura,
        'portal': {'nombre': 'Sistema en línea del CONAIC', 'siglas': '', 'limites': {},
                   'captura': ['Respuesta de cada criterio en el instrumento de evaluación', 'Evidencias documentales de cada criterio', 'Al cierre de cada categoría: fortalezas, debilidades y plan de trabajo', 'Registro de quienes participaron en la autoevaluación'],
                   'reglas': ['El informe de autoevaluación se entrega al menos 30 días naturales antes de la visita.', 'Las recomendaciones del dictamen se integran en un plan de mejora con plazos.']},
        'formatos': [{'clave': 'FA', 'nombre': 'Formato para la autoevaluación', 'criterio': '', 'tipo': 'pdf', 'campos': []}, {'clave': 'CV', 'nombre': 'Currículum vitae resumido', 'criterio': '6.3', 'tipo': 'docx', 'campos': []}, {'clave': 'CT', 'nombre': 'Competencias transversales y específicas por perfil', 'criterio': '1.8', 'tipo': 'xlsx', 'campos': []}],
        'ciclo': ['Solicitud de acreditación', 'Autoevaluación', 'Visita de evaluación', 'Dictamen', 'Seguimiento para la mejora continua'],
        'seaes_fuente': 'Figura de inclusión de criterios transversales del marco',
        'fuentes': [{'titulo': 'Marco de Referencia Integral 2024', 'url': 'https://conaic.net/publicaciones/1.%20Marco%20de%20Referencia%20integrado%20de%20CONAIC%202024.pdf'}, {'titulo': 'Formatos y documentos del CONAIC', 'url': 'https://conaic.net/formatos.html'}],
        'pendiente': ['Indicadores de cada criterio, tal como aparecen en el formato de autoevaluación 2024.', 'Límites de tamaño y nombre de archivos del sistema en línea.', 'Competencias específicas por perfil: los enlaces del sitio oficial no responden.'],
    }


# ---------------------------------------------------------------- CIEES
def ciees() -> dict:
    L = texto(SRC / 'ciees/Marco especifico TSU y licenciatura escolarizada.pdf')
    P = texto(SRC / 'ciees/Consideración de los Criterios Orientadores de la PNEAES.pdf')
    cats = [('1', 'Contexto y propósito', 'I. Fundamento y diseño'), ('2', 'Condiciones generales para la operación', 'I. Fundamento y diseño'), ('3', 'Plan de estudios', 'II. Estrategia de formación'), ('4', 'Trayectoria de formación', 'II. Estrategia de formación'), ('5', 'Personal académico', 'III. Gestión de la formación'), ('6', 'Infraestructura académica', 'III. Gestión de la formación'), ('7', 'Servicios de apoyo', 'III. Gestión de la formación'), ('8', 'Resultados de aprendizaje de los estudiantes y los egresados', 'IV. Resultados del programa educativo')]
    ind, est, actual, corte = {}, {}, None, 0
    for l in L:
        e = re.search(r'(\d\.\d\.\d)\.\s', l)
        m = re.match(r'^\s+(\d\.\d)\.?\s+([A-ZÁÉÍÓÚ].*)$', l)
        if m and not re.match(r'^\s+\d\.\d\.\d', l):
            actual = m.group(1)
            corte = e.start() if e else len(l)
            ind.setdefault(actual, '')
            ind[actual] += ' ' + l[l.index(m.group(2)):corte]
        elif actual and corte and l[:corte].strip() and not re.search(r'Marco específico|Versión|Código|Creación|Página|Indicador|modalidad|programas educativos|superior universitario', l) and len(l) - len(l.lstrip()) >= 12 and not e:
            izq = l[:corte].strip()
            if izq and len(izq) < 40 and not re.match(r'^\d\.', izq):
                ind[actual] += ' ' + izq
        if e:
            est.setdefault(e.group(1)[:3], set()).add(e.group(1))
    rel = {}
    etiquetas = {'CRS': '1.1.', 'ESG': '1.2.', 'INC': '1.3.', 'EXC': '1.4.', 'VAN': '1.5.', 'INSO': '1.6.', 'INT': '1.7.'}
    for s, pref in etiquetas.items():
        i0 = next(i for i, l in enumerate(P) if re.match(r'^\s+' + re.escape(pref) + r' \S', l) and '....' not in l)
        j = next(i for i in range(i0, len(P)) if 'Evaluación de programas de TSU y licenciatura:' in P[i])
        t = P[j].split(':', 1)[1]
        k = j + 1
        while k < len(P) and P[k].strip() and 'Evaluación de programas' not in P[k]:
            t += ' ' + P[k]
            k += 1
        rel[s] = set(re.findall(r'\d\.\d\.\d', t))
    estructura = []
    for num, nombre, eje in cats:
        ks = sorted(k for k in ind if k.startswith(num + '.'))
        estructura.append({'num': num, 'nombre': nombre, 'grupo': 'Eje ' + eje, 'hijos': [{'num': k, 'nombre': limpio(ind[k]), 'seaes': [s for s in SEAES if any(x.startswith(k + '.') for x in rel[s])], 'estandares': len(est.get(k, [])), 'formatos': []} for k in ks]})
    return {
        'clave': 'ciees-mge2024', 'siglas': 'CIEES', 'organismo': 'Comités Interinstitucionales para la Evaluación de la Educación Superior', 'marco': 'Marco General de Evaluación 2024, marco específico de licenciatura escolarizada', 'version': 'Octubre de 2024', 'aplica': 'Programas de técnico superior universitario y licenciatura en modalidad escolarizada',
        'niveles': ['Categoría', 'Indicador'], 'estructura': estructura,
        'portal': {'nombre': 'Guía para la Autoevaluación de Programas de Educación Superior', 'siglas': 'GAPES', 'limites': {},
                   'captura': ['Valoración de cada estándar del indicador', 'Evidencias de cada indicador, en el espacio compartido de la plataforma', 'Fortalezas y áreas de mejora', 'Acciones para mantener las fortalezas o atender las áreas de mejora'],
                   'reglas': ['La plataforma trabaja en la nube, con usuario y contraseña del programa.', 'El informe de autoevaluación es la salida de la plataforma.', 'El informe de evaluación es la base del plan de mejora.']},
        'formatos': [], 'ciclo': ['Solicitud', 'Autoevaluación en la GAPES', 'Visita de evaluación', 'Informe de evaluación', 'Dictamen', 'Plan de mejora'],
        'seaes_fuente': 'Estándares relacionados con cada criterio orientador (anexo del marco general)',
        'fuentes': [{'titulo': 'Marco General de Evaluación 2024', 'url': 'https://www.ciees.edu.mx/documentos/MGE2024/MGE%202024.pdf'}, {'titulo': 'Marco específico de licenciatura escolarizada', 'url': 'https://www.ciees.edu.mx/documentos/MGE2024/anexos/Marco%20especifico%20TSU%20y%20licenciatura%20escolarizada.pdf'}, {'titulo': 'Consideración de los criterios orientadores', 'url': 'https://ciees.edu.mx/documentos/MGE2024/anexos/Consideraci%C3%B3n%20de%20los%20Criterios%20Orientadores%20de%20la%20PNEAES.pdf'}],
        'pendiente': ['Pantallas de captura de la GAPES: solo se ven con cuenta del programa.', 'Límites de tamaño y nombre de archivos de la plataforma.'],
    }


if __name__ == '__main__':
    DST.mkdir(parents=True, exist_ok=True)
    for f in (cacei, conaic, ciees):
        p = f()
        (DST / (p['clave'] + '.json')).write_text(json.dumps(p, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
        n = sum(len(c['hijos']) for c in p['estructura'])
        print(p['clave'], len(p['estructura']), 'categorías,', n, p['niveles'][1].lower() + 's,', len(p['formatos']), 'formatos')

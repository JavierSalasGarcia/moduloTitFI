#!/usr/bin/env python3
"""Arma app/Modules/Manual/datos/guias.json: las guías paso a paso del manual (docs/MANUAL.md).

El texto de cada paso NO se escribe aquí: sale de los guiones de los tutoriales (tools/tutoriales/guiones/*.yaml) a través
de app/Modules/VozTutoriales/narraciones.json, que genera tools/tutoriales/narraciones.py. Así el video, la narración y el
manual dicen lo mismo y se corrigen en un solo lugar. Este script solo agrega a cada guía para quién es (por la carpeta del
guion y su campo `cursos`), su resumen y la ruta del sitio de la que trata.

Después de cambiar un guion:  python tools/tutoriales/narraciones.py  y  python tools/manual_sitio/guias.py
Solo necesita PyYAML.
"""
import json
import os
import re
import sys

import yaml

RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
NARRACIONES = os.path.join(RAIZ, 'app', 'Modules', 'VozTutoriales', 'narraciones.json')
GUIONES = os.path.join(RAIZ, 'tools', 'tutoriales', 'guiones')
SALIDA = os.path.join(RAIZ, 'app', 'Modules', 'Manual', 'datos', 'guias.json')
TODOS = ['alumno', 'profesor', 'coordinador', 'operativo', 'titular', 'bibliotecario', 'admin']
# Carpeta del guion → roles que lo necesitan.
CARPETA = {'alumno': ['alumno'], 'posgrado_alumno': ['alumno'], 'profesor': ['profesor'], 'coordinacion': ['coordinador'],
           'personal': ['operativo', 'titular'], 'todos': TODOS}
# Curso (lista de reproducción) → roles; los cursos por trámite no son un público y no agregan roles.
CURSO = {'Alumnos': ['alumno'], 'Profesores': ['profesor'], 'Coordinaciones': ['coordinador'], 'Personal administrativo': ['operativo', 'titular'],
         'Personal': ['operativo', 'titular'], 'Personal de Titulación': ['operativo', 'titular'], 'Personal de Estudios Avanzados': ['operativo', 'titular'],
         'Introducción a Traza FI': TODOS}
# Módulo del guion → ruta de su función principal; RUTA_GUION afina por carpeta cuando el mismo módulo tiene varias entradas.
RUTA_MODULO = {'Reinscripción': 'reinscripciones', 'Reuniones': 'reuniones', 'Auditorios y salas': 'espacios', 'Firmas de documentos': 'firmas',
               'Avisos y eventos': 'eventos', 'Titulación de licenciatura': 'titulacion/licenciatura', 'Obtención de grado': 'posgrado',
               'Comisiones del Plan de Desarrollo': 'metas', 'Plan Horario': 'plan-horario', 'Consejos': 'consejos/solicitudes',
               'Constancias': 'constancias', 'Oficios': 'oficios/subdireccion', 'Traza FI en tu teléfono': 'perfil'}
RUTA_GUION = {'profesor/titulacion': 'titulacion/pendientes', 'coordinacion/titulacion': 'titulacion/protocolos', 'personal/titulacion': 'titulacion/gestion',
              'personal/posgrado': 'posgrado/gestion', 'profesor/posgrado': 'firmas', 'coordinacion/reinscripcion': 'reinscripciones/revision',
              'profesor/primeros_pasos': 'eventos/oficios', 'profesor/grupos': 'herramientas/asistencias', 'alumno/clases': 'herramientas/mis-asistencias',
              'personal/clases': 'clases/administracion', 'personal/pagos': 'herramientas/pagos-examenes',
              'profesor/pagos': 'herramientas/mis-pagos-examenes'}
# Los cursos son listas de reproducción de YouTube; el manual es personalizado: aquí se quita la guía a los roles a los que no les habla.
NO_PARA = {'profesor/grupos/02_justificantes_sin_pasar_lista': ['alumno'], 'profesor/grupos/03_justificantes_si_pasas_lista': ['alumno'],
           'alumno/reinscripcion/03_solicitar_altas_y_bajas': ['coordinador'],
           # Solo el personal pide constancias (ConstanciasAccess::ROLES_SOLICITAN); los demás las descargan (funciones/constancias.md).
           'todos/constancias/01_pedir_y_consultar_constancias': ['alumno', 'profesor', 'bibliotecario']}
# Frases del video que distinguen públicos («si eres…»): en el manual se escriben sin esa condición. La captura no cambia.
FRASES = {'Si eres personal, coordinas o eres titular de un área, puedes pedir una. Escribe': 'Para pedir una, escribe',
          'Si eres coordinación, la revisas en esa misma opción, en «Esperan tu visto bueno». Pregúntate': 'La coordinación la revisa en esa misma opción, en «Esperan tu visto bueno». Antes de enviarla, pregúntate',
          'Si eres profesor y quieres participar en un criterio, abre': 'Para participar en un criterio, abre',
          'Si eres titular, lee el oficio antes de firmarlo, porque sale con tu nombre. Si está bien, lo firmas. Si algo falta, devuélvelo y di qué corregir.':
          'Quien es titular del área lee el oficio antes de firmarlo, porque sale con su nombre. Si está bien, lo firma. Si algo falta, lo devuelve y dice qué corregir.'}
# Actores de trámite (capítulos del PDF por actor, contenido/actor-*.md): se asignan por la carpeta y el módulo del guion.
PUBLICO = {'Alumnos': 'alumnado', 'Profesores': 'profesorado', 'Coordinaciones': 'coordinaciones', 'Personal administrativo': 'personal administrativo',
           'Personal': 'personal', 'Personal de Titulación': 'personal de Titulación', 'Personal de Estudios Avanzados': 'personal de Estudios Avanzados',
           'Introducción a Traza FI': 'todas las cuentas'}


def main():
    videos = json.load(open(NARRACIONES, encoding='utf-8'))['videos']
    guias, usadas = [], set()
    for v in videos:
        if v.get('solo_voz'):  # promocional: solo se graba, no es una guía del manual
            continue
        ruta = os.path.join(GUIONES, v['guion'] + '.yaml')
        g = yaml.safe_load(open(ruta, encoding='utf-8'))
        carpeta = v['guion'].split('/')[0]
        cursos = g.get('cursos') or []
        roles = []
        for r in CARPETA.get(carpeta, []) + [x for c in cursos for x in CURSO.get(c, [])]:
            if r not in roles and r not in NO_PARA.get(v['guion'], []):
                roles.append(r)
        tramos, actual = [], None
        for p in v['parrafos']:
            if p['tipo'] == 'Pregunta inicial':
                continue
            if p['tipo'] == 'Capítulo':
                actual = {'titulo': p['texto'].rstrip('.'), 'pasos': []}
                tramos.append(actual)
                continue
            if actual is None:
                actual = {'titulo': '', 'pasos': []}
                tramos.append(actual)
            texto = p['texto']
            for a, b in FRASES.items():
                if a in texto:
                    texto = texto.replace(a, b)
                    usadas.add(a)
            actual['pasos'].append({'clave': p['clave'], 'texto': texto})
        # Función del sitio de la que trata (solo la ruta: su lugar en el menú lo calcula el manual al mostrarse).
        modulo = g.get('modulo_titulo', '')
        destino = RUTA_GUION.get(v['guion'].rsplit('/', 1)[0]) or RUTA_MODULO.get(modulo)
        rutas = [destino] if destino else []
        guias.append({
            # Función restringida: la guía solo la ve quien pasa esta comprobación (Manual::guias), y no entra en los PDF por rol.
            **({'condicion': g['condicion']} if g.get('condicion') else {}),
            'numero': v['numero'], 'guion': v['guion'], 'titulo': v['titulo'], 'modulo': g.get('modulo_titulo', ''),
            'resumen': ' '.join(str(g.get('subtitulo') or g.get('descripcion') or '').split()),
            'para': ', '.join(dict.fromkeys(PUBLICO[c] for c in cursos if c in PUBLICO)) or 'quien interviene en el trámite',
            'roles': roles, 'rutas': rutas, 'pasos': sum(len(t['pasos']) for t in tramos), 'tramos': tramos,
        })
    for a in set(FRASES) - usadas:
        print('AVISO: FRASES ya no encuentra «%s…»: el guion cambió, revisar.' % a[:60])
    os.makedirs(os.path.dirname(SALIDA), exist_ok=True)
    with open(SALIDA, 'w', encoding='utf-8', newline='\n') as f:
        json.dump({'guias': guias}, f, ensure_ascii=False, indent=1)
    print('%d guías, %d pasos → %s' % (len(guias), sum(x['pasos'] for x in guias), os.path.relpath(SALIDA, RAIZ)))


if __name__ == '__main__':
    sys.exit(main())

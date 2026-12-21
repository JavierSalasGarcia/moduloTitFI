"""Genera los tutoriales en video de Traza FI (docs/TUTORIALES_VIDEO.md).

    python tools/tutoriales/generar.py                    lista los guiones
    python tools/tutoriales/generar.py todos              genera todos
    python tools/tutoriales/generar.py 01_crear 02_res    genera los guiones cuyo nombre empiece así
    python tools/tutoriales/generar.py --solo-voz todos   solo sintetiza las voces (para escuchar el guion)
    python tools/tutoriales/generar.py --vertical 01_x     solo la versión vertical (sin la opción salen horizontal y vertical)

Necesita el sitio local en marcha (TUTORIALES_BASE) con su base de pruebas. Los videos quedan en tutoriales_youtube/.
"""
import glob
import os
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import motor  # noqa: E402

GUIONES = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'guiones')


def guiones():
    return sorted(glob.glob(os.path.join(GUIONES, '**', '*.yaml'), recursive=True))


def clave_aviso(d):
    """La serie de titulación de cada modalidad: alumno/titulacion_<modalidad>/0N_… → alumno.<modalidad>.N."""
    import re
    m = re.match(r'(\d+)_', str(d.get('id', '')))
    if d.get('actor') == 'alumno' and str(d.get('modulo', '')).startswith('titulacion_') and m:
        return 'alumno.%s.%d' % (d['modulo'][len('titulacion_'):], int(m.group(1)))
    return ''


def catalogo():
    """Genera los catálogos por video y por ruta de capacitación."""
    import csv
    import json
    filas = []
    for m in sorted(glob.glob(os.path.join(motor.SALIDA, '**', '*.json'), recursive=True)):
        relativo = os.path.relpath(m, motor.SALIDA)
        if any(parte.startswith('_') for parte in relativo.split(os.sep)) or m.endswith('_sincronia.json'):
            continue
        d = json.load(open(m, encoding='utf-8'))
        d['archivo'] = os.path.relpath(m[:-5] + '.mp4', motor.SALIDA).replace('\\', '/')
        d['_cursos'] = list(d.get('cursos') or [])
        d['cursos'] = ', '.join(d['_cursos'])
        d['aviso'] = d.get('aviso') or clave_aviso(d)
        filas.append(d)
    # aviso: casilla de Titulación → Configuración → Videos tutoriales donde va el enlace de YouTube del video, para que
    # el sitio lo mande junto con la acción que explica (Services\VideosTutoriales). Vacío: el video no acompaña avisos.
    campos = ['actor', 'actor_titulo', 'modulo', 'modulo_titulo', 'id', 'titulo', 'subtitulo', 'cursos', 'archivo', 'aviso']
    with open(os.path.join(motor.SALIDA, 'catalogo.csv'), 'w', encoding='utf-8-sig', newline='') as f:
        w = csv.DictWriter(f, fieldnames=campos, extrasaction='ignore')
        w.writeheader()
        w.writerows(filas)

    # Una fila por pertenencia a un curso. Así se puede filtrar, ordenar o compartir
    # la capacitación de un actor sin separar a mano el campo múltiple `cursos`.
    orden_curso = {}
    filas_capacitacion = []
    for d in filas:
        for curso in d['_cursos']:
            orden_curso[curso] = orden_curso.get(curso, 0) + 1
            filas_capacitacion.append({
                'curso': curso,
                'orden': orden_curso[curso],
                'actor': d.get('actor', ''),
                'serie': d.get('modulo', ''),
                'titulo': d.get('titulo', ''),
                'archivo': d.get('archivo', ''),
                'aviso': d.get('aviso', ''),
            })
    campos_capacitacion = ['curso', 'orden', 'actor', 'serie', 'titulo', 'archivo', 'aviso']
    with open(os.path.join(motor.SALIDA, 'capacitacion.csv'), 'w', encoding='utf-8-sig', newline='') as f:
        w = csv.DictWriter(f, fieldnames=campos_capacitacion)
        w.writeheader()
        w.writerows(filas_capacitacion)


def main(args):
    solo_voz = '--solo-voz' in args
    # --horizontal o --vertical generan solo esa versión; sin ellas salen las dos.
    formatos = [f for f in ('horizontal', 'vertical') if '--' + f in args] or ['horizontal', 'vertical']
    args = [a for a in args if not a.startswith('--')]
    todos = guiones()
    if not args:
        for g in todos:
            print(os.path.relpath(g, GUIONES))
        return 0
    elegidos = todos if args == ['todos'] else [g for g in todos if any(os.path.basename(g).startswith(a) or os.path.relpath(g, GUIONES).replace(os.sep, '/').startswith(a.replace(os.sep, '/')) for a in args)]
    if not elegidos:
        print('Ningún guion coincide.')
        return 1
    fallas = 0
    for g in elegidos:
        t = time.time()
        nombre = os.path.relpath(g, GUIONES)
        try:
            salida = motor.generar(g, solo_voz=solo_voz, formatos=formatos)
            print('ok   %-55s %5.0f s  %s' % (nombre, time.time() - t, ' · '.join(salida) if salida else '(solo voz)'))
        except Exception as e:  # un guion roto no detiene a los demás; el mensaje dice qué paso falló
            fallas += 1
            print('FALLA %s: %s' % (nombre, e))
    catalogo()
    return 1 if fallas else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))

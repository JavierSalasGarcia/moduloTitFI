"""Genera los tutoriales en video de Traza FI (docs/TUTORIALES_VIDEO.md).

    python tools/tutoriales/generar.py                    lista los guiones
    python tools/tutoriales/generar.py todos              genera todos
    python tools/tutoriales/generar.py 01_crear 02_res    genera los guiones cuyo nombre empiece así
    python tools/tutoriales/generar.py --solo-voz todos   solo sintetiza las voces (para escuchar el guion)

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


def catalogo():
    """tutoriales_youtube/catalogo.csv: un renglón por video, para armar listas de reproducción por curso."""
    import csv
    import json
    filas = []
    for m in sorted(glob.glob(os.path.join(motor.SALIDA, '**', '*.json'), recursive=True)):
        if '_trabajo' in m:
            continue
        d = json.load(open(m, encoding='utf-8'))
        d['archivo'] = os.path.relpath(m[:-5] + '.mp4', motor.SALIDA).replace('\\', '/')
        d['cursos'] = ', '.join(d.get('cursos') or [])
        filas.append(d)
    campos = ['actor', 'actor_titulo', 'modulo', 'modulo_titulo', 'id', 'titulo', 'subtitulo', 'cursos', 'archivo']
    with open(os.path.join(motor.SALIDA, 'catalogo.csv'), 'w', encoding='utf-8-sig', newline='') as f:
        w = csv.DictWriter(f, fieldnames=campos, extrasaction='ignore')
        w.writeheader()
        w.writerows(filas)


def main(args):
    solo_voz = '--solo-voz' in args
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
            salida = motor.generar(g, solo_voz=solo_voz)
            print('ok   %-55s %5.0f s  %s' % (nombre, time.time() - t, salida or '(solo voz)'))
        except Exception as e:  # un guion roto no detiene a los demás; el mensaje dice qué paso falló
            fallas += 1
            print('FALLA %s: %s' % (nombre, e))
    catalogo()
    return 1 if fallas else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))

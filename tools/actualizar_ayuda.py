#!/usr/bin/env python3
"""Tubería única de la ayuda del sitio (docs/MANUAL.md, docs/AYUDA_VIDEOS.md).

SE CORRE A PROPÓSITO. La ayuda NO se actualiza sola al publicar el sitio: muchas veces un módulo o una función
están a medio hacer, y no queremos que su manual se publique antes de tiempo. Por eso esta tubería es un comando
que el responsable ejecuta cuando quiere que la ayuda refleje el estado actual.

Qué hace, en orden, y qué CAMBIO detecta (comparando contra el último commit = lo que cambió desde la última vez):

  1. Menú (opcional, --catalogo): vuelve a exportar el menú por rol desde el servidor e informa qué opciones se
     agregaron, se quitaron o se movieron.
  2. Textos: regenera narraciones.json (desde los guiones) y guias.json. Informa qué párrafos cambiaron de texto
     y, por tanto, qué VIDEOS hay que REGRABAR con la voz del Subdirector (y cuáles de esos ya no tienen toma).
  3. Capturas de pasos: toma solo las que faltan (capturas.py --faltantes) y limpia las huérfanas.
  4. Pantallas por rol: toma solo las que faltan (pantallas.py --faltantes), entrando con la cuenta de cada rol.
  5. PDF: verifica (0 errores) y rehace y publica los PDF (generar.py --publicar). Es el ÚNICO paso que sube algo.

Uso:
  python tools/actualizar_ayuda.py                 # todo (sin --catalogo); rehace y publica los PDF
  python tools/actualizar_ayuda.py --catalogo      # además vuelve a exportar el menú del servidor
  python tools/actualizar_ayuda.py --sin-pdf       # no rehace ni publica los PDF (solo deja fuentes y capturas al día)
  python tools/actualizar_ayuda.py --solo-detectar # NO cambia nada: solo informa qué cambió y qué habría que regrabar
  python tools/actualizar_ayuda.py --roles profesor,titular   # limita las pantallas por rol a esos roles

Variables de entorno (igual que las herramientas que encadena):
  TUTORIALES_BASE   dirección del sitio local (p. ej. http://localhost:8090/)
  TUTORIALES_CANAL  canal de Playwright (p. ej. chrome)
  MANUAL_CLAVE      contraseña común de las cuentas de prueba locales (para pantallas.py)
"""
import json
import os
import subprocess
import sys

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PY = sys.executable
NARRA = 'app/Modules/VozTutoriales/narraciones.json'
GUIAS = 'app/Modules/Manual/datos/guias.json'
CATALOGO = 'tools/manual_sitio/catalogo.json'
VOZ_GRABADA = os.path.join(RAIZ, 'tools', 'tutoriales', 'voces', 'grabada')


def correr(cmd, titulo):
    print('\n\033[1m· ' + titulo + '\033[0m')
    r = subprocess.run([PY, '-X', 'utf8'] + cmd, cwd=RAIZ)
    if r.returncode != 0:
        print('  (terminó con código %d; sigo con lo demás)' % r.returncode)
    return r.returncode == 0


def head_json(ruta):
    """El contenido de un archivo tal como está en el último commit (la línea base de 'qué cambió'). {} si no existe."""
    r = subprocess.run(['git', 'show', 'HEAD:' + ruta], cwd=RAIZ, capture_output=True, text=True, encoding='utf-8')
    if r.returncode != 0:
        return None
    try:
        return json.loads(r.stdout)
    except Exception:
        return None


def leer_json(ruta):
    p = os.path.join(RAIZ, ruta)
    return json.load(open(p, encoding='utf-8')) if os.path.isfile(p) else None


def claves_por_video(narra):
    """{clave_de_video: (titulo, {clave_parrafo: texto})} a partir de narraciones.json."""
    r = {}
    for v in (narra or {}).get('videos', []):
        r[v.get('numero', v.get('guion', '?'))] = (
            v.get('titulo', ''),
            {p['clave']: p['texto'] for p in v.get('parrafos', [])},
        )
    return r


def lista_regrabar(antes, ahora):
    """Videos con párrafos cuyo texto cambió (clave nueva que no estaba antes) = lo que hay que regrabar."""
    a = claves_por_video(antes)
    b = claves_por_video(ahora)
    salida = []
    for vid, (titulo, pars) in b.items():
        viejas = set(a.get(vid, ('', {}))[1])
        nuevas = [c for c in pars if c not in viejas]
        if nuevas:
            sin_toma = [c for c in nuevas if not os.path.isfile(os.path.join(VOZ_GRABADA, c + '.wav'))]
            salida.append((titulo, len(nuevas), len(sin_toma)))
    return salida


def diff_catalogo(antes, ahora):
    """Opciones de menú agregadas/quitadas por rol (clave = 'rol: ruta · titulo')."""
    def opciones(cat):
        s = set()
        for rol, items in (cat or {}).get('roles', {}).items():
            for i in items:
                s.add('%s: %s · %s' % (rol, i.get('ruta', ''), i.get('titulo', '')))
        return s
    a, b = opciones(antes), opciones(ahora)
    return sorted(b - a), sorted(a - b)


def main():
    args = sys.argv[1:]
    solo_detectar = '--solo-detectar' in args
    sin_pdf = '--sin-pdf' in args
    con_catalogo = '--catalogo' in args
    roles = ''
    if '--roles' in args:
        i = args.index('--roles')
        roles = args[i + 1] if i + 1 < len(args) else ''

    print('\033[1mTubería de la ayuda\033[0m  (se corre a propósito; la ayuda no se actualiza sola)')
    if solo_detectar:
        print('Modo SOLO DETECTAR: no se cambia ni se sube nada.')

    # Línea base: el estado del último commit.
    narra_antes = head_json(NARRA)
    cat_antes = head_json(CATALOGO)

    # 1) Menú (opcional).
    if con_catalogo and not solo_detectar:
        correr(['tools/manual_sitio/generar.py', '--catalogo'], 'Menú: re-exportar el catálogo del servidor')
    cat_ahora = leer_json(CATALOGO)
    if con_catalogo:
        agregadas, quitadas = diff_catalogo(cat_antes, cat_ahora)
        print('  Menú — opciones nuevas: %d · quitadas: %d' % (len(agregadas), len(quitadas)))
        for x in agregadas[:40]:
            print('    + ' + x)
        for x in quitadas[:40]:
            print('    - ' + x)

    # 2) Textos: regenerar narraciones.json y guias.json.
    if not solo_detectar:
        correr(['tools/tutoriales/narraciones.py'], 'Textos: regenerar narraciones.json desde los guiones')
        correr(['tools/manual_sitio/guias.py'], 'Textos: regenerar guias.json')
    narra_ahora = leer_json(NARRA)

    # 3) Capturas de pasos.
    if not solo_detectar:
        correr(['tools/manual_sitio/capturas.py', '--faltantes'], 'Capturas de pasos: tomar las que faltan')
        correr(['tools/manual_sitio/capturas.py', '--limpiar'], 'Capturas de pasos: limpiar huérfanas')

    # 4) Pantallas por rol.
    if not solo_detectar:
        cmd = ['tools/manual_sitio/pantallas.py', '--faltantes']
        if roles:
            cmd += roles.split(',')
        correr(cmd, 'Pantallas por rol: tomar las que faltan')

    # 5) PDF.
    if not solo_detectar:
        correr(['tools/manual_sitio/generar.py', '--verificar'], 'PDF: verificar que el contenido esté al día')
        if not sin_pdf:
            correr(['tools/manual_sitio/generar.py', '--publicar'], 'PDF: rehacer y publicar los PDF')

    # Resumen final: qué hay que REGRABAR (lo que de verdad necesita la voz del Subdirector).
    regrabar = lista_regrabar(narra_antes, narra_ahora)
    print('\n\033[1m================ Resumen ================\033[0m')
    if regrabar:
        total = sum(n for _, n, _ in regrabar)
        print('VIDEOS A REGRABAR (párrafos cuyo texto cambió desde el último commit): %d párrafos en %d videos' % (total, len(regrabar)))
        for titulo, n, sin in regrabar:
            print('  · %s — %d párrafo(s)%s' % (titulo, n, (' (%d aún sin toma)' % sin) if sin else ''))
        print('Esos párrafos aparecen con el texto nuevo en «Grabar la voz de los tutoriales».')
    else:
        print('No hay párrafos nuevos: no hay nada que regrabar.')
    if not solo_detectar and not sin_pdf:
        print('\nLos PDF se rehicieron y se publicaron. Falta: hacer commit de app/Modules/Manual, public/assets/manual')
        print('y los guiones/tramos que hayas tocado, y correr `python tools/subir/subir.py publicar`.')
    print('========================================')


if __name__ == '__main__':
    main()

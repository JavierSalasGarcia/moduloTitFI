"""Graba la animación conceptual del promocional «¿Para qué existe Traza FI?» (promo.html) como video.

    python tools/tutoriales/promocionales/animacion/render.py                   borrador mudo con el texto abajo, a ritmo estimado
    python tools/tutoriales/promocionales/animacion/render.py --voz <carpeta>   con la voz grabada: <clave>.wav por párrafo
    python tools/tutoriales/promocionales/animacion/render.py --fotos 8 20 33   solo esas imágenes (segundos), para revisar
    python tools/tutoriales/promocionales/animacion/render.py --estilo claro    con otra plantilla de estilos.js (por omisión, «estilo oscuro»)

Cada escena dura lo que su párrafo: con --voz, lo que dura la toma; sin voz, según el número de palabras. La carpeta de --voz es
la que deja tools/tutoriales/voz_grabada.py (grabada/<clave>.wav). Sale en output/promocional/ (no se versiona).
"""
import argparse
import json
import os
import subprocess
import sys
import wave

from playwright.sync_api import sync_playwright

AQUI = os.path.dirname(os.path.abspath(__file__))
RAIZ = os.path.abspath(os.path.join(AQUI, '..', '..', '..', '..'))
SALIDA = os.path.join(RAIZ, 'output', 'promocional')
FPS = 30
PALABRAS_POR_SEGUNDO = 2.35
PAUSA = 0.7      # silencio entre párrafos
CIERRE = 3.5     # la última imagen se queda


def guion(voz):
    videos = json.load(open(os.path.join(RAIZ, 'app', 'Modules', 'VozTutoriales', 'narraciones.json'), encoding='utf-8'))['videos']
    parrafos = next(v for v in videos if v['numero'] == 'P1')['parrafos']
    salida = []
    for i, p in enumerate(parrafos):
        if voz:
            with wave.open(os.path.join(voz, p['clave'] + '.wav')) as w:
                habla = w.getnframes() / w.getframerate()
        else:
            habla = max(2.8, len(p['texto'].split()) / PALABRAS_POR_SEGUNDO)
        cola = CIERRE if i == len(parrafos) - 1 else PAUSA
        salida.append({'texto': p['texto'], 'clave': p['clave'], 'dur': round(habla + cola, 3), 'cola': cola})
    return salida


def main():
    a = argparse.ArgumentParser()
    a.add_argument('--voz')
    a.add_argument('--fotos', nargs='*', type=float)
    a.add_argument('--sin-texto', action='store_true')
    a.add_argument('--estilo', default='estilo oscuro', help='plantilla de estilos.js: «estilo oscuro» (la elegida), «claro», «claro texto grande», «oscuro texto normal»')
    o = a.parse_args()
    g = guion(o.voz)
    lema = o.estilo.replace(' ', '_')
    os.makedirs(SALIDA, exist_ok=True)
    with sync_playwright() as pw:
        nav = pw.chromium.launch(channel=os.environ.get('TUTORIALES_CANAL', 'chrome'))
        pag = nav.new_page(viewport={'width': 1920, 'height': 1080})
        errores = []
        pag.on('console', lambda m: errores.append(m.text) if m.type == 'error' else None)
        pag.on('pageerror', lambda e: errores.append(str(e)))
        pag.goto('file:///' + os.path.join(AQUI, 'promo.html').replace('\\', '/'))
        pag.evaluate("Promise.all([document.fonts.load('400 20px \"DM Sans\"'), document.fonts.load('700 20px \"DM Sans\"')])")
        total = pag.evaluate('([g, s, v]) => preparar(g, s, v)', [g, not o.voz and not o.sin_texto, o.estilo])
        print('Duración: %d:%04.1f, %d escenas' % (total // 60, total % 60, len(g)))
        m = pag.evaluate('revisarMargenes()')
        print('Márgenes: %d leyendas y %d renglones revisados; fuera: %s' % (m['textos'], m['renglones'], m['fuera'] or 'ninguno'))
        if o.fotos is not None:
            inicio, t = [], 0
            for p in g:
                inicio.append(t)
                t += p['dur']
            for s in (o.fotos or [i + p['dur'] * .8 for i, p in zip(inicio, g)]):
                pag.evaluate('t => pintar(t)', s)
                pag.screenshot(path=os.path.join(SALIDA, 'foto_%s_%06.1f.jpg' % (lema, s)), type='jpeg', quality=80)
            print('\n'.join(sorted(set(errores))) or 'Sin errores')
            return
        mudo = os.path.join(SALIDA, '_mudo_%s.mp4' % lema)
        ff = subprocess.Popen(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', str(FPS), '-c:v', 'mjpeg', '-i', '-',
                               '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '18', '-preset', 'medium', mudo], stdin=subprocess.PIPE)
        cuadros = int(total * FPS)
        for n in range(cuadros):
            pag.evaluate('t => pintar(t)', n / FPS)
            ff.stdin.write(pag.screenshot(type='jpeg', quality=92))
            if n % 300 == 0:
                print('  %d de %d cuadros' % (n, cuadros), flush=True)
        ff.stdin.close()
        ff.wait()
        nav.close()
    if errores:
        print('Errores de la página:\n' + '\n'.join(sorted(set(errores))))
    if not o.voz:
        final = os.path.join(SALIDA, 'para_que_existe_traza_fi_borrador_%s.mp4' % lema)
        os.replace(mudo, final)
    else:
        lista = os.path.join(SALIDA, '_voz.txt')
        with open(lista, 'w', encoding='utf-8') as f:
            for p in g:
                f.write("file '%s'\nfile '%s'\n" % (os.path.join(o.voz, p['clave'] + '.wav').replace('\\', '/'), _silencio(p['cola']).replace('\\', '/')))
        final = os.path.join(SALIDA, 'para_que_existe_traza_fi_%s.mp4' % lema)
        subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-i', mudo, '-f', 'concat', '-safe', '0', '-i', lista, '-c:v', 'copy', '-c:a', 'aac',
                        '-b:a', '192k', '-shortest', final], check=True)
        os.remove(mudo)
    print(final)


def _silencio(segundos):
    ruta = os.path.join(SALIDA, '_silencio_%s.wav' % str(segundos).replace('.', '_'))
    if not os.path.exists(ruta):
        subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=mono', '-t', str(segundos), '-c:a', 'pcm_s16le', ruta], check=True)
    return ruta


if __name__ == '__main__':
    sys.exit(main())

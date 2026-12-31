"""Pone música de fondo a un tutorial terminado y acorta sus pausas (docs/TUTORIALES_VIDEO.md, «Música y pausas»).

    python tools/tutoriales/musica.py <pista.mp3> <video.mp4> [<video.mp4> ...]

No toca el original: escribe la copia, con su .srt corregido, en tutoriales_youtube/_con_musica/<misma ruta>.
Si la pista dura menos que el video, se repite.
La voz no se acelera ni se procesa (acelerarla suena robótico): solo se recortan los silencios y la imagen los sigue.
Requiere ffmpeg en el PATH y numpy.
"""
import json
import os
import re
import shutil
import subprocess as sp
import sys
import tempfile

import numpy as np

R = 48000                    # muestras por segundo
FPS = 30
PASO = R // 100              # 10 ms, para buscar silencios
SILENCIO = -50.0             # dB: por debajo no hay voz ni efectos
PAUSA, RESTO = 0.4, 0.2      # de cada silencio quedan 0.4 s y el 20 % de lo que pase de ahí
CON_VOZ, SIN_VOZ = -34.0, -24.5   # volumen de la música (dB) mientras se habla y en las pausas; aprobado el 2026-12-30
CRUCE = 4.0                  # segundos de fundido cruzado cuando la pista se repite
FINAL = 3.0                  # segundos de desvanecido
RAIZ = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'tutoriales_youtube')


def leer_audio(archivo, canales, filtro='anull'):
    b = sp.run(['ffmpeg', '-v', 'error', '-i', archivo, '-vn', '-af', filtro, '-ac', str(canales), '-ar', str(R),
                '-f', 'f32le', '-'], capture_output=True, check=True).stdout
    return np.frombuffer(b, np.float32).reshape(-1, canales).astype(np.float64)


def nivel(x, paso):
    n = len(x) // paso
    return np.sqrt((x[:n * paso].reshape(n, -1) ** 2).mean(1) + 1e-12)


def suavizar(a, segundos):       # a trae un valor cada 50 ms
    k = int(segundos * 20) | 1
    w = np.hanning(k + 2)[1:-1]
    return np.convolve(np.pad(a, k // 2, 'edge'), w / w.sum(), 'valid')


def acortar(voz):
    """Devuelve la voz sin silencios largos y los pares (segundo original, segundo nuevo)."""
    bajo = 20 * np.log10(nivel(voz, PASO)) < SILENCIO
    d = np.diff(np.r_[0, bajo.astype(int), 0])
    viejo, nuevo, trozos, desde = [0.0], [0.0], [], 0
    for a, b in zip(np.where(d == 1)[0], np.where(d == -1)[0]):
        largo = (b - a) / 100
        if largo <= 0.5 or b >= len(bajo) - 1:
            continue
        queda = PAUSA + (largo - PAUSA) * RESTO
        inicio = nuevo[-1] + a / 100 - viejo[-1]
        viejo += [a / 100, b / 100]
        nuevo += [inicio, inicio + queda]
        n = round(queda * R)
        m = n // 2
        trozos += [voz[desde:a * PASO + m]]
        desde = b * PASO - (n - m)
    trozos.append(voz[desde:])
    total = len(voz) / R
    viejo.append(total)
    nuevo.append(nuevo[-1] + total - viejo[-2])
    return np.concatenate(trozos), viejo, nuevo


def alargar(mus, n):
    """Repite la pista hasta cubrir n muestras; cada vuelta entra con un fundido cruzado, sin el inicio ni el final apagados."""
    if len(mus) >= n:
        return mus
    db = 20 * np.log10(nivel(mus, R))
    fuerte = np.flatnonzero(db > np.median(db) - 4)
    fin = (fuerte[-1] + 1) * R
    vuelta, c = mus[fuerte[0] * R:fin], int(CRUCE * R)
    sube = np.sin(np.linspace(0, np.pi / 2, c))[:, None]
    r = mus[:fin]
    while len(r) < n:
        r = np.concatenate([r[:-c], r[-c:] * sube[::-1] + vuelta[:c] * sube, vuelta[c:]])
    return r


def con_musica(voz, pista):
    mus = leer_audio(pista, 2, 'highpass=f=110,equalizer=f=1800:t=q:w=0.7:g=-5')
    n = len(voz)
    mus = alargar(mus, n + R)[:n]
    h = R // 20
    parejo = -20 * np.log10(suavizar(nivel(mus, h) ** 2, 6) ** .5)      # empareja los cambios de volumen de la pista
    habla = 20 * np.log10(nivel(voz, h)) > -38
    i = np.flatnonzero(habla)
    for p, q in zip(i[:-1], i[1:]):
        if q - p < 18:                                                  # un respiro de menos de 0.9 s no sube la música
            habla[p:q] = True
    habla = np.convolve(habla, np.ones(11), 'same') > 0
    fondo = suavizar(np.where(habla, CON_VOZ, SIN_VOZ), 0.7)
    d = min(len(parejo), len(fondo))
    g = 10 ** (np.interp(np.arange(n) / h, np.arange(d) + .5, parejo[:d] + fondo[:d]) / 20)
    f = int(FINAL * R)
    g[-f:] *= np.cos(np.linspace(0, np.pi / 2, f))
    g[:R // 2] *= np.linspace(0, 1, R // 2)
    x = voz + mus * g[:, None]
    a = np.abs(x)
    return np.where(a > .8, np.sign(x) * (.8 + .14 * np.tanh((a - .8) / .14)), x)      # sin saturar


def subtitulos(origen, destino, viejo, nuevo):
    def mover(m):
        h, mi, s, ms = (int(v) for v in m.groups())
        t = round(float(np.interp(h * 3600 + mi * 60 + s + ms / 1000, viejo, nuevo)) * 1000)
        return '%02d:%02d:%02d,%03d' % (t // 3600000, t // 60000 % 60, t // 1000 % 60, t % 1000)
    with open(origen, encoding='utf-8') as f:
        texto = f.read()
    with open(destino, 'w', encoding='utf-8') as f:
        f.write(re.sub(r'(\d\d):(\d\d):(\d\d),(\d{3})', mover, texto))


def procesar(pista, video):
    destino = os.path.join(RAIZ, '_con_musica', os.path.relpath(os.path.abspath(video), os.path.abspath(RAIZ)))
    os.makedirs(os.path.dirname(destino), exist_ok=True)
    voz, viejo, nuevo = acortar(leer_audio(video, 1)[:, 0])
    ancho, alto = (int(v) for v in sp.run(
        ['ffprobe', '-v', 'error', '-select_streams', 'v', '-show_entries', 'stream=width,height', '-of', 'csv=p=0', video],
        capture_output=True, text=True, check=True).stdout.strip().split(',')[:2])
    cuadro = ancho * alto * 3 // 2
    cuadros = np.floor(np.interp((np.arange(int(len(voz) / R * FPS)) + .5) / FPS, nuevo, viejo) * FPS).astype(int)
    with tempfile.TemporaryDirectory() as tmp:
        audio = os.path.join(tmp, 'audio.f32')
        con_musica(voz[:, None], pista).astype(np.float32).tofile(audio)
        # yuvj420p y color_range pc: los originales usan el rango completo; con otro se pierden los grises claros.
        entra = sp.Popen(['ffmpeg', '-v', 'error', '-i', video, '-an', '-pix_fmt', 'yuvj420p', '-f', 'rawvideo', '-'],
                         stdout=sp.PIPE, bufsize=10 ** 7)
        sale = sp.Popen(['ffmpeg', '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'yuvj420p', '-s', '%dx%d' % (ancho, alto),
                         '-r', str(FPS), '-i', '-', '-f', 'f32le', '-ar', str(R), '-ac', '2', '-i', audio,
                         '-c:v', 'libx264', '-preset', 'medium', '-crf', '18', '-pix_fmt', 'yuvj420p', '-color_range', 'pc',
                         '-threads', '4', '-c:a', 'aac', '-b:a', '192k', '-movflags', '+faststart', destino],
                        stdin=sp.PIPE, bufsize=10 ** 7)
        leidos, imagen = -1, None
        for k in cuadros:
            while leidos < k:
                z = entra.stdout.read(cuadro)
                if len(z) < cuadro:
                    break
                imagen, leidos = z, leidos + 1
            sale.stdin.write(imagen)
        sale.stdin.close()
        entra.kill()
        if sale.wait():
            raise SystemExit('No se pudo escribir ' + destino)
    base = os.path.splitext(video)[0]
    if os.path.exists(base + '.srt'):
        subtitulos(base + '.srt', os.path.splitext(destino)[0] + '.srt', viejo, nuevo)
    if os.path.exists(base + '.txt'):
        shutil.copyfile(base + '.txt', os.path.splitext(destino)[0] + '.txt')
    with open(os.path.splitext(destino)[0] + '_pausas.json', 'w', encoding='utf-8') as f:
        json.dump({'original': [float(v) for v in viejo], 'nuevo': [float(v) for v in nuevo]}, f)
    print('%s: %d pausas, %.1f s -> %.1f s' % (os.path.basename(video), len(viejo) // 2 - 1, viejo[-1], nuevo[-1]), flush=True)


if __name__ == '__main__':
    if len(sys.argv) < 3:
        raise SystemExit(__doc__)
    for v in sys.argv[2:]:
        procesar(sys.argv[1], v)

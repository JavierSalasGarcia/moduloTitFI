"""Trae de Traza FI las tomas de voz del Subdirector Académico y las deja listas para el motor (docs/TUTORIALES_VIDEO.md).

Las tomas se graban en /herramientas/voz-tutoriales (módulo VozTutoriales) y quedan en storage/tutoriales_voz/<clave>.<webm|m4a|ogg>
del servidor. Este script:
  1. baja por FTP (con tools/subir/subir.py) las tomas nuevas o cambiadas a ../trazafi-tutoriales-voces/grabada/crudo/;
  2. le aplica la mejora de estudio (voz_estudio.py: sin ruido, ecualizada, −14 LUFS) y recorta el silencio del principio y del
     final; la deja en grabada/<clave>.wav, 48 kHz, mono, 16 bits (motor.VozGrabada la usa);
  3. con Whisper comprueba que lo dicho coincide con el texto del párrafo y avisa si falta o sobra algo;
  4. dice, por video, si ya está completo (todos sus párrafos grabados) o qué párrafos faltan.

  python tools/tutoriales/voz_grabada.py            baja, limpia, verifica e informa
  python tools/tutoriales/voz_grabada.py --local    lo mismo con storage/tutoriales_voz de esta copia (pruebas)
"""
import concurrent.futures as cf
import json
import os
import re
import subprocess
import sys
import wave

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
import motor  # noqa: E402

CRUDO = os.path.join(motor.VOZ_GRABADA, 'crudo')
# storage/ vive fuera de public_html; con ruta absoluta porque el servidor no lista carpetas con «../».
REMOTA = '/storage/tutoriales_voz/'
CATALOGO = os.path.join(motor.RAIZ, 'app', 'Modules', 'VozTutoriales', 'narraciones.json')
# Solo sirve para decidir dónde se recorta: lo que se oye en el video es la versión de estudio, cortada en el mismo punto.
FILTROS = ('highpass=f=70,lowpass=f=12000,afftdn=nr=12:nf=-40:tn=1,'
           # Solo se quita el silencio largo de los bordes, con margen (0.25 s antes de la primera palabra y 0.4 s
           # después de la última) para no comerse consonantes suaves; dentro del párrafo no se corta nada.
           'silenceremove=start_periods=1:start_threshold=-50dB:start_silence=0.25,areverse,'
           'silenceremove=start_periods=1:start_threshold=-50dB:start_silence=0.4,areverse,'
           'loudnorm=I=-18:TP=-1.5:LRA=11')


def traer(local, borrar_viejas=True):
    """Copia a CRUDO las tomas cuyo .json cambió. Devuelve {clave: metadatos}."""
    os.makedirs(CRUDO, exist_ok=True)
    if local:
        carpeta = os.path.join(motor.RAIZ, 'storage', 'tutoriales_voz')
        nombres = os.listdir(carpeta) if os.path.isdir(carpeta) else []
        leer = lambda n: open(os.path.join(carpeta, n), 'rb').read()  # noqa: E731
        f = None
    else:
        sys.path.insert(0, os.path.join(motor.RAIZ, 'tools', 'subir'))
        import subir
        f = subir.conectar()
        nombres = [n for n, at in f.mlsd(REMOTA.rstrip('/')) if at.get('type') == 'file']
        leidos = [0]

        def leer(n):
            # El servidor corta la conexión tras unos cientos de operaciones: se renueva antes.
            leidos[0] += 1
            if leidos[0] % 60 == 0:
                subir.reconectar(f)
            return subir.leer_remoto(f, REMOTA + n)
    tomas, nuevas = {}, 0
    for n in sorted(x for x in nombres if x.endswith('.json')):
        clave = n[:-5]
        meta_txt = leer(n)
        if not meta_txt:
            continue
        meta = json.loads(meta_txt.decode('utf-8'))
        tomas[clave] = meta
        local_meta = os.path.join(CRUDO, n)
        crudo = os.path.join(CRUDO, clave + '.' + meta['ext'])
        if os.path.exists(local_meta) and os.path.exists(crudo) and open(local_meta, 'rb').read() == meta_txt:
            continue
        datos = leer(clave + '.' + meta['ext'])
        if not datos:
            print('  no pude bajar la toma ' + clave)
            continue
        open(crudo, 'wb').write(datos)
        open(local_meta, 'wb').write(meta_txt)
        wav = os.path.join(motor.VOZ_GRABADA, clave + '.wav')
        if os.path.exists(wav):
            os.remove(wav)                     # la toma cambió: se vuelve a limpiar
        nuevas += 1
    if f:
        f.quit()
    if tomas and borrar_viejas:
        depurar(tomas)
    print('%d tomas en Traza FI, %d nuevas o cambiadas' % (len(tomas), nuevas))
    return tomas


def depurar(tomas):
    """Borra de esta computadora el audio de los textos que cambiaron: su toma ya no está en Traza FI ni en el catálogo."""
    vigentes = {p['clave'] for v in json.load(open(CATALOGO, encoding='utf-8'))['videos'] for p in v['parrafos']} | set(tomas)
    viejas = {n[:-5] for n in os.listdir(CRUDO) if re.fullmatch(r'[0-9a-f]{16}\.json', n)} - vigentes
    for carpeta in (CRUDO, motor.VOZ_GRABADA):
        for n in os.listdir(carpeta):
            if n.split('.')[0] in viejas:
                os.remove(os.path.join(carpeta, n))
    if viejas:
        print('%d tomas de textos que cambiaron, borradas de esta computadora' % len(viejas))


RELIMPIAR = '--relimpiar' in sys.argv     # vuelve a limpiar todas las tomas (p. ej. al cambiar FILTROS)


def limpiar(clave, meta):
    wav = os.path.join(motor.VOZ_GRABADA, clave + '.wav')
    if os.path.exists(wav) and not RELIMPIAR:
        return wav, False
    palabras = os.path.join(motor.VOZ_GRABADA, clave + '.palabras.json')
    if os.path.exists(palabras):
        os.remove(palabras)                    # los tiempos por palabra eran de la toma anterior
    import voz_estudio
    crudo = os.path.join(CRUDO, clave + '.' + meta['ext'])
    estudio, corte = wav + '.estudio.wav', wav + '.corte.wav'
    voz_estudio.procesar(crudo, estudio)
    subprocess.run([motor.FFMPEG, '-y', '-loglevel', 'error', '-i', crudo, '-af', FILTROS, '-ar', '48000', '-ac', '1',
                    '-c:a', 'pcm_s16le', corte], check=True)
    recortar(estudio, corte, wav + '.tmp.wav')
    os.remove(estudio)
    os.remove(corte)
    os.replace(wav + '.tmp.wav', wav)
    return wav, True


def recortar(completa, corte, salida):
    """Escribe el tramo de `completa` que corresponde a `corte` (la misma toma sin los silencios de los bordes)."""
    import numpy as np

    def leer(ruta):
        with wave.open(ruta) as w:
            return np.frombuffer(w.readframes(w.getnframes()), dtype='<i2')
    a, b = leer(completa), leer(corte)
    n = 1 << (len(a) + len(b)).bit_length()
    # Solo se compara la voz (150 a 1000 Hz): la ecualización cambia lo demás.
    banda = (np.fft.rfftfreq(n, 1 / 48000) > 150) & (np.fft.rfftfreq(n, 1 / 48000) < 1000)
    c = np.fft.irfft(np.fft.rfft(a.astype(np.float64), n) * np.conj(np.fft.rfft(b.astype(np.float64), n)) * banda, n)
    i = int(np.argmax(c))
    i = i - n if i > len(a) else i             # el corte puede empezar unos milisegundos antes que la toma
    x = np.zeros(len(b), '<i2')
    tramo = a[max(0, i):max(0, i + len(b))]
    x[max(0, -i):max(0, -i) + len(tramo)] = tramo
    with wave.open(salida, 'wb') as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(48000)
        w.writeframes(x.tobytes())


def main(argv):
    os.makedirs(motor.VOZ_GRABADA, exist_ok=True)
    tomas = traer('--local' in argv)
    verificador = motor.VozChatterbox.__new__(motor.VozChatterbox)
    verificador.whisper, verificador.env = None, dict(os.environ, PYTHONIOENCODING='utf-8')
    revisar = []
    with cf.ThreadPoolExecutor(4) as ex:
        limpias = [(meta, ex.submit(limpiar, clave, meta)) for clave, meta in tomas.items()]
    for meta, limpia in limpias:
        try:
            wav, nueva = limpia.result()
        except subprocess.CalledProcessError:
            print('  AVISO: no pude limpiar la toma de «%s»; grábala de nuevo' % meta['texto'][:70])
            continue
        if nueva:
            revisar.append((wav, meta['texto']))
    v = verificador._verificador() if revisar else None
    for wav, texto in revisar:
        if not v:
            break
        v.stdin.write(json.dumps({'wav': wav, 'textos': [texto, motor.para_voz(texto)]}) + '\n')
        v.stdin.flush()
        r = motor.VozChatterbox._leer(v)
        sim = float(r.get('similitud', 0))
        if sim < 0.85:
            print('  REVISAR (%.0f %%) «%s»\n      se oyó «%s»' % (sim * 100, texto[:90], r.get('oido', '')[:90]))
    if revisar and not v:
        print('  (sin Whisper: no se verificó lo dicho)')
    catalogo = json.load(open(CATALOGO, encoding='utf-8'))['videos']
    for video in catalogo:
        faltan = [i + 1 for i, p in enumerate(video['parrafos'])
                  if not os.path.exists(os.path.join(motor.VOZ_GRABADA, p['clave'] + '.wav'))]
        print('%-5s %-70s %s' % (video['numero'], video['titulo'][:70],
                                 'COMPLETO: ' + video['guion'] if not faltan else 'faltan párrafos ' + ', '.join(map(str, faltan))))
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))

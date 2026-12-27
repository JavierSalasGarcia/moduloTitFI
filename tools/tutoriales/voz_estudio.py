"""Versión «de estudio» de las tomas de voz del Subdirector Académico (docs/TUTORIALES_VIDEO.md, «Versión de estudio»).

Corre en la computadora del responsable; el audio no pasa por ningún servicio externo:
  1. baja de Traza FI las tomas nuevas (voz_grabada.traer);
  2. quita el ruido y la reverberación con DeepFilterNet 3, sin volver a generar la voz;
  3. ecualiza, suaviza las eses, comprime y sube el volumen a −14 LUFS con limitador de pico real (no satura);
  4. comprueba con Whisper que no se perdieron palabras;
  5. la sube a storage/tutoriales_voz/<clave>.estudio-<fecha de la toma>.m4a. La página muestra entonces el botón «Escuchar en estudio».

La toma original no se toca. Al volver a grabar un párrafo, el servidor borra su versión de estudio y hay que correr esto otra vez.

  python tools/tutoriales/voz_estudio.py               procesa y sube las que falten
  python tools/tutoriales/voz_estudio.py --rehacer     todas de nuevo (al cambiar EQ o el volumen)
  python tools/tutoriales/voz_estudio.py --sin-subir   solo las deja en ../trazafi-tutoriales-voces/grabada/estudio/
"""
import concurrent.futures as cf
import json
import os
import re
import subprocess
import sys
import tempfile
import wave

AQUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, AQUI)
sys.path.insert(0, os.path.join(os.path.dirname(AQUI), 'subir'))
import motor  # noqa: E402
import subir  # noqa: E402
import voz_grabada  # noqa: E402

# https://github.com/Rikorose/DeepFilterNet/releases (v0.5.6, un solo ejecutable con el modelo incluido)
LIMPIADOR = os.environ.get('TUTORIALES_DEEPFILTER', os.path.join(motor.VOCES, 'deepfilternet', 'deep-filter.exe'))
ESTUDIO = os.path.join(motor.VOZ_GRABADA, 'estudio')
REMOTA = voz_grabada.REMOTA
VOLUMEN = -14.0                                # LUFS, el nivel de YouTube
PICO = -1.5                                    # dBTP: margen para que el AAC no rebase 0
MARGEN = 4800                                  # muestras
# La voz llega con exceso de graves y medios-bajos, casi sin presencia (2 a 4 kHz) y con las eses (5 a 8 kHz) marcadas: se compensa. Las eses
# se controlan al final, comprimiendo solo la banda de 4.5 kHz en adelante, porque el compresor general las levanta.
EQ = ('highpass=f=75,equalizer=f=230:t=o:w=1.4:g=-3,equalizer=f=450:t=o:w=1:g=-2,equalizer=f=2700:t=o:w=1.5:g=6,'
      'equalizer=f=6500:t=o:w=1:g=-3,'
      'acompressor=threshold=-24dB:ratio=3:attack=8:release=140:knee=6,'
      'acrossover=split=4500:order=4th[bajos][altos];[altos]acompressor=threshold=-36dB:ratio=4:attack=1:release=50:knee=4[suaves];'
      '[bajos][suaves]amix=inputs=2:normalize=0')


def ff(*args):
    return subprocess.run([motor.FFMPEG, '-hide_banner', '-nostdin', '-y', *args], check=True, capture_output=True, text=True,
                          encoding='utf-8', errors='replace').stderr


def medir(ruta, antes=''):
    """(LUFS, pico real en dBTP)"""
    r = ff('-i', ruta, '-af', antes + 'ebur128=peak=true', '-f', 'null', '-')
    r = r[r.rindex('Summary:'):]
    return float(re.search(r'I:\s+(-?[\d.]+) LUFS', r)[1]), float(re.search(r'Peak:\s+(-?[\d.]+|-inf) dBFS', r)[1])


def nombre(clave, meta):
    return '%s.estudio-%s.m4a' % (clave, re.sub(r'\D', '', meta['fecha']))


def procesar(crudo, destino):
    """Limpia una toma y la deja en destino (.m4a o .wav de 48 kHz, mono, 16 bits), con la misma duración. Devuelve (LUFS, dBTP)."""
    with tempfile.TemporaryDirectory() as t:
        a, b, c = (os.path.join(t, x) for x in ('toma.wav', 'eq.wav', 'final.wav'))
        nivel = medir(crudo)[0]
        # DeepFilterNet se come los últimos 30 ms: se agrega un margen de silencio y se quita después.
        ff('-i', crudo, '-af', 'volume=%.2fdB,aresample=48000,apad=pad_len=%d' % (-22 - nivel, MARGEN), '-ar', '48000', '-ac', '1', '-c:a', 'pcm_s16le', a)
        with wave.open(a) as w:
            largo = w.getnframes() - MARGEN
        subprocess.run([LIMPIADOR, '-D', '--pf', '-o', os.path.join(t, 'limpio'), a], check=True, capture_output=True)
        ff('-i', os.path.join(t, 'limpio', 'toma.wav'), '-af', 'atrim=end_sample=%d,' % largo + EQ, '-c:a', 'pcm_f32le', b)
        ganancia = VOLUMEN - medir(b)[0]
        for _ in range(2):                     # la segunda vuelta repone lo que se llevó el limitador
            ff('-i', b, '-af', 'volume=%.2fdB,aresample=192000,alimiter=limit=%.4f:attack=4:release=60:level=false:latency=true,aresample=48000'
               % (ganancia, 10 ** (PICO / 20)), '-c:a', 'pcm_s24le', c)
            falta = VOLUMEN - medir(c)[0]
            if falta < 0.3:
                break
            ganancia += falta
        ext = os.path.splitext(destino)[1]
        tmp = destino + '.tmp' + ext
        ff('-i', c, *(['-c:a', 'pcm_s16le'] if ext == '.wav' else ['-c:a', 'aac', '-b:a', '160k', '-movflags', '+faststart']), tmp)
        os.replace(tmp, destino)
    return medir(destino)


def verificar(hechas):
    """Avisa si a Whisper le faltan palabras en la versión de estudio."""
    v = motor.VozChatterbox.__new__(motor.VozChatterbox)
    v.whisper, v.env = None, dict(os.environ, PYTHONIOENCODING='utf-8')
    p = v._verificador()
    if not p:
        print('  (sin Whisper: no se comprobó lo dicho)')
        return
    bien = 0
    for ruta, texto in hechas:
        p.stdin.write(json.dumps({'wav': ruta, 'textos': [texto, motor.para_voz(texto)]}) + '\n')
        p.stdin.flush()
        r = motor.VozChatterbox._leer(p)
        if float(r.get('similitud', 0)) < 0.85:
            print('  REVISAR (%.0f %%) %s «%s»' % (float(r.get('similitud', 0)) * 100, os.path.basename(ruta), texto[:80]))
        else:
            bien += 1
    print('%d de %d coinciden con su texto' % (bien, len(hechas)))


def main(argv):
    if not os.path.isfile(LIMPIADOR):
        sys.exit('Falta DeepFilterNet en ' + LIMPIADOR + ' (docs/TUTORIALES_VIDEO.md, «Versión de estudio»).')
    os.makedirs(ESTUDIO, exist_ok=True)
    tomas = voz_grabada.traer(False, borrar_viejas=False)
    hacer = [(k, m) for k, m in tomas.items() if '--rehacer' in argv or not os.path.isfile(os.path.join(ESTUDIO, nombre(k, m)))]
    hechas = []

    def una(km):
        k, m = km
        destino = os.path.join(ESTUDIO, nombre(k, m))
        return destino, m['texto'], procesar(os.path.join(voz_grabada.CRUDO, k + '.' + m['ext']), destino)

    with cf.ThreadPoolExecutor(3) as ex:
        for futuro, (k, _) in [(ex.submit(una, x), x) for x in hacer]:
            try:
                destino, texto, (lufs, pico) = futuro.result()
            except (subprocess.CalledProcessError, OSError, ValueError, TypeError) as e:
                print('  AVISO: no pude limpiar %s: %s' % (k, e))
                continue
            hechas.append((destino, texto))
            print('  %s  %.1f LUFS  pico %.1f dBTP%s' % (k, lufs, pico, '  ¡SATURA!' if pico > -0.1 else ''))
    print('%d tomas limpiadas' % len(hechas))
    if hechas:
        verificar(hechas)
    if '--sin-subir' in argv:
        return 0
    f = subir.conectar()
    # Se vuelve a leer el servidor: una toma pudo regrabarse mientras se limpiaba, y entonces su versión de estudio ya no vale.
    ya = {n for n, _ in f.mlsd(REMOTA.rstrip('/'))}
    f.quit()
    rehechas = {os.path.basename(r) for r, _ in hechas}
    faltan = [n for n in (nombre(k, m) for k, m in tomas.items() if k + '.json' in ya)
              if os.path.isfile(os.path.join(ESTUDIO, n)) and (n not in ya or n in rehechas)]

    def enviar(lote):
        if not lote:
            return
        c = subir.conectar()
        for n in lote:
            with open(os.path.join(ESTUDIO, n), 'rb') as fh:
                subir.subir_bytes(c, REMOTA + n, fh.read(), {'storage', 'storage/tutoriales_voz'})
        c.quit()

    with cf.ThreadPoolExecutor(4) as ex:       # cuatro conexiones; list() para que un error detenga el script
        list(ex.map(enviar, [faltan[i::4] for i in range(4)]))
    subidas = len(faltan)
    print('%d versiones de estudio subidas a Traza FI' % subidas)
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))

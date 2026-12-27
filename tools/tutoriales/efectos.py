"""Efectos de sonido de los videos tutoriales: se sintetizan aquí, sin archivos de terceros ni derechos de autor.

Son cuatro, cortos y por debajo de la voz: el clic del cursor, el tecleo, el cambio de lámina y la entrada de cada pieza de la lámina.
El motor anota en qué segundo se ve cada acción y `mezclar` los suma a la pista de voz (docs/TUTORIALES_VIDEO.md).
Para oírlos: python tools/tutoriales/efectos.py <carpeta>
"""
import os
import sys
import wave

import numpy as np

# Pico de cada efecto en dBFS cuando nadie habla; la voz queda alrededor de −14 LUFS, con picos cercanos a −1.5.
NIVEL = {'clic': -18.0, 'tecla': -27.0, 'pagina': -19.0, 'aparece': -23.0}
BAJO_LA_VOZ = 0.6       # cuánto baja un efecto que coincide con la voz
SEPARACION = 0.045      # dos efectos iguales más juntos que esto se oirían como un chasquido


def _pasa_bajas(x, tasa, corte):
    """Filtro suave por FFT (los efectos duran menos de medio segundo)."""
    f = np.fft.rfftfreq(len(x), 1 / tasa)
    return np.fft.irfft(np.fft.rfft(x) / (1 + (f / corte) ** 4), len(x))


def _t(segundos, tasa):
    return np.arange(int(segundos * tasa)) / tasa


def _golpe(tasa, dur, tono, caida, brillo, semilla):
    """Un toque seco: un tono grave que se apaga pronto y un poco de ruido filtrado."""
    t = _t(dur, tasa)
    ruido = _pasa_bajas(np.random.default_rng(semilla).standard_normal(len(t)), tasa, brillo)
    return (np.sin(2 * np.pi * tono * t) + 0.5 * ruido / np.abs(ruido).max()) * np.exp(-t / caida) * np.minimum(1, t / 0.001)


def _clic(tasa, n):
    baja, sube = _golpe(tasa, 0.05, 1150, 0.007, 5000, 1), _golpe(tasa, 0.04, 1500, 0.005, 6000, 2)
    x = np.zeros(int(0.13 * tasa))                       # presionar y soltar el botón
    x[:len(baja)] += baja
    i = int(0.07 * tasa)
    x[i:i + len(sube)] += 0.45 * sube
    return x


def _tecla(tasa, n):
    return _golpe(tasa, 0.045, 520 + 60 * (n * 7 % 5), 0.008, 3500, 10 + n % 5) * (0.8 + 0.2 * (n * 3 % 4) / 3)


def _pagina(tasa, n):
    t = _t(0.42, tasa)                                    # aire que sube y se va, como una hoja que pasa
    aire = np.random.default_rng(3).standard_normal(len(t))
    mezcla = t / t[-1]
    x = _pasa_bajas(aire, tasa, 700) * (1 - mezcla) + 0.5 * _pasa_bajas(aire, tasa, 2600) * mezcla
    return x * np.sin(np.pi * mezcla ** 0.7) ** 2


def _aparece(tasa, n):
    t = _t(0.34, tasa)                                    # una nota corta de madera; alterna dos para no cansar
    f = (587.33, 659.25)[n % 2]
    return (np.sin(2 * np.pi * f * t) + 0.25 * np.sin(4 * np.pi * f * t)) * np.exp(-t / 0.07) * np.minimum(1, t / 0.004)


FORMAS = {'clic': _clic, 'tecla': _tecla, 'pagina': _pagina, 'aparece': _aparece}


def efecto(tipo, tasa, n=0):
    """Muestras (−1 a 1) del efecto, ya a su nivel."""
    x = FORMAS[tipo](tasa, n)
    return x / np.abs(x).max() * 10 ** (NIVEL[tipo] / 20)


def mezclar(voz, tasa, sonidos):
    """Suma los efectos [(segundo, tipo)] a la pista de voz (PCM de 16 bits, mono). La voz no se toca."""
    x = np.frombuffer(bytes(voz), dtype='<i2').astype(np.float64) / 32768.0
    pista = np.zeros_like(x)
    ultimo, cuenta = {}, {}
    for s, tipo in sorted(sonidos):
        i = int(s * tasa)
        if i < 0 or i >= len(x) or s - ultimo.get(tipo, -1.0) < SEPARACION:
            continue
        ultimo[tipo] = s
        n = cuenta[tipo] = cuenta.get(tipo, -1) + 1
        e = efecto(tipo, tasa, n)[:len(x) - i]
        habla = np.sqrt((x[i:i + len(e)] ** 2).mean()) > 0.008
        pista[i:i + len(e)] += e * (BAJO_LA_VOZ if habla else 1.0)
    return (np.clip(x + pista, -1, 32767 / 32768) * 32768).astype('<i2').tobytes()


if __name__ == '__main__':
    carpeta = sys.argv[1]
    os.makedirs(carpeta, exist_ok=True)
    for tipo in FORMAS:
        with wave.open(os.path.join(carpeta, tipo + '.wav'), 'wb') as w:
            w.setnchannels(1)
            w.setsampwidth(2)
            w.setframerate(48000)
            w.writeframes(mezclar(np.zeros(48000 * 2, '<i2').tobytes(), 48000,
                                  [(0.2 + i * (0.11 if tipo == 'tecla' else 0.6), tipo) for i in range(8 if tipo == 'tecla' else 3)]))

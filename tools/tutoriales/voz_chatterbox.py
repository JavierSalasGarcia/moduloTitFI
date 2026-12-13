"""Servidor de voz Chatterbox para los tutoriales (docs/TUTORIALES_VIDEO.md).

Corre con el Python del entorno de Chatterbox (TUTORIALES_CHATTERBOX_PY), no con el del motor. Lee por la entrada
estándar líneas JSON {"texto": ..., "salida": ...}, escribe un WAV mono de 16 bits a 22 050 Hz y responde una línea
JSON {"duracion": s}. Modelo en TUTORIALES_CHATTERBOX_MODELO (carpeta con los archivos que espera from_local); voz de
referencia en TUTORIALES_CHATTERBOX_REFERENCIA (los primeros 10 s se usan; ver tutoriales.md).
"""
import json
import os
import sys
import warnings

warnings.filterwarnings('ignore')
import torch  # noqa: E402
import torchaudio  # noqa: E402
from chatterbox.mtl_tts import ChatterboxMultilingualTTS  # noqa: E402

TASA = 22050


def recortar_cola(wav, sr, caracteres, umbral_db=-40.0, pausa=0.5, cola_max=1.8):
    """Chatterbox a veces sigue generando ruido o respiración al terminar el texto (p. ej. 1.5 s tras una pausa).

    Se corta en la última pausa larga solo si lo que sigue es breve y lo anterior ya alcanza para decir todo el texto
    (unos 16 caracteres por segundo), para no cortar una última frase corta real.
    """
    x = wav[0]
    paso = int(sr * 0.02)
    n = x.shape[0] // paso
    if n == 0:
        return wav
    voz = (x[: n * paso].reshape(n, paso).pow(2).mean(1).clamp_min(1e-10).log10() * 10 > umbral_db).tolist()
    fin = max((i for i, v in enumerate(voz) if v), default=n - 1) + 1
    corte, quietos = fin, 0
    for i in range(fin - 1, -1, -1):          # busca hacia atrás la última pausa larga
        quietos = quietos + 1 if not voz[i] else 0
        if quietos * 0.02 >= pausa:
            inicio_pausa = i
            cola = (fin - (inicio_pausa + quietos)) * 0.02
            if cola <= cola_max and inicio_pausa * 0.02 >= 0.8 * caracteres / 16:
                corte = inicio_pausa
            break
    y = x[: min(x.shape[0], corte * paso + int(sr * 0.1))].clone()
    d = min(int(sr * 0.25), y.shape[0])
    y[-d:] *= torch.linspace(1, 0, d)
    return y.unsqueeze(0)


def main():
    modelo = ChatterboxMultilingualTTS.from_local(os.environ['TUTORIALES_CHATTERBOX_MODELO'], 'cuda' if torch.cuda.is_available() else 'cpu')
    if torch.cuda.is_available():
        modelo.t3.to(dtype=torch.float16)   # en 4 GB, a 32 bits se desborda la memoria y es ~50 veces más lento
    modelo.prepare_conditionals(os.environ['TUTORIALES_CHATTERBOX_REFERENCIA'])
    print(json.dumps({'listo': True}), flush=True)
    for linea in sys.stdin:
        p = json.loads(linea)
        torch.manual_seed(int(p.get('semilla', 7)))
        with torch.autocast('cuda', dtype=torch.float16, enabled=torch.cuda.is_available()):
            wav = modelo.generate(p['texto'], language_id='es', cfg_weight=float(p.get('cfg', 0.5)))
        wav = recortar_cola(wav.float().cpu(), modelo.sr, len(p['texto']))
        wav = torchaudio.functional.resample(wav, modelo.sr, TASA)
        torchaudio.save(p['salida'], wav, TASA, encoding='PCM_S', bits_per_sample=16)
        print(json.dumps({'duracion': wav.shape[-1] / TASA}), flush=True)


if __name__ == '__main__':
    main()

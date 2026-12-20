"""Servidor de voz Qwen3-TTS para los tutoriales (docs/TUTORIALES_VIDEO.md).

Corre con el Python del entorno de Qwen (TUTORIALES_QWEN_PY), no con el del motor. Clona la voz a partir de la muestra
TUTORIALES_QWEN_REFERENCIA y de su transcripción exacta (TUTORIALES_QWEN_TEXTO, archivo de texto): si la transcripción no
coincide con el audio, el modelo se come el principio de las frases. Modelo en TUTORIALES_QWEN_MODELO (por omisión
Qwen/Qwen3-TTS-12Hz-0.6B-Base, licencia Apache 2.0; cabe en una GPU de 4 GB en bfloat16).
Lee por la entrada estándar líneas JSON {"texto", "salida", "semilla"}, escribe un WAV mono de 16 bits a 22 050 Hz y
responde una línea JSON {"duracion": s}.
"""
import json
import os
import sys
import warnings

warnings.filterwarnings('ignore')
import torch  # noqa: E402
import torchaudio  # noqa: E402
from qwen_tts import Qwen3TTSModel  # noqa: E402

TASA = 22050


def main():
    modelo = Qwen3TTSModel.from_pretrained(os.environ.get('TUTORIALES_QWEN_MODELO', 'Qwen/Qwen3-TTS-12Hz-0.6B-Base'),
                                           device_map='cuda:0' if torch.cuda.is_available() else 'cpu', dtype=torch.bfloat16)
    with open(os.environ['TUTORIALES_QWEN_TEXTO'], encoding='utf-8') as f:
        texto_ref = f.read().strip()
    prompt = modelo.create_voice_clone_prompt(ref_audio=os.environ['TUTORIALES_QWEN_REFERENCIA'], ref_text=texto_ref)
    print(json.dumps({'listo': True}), flush=True)
    for linea in sys.stdin:
        p = json.loads(linea)
        torch.manual_seed(int(p.get('semilla', 7)))
        wavs, sr = modelo.generate_voice_clone(text=p['texto'], language='Spanish', voice_clone_prompt=prompt)
        wav = torch.as_tensor(wavs[0], dtype=torch.float32).reshape(1, -1)
        wav = torchaudio.functional.resample(wav, sr, TASA)
        torchaudio.save(p['salida'], wav, TASA, encoding='PCM_S', bits_per_sample=16)
        print(json.dumps({'duracion': wav.shape[-1] / TASA}), flush=True)


if __name__ == '__main__':
    main()

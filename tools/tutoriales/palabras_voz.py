"""Tiempos por palabra de cada párrafo grabado (Whisper con word_timestamps), para que la pantalla espere a la voz.

Uso (con el Python que tiene Whisper, TUTORIALES_WHISPER_PY):
  python palabras_voz.py archivo1.wav [archivo2.wav …]
Escribe junto a cada WAV un <nombre>.palabras.json: [{"p": "palabra", "i": inicio_s, "f": fin_s}, …].
Lo llama motor.py antes de grabar; no hace falta correrlo a mano.
"""
import json
import os
import sys
import warnings

warnings.filterwarnings('ignore')
import whisper  # noqa: E402


def main(rutas):
    modelo = whisper.load_model(os.environ.get('TUTORIALES_WHISPER_MODELO', 'small'), device='cpu')
    for ruta in rutas:
        r = modelo.transcribe(ruta, language='es', fp16=False, temperature=0, word_timestamps=True)
        palabras = [{'p': w['word'].strip(), 'i': round(float(w['start']), 3), 'f': round(float(w['end']), 3)}
                    for s in r.get('segments', []) for w in s.get('words', [])]
        with open(os.path.splitext(ruta)[0] + '.palabras.json', 'w', encoding='utf-8') as f:
            json.dump(palabras, f, ensure_ascii=False)
        print('ok', os.path.basename(ruta), len(palabras), flush=True)
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))

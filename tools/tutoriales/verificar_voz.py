"""Verifica con Whisper que la voz dijo el texto completo (docs/TUTORIALES_VIDEO.md).

Corre con un Python que tenga openai-whisper (TUTORIALES_WHISPER_PY). Lee líneas JSON {"wav": ..., "texto": ...} y
responde {"similitud": 0..1, "oido": ...}. Modelo en TUTORIALES_WHISPER_MODELO (por omisión «small»), en CPU para
no competir con la voz por la memoria de la GPU.
"""
import difflib
import json
import os
import re
import sys
import unicodedata
import warnings

warnings.filterwarnings('ignore')
import whisper  # noqa: E402


def normalizar(t):
    t = unicodedata.normalize('NFD', t.lower())
    t = ''.join(c for c in t if unicodedata.category(c) != 'Mn')
    t = re.sub(r'[^a-z0-9ñ ]+', ' ', t)
    # Whisper escribe «Traza FI» de muchas formas (trasa fi, TrasFI, atrás a F y…): todas cuentan como el nombre.
    t = re.sub(r'\b(a ?)?(tr?a[sz]a?|tras|traz)( a)? ?(efe ?i|fi+|f ?y|f ?i|f)\b|\bt?ras?fi\b|\btasfi\b', ' trazafi ', t)
    return t.split()


def similitud(esperado, oido):
    return difflib.SequenceMatcher(None, normalizar(esperado), normalizar(oido)).ratio()


def main():
    modelo = whisper.load_model(os.environ.get('TUTORIALES_WHISPER_MODELO', 'small'), device='cpu')
    print(json.dumps({'listo': True}), flush=True)
    for linea in sys.stdin:
        p = json.loads(linea)
        oido = modelo.transcribe(p['wav'], language='es', fp16=False, temperature=0)['text'].strip()
        print(json.dumps({'similitud': max(similitud(t, oido) for t in p['textos']), 'oido': oido}, ensure_ascii=False), flush=True)


if __name__ == '__main__':
    main()

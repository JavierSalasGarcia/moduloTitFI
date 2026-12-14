"""Revisión de videos ya generados: duración, capítulos y una hoja de contacto (cuadros cada N segundos).

Uso: python tools/tutoriales/revisar_video.py <video.mp4 | carpeta> [segundos_entre_cuadros=12]

La hoja queda junto al video como <id>.hoja.png (ignorada por git, igual que el video). Se mira cada hoja antes de dar
un video por bueno: que no haya pantallas de error, páginas en blanco, menús encimados, resaltes fuera de lugar ni
nombres reales donde deben ir ficticios.
"""
import glob
import json
import math
import os
import subprocess
import sys

sys.stdout.reconfigure(encoding='utf-8', errors='replace')


def duracion(mp4):
    r = subprocess.run(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'json', mp4],
                       capture_output=True, text=True, check=True)
    return float(json.loads(r.stdout)['format']['duration'])


def revisar(mp4, cada):
    d = duracion(mp4)
    n = max(1, math.ceil(d / cada))
    columnas = 6
    filas = math.ceil(n / columnas)
    hoja = mp4[:-4] + '.hoja.png'
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', mp4, '-vf',
                    f'fps=1/{cada},scale=480:-1,tile={columnas}x{filas}', '-frames:v', '1', hoja], check=True)
    print(f'{os.path.basename(mp4)}  {int(d // 60)}:{int(d % 60):02d}  →  {hoja}')
    txt = mp4[:-4] + '.txt'
    if os.path.exists(txt):
        for linea in open(txt, encoding='utf-8'):
            if linea[:1].isdigit() and ':' in linea[:6]:
                print('   ', linea.rstrip())


objetivo = sys.argv[1]
cada = float(sys.argv[2]) if len(sys.argv) > 2 else 12
videos = sorted(glob.glob(os.path.join(objetivo, '**', '*.mp4'), recursive=True)) if os.path.isdir(objetivo) else [objetivo]
for v in videos:
    revisar(v, cada)

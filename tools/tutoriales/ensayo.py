"""Ensayo en seco de un guion: ejecuta sus `antes` y `pasos` (tramo por tramo) en el sitio local, sin voz ni video.

Uso: python tools/tutoriales/ensayo.py <guion.yaml> [n_tramo] [--vertical] [--fotos]
--vertical ensaya con la vista de celular; --fotos deja además una foto al final de cada párrafo (p_<n>.png).

Imprime «TRAMO OK n» o «FALLA tramo n · acción → error» y deja una foto al final de cada tramo (o al fallar) en
tutoriales_youtube/_trabajo/ensayo/. Se hace siempre antes de generar con voz: un selector que falla se descubre en
segundos en lugar de después de minutos de síntesis. Ojo: el ensayo SÍ cambia la base local (corre los `preparar`).
"""
import os
import sys

sys.stdout.reconfigure(encoding='utf-8', errors='replace')
import time

import yaml
from playwright.sync_api import sync_playwright

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import motor  # noqa: E402

args = [a for a in sys.argv[1:] if not a.startswith('--')]
ruta = os.path.abspath(args[0])
solo = int(args[1]) if len(args) > 1 else None
guion = yaml.safe_load(open(ruta, encoding='utf-8'))
motor.completar_guion(guion, ruta)
motor.revisar_texto_prohibido(guion)
motor.PAUSA = 0
# Cada guion guarda sus fotos en su carpeta: así se pueden ensayar varios a la vez (con cuentas distintas).
FOTOS = os.path.join(motor.TRABAJO, 'ensayo', os.path.basename(os.path.dirname(ruta)) + '_' + os.path.splitext(os.path.basename(ruta))[0])
if '--vertical' in sys.argv:
    FOTOS += '_vertical'
    motor.usar_formato('vertical')
os.makedirs(FOTOS, exist_ok=True)
fallas = 0
with sync_playwright() as pw:
    for n, parte in enumerate(motor.partes_del_video(guion), 1):
        if solo and n != solo:
            continue
        g = motor.Grabador(pw, os.path.join(FOTOS, 'cuadros'))
        g.pausa = lambda s: time.sleep(min(float(s), 0.5))
        g.t0 = time.monotonic()                # el reloj de la grabación, que aquí no se inicia
        ctx = parte['datos']
        accion = None
        try:
            for accion in parte.get('antes', []):
                motor.ejecutar(g, [accion], ctx)
            for i, p in enumerate(parte['pasos'], 1):
                for accion in p.get('hacer', []):
                    motor.ejecutar(g, [accion], ctx)
                motor.avisar_dominio_en_pantalla(g, p.get('decir') or '')
                if '--fotos' in sys.argv:
                    g.pg.screenshot(path=os.path.join(FOTOS, 'p_%02d_%02d.png' % (n, i)))
                print('  ok', n, i, (p.get('decir') or '')[:70])
            g.pg.screenshot(path=os.path.join(FOTOS, 'tramo_%d.png' % n))
            print('TRAMO OK', n, parte.get('id_tramo') or '')
        except Exception as e:  # noqa: BLE001
            fallas += 1
            g.pg.screenshot(path=os.path.join(FOTOS, 'falla_%d.png' % n))
            print('FALLA tramo', n, parte.get('id_tramo') or '', '·', accion, '→', str(e).split('\n')[0][:300])
        finally:
            g.cerrar()
sys.exit(1 if fallas else 0)

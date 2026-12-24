#!/usr/bin/env python3
"""Imágenes tenues de la portada y de la marca de agua de los manuales (docs/MANUAL.md, «Diseño de los PDF»).

    python tools/manual_sitio/marca.py      escribe tools/manual_sitio/diseno/flor-portada.png y flor-agua.png

La flor de la identidad gráfica se mezcla con blanco (sin transparencias, que pesan más y algunos lectores dibujan mal): la de la
portada queda a 16 % y la de las páginas interiores a 5 %.
"""
import os

from PIL import Image

AQUI = os.path.dirname(os.path.abspath(__file__))
FLOR = os.path.join(AQUI, '..', '..', 'public', 'assets', 'img', 'identidad', 'flor.png')

if __name__ == '__main__':
    os.makedirs(os.path.join(AQUI, 'diseno'), exist_ok=True)
    flor = Image.open(FLOR).convert('RGBA').resize((1280, 1114), Image.LANCZOS)
    for nombre, fuerza in (('flor-portada', 0.16), ('flor-agua', 0.05)):
        blanco = Image.new('RGB', flor.size, 'white')
        blanco.paste(flor, (0, 0), flor.split()[3].point(lambda a, f=fuerza: round(a * f)))
        blanco.quantize(64).save(os.path.join(AQUI, 'diseno', nombre + '.png'), optimize=True)

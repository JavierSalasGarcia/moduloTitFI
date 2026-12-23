"""Recorta las capturas muy altas para que se lean en la página del manual (idempotente). Uso: python recortar_capturas.py <carpeta img>
Con un elemento resaltado, el recorte lo conserva; sin él, se queda la parte de arriba. Las de celular y las de firma no se tocan."""
import json
import os
import sys

from PIL import Image

PROPORCION = 0.86   # alto máximo respecto del ancho
ENTERAS = ('firmar', 'firma_', 'vo_bo_', 'captura_datos', 'dictamen_')
ORO = (224, 168, 0)   # lib.RESALTE


def resalte(im):
    """Renglones (primero y último) del marco dorado que pone lib.foto(); None si no hay."""
    chica = im.resize((max(1, im.width // 2), im.height // 2), Image.NEAREST)
    px, filas = chica.load(), []
    for y in range(chica.height):
        if sum(1 for x in range(0, chica.width, 2) if all(abs(px[x, y][i] - ORO[i]) < 26 for i in range(3))) >= 12:
            filas.append(y * 2)
    return (filas[0], filas[-1]) if filas else None


def main(carpeta):
    ruta = os.path.join(carpeta, '_capturas.json')
    m, n = json.load(open(ruta, encoding='utf-8')), 0
    for k, v in m.items():
        f = os.path.join(carpeta, k + '.jpg')
        if v.get('movil') or v.get('tarea', '').startswith(ENTERAS) or not os.path.exists(f):
            continue
        im = Image.open(f).convert('RGB')
        alto = round(im.width * PROPORCION)
        if im.height <= alto * 1.05:
            continue
        r = resalte(im)
        y = 0
        if r:
            if r[1] - r[0] + 40 > alto:   # el marco no cabe: se conserva completo
                alto = min(im.height, r[1] - r[0] + 40)
            y = min(max(0, (r[0] + r[1]) // 2 - alto // 2), im.height - alto)
        im.crop((0, y, im.width, y + alto)).save(f, 'JPEG', quality=84, optimize=True, progressive=True)
        v['ancho'], v['alto'] = im.width, alto
        n += 1
    with open(ruta, 'w', encoding='utf-8', newline='\n') as fh:
        json.dump(m, fh, ensure_ascii=False, indent=1, sort_keys=True)
    print('recortadas', n, 'de', len(m))


if __name__ == '__main__':
    main(sys.argv[1])

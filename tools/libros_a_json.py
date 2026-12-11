#!/usr/bin/env python3
"""Convierte los «Formatos de revisión bibliográfica» (.xlsm, uno por licenciatura) en el JSON que carga
App\\Modules\\Libros\\Services\\Libros::importar() (ver docs/DONACION_LIBROS.md). Solo biblioteca estándar; lee el XML del libro y nunca ejecuta sus macros.

Uso: python tools/libros_a_json.py <carpeta con los .xlsm> database/datos_privados/083_libros.json

De la hoja «Bibliografia» toma un libro por programa (el mismo libro pedido por varias unidades de aprendizaje se
junta; si los ejemplares difieren se toma el mayor). No toma la hoja «Materias», que trae nombres de docentes.
"""
import glob
import json
import os
import re
import sys
import unicodedata
import zipfile
import xml.etree.ElementTree as ET

NS = "{http://schemas.openxmlformats.org/spreadsheetml/2006/main}"
RNS = "{http://schemas.openxmlformats.org/officeDocument/2006/relationships}"
PROGRAMAS = {"civil": "ICI", "computacion": "ICO", "electronica": "IEL", "inteligencia artificial": "IIA",
             "mecanica": "IME", "sistemas energeticos": "ISES"}


def plano(texto):
    return "".join(c for c in unicodedata.normalize("NFD", texto.lower()) if unicodedata.category(c) != "Mn")


def hoja(ruta, nombre):
    z = zipfile.ZipFile(ruta)
    compartidas = []
    if "xl/sharedStrings.xml" in z.namelist():
        for si in ET.fromstring(z.read("xl/sharedStrings.xml")).findall(NS + "si"):
            compartidas.append("".join(t.text or "" for t in si.iter(NS + "t")))
    rels = {r.get("Id"): r.get("Target") for r in ET.fromstring(z.read("xl/_rels/workbook.xml.rels"))}
    for s in ET.fromstring(z.read("xl/workbook.xml")).iter(NS + "sheet"):
        if s.get("name") != nombre:
            continue
        destino = rels[s.get(RNS + "id")].lstrip("/")
        destino = destino if destino.startswith("xl/") else "xl/" + destino
        filas = {}
        for c in ET.fromstring(z.read(destino)).iter(NS + "c"):
            m = re.match(r"([A-Z]+)(\d+)", c.get("r"))
            v, t = c.find(NS + "v"), c.get("t")
            if t == "inlineStr":
                val = "".join(x.text or "" for x in c.iter(NS + "t"))
            elif v is None or v.text is None:
                continue
            else:
                val = compartidas[int(v.text)] if t == "s" else v.text
            val = " ".join(val.split())
            if val:
                filas.setdefault(int(m.group(2)), {})[m.group(1)] = val
        return dict(sorted(filas.items()))
    raise SystemExit(f"{os.path.basename(ruta)}: falta la hoja {nombre}")


def texto(fila, col):
    v = fila.get(col, "")
    return "" if v.startswith("#") or v == "0" else v


def numero(fila, col):
    try:
        return float(fila.get(col, ""))
    except ValueError:
        return 0.0


def clave(isbn, titulo, autor, edicion):
    n = lambda s: re.sub(r"[^a-z0-9]+", "", plano(s))
    i = re.sub(r"[^0-9X]", "", isbn.upper())
    return i + "|" + n(titulo)[:12] if len(i) in (10, 13) else "|".join((n(titulo), n(autor), n(edicion)))


def convertir(ruta):
    libros, resumen = {}, {"renglones": 0, "sin_titulo": 0, "existencias_distintas": set()}
    unidad = ""
    for i, f in hoja(ruta, "Bibliografia").items():
        if i <= 5:
            continue
        if f.get("A") and f.get("B"):
            unidad = f["B"]
        titulo = texto(f, "K")
        if not titulo:
            if f.get("K", "").startswith("#"):
                resumen["sin_titulo"] += 1
            continue
        resumen["renglones"] += 1
        autor, isbn, edicion = texto(f, "J"), texto(f, "M"), texto(f, "O")
        if "isbn" in plano(isbn):
            isbn = ""
        k = clave(isbn, titulo, autor, edicion)
        existencia = int(numero(f, "AA"))
        anio, precio = int(numero(f, "N")), round(numero(f, "P"), 2)
        tipo = "basica" if f.get("E") == "1" else "complementaria" if f.get("F") == "1" else None
        libro = libros.get(k)
        if libro is None:
            libros[k] = {"titulo": titulo, "autor": autor, "editorial": texto(f, "L"), "isbn": isbn, "edicion": edicion,
                         "anio": anio if 1800 <= anio <= 2100 else None, "clasificacion": texto(f, "I"), "unidades": [unidad],
                         "tipo": tipo, "precio": precio if precio > 0 else None, "existencia": existencia}
            continue
        if libro["existencia"] != existencia:
            resumen["existencias_distintas"].add(k)
        libro["existencia"] = max(libro["existencia"], existencia)
        if unidad and unidad not in libro["unidades"]:
            libro["unidades"].append(unidad)
        if tipo == "basica":
            libro["tipo"] = "basica"
    for libro in libros.values():
        libro["unidades"] = "; ".join(u for u in libro["unidades"] if u)
    resumen["existencias_distintas"] = len(resumen["existencias_distintas"])
    return list(libros.values()), resumen


def main():
    if len(sys.argv) != 3:
        raise SystemExit(__doc__)
    salida = {}
    for ruta in sorted(glob.glob(os.path.join(sys.argv[1], "*.xlsm"))):
        nombre = plano(os.path.basename(ruta))
        siglas = next((s for k, s in PROGRAMAS.items() if k in nombre), None)
        if siglas is None or siglas in salida:
            raise SystemExit(f"No se reconoce (o está repetida) la licenciatura de: {os.path.basename(ruta)}")
        salida[siglas], r = convertir(ruta)
        libros = salida[siglas]
        print(f"{siglas}: {len(libros)} libros ({r['renglones']} renglones), {sum(1 for x in libros if x['existencia'] == 0)} sin ejemplares, "
              f"{r['existencias_distintas']} con ejemplares distintos entre materias, {r['sin_titulo']} renglones con el título roto (#REF!)")
    os.makedirs(os.path.dirname(os.path.abspath(sys.argv[2])), exist_ok=True)
    with open(sys.argv[2], "w", encoding="utf-8") as f:
        json.dump(salida, f, ensure_ascii=False)


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main()

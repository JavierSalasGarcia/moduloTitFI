#!/usr/bin/env python3
"""Carga en producción la relación correo → número de cuenta de los alumnos (docs/PADRON_ALUMNOS.md, «Número de cuenta por correo»).

Uso: python tools/cargar_correos_alumnos.py <libro.xlsx> [--simular]
Lee la «Hoja1» (No. DE CUENTA, NOMBRE DEL ALUMNO, Correo) y deja fuera los números que estén en la hoja «Por revisar». Los datos
viajan por HTTPS y en el servidor solo quedan índices ciegos. Es repetible. En pantalla solo salen totales. Requiere openpyxl.
"""
import json
import os
import re
import sys

import openpyxl

sys.stdout.reconfigure(encoding="utf-8", errors="replace")
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "subir"))


def leer(ruta):
    libro = openpyxl.load_workbook(ruta, read_only=True, data_only=True)
    filas = list(libro["Hoja1"].iter_rows(values_only=True))
    col = {str(c).strip(): i for i, c in enumerate(filas[0]) if c}
    dudosos = set()
    if "Por revisar" in libro.sheetnames:
        dudas = list(libro["Por revisar"].iter_rows(values_only=True))
        i = [str(c).strip() for c in dudas[0]].index("No. de cuenta")
        dudosos = {str(f[i]).strip().lstrip("0") for f in dudas[1:] if f[i]}
    salen = []
    for f in filas[1:]:
        cuenta, nombre, correo = (str(f[col[c]] or "").strip() for c in ("No. DE CUENTA", "NOMBRE DEL ALUMNO", "Correo"))
        if re.fullmatch(r"\d{5,10}", cuenta) and "@" in correo and cuenta.lstrip("0") not in dudosos:
            salen.append([correo.lower(), cuenta, nombre])
    return salen


def main():
    args = [a for a in sys.argv[1:] if not a.startswith("--")]
    if len(args) != 1:
        sys.exit(__doc__)
    filas = leer(args[0])
    print(f"Renglones con número y correo, sin los dudosos: {len(filas)}")
    if "--simular" in sys.argv:
        return
    import subir
    print(subir.ejecutar_php("return \\App\\Core\\PadronAlumnos::cargarCorreos(json_decode((string) file_get_contents('php://input'), true, 8, JSON_THROW_ON_ERROR));",
                             datos=json.dumps(filas, ensure_ascii=False).encode("utf-8")))


if __name__ == "__main__":
    main()

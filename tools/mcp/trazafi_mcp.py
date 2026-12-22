#!/usr/bin/env python3
"""Puente local (stdio) al servidor MCP de TRAZAFI (docs/MCP.md).

Lee mensajes JSON-RPC por la entrada estándar (uno por línea, como pide MCP sobre stdio), los reenvía a
https://fingenieria.mx/mcp con la llave de la persona y escribe la respuesta por la salida estándar.
Solo usa la biblioteca estándar de Python 3.9+.

La llave se toma de la variable TRAZAFI_MCP_LLAVE o del archivo tools/mcp/llave.local.txt (no versionado).
La dirección se cambia con TRAZAFI_MCP_URL (por omisión, producción).

Claude Desktop / Claude Code (claude_desktop_config.json o .mcp.json):
  {"mcpServers": {"trazafi": {"command": "python", "args": ["D:\\Proyectos\\plataformaFI\\tools\\mcp\\trazafi_mcp.py"]}}}
"""
import json
import os
import sys
import urllib.error
import urllib.request

URL = os.environ.get("TRAZAFI_MCP_URL", "https://fingenieria.mx/mcp")
ARCHIVO = os.path.join(os.path.dirname(os.path.abspath(__file__)), "llave.local.txt")


def llave():
    v = os.environ.get("TRAZAFI_MCP_LLAVE", "").strip()
    if not v and os.path.isfile(ARCHIVO):
        with open(ARCHIVO, encoding="utf-8") as f:
            v = f.read().strip()
    return v


def enviar(mensaje, clave):
    datos = json.dumps(mensaje).encode("utf-8")
    pet = urllib.request.Request(URL, data=datos, method="POST", headers={
        "Content-Type": "application/json", "Accept": "application/json", "Authorization": "Bearer " + clave,
        "User-Agent": "trazafi-mcp-puente/1.0"})
    try:
        with urllib.request.urlopen(pet, timeout=120) as r:
            cuerpo = r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        cuerpo = e.read().decode("utf-8", "replace")
        try:
            detalle = json.loads(cuerpo)
            if "jsonrpc" in detalle:
                return detalle
            texto = detalle.get("error", cuerpo)
        except ValueError:
            texto = cuerpo[:300]
        return {"jsonrpc": "2.0", "id": mensaje.get("id"), "error": {"code": -32000, "message": "TRAZAFI respondió %s: %s" % (e.code, texto)}}
    except Exception as e:  # sin red, DNS, tiempo agotado
        return {"jsonrpc": "2.0", "id": mensaje.get("id"), "error": {"code": -32000, "message": "No se pudo conectar con TRAZAFI: %s" % e}}
    if not cuerpo.strip():
        return None
    try:
        return json.loads(cuerpo)
    except ValueError:
        return {"jsonrpc": "2.0", "id": mensaje.get("id"), "error": {"code": -32000, "message": "Respuesta no válida del servidor."}}


def main():
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8")
        sys.stdin.reconfigure(encoding="utf-8")
    clave = llave()
    for linea in sys.stdin:
        linea = linea.strip()
        if not linea:
            continue
        try:
            mensaje = json.loads(linea)
        except ValueError:
            continue
        if not isinstance(mensaje, dict):
            continue
        if not clave:
            if "id" in mensaje:
                r = {"jsonrpc": "2.0", "id": mensaje["id"], "error": {"code": -32000, "message": "Falta la llave: define TRAZAFI_MCP_LLAVE o crea tools/mcp/llave.local.txt (docs/MCP.md)."}}
                sys.stdout.write(json.dumps(r, ensure_ascii=False) + "\n")
                sys.stdout.flush()
            continue
        r = enviar(mensaje, clave)
        if r is not None and "id" in mensaje:
            sys.stdout.write(json.dumps(r, ensure_ascii=False) + "\n")
            sys.stdout.flush()


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Prueba de punta a punta de TRAZAFI contra el sitio publicado (docs/MCP.md, «Prueba de punta a punta»).

    python tools/prueba_e2e.py                      producción, con la llave de tools/mcp/llave.local.txt
    python tools/prueba_e2e.py --sin-llave          solo la parte pública y de seguridad
    python tools/prueba_e2e.py --informe salida.md  además guarda el informe

Parte A (sin sesión): el sitio responde, envía sus cabeceras de seguridad, no sirve archivos internos, pide sesión
donde debe, rechaza envíos sin CSRF, ya no tiene los módulos retirados y el MCP rechaza llaves ausentes o inventadas.
Parte B (con llave MCP): protocolo MCP, menú y pendientes de la persona, y un recorrido que abre todas las
opciones de su menú y todas las páginas sin parámetros de cada módulo al que tiene acceso: ninguna debe fallar.
También comprueba que las pantallas de seguridad están vedadas y que una acción no se ejecuta sin código de
confirmación. La única escritura es un comentario vacío a un ticket inexistente, que el sitio descarta.
Solo usa la biblioteca estándar. Código de salida 0 si no hubo fallas.
"""
import argparse
import json
import glob
import os
import re
import sys
import time
import urllib.error
import urllib.request

AQUI = os.path.dirname(os.path.abspath(__file__))
OMITIR = re.compile(r"(exportar|descargar|\.zip|respaldo|backup|excel|csv|pdf|imprimir|salir|logout|qr\b)", re.I)
res = []   # (estado, sección, prueba, detalle)


class SinRedireccion(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


ABRIDOR = urllib.request.build_opener(SinRedireccion)


def http(url, metodo="GET", datos=None, cabeceras=None):
    pet = urllib.request.Request(url, data=datos, method=metodo, headers={"User-Agent": "trazafi-e2e/1.0", **(cabeceras or {})})
    try:
        with ABRIDOR.open(pet, timeout=90) as r:
            return r.status, r.headers, r.read()
    except urllib.error.HTTPError as e:
        return e.code, e.headers, e.read()


def anota(ok, seccion, prueba, detalle=""):
    res.append(("ok" if ok is True else ("aviso" if ok is None else "FALLA"), seccion, prueba, detalle))
    marca = {"ok": "  ok  ", "aviso": " aviso", "FALLA": " FALLA"}[res[-1][0]]
    print("%s  %s · %s%s" % (marca, seccion, prueba, (" — " + detalle) if detalle else ""), flush=True)


def publica(base):
    s = "Público"
    c, h, cuerpo = http(base + "/login")
    anota(c == 200, s, "La página de acceso responde", "HTTP %s" % c)
    for nombre, esperado in [("Content-Security-Policy", "default-src 'self'"), ("X-Frame-Options", "DENY"), ("X-Content-Type-Options", "nosniff"),
                             ("Strict-Transport-Security", "max-age"), ("Referrer-Policy", "strict-origin"), ("Cross-Origin-Opener-Policy", "same-origin"),
                             ("X-Permitted-Cross-Domain-Policies", "none")]:
        v = ", ".join(h.get_all(nombre) or [])
        anota(esperado in v, "Seguridad", "Cabecera " + nombre, v[:70] or "ausente")
    galleta = "; ".join(h.get_all("Set-Cookie") or []).lower()
    anota(all(x in galleta for x in ("secure", "httponly", "samesite=lax")), "Seguridad", "Cookie de sesión Secure, HttpOnly y SameSite")
    anota(b"Fatal error" not in cuerpo and b"Parse error" not in cuerpo and b"json_js" not in cuerpo, s, "La página de acceso no muestra errores de PHP")
    for ruta in ["cred.txt", "cred_titulacion_pruebas.txt", ".git/HEAD", ".git/config", "app/config.php", "app/config.local.php", "app/Core/Auth.php",
                 "storage/secrets/cifrado.json", "storage/cache/modulos.php", "database/actualizar.sql", "tools/subir/subir.py", "tools/subir/github.local.txt",
                 "tools/mcp/llave.local.txt", "fila/credenciales.txt", "AGENTS.md", "docs/MCP.md", ".htaccess", "lib/fpdf/fpdf.php", "u429286701_plataforma_fi.sql"]:
        c, _, cuerpo = http(base + "/" + ruta)
        anota(c in (403, 404), "Seguridad", "No se sirve /" + ruta, "HTTP %s" % c)
    for ruta in ["solicitudes", "alumnos", "legacy/index.html", "assets/img.zip"]:
        c, _, _ = http(base + "/" + ruta)
        anota(c == 404, "Limpieza", "Ya no existe /" + ruta, "HTTP %s" % c)
    for ruta in ["tickets", "titulacion/pendientes", "ajustes", "firmas", "posgrado", "consejos", "notificaciones", "perfil"]:
        c, h, _ = http(base + "/" + ruta)
        anota(c == 302 and "/login" in (h.get("Location") or ""), "Seguridad", "Pide sesión /" + ruta, "HTTP %s → %s" % (c, h.get("Location")))
    c, _, _ = http(base + "/login/verificar-primer-paso", "POST", b"email=x&clave=y", {"Content-Type": "application/x-www-form-urlencoded"})
    anota(c == 419, "Seguridad", "Un envío sin CSRF se rechaza", "HTTP %s" % c)
    c, _, _ = http(base + "/eventos")
    anota(c in (200, 302), s, "Avisos y eventos responde", "HTTP %s" % c)
    for ruta in ["assets/css/app.css", "manifest.webmanifest", "sw.js"]:
        c, _, _ = http(base + "/" + ruta)
        anota(c == 200, s, "Recurso /" + ruta, "HTTP %s" % c)
    c, _, _ = http(base + "/mcp")
    anota(c == 405, "MCP", "GET /mcp no se atiende", "HTTP %s" % c)
    cuerpo = json.dumps({"jsonrpc": "2.0", "id": 1, "method": "tools/list"}).encode()
    c, _, _ = http(base + "/mcp", "POST", cuerpo, {"Content-Type": "application/json"})
    anota(c == 401, "MCP", "Sin llave se rechaza", "HTTP %s" % c)
    c, _, _ = http(base + "/mcp", "POST", cuerpo, {"Content-Type": "application/json", "Authorization": "Bearer mcp_" + "0" * 48})
    anota(c == 401, "MCP", "Llave inventada se rechaza", "HTTP %s" % c)
    c, _, _ = http(base + "/mcp/k/mcp_" + "f" * 48, "POST", cuerpo, {"Content-Type": "application/json"})
    anota(c == 401, "MCP", "Llave inventada en la dirección se rechaza", "HTTP %s" % c)


class Mcp:
    def __init__(self, base, llave):
        self.url, self.llave, self.n = base + "/mcp", llave, 0

    def rpc(self, metodo, params=None):
        self.n += 1
        cuerpo = json.dumps({"jsonrpc": "2.0", "id": self.n, "method": metodo, "params": params or {}}).encode()
        c, _, datos = http(self.url, "POST", cuerpo, {"Content-Type": "application/json", "Authorization": "Bearer " + self.llave})
        try:
            return c, json.loads(datos.decode("utf-8", "replace"))
        except ValueError:
            return c, {"error": {"message": "respuesta no JSON (%d bytes)" % len(datos)}}

    def usar(self, nombre, **args):
        return self.rpc_herramienta(nombre, args)

    def rpc_herramienta(self, nombre, args):
        c, r = self.rpc("tools/call", {"name": nombre, "arguments": args})
        if "result" not in r:
            return c, "", True, r.get("error", {}).get("message", "sin resultado")
        texto = "\n".join(x.get("text", "") for x in r["result"].get("content", []))
        return c, texto, bool(r["result"].get("isError")), ""


def recetas_locales():
    """Cada receta del MCP nombra un controlador y sus campos: se comprueba en el código que sigan existiendo."""
    raiz = os.path.dirname(AQUI)
    archivo = os.path.join(raiz, "app", "Modules", "Mcp", "Recetas.php")
    if not os.path.isfile(archivo):
        return
    fuente = open(archivo, encoding="utf-8").read()
    for clave, ruta, controlador, campos in re.findall(r"'(\w+)' => \[\s*'titulo' => '[^']*',\s*'ruta' => '([^']+)',\s*'controlador' => '([^']+)',\s*'campos' => \[([^\]]*)\]", fuente):
        codigo = open(os.path.join(raiz, controlador), encoding="utf-8", errors="replace").read() if os.path.isfile(os.path.join(raiz, controlador)) else ""
        faltan = [c for c in re.findall(r"'(\w+)'", campos) if "'" + c + "'" not in codigo]
        anota(bool(codigo) and not faltan, "MCP · recetas", "La receta «%s» (%s) coincide con su controlador" % (clave, ruta), "faltan: " + ", ".join(faltan) if faltan else "")
        manifiestos = "".join(open(m, encoding="utf-8", errors="replace").read().replace("\\/", "/") for m in glob.glob(os.path.join(raiz, "app", "Modules", "*", "module.*")))
        anota('"%s"' % ruta in manifiestos or "'%s'" % ruta in manifiestos, "MCP · recetas", "La ruta de la receta «%s» existe" % clave, ruta)


def con_llave(base, llave, limite):
    m = Mcp(base, llave)
    s = "MCP"
    c, r = m.rpc("initialize", {"protocolVersion": "2025-06-18", "capabilities": {}, "clientInfo": {"name": "e2e", "version": "1"}})
    anota(c == 200 and r.get("result", {}).get("serverInfo", {}).get("name") == "trazafi", s, "initialize", "HTTP %s" % c)
    c, r = m.rpc("ping")
    anota(c == 200 and "result" in r, s, "ping")
    c, r = m.rpc("tools/list")
    nombres = sorted(t["name"] for t in r.get("result", {}).get("tools", []))
    lienzo = [x for x in nombres if x.startswith("trazafi_oficio_")]     # solo quien redacta oficios de la Subdirección Académica
    correo = [x for x in nombres if x in ("trazafi_correo_lienzo", "trazafi_grupos")]     # todos menos quien solo es alumno
    anota([x for x in nombres if x not in lienzo + correo] == ["trazafi_abrir", "trazafi_buscar", "trazafi_enviar", "trazafi_inicio", "trazafi_personas", "trazafi_receta", "trazafi_rutas"] and lienzo in ([], ["trazafi_oficio_lienzo", "trazafi_oficio_vista"]) and len(correo) in (0, 2), s, "tools/list ofrece las siete herramientas y, si toca, los lienzos", ", ".join(nombres))
    if correo:
        c, r = m.rpc("resources/read", {"uri": "ui://trazafi/correo-lienzo.html"})
        anota("trazafi-correo-lienzo" in (r.get("result", {}).get("contents") or [{}])[0].get("text", ""), s, "El borrador de correo a un grupo se entrega completo")
        c, texto, err, det = m.usar("trazafi_grupos", grupo="profesores:MIAA")
        anota(not err and "profesores:MIAA" in texto, s, "trazafi_grupos da un grupo de profesores", det)
        c, texto, err, det = m.usar("trazafi_grupos", grupo="Cuerpo Académico zzzz")
        anota(not err and "Ningún grupo" in texto, s, "trazafi_grupos no inventa un grupo que no existe", det)
    if lienzo:
        c, r = m.rpc("resources/read", {"uri": "ui://trazafi/oficio-lienzo.html"})
        pagina = (r.get("result", {}).get("contents") or [{}])[0]
        anota(pagina.get("mimeType") == "text/html;profile=mcp-app" and "{{" not in pagina.get("text", "{{"), s, "El lienzo de oficios se entrega completo")
        c, r = m.rpc("tools/call", {"name": "trazafi_oficio_vista", "arguments": {"asunto": "Prueba", "cuerpo_html": "<p>Texto de prueba.</p>", "dest_nombre": "Persona Ejemplo", "imagenes": True}})
        anota(any(x.get("type") == "image" for x in r.get("result", {}).get("content", [])), s, "El lienzo muestra las páginas del PDF sin guardar nada")
    c, texto, err, det = m.usar("trazafi_inicio")
    anota(not err and "# Menú" in texto, s, "trazafi_inicio: cuenta, menú y pendientes", det or "cuenta identificada")
    texto0 = texto
    menu = [("/" + x.strip().lstrip("/")) for x in re.findall(r"^- .+ → (\S+)$", texto.split("# Pendientes")[0], re.M)]
    c, texto, err, det = m.usar("trazafi_buscar", texto="titulación constancias")
    anota(not err and "→" in texto, s, "trazafi_buscar encuentra secciones", det)
    yo = re.search(r"Sesión de (.+?) \(", texto0)
    c, texto, err, det = m.rpc_herramienta("trazafi_personas", {"nombre": yo.group(1) if yo else "a"})
    anota(not err and "coincidencia" in texto and "id " in texto, s, "trazafi_personas encuentra a la propia cuenta por nombre", texto.split("\n")[0][:40])
    c, texto, err, det = m.rpc_herramienta("trazafi_personas", {"que": "programas", "texto": ""})
    anota(not err and "programa id" in texto, s, "trazafi_personas lista los programas")
    c, texto, err, det = m.rpc_herramienta("trazafi_personas", {"que": "areas", "texto": "Coordinación"})
    anota(not err and "área id" in texto, s, "trazafi_personas lista áreas con su titular")
    c, texto, err, det = m.rpc_herramienta("trazafi_personas", {})
    anota("Indica al menos un dato" in texto, s, "trazafi_personas no devuelve a nadie sin un criterio")
    for tarea, ruta in (("reunion", "POST /reuniones"), ("mensaje", "POST /tickets"), ("aviso", "POST /comunicados"),
                        ("metas", "POST /metas/entrega"), ("comision", "POST /metas/tarea"), ("acreditacion", "POST /acreditaciones/c"),
                        ("oficio", "POST /oficios/subdireccion"), ("firma", "POST /firmas/"), ("grupo", "POST /acuerdos-evaluacion/{id}/resolver"),
                        ("acuerdo", "POST /acuerdos-evaluacion/{id}/acuerdo"), ("asistencia", "POST /acuerdos-evaluacion/{id}/asistencia/previa"), ("justificante", "POST /oficios-justificantes/nuevo")):
        c, texto, err, det = m.rpc_herramienta("trazafi_receta", {"tarea": tarea})
        anota(not err and ruta in texto, s, "trazafi_receta «%s»" % tarea, ruta)
    c, texto, err, det = m.usar("trazafi_rutas")
    modulos = re.findall(r"^- ([a-z0-9_-]+): ", texto, re.M)
    anota(not err and len(modulos) > 5, s, "trazafi_rutas lista los módulos de la cuenta", "%d módulos" % len(modulos))
    paginas, acciones = [], 0
    for mod in modulos:
        c, texto, err, det = m.usar("trazafi_rutas", modulo=mod)
        for met, ruta in re.findall(r"^- (GET|POST) (\S+)", texto, re.M):
            if met == "POST":
                acciones += 1
            elif "{" not in ruta and "descarga" not in texto.split("- GET " + ruta, 1)[1].split("\n", 1)[0]:
                paginas.append(ruta)
    rutas = []
    for r_ in menu + paginas:
        r_ = r_.split("#")[0] or "/"
        if r_ not in rutas and not OMITIR.search(r_):
            rutas.append(r_)
    print("\n  Recorrido: %d opciones de menú y %d páginas sin parámetros (%d acciones POST declaradas, no se ejecutan)\n" % (len(menu), len(rutas), acciones), flush=True)
    cuenta = {"ok": 0, "redirige": 0, "no_disponible": 0}
    for i, ruta in enumerate(rutas[:limite]):
        t0 = time.time()
        c, texto, err, det = m.usar("trazafi_abrir", ruta=ruta)
        seg = time.time() - t0
        cab = texto.split("\n")[0]
        if c != 200 or det:
            anota(False, "Recorrido", ruta, det or "HTTP %s del servidor MCP" % c)
        elif "redirige a" in cab:
            cuenta["redirige"] += 1
            anota(True, "Recorrido", ruta, cab[:80])
        elif "garabato" in ruta and "solo se ve y se cambia en el navegador" in cab:
            anota(True, "Recorrido", ruta, "vedada a propósito")
        elif cab.startswith("HTTP 200"):
            cuenta["ok"] += 1
            anota(True, "Recorrido", ruta, "%d caracteres, %.1f s" % (len(texto), seg))
        elif cab.startswith("HTTP 503"):
            cuenta["no_disponible"] += 1
            anota(None, "Recorrido", ruta, "función deshabilitada en este entorno (HTTP 503)")
        elif cab.startswith("HTTP 404") or cab.startswith("HTTP 403"):
            cuenta["no_disponible"] += 1
            anota(None, "Recorrido", ruta, "no disponible para esta cuenta (regla interna del módulo)")
        else:
            anota(False, "Recorrido", ruta, cab[:120])
    s = "MCP · límites"
    c, texto, err, det = m.usar("trazafi_abrir", ruta="seguridad")
    anota(err and "navegador" in texto, s, "Las pantallas de seguridad están vedadas")
    c, texto, err, det = m.usar("trazafi_enviar", ruta="logout", campos={})
    anota(err, s, "Cerrar sesión y credenciales están vedados")
    c, texto, err, det = m.usar("trazafi_enviar", ruta="ajustes/accesos/impersonar", campos={"usuario_id": "1"})
    anota(err and "PENDIENTE" not in texto, s, "«Entrar como otra persona» está vedado")
    c, texto, err, det = m.usar("trazafi_abrir", ruta="../app/config.php")
    anota(err, s, "Rutas con «..» se rechazan")
    c, texto, err, det = m.usar("trazafi_enviar", ruta="tickets/999999999/comentar", campos={"contenido": ""})
    cod = re.search(r'confirmacion="([0-9A-F]{6})"', texto)
    anota(bool(cod) and "no se ha ejecutado nada" in texto, s, "Una acción no se ejecuta sin confirmación")
    c, texto, err, det = m.usar("trazafi_enviar", ruta="tickets/999999999/comentar", campos={"contenido": ""}, confirmacion="ZZZZZZ")
    anota("no se ejecutó nada" in texto, s, "Un código equivocado no ejecuta la acción")
    if cod:
        c, texto, err, det = m.usar("trazafi_enviar", ruta="tickets/999999999/comentar", campos={"contenido": "x"}, confirmacion=cod.group(1))
        anota("no se ejecutó nada" in texto, s, "El código no sirve si cambian los campos")
        c, texto, err, det = m.usar("trazafi_enviar", ruta="tickets/999999999/comentar", campos={"contenido": ""})
        cod = re.search(r'confirmacion="([0-9A-F]{6})"', texto)
        c, texto, err, det = m.usar("trazafi_enviar", ruta="tickets/999999999/comentar", campos={"contenido": ""}, confirmacion=cod.group(1) if cod else "")
        anota(c == 200 and not det and "PENDIENTE" not in texto and "419" not in texto, s, "Con el código, la acción llega al sitio con CSRF válido (ticket inexistente: sin cambios)", texto.split("\n")[0][:90])
    return cuenta


def main():
    p = argparse.ArgumentParser(description="Prueba de punta a punta de TRAZAFI")
    p.add_argument("--url", default=os.environ.get("TRAZAFI_URL", "https://fingenieria.mx"))
    p.add_argument("--sin-llave", action="store_true")
    p.add_argument("--limite", type=int, default=600, help="máximo de páginas del recorrido")
    p.add_argument("--informe", default="")
    a = p.parse_args()
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    base = a.url.rstrip("/")
    print("Prueba de punta a punta · %s · %s\n" % (base, time.strftime("%Y-%m-%d %H:%M")))
    publica(base)
    recetas_locales()
    cuenta = None
    llave = os.environ.get("TRAZAFI_MCP_LLAVE", "").strip()
    archivo = os.path.join(AQUI, "mcp", "llave.local.txt")
    if not llave and os.path.isfile(archivo):
        llave = open(archivo, encoding="utf-8").read().strip()
    if a.sin_llave or not llave:
        print("\n  (Parte B omitida: sin llave MCP. Ver docs/MCP.md)")
    else:
        print()
        cuenta = con_llave(base, llave, a.limite)
    fallas = [r for r in res if r[0] == "FALLA"]
    avisos = [r for r in res if r[0] == "aviso"]
    resumen = "%d pruebas: %d correctas, %d avisos, %d fallas" % (len(res), len(res) - len(fallas) - len(avisos), len(avisos), len(fallas))
    if cuenta:
        resumen += " · recorrido: %(ok)d páginas abiertas, %(redirige)d redirecciones, %(no_disponible)d no disponibles para la cuenta" % cuenta
    print("\n" + resumen)
    if a.informe:
        with open(a.informe, "w", encoding="utf-8") as f:
            f.write("# Prueba de punta a punta de TRAZAFI\n\n%s · %s\n\n%s\n\n| Resultado | Sección | Prueba | Detalle |\n|---|---|---|---|\n" % (base, time.strftime("%Y-%m-%d %H:%M"), resumen))
            for r in res:
                f.write("| %s | %s | %s | %s |\n" % tuple(str(x).replace("|", "/") for x in r))
    sys.exit(1 if fallas else 0)


if __name__ == "__main__":
    main()

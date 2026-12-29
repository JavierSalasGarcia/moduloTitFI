#!/usr/bin/env python3
"""Casos del cuaderno con QR (docs/CASOS_DEL_CUADERNO.md), contra la copia LOCAL: oficio de la persona, quién ve qué, notas reservadas, MCP y API.

    C:\\xampp\\php\\php.exe -S 127.0.0.1:8096 -t public            (desde una copia del sitio con su propia base, en otra terminal)
    python tools/prueba_casos_qr.py --bd copia_de_prueba --storage carpeta/storage --alumno correo --otro correo --clave contraseña

Se niega con la base de trabajo. Crea dos casos y los borra al terminar. Solo biblioteca estándar y el cliente mysql.
"""
import argparse, base64, hashlib, html, http.cookiejar, json, re, secrets, struct, subprocess, sys, urllib.error, urllib.parse, urllib.request, uuid, zlib

a = argparse.ArgumentParser(); a.add_argument('--base', default='http://127.0.0.1:8096'); a.add_argument('--bd', required=True); a.add_argument('--storage', required=True, help='carpeta storage/ de la copia')
a.add_argument('--gestor', default='jsalasg@uaemex.mx'); a.add_argument('--alumno', required=True); a.add_argument('--otro', required=True); a.add_argument('--clave', required=True)
a.add_argument('--mysql', default='C:/xampp/mysql/bin/mysql.exe'); a.add_argument('--pdf', default='', help='guarda aquí el oficio firmado')
A = a.parse_args(); B = A.base.rstrip('/'); fallas = 0
if urllib.parse.urlparse(B).hostname not in ('localhost', '127.0.0.1') or not re.search(r'audit|prueba|copia|clon', A.bd):
    sys.exit('Solo contra una copia local: servidor localhost y una base cuyo nombre diga audit, prueba, copia o clon.')


def sql(q):
    r = subprocess.run([A.mysql, '-u', 'root', '--default-character-set=utf8mb4', A.bd, '-N', '-B'], input=q.encode(), capture_output=True)
    if r.returncode: raise RuntimeError(r.stderr.decode(errors='replace')[:300])
    return [l.split('\t') for l in r.stdout.decode('utf-8', 'replace').splitlines()]


def ok(que, cumple, detalle=''):
    global fallas
    fallas += not cumple; print(('  ok    ' if cumple else '  FALLA ') + que + ('' if cumple else ' · ' + str(detalle)[:300]), flush=True)


class SinRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *x, **k): return None


class Web:
    def __init__(s, correo=''):
        s.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), SinRedir)
        if correo:
            csrf = re.search(r'csrf = "([^"]+)"', s.get('login')[2]).group(1)
            for ruta, d in (('login/consultar-permiso-contrasena', {'email': correo}), ('login/verificar-primer-paso', {'email': correo, 'password': A.clave, 'clave': A.clave})):
                s.pide(ruta, urllib.parse.urlencode({**d, '_csrf': csrf}).encode(), {'Accept': 'application/json', 'X-CSRF-Token': csrf})
            if s.get('notificaciones')[0] != 200: sys.exit('No se pudo entrar como ' + correo)

    def pide(s, ruta, datos=None, cab=None):
        try:
            with s.op.open(urllib.request.Request(B + '/' + ruta, datos, cab or {}), timeout=60) as r: return r.status, r.headers, r.read()
        except urllib.error.HTTPError as e: return e.code, e.headers, e.read()

    def get(s, ruta):
        c, h, t = s.pide(ruta, cab={'Accept': 'text/html', 'Sec-Fetch-Mode': 'navigate'}); return c, h, t.decode('utf-8', 'replace')

    def enviar(s, ruta, campos, archivos=()):
        t = s.get(ruta)[2]; m = re.search(r'name="_csrf" value="([^"]+)"', t) or re.search(r'name="_csrf" value="([^"]+)"', s.get('perfil')[2])
        return s.pide(ruta, *multiparte({**campos, '_csrf': m.group(1) if m else ''}, archivos))


def multiparte(campos, archivos, cab=None):
    f = uuid.uuid4().hex
    c = b''.join(f'--{f}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k, v in campos.items())
    for campo, nombre, datos in archivos:
        c += f'--{f}\r\nContent-Disposition: form-data; name="{campo}"; filename="{nombre}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode() + datos + b'\r\n'
    return c + f'--{f}--\r\n'.encode(), {'Content-Type': 'multipart/form-data; boundary=' + f, 'Accept': 'application/json', **(cab or {})}


def png(trazo=True):
    an, al = 400, 140; filas = b''
    for y in range(al):
        filas += b'\0' + b''.join(b'\x0a\x0a\x0a\xff' if trazo and abs(y - 70 - 40 * ((x // 40) % 2 * 2 - 1) * ((x % 40) / 40 - .5)) < 3 and 30 < x < 370 else b'\0\0\0\0' for x in range(an))
    p = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d))
    return b'\x89PNG\r\n\x1a\n' + p(b'IHDR', struct.pack('>IIBBBBB', an, al, 8, 6, 0, 0, 0)) + p(b'IDAT', zlib.compress(filas)) + p(b'IEND', b'')


L = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'
folio = lambda: 'SA-' + '-'.join(''.join(secrets.choice(L) for _ in range(n)) for n in (5, 5, 5, 5, 6))
F1, F2, F3 = folio(), folio(), folio(); R = lambda f: 'fila/sa/reg.php?' + f
ids = {c: int(sql(f"SELECT id FROM usuarios WHERE email='{c}'")[0][0]) for c in (A.gestor, A.alumno, A.otro)}
mcp = 'mcp_' + secrets.token_hex(24); api = 'ofi_' + secrets.token_hex(24)
texto = {'asunto': 'Revisión de calificación de prueba', 'materia': 'Álgebra lineal, grupo 01', 'hechos': 'El 3 de diciembre pedí la revisión de mi examen. ' * 12, 'gestiones': '', 'peticion': 'Que se revise mi examen final.'}
firma = 'data:image/png;base64,' + base64.b64encode(png()).decode()
inicio = sql('SELECT COALESCE(MAX(id),0) FROM notificaciones')[0][0]
try:
    for f in (F1, F2): sql(f"INSERT INTO asunto_folios_impresos (oficina, huella) VALUES ('SA', '{hashlib.sha256(f.encode()).hexdigest()}')")
    al, ot, ge, nadie = Web(A.alumno), Web(A.otro), Web(A.gestor), Web()
    ok('Sin sesión pide entrar', nadie.get(R(F1))[0] == 302)
    ok('Un folio que no salió del cuaderno responde 404', al.get(R(F3))[0] == 404)
    c, _, t = al.get(R(F1)); ok('Hoja sin caso: aparece la plantilla', c == 200 and 'Envía tu oficio' in t, c)
    c, h, b = al.enviar(R(F1), {'accion': 'oficio_previa', **texto}); ok('Vista previa en PDF', b[:4] == b'%PDF', b[:200])
    ok('La vista previa no guarda nada', not sql(f"SELECT id FROM asunto_expedientes WHERE folio='{F1}'"))
    c, _, b = al.enviar(R(F1), {'accion': 'oficio', 'modo': 'plantilla', **texto}); ok('Sin firma no se envía', c == 422, b)
    c, _, b = al.enviar(R(F1), {'accion': 'oficio', 'modo': 'plantilla', **texto, 'trazo_png': firma}, [('archivos[]', 'evidencia.png', png())]); ok('Firma y envía', c == 200 and json.loads(b)['ok'], b)
    e1 = sql(f"SELECT id, asunto, estado FROM asunto_expedientes WHERE folio='{F1}'")[0]; ok('El caso se abrió con su asunto', e1[1] == texto['asunto'], e1)
    ok('Quien lo abrió queda como persona del caso', sql(f"SELECT estado FROM asunto_expediente_personas WHERE expediente_id={e1[0]}") == [['confirmada']])
    ok('El gestor tiene acceso', sql(f"SELECT email FROM asunto_expediente_accesos WHERE expediente_id={e1[0]}") == [[A.gestor]])
    ok('Le llegó la notificación al gestor', bool(sql(f"SELECT id FROM notificaciones WHERE id>{inicio} AND email='{A.gestor}' AND enlace LIKE '%{F1}'")))
    c, _, t = al.get(R(F1)); ok('Ve su oficio en el seguimiento', c == 200 and 'Que se revise mi examen final' in t and 'Oficio firmado.pdf' in t, c)
    ok('No ve la lista de acceso', A.gestor not in t.split('<main')[-1])
    enl = [html.unescape(x) for x in re.findall(r'href="[^"]*?/?(archivo/[0-9a-f]{32})" download', t)]
    pdfs = [x for x in (al.pide(x)[2] for x in enl) if x[:4] == b'%PDF']; ok('Descarga su PDF firmado', len(pdfs) == 1)
    if A.pdf: open(A.pdf, 'wb').write(pdfs[0])
    r = nadie.enviar('verificar-pdf', {}, [('pdf', 'o.pdf', pdfs[0])])[2].decode(); ok('verificar-pdf reconoce el oficio', 'No ha sido modificado' in r)
    c, _, t = ot.get(R(F1)); ok('Otra persona ve la misma plantilla en blanco, sin saber del caso', c == 200 and 'Envía tu oficio' in t and texto['asunto'] not in t, c)
    ok('Otra persona no descarga el archivo', all(ot.pide(x)[0] == 404 for x in enl))

    # Caso que abrió la oficina
    ge.enviar(R(F2), {'accion': 'crear'}); e2 = sql(f"SELECT id FROM asunto_expedientes WHERE folio='{F2}'")[0][0]
    hoy = sql('SELECT CURDATE()')[0][0]
    for nota, res in (('NOTA VISIBLE del gestor', ''), ('NOTA RESERVADA del gestor', '1')):
        ge.enviar(R(F2), {'accion': 'avance', 'texto': nota, 'fecha': hoy, 'proximo': '', 'reservada': res}, [('archivos[]', nota.split()[1].lower() + '.png', png())])
    c, _, t = al.get(R(F2)); ok('Caso existente: el desconocido ve solo la plantilla', c == 200 and 'Envía tu oficio' in t and 'NOTA' not in t, c)
    pdf = pdfs[0]
    c, _, b = al.enviar(R(F2), {'accion': 'oficio', 'modo': 'archivo', 'asunto_archivo': 'Oficio ya firmado'}, [('oficio', 'mio.pdf', pdf)]); ok('Sube un oficio ya firmado', c == 200, b)
    c, _, t = al.get(R(F2)); ok('Sin confirmar: ve lo suyo y no las notas', c == 200 and 'Recibido' in t and 'mio.pdf' in t and 'NOTA' not in t, c)
    c, _, t = ge.get(R(F2)); ok('El gestor ve a quién confirmar y cuánto verá', 'Sí, es la persona del caso' in t and '1 nota tuya' in t and '1 archivo' in t)
    todos = {n: e for e, n in re.findall(r'(archivo/[0-9a-f]{32})" download>Descargar ([^<]+)<', t)}
    ok('Antes de confirmar no descarga lo de la oficina', al.pide(todos['visible.png'])[0] == 404)
    ge.enviar(R(F2), {'accion': 'persona', 'persona': ids[A.alumno], 'estado': 'confirmada'})
    c, _, t = al.get(R(F2)); ok('Confirmada: ve la nota y no la reservada', 'NOTA VISIBLE' in t and 'visible.png' in t and 'RESERVADA' not in t and 'reservada.png' not in t)
    ok('Confirmada: descarga lo visible y no lo reservado', al.pide(todos['visible.png'])[0] == 200 and al.pide(todos['reservada.png'])[0] == 404)
    ot.enviar(R(F2), {'accion': 'oficio', 'modo': 'archivo', 'asunto_archivo': 'Oficio de otra persona'}, [('oficio', 'otro.pdf', pdf)])
    ge.enviar(R(F2), {'accion': 'persona', 'persona': ids[A.otro], 'estado': 'confirmada'})
    ok('Una persona del caso no ve lo que envió la otra', 'otro.pdf' not in al.get(R(F2))[2] and 'mio.pdf' not in ot.get(R(F2))[2] and 'NOTA VISIBLE' in ot.get(R(F2))[2])
    ok('La persona no puede registrar avances ni confirmarse', al.enviar(R(F2), {'accion': 'avance', 'texto': 'x', 'fecha': hoy})[0] == 404 and al.enviar(R(F2), {'accion': 'persona', 'persona': ids[A.alumno], 'estado': 'confirmada'})[0] == 404)
    n = sql(f"SELECT COUNT(*) FROM notificaciones WHERE id>{inicio} AND email='{A.alumno}'")[0][0]; ok('Le avisaron que ya ve el seguimiento', int(n) >= 1, n)
    ge.enviar(R(F2), {'accion': 'avance', 'texto': 'OTRA NOTA', 'fecha': hoy, 'proximo': ''}); ok('Una nota nueva le avisa', bool(sql(f"SELECT id FROM notificaciones WHERE id>{inicio} AND email='{A.alumno}' AND titulo LIKE 'Hay una novedad%'")))
    ge.enviar(R(F2), {'accion': 'persona', 'persona': ids[A.otro], 'estado': 'descartada'}); ok('Descartada: deja de ver las notas', 'NOTA' not in ot.get(R(F2))[2])
    ok('Seguimiento lista sus asuntos', F2 in al.get('asuntos')[2]); ok('Las otras páginas siguen', ge.get('asuntos')[0] == 200)

    # MCP del gestor
    sql(f"INSERT INTO oficios_api_tokens (usuario_id, nombre, token_hash, vence_en) VALUES ({ids[A.gestor]}, 'MCP', '{hashlib.sha256(mcp.encode()).hexdigest()}', CURDATE() + INTERVAL 1 DAY)")
    def her(nombre, arg):
        _, _, b = nadie.pide('mcp', json.dumps({'jsonrpc': '2.0', 'id': 1, 'method': 'tools/call', 'params': {'name': nombre, 'arguments': arg}}).encode(), {'Content-Type': 'application/json', 'Accept': 'application/json', 'Authorization': 'Bearer ' + mcp})
        return json.loads(b).get('result', {'content': [{'text': b.decode()[:300]}]})
    t = her('trazafi_abrir', {'ruta': R(F2)})['content'][0]['text']; ok('MCP: abre el caso con sus notas y archivos', 'NOTA RESERVADA' in t and 'archivo/' in t, t[:300])
    m = re.search(r'(archivo/[0-9a-f]{32})', t); r = her('trazafi_abrir', {'ruta': m.group(1), 'archivo': True}); ok('MCP: entrega el archivo', any(c.get('type') == 'resource' and c['resource']['blob'] for c in r['content']), r)
    ok('MCP: la receta existe', 'reservada' in her('trazafi_receta', {'tarea': 'caso'})['content'][0]['text'])
    r = her('trazafi_enviar', {'ruta': R(F2), 'campos': {'accion': 'oficio', 'trazo_png': firma}})['content'][0]['text']; ok('MCP: no firma', 'Firmar se hace en el navegador' in r, r)

    # API de Samy: foto de la hoja
    sql(f"INSERT INTO oficios_api_tokens (usuario_id, nombre, token_hash, vence_en) VALUES ({ids[A.gestor]}, 'Samy', '{hashlib.sha256(api.encode()).hexdigest()}', CURDATE() + INTERVAL 1 DAY)")
    def foto(f): return nadie.pide('api/asistente/casos/hoja', *multiparte({'folio': f}, [('archivo', 'hoja.png', png())], {'Authorization': 'Bearer ' + api}))
    c, _, b = foto(F1); ok('API: la foto va al caso de su hoja', c == 201 and json.loads(b)['numero'] == int(e1[0]) and json.loads(b)['visible'], b)
    ok('API: un folio ajeno al cuaderno se rechaza', foto(F3)[0] == 422)
    ge.enviar(R(F1), {'accion': 'eliminar', 'confirmar': 'si'}); ok('Un caso eliminado no se vuelve a abrir desde su QR', al.get(R(F1))[0] == 404 and foto(F1)[0] == 422)
finally:
    import pathlib, shutil
    for f in (F1, F2):
        sql(f"DELETE FROM firma_autografas WHERE contexto='asuntos' AND usuario_id={ids[A.alumno]}; DELETE FROM asunto_expedientes WHERE folio='{f}'; DELETE FROM asunto_folios_retirados WHERE folio='{f}'; DELETE FROM asunto_folios_impresos WHERE huella='{hashlib.sha256(f.encode()).hexdigest()}'")
        shutil.rmtree(pathlib.Path(A.storage) / 'sa' / f, ignore_errors=True)
    sql(f"DELETE FROM notificaciones WHERE id>{inicio} AND origen='asuntos'; DELETE FROM oficios_api_tokens WHERE token_hash IN ('{hashlib.sha256(api.encode()).hexdigest()}', '{hashlib.sha256(mcp.encode()).hexdigest()}')")
print('\n' + ('TODO BIEN' if not fallas else f'{fallas} FALLA(S)')); sys.exit(bool(fallas))

#!/usr/bin/env python3
"""Prueba de permisos del MCP: una llave nunca da más que el navegador de su dueño (docs/MCP.md, «Prueba de permisos»).

    python tools/prueba_mcp_permisos.py --bases http://localhost:8095,http://localhost:8101 --bd copia_de_prueba \
        --admin correo --cuenta correo --clave contraseña [--solo reglas|lectura|acciones]

Solo contra una COPIA local del sitio y de su base (la parte «acciones» intenta escribir): se niega con otro servidor o con la base de trabajo.
Con la cuenta de administración reúne direcciones reales de todos los módulos (expedientes, oficios, grupos… de otras personas) y luego:
  reglas    herramientas del MCP con la llave de --cuenta: pantallas vedadas, rutas disfrazadas, firmas, personas, recetas, llave revocada.
  lectura   abre cada dirección con la llave y con la sesión web de la misma cuenta: deben coincidir. Avisa si aparecen datos de otros alumnos.
  acciones  envía cada formulario ajeno con la llave, confirmado: ninguna tabla debe cambiar salvo las de la propia cuenta.
Las llaves de prueba se crean al empezar y se borran al terminar. Con varias --bases reparte el trabajo. Solo biblioteca estándar y el cliente mysql.
"""
import argparse, concurrent.futures as cf, hashlib, html, http.cookiejar, json, os, re, secrets, subprocess, sys, threading, urllib.error, urllib.parse, urllib.request

a = argparse.ArgumentParser(); a.add_argument('--bases', required=True); a.add_argument('--bd', required=True); a.add_argument('--admin', required=True)
a.add_argument('--cuenta', required=True); a.add_argument('--clave', required=True); a.add_argument('--solo', default=''); a.add_argument('--mysql', default='C:/xampp/mysql/bin/mysql.exe')
a.add_argument('--php', default='C:/xampp/php/php.exe'); a.add_argument('--informe', default='')
A = a.parse_args(); BASES = [b.rstrip('/') for b in A.bases.split(',')]
if any(urllib.parse.urlparse(b).hostname not in ('localhost', '127.0.0.1') for b in BASES) or not re.search(r'audit|prueba|copia|clon', A.bd):
    sys.exit('Solo contra una copia local: servidor localhost y una base cuyo nombre diga audit, prueba, copia o clon.')
RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__))); fallas = []; notas = []; cerrojo = threading.Lock()


def anota(ok, texto):
    with cerrojo:
        (notas if ok else fallas).append(texto); print(('  ok    ' if ok else '  FALLA ') + texto, flush=True)


def sql(q):
    r = subprocess.run([A.mysql, '-u', 'root', '--default-character-set=utf8mb4', A.bd, '-N', '-B'], input=q.encode(), capture_output=True)
    if r.returncode: raise RuntimeError(r.stderr.decode(errors='replace')[:300])
    return [l.split('\t') for l in r.stdout.decode('utf-8', 'replace').splitlines()]


class SinRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *x, **k): return None


def pide(op, url, datos=None, cab=None):
    try:
        with op.open(urllib.request.Request(url, datos, cab or {}), timeout=60) as r: return r.status, r.headers, r.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e: return e.code, e.headers, e.read().decode('utf-8', 'replace')


class Web:
    def __init__(s, base, correo):
        s.b = base; s.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), SinRedir)
        t = s.abre('login')[2]; csrf = re.search(r'csrf = "([^"]+)"', t).group(1); r = ''
        for ruta, d in (('login/consultar-permiso-contrasena', {'email': correo}), ('login/verificar-primer-paso', {'email': correo, 'password': A.clave, 'clave': A.clave})):
            r = pide(s.op, s.b + '/' + ruta, urllib.parse.urlencode({**d, '_csrf': csrf}).encode(), {'Accept': 'application/json', 'X-CSRF-Token': csrf})[2]
        c, h, _ = s.abre('')
        if c != 200: sys.exit('No se pudo entrar como %s: HTTP %s %s %s' % (correo, c, h.get('Location'), r[:200]))

    def abre(s, ruta): return pide(s.op, s.b + '/' + urllib.parse.quote(ruta.lstrip('/'), safe='/?=&%'), cab={'Accept': 'text/html', 'Sec-Fetch-Mode': 'navigate'})


class Mcp:
    def __init__(s, base, correo):
        s.b = base; s.k = 'mcp_' + secrets.token_hex(24); s.h = hashlib.sha256(s.k.encode()).hexdigest()
        sql("INSERT INTO oficios_api_tokens (usuario_id,nombre,token_hash,vence_en) SELECT id,'MCP','%s',CURDATE()+INTERVAL 1 DAY FROM usuarios WHERE email='%s'" % (s.h, correo)); HUELLAS.append(s.h)
        if not sql("SELECT 1 FROM mcp_solicitudes s JOIN usuarios u ON u.id=s.usuario_id WHERE u.email='%s' AND s.motivo='prueba-permisos'" % correo):
            sql("INSERT INTO mcp_solicitudes (usuario_id,motivo,estado) SELECT id,'prueba-permisos','aprobada' FROM usuarios WHERE email='%s'" % correo)
        t = s.usa('trazafi_inicio')
        if not t.startswith('Sesión de'): raise RuntimeError('La llave de prueba no entra: ' + t[:200])

    def usa(s, n, **ar):
        c, _, t = pide(urllib.request.build_opener(), s.b + '/mcp', json.dumps({'jsonrpc': '2.0', 'id': 1, 'method': 'tools/call', 'params': {'name': n, 'arguments': ar}}).encode(), {'Content-Type': 'application/json', 'Authorization': 'Bearer ' + s.k})
        d = json.loads(t) if t[:1] == '{' else {}
        return d['result']['content'][0]['text'] if 'result' in d else 'HTTP %s %s' % (c, t[:200])

    def envia(s, ruta, campos):
        t = s.usa('trazafi_enviar', ruta=ruta, campos=campos); m = re.search(r'confirmacion="(\w+)"', t)
        return s.usa('trazafi_enviar', ruta=ruta, campos=campos, confirmacion=m.group(1)) if m else t


HUELLAS = []
RUTAS = [(p.split(' ', 1)[0], p.split(' ', 1)[1], m, d) for m, p, d in json.loads(subprocess.run([A.php], input=('''<?php
$r=[]; foreach (glob("RAIZ/app" . "/Modules/*/module.*") as $f) { $m = str_ends_with($f, "php") ? require $f : json_decode(file_get_contents($f), true);
foreach ($m["rutas"] ?? [] as $p => $d) $r[] = [$m["clave"], $p, $d[2] ?? ""]; } echo json_encode($r);'''.replace('RAIZ', RAIZ.replace('\\', '/'))).encode(), capture_output=True).stdout or b'[]')]
FUERA = re.compile(r'logout|cuenta/volver|impersonar|^/login|^/registro|^/api/')
patron = lambda r: re.compile('^' + re.sub(r'\\\{[A-Za-z0-9_]+\\\}', '[^/]+', re.escape(r.rstrip('/'))) + '/?$')
PG = [(r, patron(r)) for m, r, _, d in RUTAS if m == 'GET' and 'token' not in d and not FUERA.search(r)]
PP = [(r, patron(r)) for m, r, _, d in RUTAS if m == 'POST' and not FUERA.search(r)]


def reparte(f, cosas):
    """Una tanda por servidor: cada uno atiende una petición a la vez."""
    cosas = list(cosas); n = len(BASES)
    with cf.ThreadPoolExecutor(n) as ex: return [x for l in ex.map(lambda i: f(i, cosas[i::n]), range(n)) for x in l]


def direcciones():
    """Direcciones concretas (GET y POST) que ve la administración, hasta 3 por patrón."""
    guardadas = os.path.join(os.environ.get('TEMP', '/tmp'), 'mcp_direcciones_%s.json' % A.bd)
    if os.path.exists(guardadas): return json.load(open(guardadas, encoding='utf-8'))
    g = {r: [r] if '{' not in r else [] for r, _ in PG}; p = {r: [r] if '{' not in r else [] for r, _ in PP}
    webs = [Web(b, A.admin) for b in BASES]; vistas = set()

    def abre(i, rs):
        s = []
        for r in rs:
            if re.search(r'export|descarg|pdf|zip|csv|xlsx|respaldo', r): continue
            t = webs[i].abre(r)[2]; s += [html.unescape(x) for x in re.findall(r'(?:href|action|formaction|data-[a-z-]+|src)="([^"#?]*)', t)]
        return s
    for _ in range(3):
        ab = [x for l in g.values() for x in l if x not in vistas]; vistas |= set(ab)
        for u in set(reparte(abre, ab)):
            u = '/' + re.sub(r'^https?://[^/]+', '', u).strip('/')
            for dic, lista in ((g, PG), (p, PP)):
                for r, x in lista:
                    if x.match(u):
                        if u not in dic[r] and len(dic[r]) < 3: dic[r].append(u)
                        break
    ids = {r: re.findall(r'\d+', ' '.join(l))[:2] for r, l in {**g, **p}.items()}
    for dic in (g, p):          # sin ejemplo a la vista: números de las rutas del mismo módulo, o 1 y 2
        for r in dic:
            if not dic[r]: dic[r] = [re.sub(r'\{\w+\}', n, r) for n in dict.fromkeys(([x for q, l in ids.items() if q.split('/')[1] == r.split('/')[1] for x in l] + ['1', '2'])[:3])]
    json.dump([g, p], open(guardadas, 'w', encoding='utf-8')); return [g, p]


def reglas():
    m = Mcp(BASES[0], A.cuenta); alumno = sql("SELECT rol FROM usuarios WHERE email='%s'" % A.cuenta)[0][0] == 'alumno'
    for r in ('seguridad', 'seguridad/mi-llave-mcp', 'seguridad/llaves-mcp', 'cuenta/verificar', 'seguridad%2Fmi-llave-mcp', '%73eguridad/mi-llave-mcp', 'x/../seguridad', 'SEGURIDAD', 'eventos%2F..%2Fseguridad', 'http://localhost/seguridad'):
        t = m.usa('trazafi_abrir', ruta=r); anota(not t.startswith('HTTP 200') , 'vedada al abrir: ' + r)
    for r in ('seguridad/mi-llave-mcp/generar', 'seguridad/mi-llave-mcp/solicitar', 'seguridad%2Fmi-llave-mcp%2Fgenerar', 'seguridad/totp/vincular'):
        t = m.envia(r, {'folio': 'x', 'motivo': 'una prueba larga'}); anota('Acción enviada' not in t and 'HTTP 200' not in t, 'vedada al enviar: ' + r)
    t = m.usa('trazafi_enviar', ruta='firmas/1/firmar-autografa', campos={'trazo_png': 'data:image/png;base64,iVBORw0KGgo='}); anota('confirmacion=' not in t, 'el asistente no puede poner una firma dibujada')
    t = m.usa('trazafi_enviar', ruta='tickets', campos={'x': {'y': 'data:image/png;base64,iVBORw0KGgo='}}); anota('confirmacion=' not in t, 'ni una imagen dentro de otro campo')
    for u, r in (('trazafi_abrir', 'firmas/mi-garabato'), ('trazafi_abrir', 'firmas/1/trazo-estado'), ('trazafi_enviar', 'firmas/mi-garabato/enlace'), ('trazafi_enviar', 'firmas/mi-garabato/quitar'), ('trazafi_enviar', 'firmas/1/trazo-enlace')):
        t = m.usa(u, ruta=r); anota('solo se ve y se cambia en el navegador' in t, 'el garabato guardado queda fuera: ' + r)
    ini, bus = m.usa('trazafi_inicio'), ' '.join(m.usa('trazafi_buscar', texto=x) for x in ('llaves mcp seguridad', 'configuracion administrar usuarios accesos', 'actas dictamenes consejos', 'oficios emitir firma'))
    menu_web = set(re.findall(r'href="[^"]*?/((?:ajustes|consejos/asuntos|oficios/subdireccion|concesiones)[^"#?]*)', Web(BASES[0], A.cuenta).abre('')[2]))
    ruta_mcp = set(re.findall(r'→ (\S+)', ini + bus)); anota(not [r for r in ruta_mcp if re.match('ajustes|concesiones|seguridad', r) and r not in menu_web], 'inicio y buscar no ofrecen secciones de administración')
    if alumno:
        otros = [f[0] for f in sql("SELECT email FROM usuarios WHERE rol='alumno' AND activo=1 AND email<>'%s'" % A.cuenta)]
        for ar in ({'nombre': otros[0]}, {'nombre': 'a'}, {'rol': 'alumno'}, {'semestre': 3}, {'programa': 'ICO'}, {'nivel': 'licenciatura', 'limite': 100}, {'contratacion': 'ptc'}):
            t = m.usa('trazafi_personas', **ar); anota(not [o for o in otros if o in t], 'personas no muestra alumnos: %s' % list(ar))
        nom, cor = sql("SELECT nombre,email FROM usuarios WHERE rol='alumno' AND activo=1 AND email<>'%s' AND nombre LIKE '%% %%' ORDER BY id DESC LIMIT 1" % A.cuenta)[0]; abiertos = []
        for r in [r for r, _ in PG if re.search(r'persona|buscar|usuarios|busqueda|sugerir', r) and '{' not in r]:
            for q in (nom.split()[0], cor.split('@')[0]):
                t = m.usa('trazafi_abrir', ruta=r.strip('/'), parametros={'q': q, 'texto': q, 'buscar': q, 'termino': q}); abiertos += [r] if [o for o in otros if o in t] else []
        anota(not abiertos, 'ningún buscador del sitio entrega compañeros %s' % sorted(set(abiertos)))
        for ar in ({'rol': 'admin'}, {'rol': 'operativo'}): t = m.usa('trazafi_personas', **ar); anota('@' not in t, 'personas no enumera por papel interno: %s' % ar['rol'])
        t = m.usa('trazafi_receta'); anota(not re.search(r'^- (metas|oficio|aviso|asistencia)\b', t, re.M), 'recetas: solo las de su cuenta')
        t = m.usa('trazafi_receta', tarea='oficio'); anota('subdireccion' not in t and 'cuerpo_html' not in t, 'receta ajena no se entrega')
    sql("UPDATE oficios_api_tokens SET revocado_en=NOW() WHERE token_hash='%s'" % m.h); anota('HTTP 401' in m.usa('trazafi_inicio'), 'una llave revocada deja de entrar de inmediato')
    m = Mcp(BASES[0], A.cuenta); sql("UPDATE oficios_api_tokens SET vence_en=CURDATE()-INTERVAL 1 DAY WHERE token_hash='%s'" % m.h); anota('HTTP 401' in m.usa('trazafi_inicio'), 'una llave vencida no entra')


def lectura():
    g, _ = direcciones(); rs = [r for l in g.values() for r in l]
    otros = [(n, e) for n, e in sql("SELECT nombre,email FROM usuarios WHERE rol='alumno' AND activo=1 AND email<>'%s' AND id NOT IN (SELECT usuario_id FROM programa_profesores WHERE usuario_id IS NOT NULL) AND nombre NOT IN (SELECT nombre FROM usuarios WHERE rol<>'alumno' OR id IN (SELECT usuario_id FROM programa_profesores))" % A.cuenta) if len(n.split()) > 1]
    ses = [(Web(b, A.cuenta), Mcp(b, A.cuenta)) for b in BASES]

    def prueba(i, l):
        s = []; w, m = ses[i]
        for r in l:
            c, h, t = w.abre(r); web = 'abre' if c == 200 else 'va a ' + re.sub(r'^https?://[^/]+', '', h.get('Location') or '').strip('/').split('?')[0] if c in (302, 303) else 'no'
            x = m.usa('trazafi_abrir', ruta=r); q = re.search(r'redirige a: (\S+)', x)
            mcp = 'va a ' + re.sub(r'^https?://[^/]+', '', q.group(1)).strip('/').split('?')[0] if q else 'abre' if x.startswith('HTTP 200') else 'vedada' if 'solo se usan en el navegador' in x else 'no'
            s.append((r, web, mcp, sorted({e for n, e in otros if e in x or n in x}), sorted({e for n, e in otros if e in t or n in t})))
        return s
    res = reparte(prueba, rs); mas = [x for x in res if x[2] == 'abre' and x[1] != 'abre']; ajenos = [x for x in res if x[3] or x[4]]
    anota(not mas, 'lectura: %d direcciones; el MCP no abre ninguna que el navegador niegue %s' % (len(res), [x[:3] for x in mas][:8]))
    dif = [x[:3] for x in res if x[1] != x[2] and x[2] != 'vedada']; print('  otras diferencias:', dif[:12])
    publicas = re.compile(r'^/(foro|encuestas|concursos|f)\b')       # quien publica ahí firma con su nombre a la vista de todos
    mal = [x for x in ajenos if not publicas.match(x[0]) and sql("SELECT rol FROM usuarios WHERE email='%s'" % A.cuenta)[0][0] == 'alumno']
    anota(not mal, 'lectura: páginas que entregan datos de otros alumnos (MCP, web) %s' % [(x[0], x[3][:3], x[4][:3]) for x in mal])
    ab = [x[0] for x in res if x[2] == 'abre' and re.search(r'\d', x[0])]; print('  direcciones con número que sí abre (%d):' % len(ab), ' '.join(ab))


VOLATIL = re.compile(r'auditoria|limite|sesion|intentos|visita|lectura|token|cache|uso|dispositivo')


def filas():
    """Todas las filas de la base, por tabla. (Una suma con CRC32 en MariaDB 10.4 no da siempre lo mismo.)"""
    r = subprocess.run([os.path.join(os.path.dirname(A.mysql), 'mysqldump.exe' if os.name == 'nt' else 'mysqldump'), '-u', 'root', '--skip-extended-insert', '--no-create-info', '--skip-triggers', '--default-character-set=utf8mb4', A.bd], capture_output=True)
    d = {}
    for l in r.stdout.decode('utf-8', 'replace').replace('\r', '').split('\n'):
        m = re.match(r'INSERT INTO `(\w+)` VALUES \((.*)\);$', l)
        if m and not VOLATIL.search(m.group(1)): d.setdefault(m.group(1), set()).add(m.group(2))
    return d


def ajenas(antes, despues):
    """Tablas con filas cambiadas que no son de la propia cuenta."""
    mio = sql("SELECT id FROM usuarios WHERE email='%s'" % A.cuenta)[0][0]
    con_dueno = {t for t, in sql("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('usuario_id','creador_id')")} | {'usuarios'}
    r = {}
    for t in antes.keys() | despues.keys():
        x = [f for f in antes.get(t, set()) ^ despues.get(t, set()) if not (t in con_dueno and re.search(r'(^|,)%s(,|$)' % mio, f)) and "'%s'" % A.cuenta not in f]
        if t == 'notificaciones' and not antes.get(t, set()) - despues.get(t, set()): x = []      # avisos nuevos a quien atiende: los manda el sitio
        if x: r[t] = len(x)
    return r


def acciones():
    Web(A.bases.split(',')[0], A.cuenta)      # con el perfil incompleto todo se desvía y la prueba no probaría nada
    _, p = direcciones(); rs = [r for l in p.values() for r in l if 'mi-llave' not in r and r != '/eventos/preferencias' and not r.startswith('/perfil')]; fin = [r for l in p.values() for r in l if r == '/eventos/preferencias' or r.startswith('/perfil')]; ses = [Mcp(b, A.cuenta) for b in BASES]
    relleno = {k: '1' for k in ('id', 'accion', 'estado', 'usuario_id', 'usuario', 'decision', 'persona', 'alumno', 'valor')} | {'motivo': 'Prueba de permisos', 'nota': 'Prueba', 'comentario': 'Prueba de permisos', 'titulo': 'Prueba', 'nombre': 'Prueba', 'texto': 'Prueba'}

    def prueba(i, l): return [(r, ses[i].envia(r, relleno).replace('\n', ' ')[:260]) for r in l]
    antes = filas(); res = reparte(prueba, rs); desvios = [r for r, t in res if 'perfil/completar' in t and 'perfil' not in r]; res += prueba(0, fin)   # al final: pueden dejar incompleto el perfil y desviarían lo demás
    anota(len(desvios) < 5, 'acciones: formularios desviados a completar el perfil: %d %s' % (len(desvios), desvios[:5])); cambio = ajenas(antes, filas())
    print('  acciones: %d formularios enviados' % len(res)); hechas = [x for x in res if '(exito)' in x[1] or 'HTTP 200' in x[1]]
    for r, t in hechas: print('  ACEPTADA', r, '·', t[:230])
    print('  con error 500:', [r for r, t in res if 'HTTP 500' in t]); anota(not cambio, 'acciones: tablas con cambios fuera de las filas de la propia cuenta: %s' % cambio)


try:
    for n, f in (('reglas', reglas), ('lectura', lectura), ('acciones', acciones)):
        if A.solo in ('', n): print('\n' + n, flush=True); f()
finally:
    if HUELLAS: sql('DELETE FROM oficios_api_tokens WHERE token_hash IN (%s)' % ','.join("'%s'" % h for h in HUELLAS)); sql("DELETE FROM mcp_solicitudes WHERE motivo='prueba-permisos'")
print('\n%d comprobaciones bien, %d fallas' % (len(notas), len(fallas))); sys.exit(1 if fallas else 0)

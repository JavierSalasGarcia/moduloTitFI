#!/usr/bin/env python3
"""Carga los planes de estudio (docs/PLANES_DE_ESTUDIO.md): sube los PDF de storage/planes/ y registra asignaturas y documentos.

  python tools/planes/cargar.py --simular    revisa el catálogo y el manifiesto, sin tocar nada
  python tools/planes/cargar.py --local      registra en la base local (XAMPP)
  python tools/planes/cargar.py              sube a producción lo que falte y registra

Lee tools/planes/catalogo.txt (asignaturas por periodo) y storage/planes/manifiesto.json (un renglón por PDF:
siglas, asignatura o null, tipo, titulo, archivo, bytes, paginas, sha256). Es repetible: solo sube lo que falta o cambió de tamaño;
la base queda igual al manifiesto. No borra archivos.
"""
import argparse, concurrent.futures as cf, ftplib, hashlib, json, os, subprocess, sys, tempfile, threading, time

AQUI = os.path.dirname(os.path.abspath(__file__))
RAIZ = os.path.dirname(os.path.dirname(AQUI))
sys.path.insert(0, os.path.join(RAIZ, "tools", "subir"))
import subir  # noqa: E402

TIPOS = ("plan", "mapa", "programa", "guia_evaluacion", "guia_pedagogica", "guion_instruccional", "otro")


def catalogo():
    planes, actual = [], None
    for l in open(os.path.join(AQUI, "catalogo.txt"), encoding="utf-8"):
        l = l.strip()
        if not l or l[0] in "#=":
            continue
        if l[0] == "@":
            s, anio, cr = l[1:].split("|")
            actual = {"siglas": s, "anio": int(anio), "creditos": int(cr), "asignaturas": []}
            planes.append(actual)
            continue
        k, v = l.split("|", 1)
        periodo, estrella, linea = k.partition("*")
        for n in v.split("; "):
            actual["asignaturas"].append([n.strip(), int(periodo), int(bool(estrella)), linea or None, len(actual["asignaturas"])])
    return planes


def revisar(planes, docs):
    nombres = {p["siglas"]: {a[0] for a in p["asignaturas"]} for p in planes}
    vistos = set()
    for d in docs:
        ruta = os.path.join(RAIZ, "storage", *d["archivo"].split("/"))
        assert d["siglas"] in nombres, d
        assert d["asignatura"] is None or d["asignatura"] in nombres[d["siglas"]], d
        assert d["tipo"] in TIPOS and d["archivo"].startswith("planes/") and ".." not in d["archivo"], d
        assert d["archivo"] not in vistos, "archivo repetido: " + d["archivo"]
        vistos.add(d["archivo"])
        with open(ruta, "rb") as f:
            datos = f.read()
        assert len(datos) == d["bytes"] and hashlib.sha256(datos).hexdigest() == d["sha256"] and datos[:5] == b"%PDF-", "no coincide: " + ruta


def subir_archivos(docs, hilos=4):
    f = subir.conectar()
    hechos = set()
    remotos = {}
    for c in sorted({os.path.dirname("storage/" + d["archivo"]) for d in docs}):
        subir.crear_dirs(f, c, hechos)
        for n, at in f.mlsd(c):
            if at.get("type") == "file":
                remotos[f"{c}/{n}"] = int(at.get("size", -1))
    f.quit()
    faltan = [d for d in docs if remotos.get("storage/" + d["archivo"]) != d["bytes"]]
    print(f"{len(docs) - len(faltan)} archivos ya están; faltan {len(faltan)} ({sum(d['bytes'] for d in faltan) / 1e6:.0f} MB)", flush=True)
    local, cuenta, candado = threading.local(), [0], threading.Lock()

    def uno(d):
        ruta = os.path.join(RAIZ, "storage", *d["archivo"].split("/"))
        for intento in range(5):
            try:
                if getattr(local, "f", None) is None:
                    local.f = subir.conectar()
                subir.subir_bytes(local.f, "storage/" + d["archivo"], open(ruta, "rb").read(), hechos)
                with candado:
                    cuenta[0] += 1
                    if cuenta[0] % 25 == 0 or cuenta[0] == len(faltan):
                        print(f"  {cuenta[0]}/{len(faltan)}", flush=True)
                return None
            except (ftplib.all_errors + (RuntimeError,)) as e:
                local.f = None
                error = repr(e)
                time.sleep(3 * (intento + 1))
        return d["archivo"] + " " + error

    with cf.ThreadPoolExecutor(hilos) as ex:
        fallas = [x for x in ex.map(uno, faltan) if x]
    if fallas:
        sys.exit("No se subieron:\n" + "\n".join(fallas))


def registro_php(planes, docs):
    datos = json.dumps({"planes": planes, "docs": docs}, ensure_ascii=False)
    return ("$x = json_decode(<<<'DATOS'\n" + datos + "\nDATOS, true, 512, JSON_THROW_ON_ERROR);\n" + r"""
$db = '\App\Core\Database'; $pdo = $db::pdo(); $pdo->beginTransaction();
try {
  $planes = []; $asig = []; $sobran = [];
  foreach ($x['planes'] as $p) {
    $prog = $db::valor('SELECT id FROM programas WHERE siglas = ?', [$p['siglas']]);
    if (!$prog) throw new RuntimeException('No existe el programa ' . $p['siglas']);
    $db::ejecutar('INSERT INTO plan_estudios (programa_id, anio, creditos) VALUES (?,?,?) ON DUPLICATE KEY UPDATE creditos = VALUES(creditos)', [$prog, $p['anio'], $p['creditos']]);
    $pid = (int) $db::valor('SELECT id FROM plan_estudios WHERE programa_id = ? AND anio = ?', [$prog, $p['anio']]);
    $planes[$p['siglas']] = $pid;
    foreach ($p['asignaturas'] as [$n, $per, $opt, $lin, $ord])
      $db::ejecutar('INSERT INTO plan_asignaturas (plan_id, nombre, periodo, optativa, linea, orden) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), periodo = VALUES(periodo), optativa = VALUES(optativa), linea = VALUES(linea), orden = VALUES(orden)', [$pid, $n, $per, $opt, $lin, $ord]);
    $nombres = array_column($p['asignaturas'], 0);
    foreach ($db::todas('SELECT id, nombre FROM plan_asignaturas WHERE plan_id = ?', [$pid]) as $a) {
      $asig[$p['siglas']][$a['nombre']] = (int) $a['id'];
      if (!in_array($a['nombre'], $nombres, true)) $sobran[] = $p['siglas'] . ': ' . $a['nombre'];
    }
  }
  $archivos = [];
  foreach ($x['docs'] as $d) {
    $aid = $d['asignatura'] === null ? null : $asig[$d['siglas']][$d['asignatura']];
    $db::ejecutar('INSERT INTO plan_documentos (plan_id, asignatura_id, tipo, titulo, archivo, bytes, paginas, sha256) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE plan_id = VALUES(plan_id), asignatura_id = VALUES(asignatura_id), tipo = VALUES(tipo), titulo = VALUES(titulo), bytes = VALUES(bytes), paginas = VALUES(paginas), sha256 = VALUES(sha256)',
      [$planes[$d['siglas']], $aid, $d['tipo'], $d['titulo'], $d['archivo'], $d['bytes'], $d['paginas'], $d['sha256']]);
    $archivos[$d['archivo']] = true;
  }
  $retirados = [];
  foreach ($db::todas('SELECT id, archivo FROM plan_documentos') as $r) if (!isset($archivos[$r['archivo']])) {
    $db::ejecutar('DELETE FROM plan_documentos WHERE id = ?', [$r['id']]); $retirados[] = $r['archivo'];
  }
  $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); throw $e; }
$base = \App\Core\App::config('archivos.storage'); $sin = [];
foreach ($x['docs'] as $d) if (!is_file("$base/{$d['archivo']}") || filesize("$base/{$d['archivo']}") !== $d['bytes']) $sin[] = $d['archivo'];
return ['planes' => count($planes), 'asignaturas' => (int) $db::valor('SELECT COUNT(*) FROM plan_asignaturas'),
  'documentos' => (int) $db::valor('SELECT COUNT(*) FROM plan_documentos'), 'registros_retirados' => $retirados, 'asignaturas_fuera_del_catalogo' => $sobran, 'archivos_sin_coincidir' => $sin];
""")


def en_local(cuerpo):
    php = ("<?php declare(strict_types=1); require " + json.dumps(RAIZ.replace("\\", "/") + "/app/bootstrap.php") + ";\n"
           "\\App\\Core\\App::cargarConfiguracion();\n"
           "echo json_encode(\\App\\Core\\AccessControl::internal(function () {\n" + cuerpo + "\n}), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);")
    with tempfile.TemporaryDirectory() as t:
        p = os.path.join(t, "registrar.php")
        open(p, "w", encoding="utf-8").write(php)
        r = subprocess.run([os.environ.get("TRAZAFI_PHP", r"C:\xampp\php\php.exe"), p], capture_output=True)
    return (r.stdout + r.stderr).decode("utf-8", "replace")


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--simular", action="store_true")
    ap.add_argument("--local", action="store_true")
    a = ap.parse_args()
    planes = catalogo()
    docs = json.load(open(os.path.join(RAIZ, "storage", "planes", "manifiesto.json"), encoding="utf-8"))
    revisar(planes, docs)
    print(f"Catálogo: {len(planes)} planes, {sum(len(p['asignaturas']) for p in planes)} asignaturas. Manifiesto: {len(docs)} documentos, {sum(d['bytes'] for d in docs) / 1e6:.0f} MB.")
    if a.simular:
        sys.exit()
    if a.local:
        print(en_local(registro_php(planes, docs)))
    else:
        subir_archivos(docs)
        print(subir.ejecutar_php(registro_php(planes, docs)))

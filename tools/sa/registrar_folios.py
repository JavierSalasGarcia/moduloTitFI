"""Da de alta en producción las hojas impresas del cuaderno, para que se pueda enviar un oficio desde su QR.

  python tools/sa/registrar_folios.py D:/SA/arte/bitacora/folios_AAAAMMDD_HHMMSS_xxxxxx.txt [--simular]

Solo viaja la huella SHA-256 de cada folio: el folio no sale de esta computadora. Repetible. Usa tools/subir/subir.py.
"""
import argparse
import hashlib
import re
import subprocess
import sys
import tempfile
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
FOLIO = re.compile(r"(SA|DIR|[A-Z]{2,12})-(?:[2-9A-HJ-NP-Z]{5}-){4}[2-9A-HJ-NP-Z]{6}")

p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
p.add_argument("lista", type=Path)
p.add_argument("--simular", action="store_true")
a = p.parse_args()

lineas = [x.strip() for x in a.lista.read_text(encoding="utf-8-sig").splitlines() if x.strip()]
if not lineas or any(not FOLIO.fullmatch(x) for x in lineas) or len(set(lineas)) != len(lineas):
    sys.exit("La lista no es de folios, o trae repetidos. No se registró nada.")
filas = [(FOLIO.fullmatch(x)[1], hashlib.sha256(x.encode()).hexdigest()) for x in lineas]
print(f"{len(filas)} folios de {a.lista.name}")
if a.simular:
    sys.exit()

php = "<?php\n$f = [" + ",".join(f"['{o}','{h}']" for o, h in filas) + """];
$pdo = \\App\\Core\\Database::pdo();
$pdo->beginTransaction();
$q = $pdo->prepare('INSERT IGNORE INTO asunto_folios_impresos (oficina, huella) VALUES (?, ?)');
$n = 0;
foreach ($f as $x) { $q->execute($x); $n += $q->rowCount(); }
$pdo->commit();
\\App\\Core\\Audit::record('asuntos::folios_impresos', 'correcto', $n . ' folios nuevos de ' . count($f));
return $n . ' nuevos; en total ' . $pdo->query('SELECT COUNT(*) FROM asunto_folios_impresos')->fetchColumn();
"""
with tempfile.TemporaryDirectory() as d:
    f = Path(d) / "folios.php"
    f.write_text(php, encoding="utf-8")
    sys.exit(subprocess.run([sys.executable, str(RAIZ / "tools/subir/subir.py"), "php", str(f)], cwd=RAIZ).returncode)

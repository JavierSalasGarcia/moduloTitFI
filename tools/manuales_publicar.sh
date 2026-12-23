#!/usr/bin/env bash
# Regenera, compila y deja en storage/ los manuales en PDF de Titulación (licenciatura) y Posgrado.
#
#   bash tools/manuales_publicar.sh                 # todo
#   bash tools/manuales_publicar.sh licenciatura    # solo licenciatura
#   bash tools/manuales_publicar.sh posgrado        # solo posgrado
#   MANUAL_SIN_CATALOGO=1 bash tools/manuales_publicar.sh   # no vuelve a exportar los catálogos (sin PHP/MySQL)
#
# Pasos: exporta los catálogos (PHP), genera los .tex (Python), compila con xelatex (dos pasadas) y copia los PDF a
#   storage/manuales/licenciatura/<actor>/consolidado.pdf   general de cada papel
#   storage/manuales/licenciatura/pasante/<opción>.pdf      solo el pasante tiene uno por opción
#   storage/manuales/posgrado/<actor>/consolidado.pdf       y posgrado/egresado/<modalidad>.pdf
# Los PDF anteriores se quedan en su sitio hasta que los nuevos están completos: si algo falla o el número no es el esperado, no se
# toca nada. storage/ no se versiona: esa carpeta se sube aparte al servidor. Las capturas deben existir antes (recorrido.py).
# Variables: PHP, PYTHON (se buscan solos), MANUAL_JOBS.
set -euo pipefail
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="${PHP:-php}"
QUE="${1:-todo}"
LIMITE=$((4 * 1024 * 1024))
# En Windows, «python3» suele ser un acceso directo a la tienda que no ejecuta nada: se prueba antes de elegir.
if [ -z "${PYTHON:-}" ]; then
  for p in python3 python py; do
    if "$p" -c 'import sys; sys.exit(sys.version_info < (3, 9))' >/dev/null 2>&1; then PYTHON="$p"; break; fi
  done
fi
[ -n "${PYTHON:-}" ] || { echo "No encontré Python 3.9 o posterior; indícalo con PYTHON=/ruta/python"; exit 1; }
export PYTHONUTF8=1

nivel() {   # $1 = carpeta en docs/manuales, $2 = carpeta en storage/manuales, $3 = carpeta en tools, $4 = PDF esperados
  local latex="$RAIZ/docs/manuales/$1" destino="$RAIZ/storage/manuales/$2" n grandes=0
  [ -n "${MANUAL_SIN_CATALOGO:-}" ] || "$PHP" "$RAIZ/tools/$3/exportar_catalogo.php" >/dev/null
  "$PYTHON" "$RAIZ/tools/$3/generar_latex.py"
  rm -rf "$latex/pdf"
  # compilar.sh termina con error si un solo manual falla; entonces no se reemplaza nada.
  bash "$RAIZ/tools/manual_titulacion/compilar.sh" "$1" | { grep -v '^OK' || true; }
  n="$(find "$latex/pdf" -name '*.pdf' | wc -l | tr -d ' ')"
  if [ "$n" -ne "$4" ]; then echo "ALTO: $1 generó $n PDF y se esperaban $4; storage/manuales/$2 queda como estaba"; exit 1; fi
  while IFS= read -r f; do
    if [ "$(wc -c < "$f")" -gt "$LIMITE" ]; then echo "AVISO: ${f#"$latex/pdf/"} pesa más de 4 MB"; grandes=$((grandes + 1)); fi
  done < <(find "$latex/pdf" -name '*.pdf' | sort)
  # Se cambia la carpeta completa: un manual que ya no existe no debe seguir descargándose.
  rm -rf "$destino.nuevo" "$destino.anterior"
  mkdir -p "$(dirname "$destino")"
  cp -r "$latex/pdf" "$destino.nuevo"
  if [ -d "$destino" ]; then mv "$destino" "$destino.anterior"; fi
  mv "$destino.nuevo" "$destino"
  rm -rf "$destino.anterior"
  echo "Listos $n PDF en storage/manuales/$2 ($grandes de más de 4 MB)"
}

if [ "$QUE" = todo ] || [ "$QUE" = licenciatura ]; then nivel titulacion licenciatura manual_titulacion 19; fi
if [ "$QUE" = todo ] || [ "$QUE" = posgrado ]; then nivel posgrado posgrado manual_posgrado 9; fi

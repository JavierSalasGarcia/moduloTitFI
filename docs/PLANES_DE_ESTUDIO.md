# Planes de estudio (`/planes`, menú Documentos → Planes de estudio)

Módulo `app/Modules/Planes`. Lo ve cualquier cuenta con sesión; es información institucional de las seis licenciaturas.

- `/planes`: solo se elige una carrera (la de quien estudia una va primero).
- `/planes/{siglas}` (`ici`, `ico`, `iel`, `iia`, `ime`, `ises`): selector de carrera (una a la vez), plan curricular junto a los datos del plan,
  buscador y un biombo plegable por semestre y por línea de optativas (cerrados al entrar; «Abrir todos» / «Cerrar todos»). Cada asignatura
  lleva un icono por documento: programa de estudios, guía de evaluación, guía pedagógica, guion instruccional.
- `/planes/archivo/{id}`: entrega el PDF (solo con sesión; `?descargar=1` lo descarga).

**Buscador** (`views/_buscador.php`): filtra mientras se teclea, sin acentos ni mayúsculas, las asignaturas de la carrera abierta; abre los
semestres donde hay coincidencias y oculta los demás. Bajo cada asignatura encontrada dice en qué otras carreras está, en qué semestre y con
qué documentos (la misma asignatura se reconoce por su nombre; «English 5» e «Inglés 5» son una). Si no está en la carrera, muestra dónde sí.
La búsqueda queda en la dirección (`/planes/ime?q=robótica`); al borrarla, los semestres vuelven como estaban. No guarda lo que se busca.

## Datos

- Tablas `plan_estudios`, `plan_asignaturas`, `plan_documentos` (migración 103). Los PDF están en `storage/planes/<SIGLAS>/` y nunca se versionan.
- `tools/planes/catalogo.txt`: asignaturas por periodo según el mapa curricular de cada plan (2019: ICI, ICO, IEL, IME; 2024: IIA, ISES).
- `storage/planes/manifiesto.json` (local): un renglón por PDF con siglas, asignatura, tipo, título, archivo, bytes, páginas y SHA-256.
- Tipos de documento: `App\Modules\Planes\Planes::TIPOS`. Un tipo nuevo se agrega ahí y en `TIPOS` de `tools/planes/cargar.py`; su icono y su
  columna aparecen solos en cuanto hay un documento de ese tipo.

## Agregar o cambiar documentos

1. Copiar el PDF a `storage/planes/<SIGLAS>/` y agregar su renglón al manifiesto (o cambiar sus bytes y su SHA-256).
2. `python tools/planes/cargar.py --simular` y luego `python tools/planes/cargar.py`. Sube solo lo que falta y deja la base igual al
   manifiesto: un renglón retirado desaparece del sitio, pero su PDF no se borra del servidor.

Los nombres de las asignaturas se tomaron de la portada de cada PDF (son escaneados) y se cotejaron con el mapa curricular.

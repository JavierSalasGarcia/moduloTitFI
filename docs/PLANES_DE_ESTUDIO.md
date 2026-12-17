# Planes de estudio (`/planes`, menú Documentos → Planes de estudio)

Módulo `app/Modules/Planes`. Lo ve cualquier cuenta con sesión; es información institucional de las seis licenciaturas.

- `/planes`: buscador de asignaturas y una tarjeta por carrera (la de quien estudia una va primero).
- `/planes/{siglas}` (`ici`, `ico`, `iel`, `iia`, `ime`, `ises`): primero el plan curricular y después las asignaturas por semestre, con un
  icono por documento: programa de estudios, guía de evaluación, guía pedagógica, guion instruccional.
- `/planes/archivo/{id}`: entrega el PDF (solo con sesión; `?descargar=1` lo descarga).

**Buscador** (`views/_buscador.php`): filtra en el navegador, mientras se teclea, sin acentos ni mayúsculas. Agrupa la misma asignatura entre
carreras por su nombre («English 5» e «Inglés 5» son una) y muestra los documentos de cada carrera. Filtros por carrera y por tipo de
documento. La búsqueda queda en la dirección (`/planes?q=robótica`). No guarda lo que se busca.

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

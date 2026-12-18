# Planes de estudio (`/planes`, menú Documentos → Planes de estudio)

Módulo `app/Modules/Planes`, con los planes de las seis licenciaturas. Quién ve qué (`Planes\Acceso::deSesion`, para páginas, buscador y PDF):

- Profesores, coordinaciones, personal y administración: todos los planes.
- Alumnos: solo el plan en el que están inscritos según el padrón de SICDE (registro vigente de ingreso más reciente), sin selectores.
  Sin número de cuenta validado ven el mensaje de que deben registrarlo; un enlace a otra carrera los lleva a la suya y un PDF ajeno no se encuentra.
- Los planes se corresponden por antigüedad: el más reciente del padrón en una carrera es el vigente del sitio y los demás, el anterior
  (F19 ↔ 2019; F3 de ICI, ICO, IEL e IME ↔ «Plan F2 (2004)»; F3 de ISES ↔ «Plan F3»).
- Movilidad estudiantil, PME<carrera> en el padrón (PMEICI, PMEICO, PMEIEL, PMEIME, PMEISES): el plan anterior de esa carrera, cuyas asignaturas llevan.
- Posgrado y programas sin plan publicado: mensaje de que su plan aún no está disponible; nunca ven los de licenciatura.

Páginas:

- `/planes`: solo se elige una carrera (la de quien estudia una va primero).
- `/planes/{siglas}` (`ici`, `ico`, `iel`, `iia`, `ime`, `ises`): selector de carrera (una a la vez), plan curricular junto a los datos del plan,
  buscador y un biombo plegable por semestre y por línea de optativas (cerrados al entrar; «Abrir todos» / «Cerrar todos»). Cada asignatura
  lleva un icono por documento: programa de estudios, guía de evaluación, guía pedagógica, guion instruccional.
- **Planes anteriores** (`/planes/{siglas}?plan=<año>`): bajo el selector de carrera, un segundo selector cambia entre el plan vigente
  y los anteriores (Plan F2 2004 de ICI, ICO, IEL e IME; Plan F3 de ISES, anterior a 2024). Un plan anterior lleva una leyenda que lo
  distingue y sus programas nunca se mezclan con los del vigente: solo aparecen al elegirlo. Tienen la misma estructura que los vigentes:
  un biombo por semestre según la trayectoria ideal de 10 periodos y las optativas por línea de acentuación. El buscador de un plan anterior busca en ese plan y, debajo,
  muestra la asignatura «En los planes vigentes»; el índice del buscador solo contiene planes vigentes.
- `/planes/archivo/{id}`: entrega el PDF (solo con sesión; `?descargar=1` lo descarga).

**Buscador** (`views/_buscador.php`): filtra mientras se teclea, sin acentos ni mayúsculas, las asignaturas de la carrera abierta; abre los
semestres donde hay coincidencias y oculta los demás. Bajo cada asignatura encontrada dice en qué otras carreras está, en qué semestre y con
qué documentos (la misma asignatura se reconoce por su nombre; «English 5» e «Inglés 5» son una). Si no está en la carrera, muestra dónde sí.
La búsqueda queda en la dirección (`/planes/ime?q=robótica`); al borrarla, los semestres vuelven como estaban. No guarda lo que se busca.

## Datos

- Tablas `plan_estudios` (con `nombre` y `vigente = 0` en los planes anteriores, migración 104), `plan_asignaturas`, `plan_documentos` (migración 103). Los PDF están en `storage/planes/<SIGLAS>/` (los de planes anteriores en `<SIGLAS>/<año>/`) y nunca se versionan.
- `tools/planes/catalogo.txt`: asignaturas por periodo según el mapa curricular de cada plan (2019: ICI, ICO, IEL, IME; 2024: IIA, ISES). Un plan anterior se abre con `@SIGLAS|año|0|Nombre`.
  Las asignaturas que salen del catálogo se retiran al cargar.
- `storage/planes/manifiesto.json` (local): un renglón por PDF con siglas, `anio` (opcional; sin él es el plan vigente), asignatura, tipo, título, archivo, bytes, páginas y SHA-256.
- Tipos de documento: `App\Modules\Planes\Planes::TIPOS`. Un tipo nuevo se agrega ahí y en `TIPOS` de `tools/planes/cargar.py`; su icono y su
  columna aparecen solos en cuanto hay un documento de ese tipo.

## Agregar o cambiar documentos

1. Copiar el PDF a `storage/planes/<SIGLAS>/` y agregar su renglón al manifiesto (o cambiar sus bytes y su SHA-256).
2. `python tools/planes/cargar.py --simular` y luego `python tools/planes/cargar.py`. Sube solo lo que falta y deja la base igual al
   manifiesto: un renglón retirado desaparece del sitio, pero su PDF no se borra del servidor.

**Los nombres de las asignaturas son los de SICDE**, tal como vienen ahí (solo se agregan acentos y minúsculas), aunque el PDF o el mapa digan otra cosa.
Se cotejaron por plan con las claves de `reins_ua`; al cambiar un nombre se cambia también en el manifiesto y, si aplica, en `reins_ua`.
Los programas de los planes anteriores vienen de la carpeta «coordinaciones» del SharePoint de las coordinaciones; se excluyeron horarios,
vacantes, listas de equipo de laboratorio y copias idénticas.

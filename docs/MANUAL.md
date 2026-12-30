# Manuales de TRAZAFI: cómo están hechos y cómo se mantienen

Hay dos manuales, hechos con las mismas piezas: el **manual del sitio** (por rol y por actor de trámite) y el **manual del
MCP** (con Antigravity). Se leen dentro del sitio en `/manual` y en PDF. Código: `app/Modules/Manual/` y `tools/manual_sitio/`.

## Principio: cada dato vive en un solo lugar

| Qué | De dónde sale | Dónde se corrige |
|---|---|---|
| Qué funciones hay, su título y su descripción | Manifiestos de los módulos (`menu`, `consulta`) e `InterfaceUi` | En el manifiesto del módulo |
| Dónde está cada función en el menú | Se calcula al mostrar el manual, con el menú de quien lee | En ningún lado: se actualiza solo |
| El paso a paso de cada tarea | Guiones de los tutoriales (`tools/tutoriales/guiones/*.yaml`) → `narraciones.json` → `datos/guias.json` | En el guion |
| La pantalla de cada paso | `public/assets/manual/pasos/<clave>.jpg`, tomada con el motor de los tutoriales | Se vuelve a tomar con `capturas.py` |
| Qué hace cada rol o actor, ejemplos, MCP | `app/Modules/Manual/contenido/*.md` | En ese archivo |
| Explicación de cada función del menú (obligatoria) | `app/Modules/Manual/contenido/funciones/<ruta-con-guiones>.md` | En ese archivo |

En los textos escritos a mano **nunca se escribe el grupo del menú**: se pone `{{menu:ruta}}` (por ejemplo `{{menu:tickets}}`)
y el manual escribe «Menú → Trámites → Pedir apoyo a un área» con el menú vigente. Si la ruta es una pestaña de un centro
(`App\Core\Pestanas`), escribe el centro y avisa que es una de sus pestañas.

## Piezas

- `Manual.php`: junta el menú de la persona, las guías de sus roles y los temas que puede leer. `Markdown.php`: Markdown mínimo
  y seguro (escapa todo; títulos, listas, notas, tablas, código, enlaces, capturas). `ManualController.php`: `/manual`,
  `/manual/guia/{n}`, `/manual/tema/{slug}`, `/manual/pdf/{clave}`.
- Encabezado de cada tema (entre `---`): `titulo`, `resumen`, `roles` (quién lo ve en el sitio; vacío = todos), `orden`,
  `pdf` (en qué PDF entra: un rol, `todos` (los de rol), `siempre` (los 12, también los de actor y el del MCP) o la clave de un actor), `guias` (números de las guías que acompañan al PDF de un
  actor), `requiere: mcp` (solo cuentas autorizadas para el MCP), `condicion` (método estático: el tema solo lo ve quien la pasa) y,
  en los actores, `funciones` (rutas del menú que explica su PDF, o `todas` menos las de `omite`).
- Roles: `rol-<rol>.md`. Actores de trámite: `actor-<clave>.md` (egresado, sinodal-externo, jefatura-titulacion, subdireccion).
  MCP: `mcp.md`. Para todos: `primeros-pasos.md` y `notificaciones-dispositivos.md` (cómo recibir notificaciones en Android,
  iPhone, Mac y PC; el responsable pidió que esté en **todos** los manuales, sus capturas las toma `capturas_notificaciones.py`).
- «Mis clases y mis grupos», «Alumnos, asistencia y acuerdo de evaluación» y «Mis materias y asistencias» llevan una captura por opción
  (`public/assets/manual/clases/`). Las toma `capturas_clases.py` en el sitio local, con un semestre ficticio que arma `preparar_grupos.php gru_semestre`;
  al cambiar una vista del módulo Grupos se vuelve a correr (menos de un minuto). El ancho en el PDF se ajusta en `ANCHOS` de `generar.py`.
- Las capturas de los justificantes (`public/assets/manual/justificantes/`) las toma `capturas_justificantes.py` en el sitio local, con personas ficticias.
- `capturas.py` espera a que termine de cargar la página y quita el fundido entre pantallas: sin eso salían dos páginas encimadas. El letrero
  con el nombre de quien actúa va abajo a la izquierda, donde no tapa los pasos de la ruta.
- Capturas del manual del MCP (pantallas de Antigravity): se toman contra el sitio local con una cuenta ficticia, sin mostrar chats, proyectos ni
  llaves (barra lateral oculta y recorte), y se guardan a mano como `public/assets/manual/mcp/<nombre>.jpg` con
  los nombres que usa `mcp.md`; mientras no existan, el manual simplemente no las muestra.

## Explicación de cada función (`contenido/funciones/`)

Un archivo por opción del menú, con la ruta en minúsculas y guiones (`titulacion/gestion` → `titulacion-gestion.md`; la portada,
`inicio.md`). Sale en los PDF, debajo de «Dónde está». Lleva para qué sirve, los pasos numerados con los nombres exactos de
los botones y lo que conviene cuidar, en 90 a 260 palabras y sin repetir la descripción del manifiesto. Lo que solo ve cierto rol va entre
`:::roles titular,operativo` y `:::`. `generar.py --verificar` da **error** si una opción del menú no tiene su archivo o si sobra uno.

## Qué funciones lleva cada PDF

- Rol: todas las de su menú que no dependen de un cargo, más las que ese público sí llega a usar (`CON_CARGO` y `SIN_CARGO` en
  `generar.py`). El de la administración las lleva todas. Así el PDF del alumnado no describe pantallas del personal.
- Actor (oficina): las de `funciones`. El de la Subdirección Académica lleva todas menos los trámites propios de un alumno.

## Página `/manual` (2026-12-25)

El responsable pidió que solo enliste la categoría de cada PDF que la persona puede descargar, con un botón de icono. No lleva introducción,
temas, guías ni el menú opción por opción. `/manual/tema/{slug}` y `/manual/guia/{n}` siguen vivas, porque los PDF, los videos y otros
temas enlazan a ellas.

## Texto por rol: manuales personalizados (2026-12-25)

A nadie se le habla como si pudiera ser de otro público: nunca «si eres profesor…», «si coordinas…» ni «si tu cargo lo incluye…».
- Lo que solo toca a ciertos roles va entre `:::roles profesor,coordinador` y `:::`, en los temas (`contenido/*.md`) y en `contenido/funciones/`;
  también sirve alrededor de renglones de una tabla. Incluye `admin` en lo que la administración deba leer.
- Una función que depende de una oficina se explica diciendo quién la hace («La hace la Subdirección Académica»), solo a los roles de esa oficina.
- Guías: `NO_PARA` de `guias.py` quita una guía a un rol aunque su video esté en su lista de reproducción; `FRASES` reescribe para el manual
  las frases del video que distinguen públicos.
- `generar.py --verificar` da **error** si algún PDF trae esas frases, o si el del alumnado le habla de «tu alumno» o «el alumno».
- Justificantes: el alumnado los lee en `justificar-faltas.md`; el profesorado y las coordinaciones, en `acuerdos-evaluacion.md` y las guías 30 y 31.

## Diseño de los PDF (2026-12-24)

`tools/manual_sitio/diseno/`: `portada.tex` (escudos arriba, título, filete dorado, flor tenue y banda verde) y `estilo.tex` (títulos,
encabezado, pie y marca de agua). La marca de agua es la flor de la identidad al 5 %, en la esquina inferior derecha y detrás del texto:
no debe competir con el contenido. `marca.py` regenera las dos imágenes. Cada paso queda en la misma página que su captura.
Pandoc está en el entorno `entorno1` de conda (`Library/bin`); si la consola no lo encuentra, se agrega al PATH. Los 12 PDF se pueden
generar en cuatro procesos a la vez (uno por grupo de claves).

## Qué hacer cuando algo cambia

| Cambio | Qué hacer |
|---|---|
| Una opción cambia de grupo o de nombre en el menú | Nada en el sitio. Para los PDF: `python tools/manual_sitio/generar.py --catalogo --publicar`. |
| Cambia una vista (botones, campos, aspecto) | Revisar su archivo de `contenido/funciones/`. `python tools/manual_sitio/capturas.py <número de guía>`. Si el recorrido falla, corregir el guion. |
| Cambia el texto de un paso | Editar el guion → `python tools/tutoriales/narraciones.py` → `python tools/manual_sitio/guias.py` → `capturas.py --faltantes`. |
| Módulo o función nueva | Describirla en `consulta` del manifiesto y escribir su explicación en `contenido/funciones/`. Agregarla a la tabla del rol que la use, a `CON_CARGO` si depende de un cargo y, si amerita, escribir su guion. |
| Se retira una función | `python tools/manual_sitio/generar.py --verificar` señala cada `{{menu:…}}` y cada guía que la mencionaba. |
| Rol o actor nuevo | Crear `rol-<rol>.md` o `actor-<clave>.md` y agregarlo a `ROLES` o `ACTORES` en `generar.py` (y `Manual::ROLES`). |

Después de cualquier cambio de contenido: `python tools/manual_sitio/generar.py --verificar` (0 errores), commit de
`app/Modules/Manual` y `public/assets/manual`, publicar, y `generar.py --publicar` para rehacer y subir los PDF.

**La ayuda se actualiza solo cuando se pide.** No se encadena al despliegue del sitio: muchas veces un módulo está a medio
hacer. Para actualizar todo de una vez, a propósito, está `python tools/actualizar_ayuda.py` (tubería única): regenera
textos, toma las capturas que faltan (pasos y pantallas por rol), rehace y publica los PDF, y —comparando contra el último
commit— informa qué opciones del menú cambiaron y qué videos hay que regrabar. `--solo-detectar` informa sin cambiar nada.

**Videos de los tutoriales:** se enlazan por indirección (`/ayuda/video/<clave>` → tabla `ayuda_videos` → YouTube). La
etiqueta «Ver el video» va en la guía, en cada página que cubre un tutorial y en el PDF. Las URL se pegan en
Manual → «Videos de tutoriales». Leer `docs/AYUDA_VIDEOS.md`.

## Herramientas (`tools/manual_sitio/`)

- `guias.py`: arma `datos/guias.json` desde `narraciones.json` y los guiones (público por carpeta y `cursos`; ruta por
  `RUTA_MODULO` y `RUTA_GUION`). Solo PyYAML.
- `capturas.py [números] [--faltantes] [--limpiar]`: recorre los guiones con `tools/tutoriales/motor.py` en el **sitio local**
  (`http://127.0.0.1:8090/`, base de pruebas; nunca producción) y guarda una captura por paso, con la clave del párrafo. Si el
  texto de un paso cambia, su clave cambia y la captura vieja deja de usarse: nunca queda una imagen que no corresponde.
- `exportar_catalogo.php` + `generar.py --catalogo`: exporta del servidor el menú por rol a `catalogo.json` (sin datos de personas).
- `generar.py [claves] [--verificar] [--publicar]`: verifica y genera los PDF (pandoc + xelatex, fuente DM Sans) en
  `docs/manuales/sitio/pdf/` (no se versionan) y los sube a `storage/manuales/sitio/`, de donde los sirve `/manual/pdf/{clave}`.

## Reglas

- El manual no repite reglas de acceso: muestra a cada quien su menú con la misma comprobación del sitio. Un tema restringido
  responde «Página no encontrada» a quien no le corresponde.
- Las capturas salen solo de la base local de pruebas, con personas ficticias («Ejemplo»). Nunca capturas de producción.
- Sin HTML en los `.md`: el intérprete lo escapa.

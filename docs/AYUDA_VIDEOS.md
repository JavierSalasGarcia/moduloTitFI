# Videos de los tutoriales en la ayuda (enlace por indirección)

Los videos de los tutoriales viven en YouTube, pero **el sitio nunca enlaza directo a YouTube**. Cada tutorial tiene
una dirección fija del propio sitio **con un token no adivinable** y una tabla decide a qué video de YouTube lleva. Así,
cuando un video se vuelve a subir (nueva versión, otra URL), **solo se cambia la tabla**: no hay que tocar ninguna página
ni rehacer el PDF; y nadie puede abrir el video de otra guía adivinando la dirección.

## Las tres piezas

1. **Dirección estable con token:** `/ayuda/video/<token>`, donde el token es una **cadena alfanumérica aleatoria**
   (16 caracteres), fija por guía, **no el número de guía** (p. ej. `/ayuda/video/a1b2c3d4e5f6a7b8`). Un número crudo como
   `/ayuda/video/7` da «página no encontrada». La atiende `ManualController::video()`. Es **pública** (se abre desde el
   PDF, con o sin sesión) y solo redirige a YouTube; cualquier otra URL se rechaza (`Videos::esYoutube`), para no abrir
   una redirección a sitios ajenos.
2. **Tabla `ayuda_videos`** (migración `database/migrations/147_ayuda_videos.sql`): `guia` (número), `token` (aleatorio,
   único), `titulo`, `url` (horizontal), `url_vertical` (migración 152), `actualizado_en`. El token se crea una vez (aleatorio) y se conserva; la URL real de YouTube
   se cambia cuando haga falta. Si una guía no tiene URL, la dirección muestra «video en preparación» en lugar de
   redirigir. El servicio `App\Modules\Manual\Videos` tolera que la tabla aún no exista (para publicar el código antes de
   migrar). Los PDF obtienen los tokens reales del servidor con `Videos::mapa()` al rehacerse.
3. **La etiqueta «Ver el video»**, que apunta siempre a la dirección estable:
   - En la **ayuda**: en cada guía (`/manual/guia/<n>`).
   - En **cada página del sitio** que cubre un tutorial: el layout `app.php` la pone bajo el título usando
     `Videos::guiaDeRuta($rutaPagina)` (empareja la ruta con las `rutas` de las guías en `guias.json`).
   - En el **PDF**: `tools/manual_sitio/generar.py` imprime el enlace (y la URL completa) en cada guía, **como si el
     video ya estuviera en YouTube**. Mientras no lo esté, el enlace lleva a «video en preparación».

## Dos formatos: horizontal y vertical (2026-12-30)

Cada tutorial tiene dos enlaces. La misma dirección `/ayuda/video/<token>` lleva al **vertical en celular** y al
**horizontal en computadora** (y tableta), según `Videos::esCelular()`; `?f=h` y `?f=v` fuerzan uno. Si falta un formato,
se usa el otro. En el **PDF** van los dos botones, cada uno con el ícono de video y el de su dispositivo
(`tools/manual_sitio/diseno/computadora.png` y `celular.png`), para que la persona escoja. Los PDF anteriores, con un solo
botón, siguen funcionando: eligen por dispositivo.

## Cómo se actualizan las URL

En **Manual → «Videos de tutoriales»** (`/manual/videos`, solo Subdirección/titular y administración): una tabla con los
dos enlaces de YouTube de cada tutorial. Se pega la URL, se guarda, y listo. Por **MCP** está la receta `video_tutorial`
(`POST /manual/videos/fijar`, campos `guia`, `url` y `url_vertical`; el que no se envía no cambia). También con
`subir.py php -e "return App\\Modules\\Manual\\Videos::guardar('7','https://youtu.be/…','Título','https://youtube.com/shorts/…');"`.

No hace falta rehacer el PDF al cambiar una URL: el PDF ya apunta a la dirección estable, que es la que redirige.

## Qué hacer cuando algo cambia

| Cambió… | Qué hacer |
|---|---|
| Se subió o se re-subió un video a YouTube | Pegar/actualizar su URL en `/manual/videos`. Nada más. |
| Cambió el número de una guía | El enlace sigue al número; si una guía cambia de número, su URL se vuelve a pegar con el número nuevo. |
| Se agregó una guía nueva | Aparece sola en `/manual/videos`; se le pega su URL cuando el video exista. |

Relación con la tubería de la ayuda: ver `docs/MANUAL.md` y `tools/actualizar_ayuda.py` (la ayuda se actualiza **solo
cuando se pide**, no al publicar el sitio).

# Tutoriales en video

Los videos no se graban ni se editan a mano: salen de un **guion** (YAML) que dice qué narrar y qué hacer en pantalla.
`tools/tutoriales/generar.py` sintetiza la voz, recorre el sitio local con el navegador, graba la pantalla y monta el video
con portada, cierre, subtítulos y el texto para YouTube. Si una pantalla cambia, se vuelve a generar el video con un comando.

## Uso

1. Sitio local en marcha (`.claude/launch.json`, puerto 8090) con su base de pruebas `plataforma_fi`. **Nunca producción.**
2. Voz clonada con Chatterbox (sección siguiente). Todos los videos, también las pruebas, se generan con ella; Piper quedó del
   piloto y no se usa.
3. Generar:

```
python tools/tutoriales/generar.py                    # lista los guiones
python tools/tutoriales/generar.py todos              # todos
python tools/tutoriales/generar.py 02_                # los que empiezan así
python tools/tutoriales/generar.py --solo-voz todos   # solo la voz (para revisar el texto)
```

Navegador: el Chromium de Playwright o, si no está, Chrome o Edge instalados (`TUTORIALES_CANAL` para forzar uno).

Protocolos fuera de periodo: la Facultad recibe protocolos del 7 de enero al 20 de noviembre (`Catalogo::recibeProtocolos`).
Para grabar en otras fechas, `app/config.local.php` (no se versiona ni se sube) lleva
`'titulacion' => ['recepcion_protocolos_siempre' => true]`; el ajuste solo vale con el servidor de desarrollo de PHP
(`php -S`, `PHP_SAPI === 'cli-server'`), así que en producción no tiene efecto aunque alguien lo pusiera.

## Voz clonada (Chatterbox, español de México)

**Voz de todos los tutoriales** (decisión del 2026-12-13): voz clonada con Chatterbox a 16 bits; es la voz por
omisión. No se usa Piper, ni para pruebas (la clase sigue en `motor.py` solo como respaldo técnico). Usa el ajuste
`ResembleAI/Chatterbox-Multilingual-es-mx-latam` (licencia MIT, es-419 / es-MX) y corre en un proceso aparte
(`tools/tutoriales/voz_chatterbox.py`) con su propio entorno, todo fuera del repositorio en `../trazafi-tutoriales-voces/`:

- `chatterbox_env/`: `python -m venv chatterbox_env`, luego `torch torchaudio` (índice cu124) y `chatterbox-tts`.
- `modelo_es_mx/`: `ve.pt`, `conds.pt`, `Cangjie5_TC.json` y `grapheme_mtl_merged_expanded_v1.json` de
  `ResembleAI/chatterbox`; `t3_es_mx_latam.safetensors` renombrado `t3_mtl23ls_v2.safetensors`; `s3gen_v3.pt`
  renombrado `s3gen.pt`, al que se le copian los búferes `tokenizer._mel_filters` y `tokenizer.window` del `s3gen.pt` base.
- `referencia_voz.wav`: muestra de la voz, con autorización de la persona. Solo se usan los primeros 10 s (6 s para el
  estilo): conviene un tramo continuo, limpio, sin otras voces y con ritmo de explicación tranquila.

Cada frase se comprueba con Whisper (`tools/tutoriales/verificar_voz.py`, en CPU, con el Python de
`TUTORIALES_WHISPER_PY`, por omisión el entorno conda `audiovisual`): si lo que se oye no coincide al 90 % con el texto
(palabras comidas o cortadas), se genera otra vez con otra semilla, hasta cuatro, y se queda la mejor.

En una GPU de 4 GB el modelo se carga en float16 (a 32 bits desborda la memoria y es unas 50 veces más lento). Chatterbox
a veces sigue generando ruido al terminar el texto: `recortar_cola` lo corta en la última pausa larga. El audio lleva la
marca de agua inaudible de Resemble AI (Perth). Rutas: `TUTORIALES_CHATTERBOX_PY`, `TUTORIALES_CHATTERBOX_MODELO`,
`TUTORIALES_CHATTERBOX_REFERENCIA`.

## Salida (carpeta para YouTube)

`tutoriales_youtube/<actor>/<modulo>/<NN_funcion>.mp4` (1920 × 1080, H.264 y AAC), con su `.srt` (subtítulos; YouTube
los acepta tal cual), su `.txt` (título y descripción para pegar) y su `.json` (metadatos). `catalogo.csv` reúne un
renglón por video (actor, módulo, función, título, cursos, archivo) para armar las listas de reproducción por curso. La carpeta no se versiona. `tutoriales_youtube/_trabajo/` guarda la voz
en caché (por texto: si la frase no cambia no se vuelve a sintetizar) y los cuadros de la última grabación.

## Guiones

`tools/tutoriales/guiones/<actor>/<serie>/<NN_video>.yaml` (plan y avance en `tools/tutoriales/CATALOGO.md`), en **tú** e
**independiente**: prepara sus datos y entra con su propia cuenta ficticia, sin depender de otro video. Actor, serie e `id`
salen de la ruta (nombres visibles en `ACTORES` de `motor.py`).

**Trámites largos (titulación, posgrado): un video por hito, armado con tramos.** La persona ve solo la serie de su caso
(su modalidad) y en ella pocos videos, cada uno con una etapa completa del proceso (en Tesis: protocolo, examen previo, examen
definitivo); muchos videos cortos sueltos confunden. El guion del video no trae `pasos`, sino `tramos:`, una lista de
`tools/tutoriales/tramos/<área>/<tramo>.yaml` (o `{tramo: …, datos: {…}, titulo: …}`). Cada tramo tiene `titulo`, `datos`
por omisión, su propio `antes` (deja el trámite en el estado que necesita con `preparar: [tramite, …]`) y `pasos`; se graba
aparte y el video los une con una tarjeta de capítulo (la voz dice el título del tramo) y escribe los capítulos en la
descripción de YouTube. Lo común a varias modalidades es un solo tramo: los `datos` del video (persona, `modalidad`,
`modalidad_nombre`…) lo parametrizan con `{variable}` en acciones y narración, así se graba con el trámite de esa modalidad y,
si la narración no cambia, la voz sale de la caché. Un paso con `solo_si: dato` solo entra cuando ese dato existe (p. ej. la
convocatoria del EGEL). `preparar: [tramite, …]` conserva el trámite (y su folio) de la persona en esa modalidad, así que
todos los tramos de un video muestran el mismo folio.

Campos del guion:

- `titulo`, `subtitulo`, `descripcion`, `modulo_titulo`, `cursos` (lista, para las listas de reproducción), `intro` y
  `cierre` (opcionales).
- `datos`: valores que los pasos usan como `{correo}`.
- `antes`: acciones sin grabar (preparar la base, iniciar sesión, abrir la página).
- `pasos`: cada uno con `decir` (narración; también es el subtítulo) y `hacer` (acciones). El paso dura lo que su voz, más
  una pausa breve; si la acción tarda más, la voz espera.

Acciones: `sesion: [correo, clave]` (entra fuera de cámara), `subir: [elemento, nombre.pdf, título, persona]`, `menu: [grupo, opción]`, `texto`, `ir`, `clic`, `escribir: [selector, texto]`, `elegir: [select, opción visible]`, `marcar`, `resaltar`,
`desplazar`, `esperar: segundos`, `esperar_a: selector`, `cargar`, `leer: [selector, variable]`, `codigo_totp: variable`,
`elegir_primera: select` (la primera opción con valor, p. ej. la primera hora libre del auditorio),
`rellenar: formulario` (llena los campos `c[...]` que existan con el dato `campos`: un mismo tramo sirve a protocolos con
apartados distintos), `cronograma: formulario` (actividades y bimestres del dato `actividades`),
`garabato: lienzo` (dibuja una firma con el ratón en la firma autógrafa) y `preparar: [acción, …]`
(`tools/tutoriales/preparar.php`; su respuesta JSON queda como datos, p. ej. `{tramite}` y `{fecha_examen}`).

`preparar.php` para titulación de licenciatura: `sin_tramite <correo>`, `profesor <correo> <nombre> <género> <grado>`
(asesoría, revisores, sínodo: raul, laura, sergio, tomas y ana «.ejemplo») y `tramite <correo> <modalidad> <etapa|fin>
[modo] [variante] [título]`, que da por hechas, con PDF de ejemplo validados y oficios firmados, todas las etapas anteriores
a `<etapa>` (con trabajo escrito, también el protocolo aprobado por el comité y el sínodo o jurado ratificado, con lo que se
puede generar el voto aprobatorio). Conserva el trámite y el folio de la persona en esa modalidad. Modos de esa etapa:
`vacia`, `capturada` (sus datos capturados), `enviados` (documentos en revisión), `observado` (el primer documento devuelto
con observación y aviso al pasante; en `protocolo`, el comité lo devolvió con observaciones y su mensaje está en
Notificaciones), `aprobado` (solo `protocolo`), `con:doc1,doc2` (datos capturados y solo esos documentos validados, p. ej.
`con:voto_aprobatorio`) y `validados` (falta solo lo del departamento).

Videos del personal: `comite <encargada> <carrera> <miembros>` arma el Comité de Revisión de Protocolos de una
licenciatura (nunca Computación, la de los videos de alumnos) y hace a la encargada Coordinadora de Docencia del programa;
`personal <alumno> <escena> [correo]` deja el caso que ve el personal: `en_comision`, `revision <revisor>`,
`por_dictaminar`, `sinodo_previo`, `sinodo_definitivo` y `oficio_sinodal <sinodal>` (sin apartar auditorio). Con clave,
`profesor` también llena los datos de perfil que el sitio pide al profesorado. La acción `sesion` cierra antes la sesión
que hubiera, para que un tramo prepare con una cuenta y grabe con otra.

Quienes firman los formatos (Subdirección, Dirección, Jefatura) llevan nombres ficticios, salvo las autoridades que
autorizaron aparecer con su nombre: esos van en `tools/tutoriales/autoridades.local.json` (no se versiona; formato
`{"correo de prueba": {"nombre", "grado", "genero"}}`). `autoridad <correo de prueba> <clave>` prepara esa cuenta para
grabar lo que ella hace; es la única acción que acepta un correo sin «ejemplo».

Antes de gastar tiempo de voz, un video nuevo se ensaya en seco: ejecutar sus `antes` y `pasos` con `motor.Grabador` sin
sintetizar (cada tramo por separado) muestra en segundos qué selector falla.

La pronunciación de siglas (Traza FI, UAEMéx, PDF, Vo. Bo.) se corrige en `PRONUNCIACION` de `motor.py`; el subtítulo
conserva la escritura original.

## Videos que acompañan a los avisos

Lo publicado en YouTube son los videos completos por hito (los tramos son internos). Cada video publicable tiene una clave
de aviso (`catalogo.csv`, columna `aviso`; para la serie de titulación de cada modalidad se deduce de la carpeta:
`alumno/titulacion_<modalidad>/0N_…` → `alumno.<modalidad>.N`; para otros, `aviso:` en el guion). El enlace se pega en
**Titulación → Configuración → Videos tutoriales** (`/titulacion/configuracion/videos`, administración; ajustes
`tutorial_video_<clave>`, solo enlaces https de YouTube). `Services\VideosTutoriales::paraAviso` lo elige en
`Correo::enviar`: al pasante, el del hito en que va su trámite (con trabajo escrito: datos y protocolo → 1, desarrollo y
revisión → 2, lo demás → 3); a los demás, por el tipo de aviso (`POR_TIPO`: Coordinación de carrera, revisor, firmante,
sinodal, autoridades, personal). El aviso agrega «Video con los pasos («título»): enlace» al correo y a Notificaciones,
donde los enlaces quedan clicables. Sin enlace capturado, el aviso sale como siempre. Un aviso nuevo que pida una acción
se agrega a `POR_TIPO` y, si hace falta, su video a `ACTORES`.

## Redacción

Sin la dirección ni el dominio del sitio (los videos deben servir si cambia), «correo institucional» sin detallar
subdominios, sin remitir a una oficina para pedir ayuda. Cierre por omisión: «Listo. Ya sabes cómo hacerlo en Traza FI.»

## Subir documentos

`subir` genera un PDF de ejemplo (`tools/tutoriales/archivo_ejemplo.php`: DM Sans, marca «EJEMPLO», datos ficticios) en
`tutoriales_youtube/_trabajo/archivos/`, hace clic en el botón real, muestra un explorador de archivos simulado y entrega el
archivo al selector del navegador. El explorador muestra **exactamente el mismo nombre** que después aparece en la página
(regla: si no coincidiera, confundiría); por eso el nombre del archivo se elige legible (`Acta_de_nacimiento.pdf`).

## Varios actores sobre el mismo trámite

Cada video es independiente: el de quien revisa no reutiliza la grabación de quien subió. Su `antes` deja el expediente,
fuera de cámara y con los servicios del propio sitio, en el estado que necesita (p. ej. «protocolo subido, por revisar»)
y entra con la cuenta de ese actor. Los videos de un mismo trámite usan la misma persona ficticia y los mismos archivos,
para que la lista de reproducción cuente un solo caso. Los avisos entre actores se muestran donde aparecen en el sitio
(pendientes, notificaciones, número del menú), porque la copia local no envía correos.

## Datos

- Solo personas ficticias cuyo correo contiene «ejemplo» (`preparar.php` se niega con cualquier otro y fuera de las bases
  locales). La base local no envía correos: los códigos de verificación y de restablecimiento se fijan con `preparar.php`
  justo antes de escribirlos, y el aviso local de «no pudimos confirmar el envío» se oculta en la grabación.
- El 2FA se graba de verdad: se lee la clave de la pantalla y se calcula el código (pyotp).

## Organización

- **Para todos** (lo común): cuenta, perfil, inicio, avisos, apoyo, firmas, constancias, comunidad; un video por función.
- **Alumno de licenciatura**: una serie por modalidad y un video por hito (sin trabajo escrito: 2 o 3; con trabajo escrito:
  protocolo, examen previo y examen definitivo). **Posgrado**: una serie por modalidad, tres hitos.
- **Personal** (asesoría, coordinación, Titulación, Subdirección, Dirección): por función, porque sirve a todas las modalidades.
  Los videos dan por hecho que ya iniciaste sesión.
- Otra voz (Azure, ElevenLabs) es otra clase con `frase(texto) -> (wav, duración)` en `motor.py`, elegida en `nueva_voz()`.

# Tutoriales en video

Los videos no se graban ni se editan a mano: salen de un **guion** (YAML) que dice qué narrar y qué hacer en pantalla.
`tools/tutoriales/generar.py` sintetiza la voz, recorre el sitio local con el navegador, graba la pantalla y monta el video
con portada, cierre, subtítulos y el texto para YouTube. Si una pantalla cambia, se vuelve a generar el video con un comando.

## Uso

1. Sitio local en marcha (`.claude/launch.json`, puerto 8090) con su base de pruebas `plataforma_fi`. **Nunca producción.**
2. Voz grabada por el Subdirector Académico (sección «Voz grabada»). Todos los videos se generan con ella; ni la voz clonada ni
   Piper se usan.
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

## Efectos de sonido (2026-12-24)

Aprobados por el responsable el 2026-12-27, con el volumen actual: no cambiarlo ni quitarlos salvo que lo pida.
Los 16 videos ya hechos los llevan: a los 13 que no se pueden regenerar (su guion nuevo aún no tiene voz grabada) se les sumaron
sobre la pista de voz, con los segundos de su `_sincronia.json` y de sus cuadros; la imagen no cambió. Los anteriores están en
`../trazafi-tutoriales-voces/respaldo_antes_de_efectos_2026-12-27/`.

El motor pone cuatro efectos cortos por debajo de la voz: clic, tecleo, cambio de lámina y entrada de cada pieza de la lámina. Se sintetizan en
`tools/tutoriales/efectos.py` (sin archivos de terceros); ahí se ajusta su volumen (`NIVEL`) y cuánto bajan cuando alguien habla
(`BAJO_LA_VOZ`). El segundo sale de lo que se ve en pantalla (`visto` en `motor.py`), nunca del guion. Se quitan con `--sin-efectos` o, en un
solo video, con `efectos: false` en su guion.

## Música y pausas (2026-12-30)

`python tools/tutoriales/musica.py <pista.mp3> <video.mp4> [...]` se corre sobre videos ya terminados y no toca los originales: deja la copia
y sus subtítulos corregidos en `tutoriales_youtube/_con_musica/`, con la misma ruta. Esa copia es la que se sube a YouTube.

- La voz nunca se acelera ni se estira: suena robótica. Para que el video sea más ágil se acortan solo los silencios de más de medio segundo
  y la imagen los sigue.
- Música movida e instrumental, pareja y con el ritmo desde el inicio (la aprobada va a unos 120 pulsos por minuto). Una pista tranquila hace
  que el video se sienta lento.
- El volumen (`CON_VOZ`, `SIN_VOZ`) está aprobado por el responsable. Si la pista dura menos que el video, se
  repite con un fundido cruzado de 4 s. Las pistas no se versionan.
- El responsable solo quiere versiones con música (2026-12-30): lo listo para subir se reúne, con nombres claros, en
  `tutoriales_youtube/_para_subir/`, y las versiones sin música se retiran de la computadora después de procesarlas.
- Tampoco se conservan videos con un diseño anterior del sitio: se borran y se regraban (2026-12-30).
- Si un guion cambió y sus párrafos nuevos aún no tienen voz, se puede regrabar con el texto anterior: en una copia aparte del sitio actual se
  ponen el guion, los tramos y las láminas del último commit cuya voz esté completa (los 10 del 2026-12-30 salieron de `b4ca0ce3`), se adaptan
  solo las acciones, nunca `decir`, y se comprueba que lo que dice la voz siga siendo cierto.
- No comprimir ni poner música mientras se graba: la computadora saturada, o suspendida por falta de batería, atrasa la pantalla varios segundos.

## Voz grabada por el Subdirector Académico (desde el 2026-12-21)

**Los videos se narran con la voz grabada del Subdirector Académico**, no con voz sintética: no le gustó la pronunciación
de la voz clonada. Mientras un video no tenga todos sus párrafos grabados, **no se graba** (el motor se detiene antes de
abrir el navegador con `FaltaGrabacion`).

1. **Texto a grabar:** `python tools/tutoriales/narraciones.py` escribe `app/Modules/VozTutoriales/narraciones.json` con
   los videos del catálogo (el 13 en 13-A y 13-B) y, por video, cada párrafo en el orden en que se oye: la pregunta inicial, el
   título de cada capítulo y el `decir` de cada paso, con sus `{datos}` ya puestos. La clave del párrafo es
   `motor.clave_voz(texto)` (SHA-256 del texto, 16 caracteres): **si cambias un `decir` o un dato que aparece en la
   narración, corre este script, haz commit y publica**; el párrafo cambiado aparece en la página como «El texto cambió:
   vuelve a grabarlo».
   **Promocionales (solo voz):** un texto en `tools/tutoriales/promocionales/<nombre>.txt` (primera línea, el título; cada bloque
   separado por una línea en blanco, un párrafo) dado de alta en `PROMOCIONALES` de `narraciones.py` aparece en la misma página
   como video «P1», «P2»…; lleva `solo_voz` y el manual no lo toma por guía. El «P1» es «¿Para qué existe Traza FI?» (filosofía
   y beneficios por actor, unos 3 minutos), en revisión del Subdirector Académico. Su video es conceptual (sin menús): la animación está
   en `tools/tutoriales/promocionales/animacion/` y su aspecto sale de una plantilla con nombre; la elegida es **«estilo oscuro»**
   (`ESTILOS.md` en esa carpeta).
2. **Grabación:** en Traza FI, `/herramientas/voz-tutoriales` (menú Herramientas → «Grabar la voz de los tutoriales», solo para quien ocupa la
   Subdirección Académica, `SubdireccionFirma::esSubdirector`). Por párrafo: «Grabar» (cuenta de 3 s), «Detener»,
   «Escuchar» y «Volver a grabar»; desde celular o computadora. El navegador graba WebM/Opus (Safari, MP4/AAC) sin
   cancelación de eco, supresión de ruido ni ganancia automática. Se guarda solo la última toma en
   `storage/tutoriales_voz/<clave>.<ext>` con su `<clave>.json` (texto, guion, párrafo, fecha); `storage/` no se versiona.
   El sitio niega el micrófono en todas sus páginas (`Permissions-Policy`); solo las de esta herramienta lo permiten.
   **Por volver a grabar** (24-dic-2026): la página principal junta, listos para grabar ahí mismo, los párrafos nuevos o con texto
   cambiado de todos los videos ya empezados (`Voz::porRegrabar`). Cuando un texto cambia, el audio viejo se borra solo al abrir la
   herramienta (`Voz::depurar`; qué cambió queda en `_cambios.txt`) y de la computadora al correr `voz_grabada.py`.
3. **Traerla a la computadora:** `python tools/tutoriales/voz_grabada.py` baja por FTP las tomas nuevas a
   `../trazafi-tutoriales-voces/grabada/crudo/`, les aplica la mejora de estudio (abajo) y recorta el silencio
   inicial y final a `grabada/<clave>.wav` (48 kHz, mono, 16 bits),
   verifica con Whisper que se dijo el texto (avisa «REVISAR» si coincide menos de 85 %) e informa qué videos están
   completos. `--local` usa `storage/tutoriales_voz` de esta copia (pruebas).
   **Versión de estudio** (27-dic-2026): `python tools/tutoriales/voz_estudio.py` hace en la computadora del responsable una copia de cada toma
   sin ruido (DeepFilterNet 3, sin conexión ni servicios externos), ecualizada, comprimida y a −14 LUFS con pico real de −1.5 dB, comprueba con
   Whisper que no se perdieron palabras y la sube a `storage/tutoriales_voz/<clave>.estudio-<fecha de la toma>.m4a`. En la página del video aparece
   entonces «Escuchar en estudio» junto a «Escuchar». La toma original no cambia. Al volver a grabar un párrafo, su versión de estudio se borra y
   el botón desaparece hasta correr el script otra vez. **Todos los videos la usan** (decisión del Subdirector Académico,
   27-dic-2026): `voz_grabada.py` aplica la misma mejora. A los 16 videos ya hechos se les cambió solo el audio; los originales están en
   `../trazafi-tutoriales-voces/respaldo_antes_de_estudio_2026-12-27/`. No se programa: se corre cuando él lo pide.
   Para cualquier otro audio o video: `D:\whisper\mejorar_audio\` (herramienta aparte, no versionada).
   Requiere `deep-filter.exe` v0.5.6 (github.com/Rikorose/DeepFilterNet, Releases) en `../trazafi-tutoriales-voces/deepfilternet/`
   (`TUTORIALES_DEEPFILTER` para otra ruta). `--rehacer` procesa todas de nuevo; `--sin-subir` no publica.
4. **Video:** `generar.py <video>` como siempre; `motor.VozGrabada` toma cada párrafo de `grabada/` y cada paso dura lo
   que su toma, así las acciones en pantalla siguen el ritmo de la voz. Los subtítulos usan la duración de cada toma.
   `TUTORIALES_MOTOR_VOZ=qwen` vuelve a la voz clonada (no se publica sin permiso del Subdirector). Ruta de las tomas
   limpias: `TUTORIALES_VOZ_GRABADA`.

## Voz clonada (Chatterbox, español de México)

**Ya no es la voz de los videos (ver «Voz grabada»).**

**Voz de todos los tutoriales desde el 2026-12-20: Qwen3-TTS** (`Qwen/Qwen3-TTS-12Hz-0.6B-Base`, licencia Apache 2.0).
El Subdirector Académico comparó voces y solo esta le suena a español de México; Chatterbox y las demás, con acento
extranjero. Corre en `tools/tutoriales/voz_qwen.py` con su entorno `../trazafi-tutoriales-voces/qwen_env/` (Python 3.13,
`torch==2.6.0 torchaudio==2.6.0` del índice cu124 y `qwen-tts`); usa 2.6 GB de GPU en bfloat16 y tarda unos 20 s por
frase. Clona con `referencia_qwen.wav` (0.3 a 12.6 s de `referencia_voz_nueva.wav`, terminado en silencio) y su
transcripción exacta `referencia_qwen.txt`: si el texto no coincide con el audio, se come el principio de las frases.
La verificación con Whisper, los reintentos con otras semillas, la caché por frase (llave `qwen06|referencia_qwen.wav`)
y la limpieza de pausas son los mismos. `TUTORIALES_MOTOR_VOZ=chatterbox` vuelve a la voz anterior. Rutas:
`TUTORIALES_QWEN_PY`, `TUTORIALES_QWEN_MODELO`, `TUTORIALES_QWEN_REFERENCIA`, `TUTORIALES_QWEN_TEXTO`.

**Dos versiones de cada video (2026-12-20):** `generar.py` graba cada guion en horizontal (`nombre.mp4`, 1920 × 1080,
vista de computadora 1280 × 720) y en vertical (`nombre_vertical.mp4`, 1080 × 1920, vista de celular 520 × 575 con
agente de iPhone y pantalla táctil). La voz se genera una vez; solo la grabación se repite (unos 9 min por video con la
voz ya guardada, contra 4.5 min de una sola versión). `--horizontal` o `--vertical` generan solo una. En vertical el
rótulo de quien actúa va bajo la barra superior y el cursor es un círculo de toque. Ambas llevan los subtítulos quemados
en la imagen (DM Sans, fondo semitransparente, dos renglones como máximo; `subtitulos_en_imagen`), y además su `.srt`
para YouTube. El `.json` del video registra ambas rutas en `formatos`. En YouTube, un video vertical de 3 min o menos se
clasifica como Short.

**Voz anterior (opción secundaria)** (decisión del 2026-12-13): voz clonada con Chatterbox a 16 bits; es la voz por
omisión. No se usa Piper, ni para pruebas (la clase sigue en `motor.py` solo como respaldo técnico). Usa el ajuste
`ResembleAI/Chatterbox-Multilingual-es-mx-latam` (licencia MIT, es-419 / es-MX) y corre en un proceso aparte
(`tools/tutoriales/voz_chatterbox.py`) con su propio entorno, todo fuera del repositorio en `../trazafi-tutoriales-voces/`:

- `chatterbox_env/`: `python -m venv chatterbox_env`, luego `torch torchaudio` (índice cu124) y `chatterbox-tts`.
- `modelo_es_mx/`: `ve.pt`, `conds.pt`, `Cangjie5_TC.json` y `grapheme_mtl_merged_expanded_v1.json` de
  `ResembleAI/chatterbox`; `t3_es_mx_latam.safetensors` renombrado `t3_mtl23ls_v2.safetensors`; `s3gen_v3.pt`
  renombrado `s3gen.pt`, al que se le copian los búferes `tokenizer._mel_filters` y `tokenizer.window` del `s3gen.pt` base.
- `referencia_voz_nueva_a.wav` (desde 2026-12-20; antes `referencia_voz.wav`, que se conserva): tramo de 11.8 s (0.4 a 12.2 s), con varias «r», de
  la grabación del Subdirector Académico (`referencia_voz_nueva.wav`, original en `referencia_voz_nueva_original.m4a`);
  se eligió porque su voz tiene menos errores al verificarla con Whisper. Muestra de la voz, con autorización de la persona. Solo se usan los primeros 10 s (6 s para el
  estilo): conviene un tramo continuo, limpio, sin otras voces y con ritmo de explicación tranquila.

Cada frase se comprueba con Whisper (`tools/tutoriales/verificar_voz.py`, en CPU, con el Python de
`TUTORIALES_WHISPER_PY`, por omisión el entorno conda `audiovisual`): si lo que se oye no coincide al 90 % con el texto
(palabras comidas o cortadas), se genera otra vez con otra semilla, hasta cuatro, y se queda la mejor.

En una GPU de 4 GB el modelo se carga en float16 (a 32 bits desborda la memoria y es unas 50 veces más lento). Chatterbox
a veces sigue generando ruido al terminar el texto: `recortar_cola` lo corta en la última pausa larga. Al montar, `limpiar_voz` vuelve silencio
digital cada pausa de 0.12 s o más por debajo de −45 dB y los bordes de cada frase (con rampas de 15 ms), para quitar
soplidos y zumbidos que la voz clonada deja en los silencios; la voz en caché no se resintetiza. El audio lleva la
marca de agua inaudible de Resemble AI (Perth). Rutas: `TUTORIALES_CHATTERBOX_PY`, `TUTORIALES_CHATTERBOX_MODELO`,
`TUTORIALES_CHATTERBOX_REFERENCIA`.

## Salida (carpeta para YouTube)

`tutoriales_youtube/<actor>/<modulo>/<NN_funcion>.mp4` (1920 × 1080, H.264 y AAC), con su `.srt` (subtítulos; YouTube
los acepta tal cual), su `.txt` (título y descripción para pegar) y su `.json` (metadatos). `catalogo.csv` reúne un
renglón por video (actor, módulo, función, título, cursos, archivo). `capacitacion.csv` normaliza esa información en un
renglón por curso y video para filtrar y compartir rutas por actor. El orden pedagógico se conserva en
`tools/tutoriales/CAPACITACION.md`. La carpeta no se versiona. `tutoriales_youtube/_trabajo/` guarda la voz
en caché (por texto: si la frase no cambia no se vuelve a sintetizar) y los cuadros de la última grabación.

## Regla principal: el proceso, no los comandos (decisión del Subdirector Académico, 2026-12-24)

Los tutoriales explican **el proceso**, no recitan los botones: lo que se hace en cada pantalla lo descubre la persona por su
cuenta. Vale para todos los guiones, también los ya grabados, y **manda sobre cualquier regla de abajo que diga otra cosa**.

- Cada párrafo responde qué pasa, por qué, quién interviene, qué hay que tener listo, cuánto tarda, qué se decide, qué puede
  salir mal y qué sigue.
- **Láminas para ilustrar el proceso** (`tools/tutoriales/laminas/*_proceso.html`): quién participa, plazos, documentos, opciones
  y errores comunes. El sitio aparece unos segundos, para ubicar dónde se hace, y se maneja en silencio.
- Se nombra la función donde se hace («Firmas de documentos», «Mi agenda»), no cada botón, casilla o campo. Un botón se nombra
  solo si elegir mal tiene consecuencias.
- No se resume de más: si un paso tiene requisitos, plazos o excepciones, se explican. **Los requisitos se dicen todos**, incluidas las firmas y
  los casos especiales, o se avisa que faltan y dónde está la lista completa (24-dic-2026). Todo se comprueba en el código o en la norma.
- Modelo: los videos 9, 11, 25 y 39. Todos los guiones siguen esta regla desde el 24-dic-2026.

## Estructura de todo video (decisión del Subdirector Académico, 2026-12-20)

1. **La pregunta que resuelve**, y nada antes: «¿Cómo convocar una reunión?». Sin «En este video…» y sin una
   situación o problema de entrada.
2. **El proceso.** Qué decisiones se toman, con qué criterio y qué pasa en cada caso, no solo el camino feliz; se comprueba en el
   código de la vista, pero no se enumeran sus botones.
3. **Varias personas en el flujo**: cada una aparece con un nombre ficticio evidente y su papel en un rótulo fijo (acción
   `actor`, justo después de `sesion`), y la narración la nombra: «Supongamos que Juan Ejemplo, con correo
   juan.ejemplo@uaemex.mx, convoca a una reunión con Mary Ejemplo…». Se muestran los avisos donde le llegan a cada quien
   (Pendientes, Notificaciones, Mi agenda) y lo que pasa después (correo, calendario, Outlook o Teams).
4. **Básico y avanzado** cuando el flujo lo amerite: el básico, con quien convoca o hace el trámite y quienes responden;
   el avanzado, con todos los papeles (p. ej. la coordinación que programa varias reuniones y otra persona que preside).
5. **Sin frase de cierre.** El video termina con el último paso del procedimiento y una tarjeta final sin voz. Nunca
   «Listo, ya sabes…», «¡Listo!» ni otra despedida: el último paso tampoco empieza con «Listo». `motor.py` se niega a
   generar un guion que traiga `cierre:` o cuyo último paso empiece así.

6. **Una función completa por video, de punta a punta** (aprobado por el Subdirector Académico el 2026-12-21). No se
   parte un trámite en varios videos: quien lo ve se pierde y serían demasiados. Lo más corto posible sin saltarse pasos;
   menos de un minuto es deseable, no obligatorio. El catálogo vigente son 26 (ver «Generación limpia» abajo).
7. **Estilo de la narración** (las de reinscripción del 2026-12-21 son el modelo):
   - Frases cortas, en segunda persona y en presente; de dos a cuatro por párrafo.
   - Lo que se nombra de la pantalla va entre comillas latinas y con su texto exacto; solo lo necesario para ubicarse.
   - Se dice para qué sirve cada dato cuando no es obvio («con él, Traza FI busca en el padrón tu carrera y tu plan») y la
     consecuencia de no hacerlo («sin este paso no verás tu fecha de reinscripción»).
   - Las alternativas reales de la pantalla en una frase: «Si no llega, revisa tu correo no deseado o presiona …»,
     «"Guardar borrador" la guarda para terminarla después».
   - Cuando interviene otra persona se cambia de rótulo y se dice quién es y qué hace («Ahora Rocío Ejemplo, de la
     Coordinación, abre …»), y se regresa a quien hace el trámite para mostrar lo que le llega.
   - Sin muletillas ni introducciones; el último paso es una acción o un resultado concreto.
   - La voz va a velocidad normal (1.0; el Subdirector Académico descartó 1.15× el 2026-12-21). `TUTORIALES_VELOCIDAD` la cambia sin alterar el tono.
   - Antes de grabar, la narración se manda al Subdirector Académico para su visto bueno.

**Nunca se menciona el dominio del sitio** (está en prueba y puede cambiar; decisión del Subdirector Académico, 2026-12-21):
se dice «Abre Traza FI en tu navegador». `motor.revisar_texto_prohibido` hace fallar el ensayo y la grabación si la
narración, la pregunta o los títulos lo contienen, y `avisar_dominio_en_pantalla` avisa si aparece en el texto visible.

Nombres ficticios: solo con apellido «Ejemplo» y sin parecido con personas reales. Las cuentas que entran a Traza FI
deben ser de uaemex.mx (el inicio de sesión no admite otro dominio), así que usan `nombre.ejemplo@uaemex.mx`; un invitado
sin cuenta usa `@ejemplo.com` o `@ejemplo.mx`.

## Diseño de pantalla aprobado (2026-12-21)

Aprobado por el Subdirector Académico; lo arma `tools/tutoriales/motor.py`, sin pasos manuales:

- **Fondo negro** fuera de la captura (el verde cansaba la vista). Solo el rótulo «Traza FI · Facultad de Ingeniería» y la
  línea inferior van en dorado.
- **Avatares de participantes** como ícono de personaje de videojuego, dibujados por el motor (marco redondeado, rostro,
  peinado y ropa distintos por persona; el peinado largo o corto sale del género del `preparar` del guion). Debajo, el
  nombre y el papel. Quien actúa va en color con marco dorado; los demás en gris. La línea de tiempo sale de cada acción
  `actor` del guion; con el panel ya no se pone el rótulo sobre la página.
- **Vertical (Reels de Instagram y Facebook, 1080 × 1920):** todo lo importante va en la zona segura (`ZONA_SEGURA`:
  250 px libres arriba, 320 abajo, 60 a la izquierda y 140 a la derecha, donde la plataforma pone encabezado, texto de la
  publicación e íconos). De arriba abajo: renglón de avatares (nombre de pila en 40 px y papel en 28 px), captura del
  celular (520 × 575 px de pantalla: decisión del Subdirector Académico del 2026-12-21, letras un 20 % más pequeñas para que quepa más de la página sin salir de la zona segura) y subtítulos justo debajo, sin tapar la captura. Siempre lleva panel.
- **Horizontal (YouTube, 1920 × 1080):** columna de avatares a la derecha solo si hay dos o más participantes; con uno, la
  captura va a pantalla completa como antes.

## Generación limpia (2026-12-21)

Se retiraron todos los guiones anteriores salvo los de Reuniones (respaldo en `D:\Proyectos\_respaldo_guiones_2026-12-20.zip`
y lo generado en `D:\Proyectos\trazafi-backups\tutoriales_desechados_2026-12-20`). Los 13 primeros aprobados y la segunda tanda (14 a 26), cada uno en
vertical y horizontal:

| # | Pregunta | Para |
|---|---|---|
| 1 | ¿Cómo activar tu cuenta de Traza FI? | alumnos |
| 2 | ¿Cómo consultar tu fecha de reinscripción y tu plan de estudios? | alumnos |
| 3 | ¿Cómo solicitar altas y bajas de unidades de aprendizaje? | alumnos y coordinación |
| 4 | ¿Cómo convocar una reunión? | todos |
| 5 | ¿Cómo convocar varias reuniones con una tabla o un CSV? | coordinaciones |
| 6 | ¿Cómo apartar un auditorio o una sala? | profesores y personal |
| 7 | ¿Cómo firmar documentos y verificar un PDF firmado? | firmantes |
| 8 | ¿Cómo publicar un aviso o un evento? | quien publica |
| 9 | Titulación con trabajo escrito | alumnos y quienes intervienen |
| 10 | Titulación sin trabajo escrito | alumnos y quienes intervienen |
| 11 | Obtención de grado en posgrado | alumnos de posgrado y Estudios Avanzados |
| 12 | Revisor, asesor y sinodal | profesores |
| 13 | Validar y cotejar documentos | personal de Titulación y de Estudios Avanzados |
| 14 | ¿Cómo activar tu cuenta de profesor y consultar tus oficios? | profesores |
| 15 | ¿Cómo revisar las solicitudes de altas y bajas de tus alumnos? | coordinaciones |
| 16 | ¿Cómo atender los protocolos y los sínodos de titulación de tu licenciatura? | coordinaciones |
| 17 | ¿Cómo postularte a una comisión del Plan de Desarrollo? | profesores |
| 18 | ¿Cómo subir la evidencia de tu comisión y reunir a sus integrantes? | integrantes de una comisión |
| 19 | ¿Cómo formar una comisión del Plan de Desarrollo y enviarla a los Consejos? | coordinaciones |
| 20 | ¿Cómo capturar tu Plan Horario? | profesores con plaza PTC, MT, TA o IxM |
| 21 | ¿Cómo guardar tu garabato de firma para no dibujarlo cada vez? | quien firma |
| 22 | ¿Cómo tener Traza FI en tu teléfono y recibir sus notificaciones? | todos |
| 23 | ¿Cómo pedir una constancia y consultar las que ya tienes? | todos; pedirla, personal y coordinaciones |
| 24 | ¿Cómo seguir y firmar el trámite de grado de tus asesorados de posgrado? | directores de tesis, sinodales y Coordinación de Estudios Avanzados |
| 25 | ¿Cómo presentar un asunto a los Consejos y consultar el acuerdo? | profesores y coordinaciones |
| 26 | ¿Cómo emitir, firmar y dar seguimiento a un oficio de tu área? | coordinaciones y departamentos |

Los escenarios de la segunda tanda se preparan con `tools/tutoriales/preparar_guiones.php` (acciones `gui_*`), solo en local.
La firma de oficios y constancias necesita Ghostscript: al ensayar, el servidor local se inicia con `TRAZAFI_GS`.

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

- `titulo`, `subtitulo`, `descripcion`, `modulo_titulo`, `cursos` (lista, para las listas de reproducción). No
  existe `cierre`: los videos no llevan frase de cierre.
- `pregunta`: la primera frase del video es la pregunta que resuelve, sin «En este video…»: «¿Cómo registrar una
  reunión?» (decisión del Subdirector Académico, 2026-12-20). Si el título empieza con un verbo en infinitivo, el motor la
  arma sola («Registrar una reunión» → «¿Cómo registrar una reunión?»); si no («Tu agenda», «Examen previo: …»), el guion
  debe traer `pregunta:` o `generar.py` se detiene. Ya no se usa `intro`.
- `datos`: valores que los pasos usan como `{correo}`.
- `antes`: acciones sin grabar (preparar la base, iniciar sesión, abrir la página).
- `pasos`: cada uno con `decir` (narración; también es el subtítulo) y `hacer` (acciones). El paso dura lo que su voz, más
  una pausa breve; si la acción tarda más, la voz espera.

Acciones: `sesion: [correo, clave]` (entra fuera de cámara), `subir: [elemento, nombre.pdf, título, persona]`, `menu: [grupo, opción]`, `texto`, `ir`, `clic`, `escribir: [selector, texto]`, `elegir: [select, opción visible]`, `marcar`, `resaltar`,
`desplazar`, `esperar: segundos`, `esperar_a: selector`, `cargar`, `leer: [selector, variable]`, `codigo_totp: variable`,
`elegir_primera: select` (la primera opción con valor, p. ej. la primera hora libre del auditorio),
`rellenar: formulario` (llena los campos `c[...]` que existan con el dato `campos`: un mismo tramo sirve a protocolos con
apartados distintos), `cronograma: formulario` (actividades y bimestres del dato `actividades`),
`garabato: lienzo` (dibuja una firma con el ratón en la firma autógrafa), `lamina: [archivo, lámina-paso]` (lámina animada; ver «Láminas animadas»), `actor: [nombre, papel]` (rótulo fijo arriba, en
la barra superior, con quien actúa, p. ej. `[Mary Ejemplo, Invitada]`; se conserva al navegar y se quita con un valor vacío) y
`preparar: [acción, …]`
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

Antes de gastar tiempo de voz, un video nuevo se ensaya en seco con `tools/tutoriales/ensayo.py` (siguiente sección).

La pronunciación de siglas (Traza FI, UAEMéx, PDF, Vo. Bo.) se corrige en `PRONUNCIACION` de `motor.py`; el subtítulo
conserva la escritura original.

## Cómo hacer un video nuevo (paso a paso, para cualquier persona o IA)

Así se hicieron todos los videos; seguirlo al pie de la letra mantiene el formato igual en todo el catálogo.

1. **Elegir el video en `tools/tutoriales/CATALOGO.md`.** Decide actor, serie y número (`guiones/<actor>/<serie>/NN_nombre.yaml`).
   Un trámite largo se divide por hitos, no por pantallas; lo que también sirve a otro video va en un tramo.
2. **Recorrer la pantalla real** con `python tools/tutoriales/explorar.py <correo> <clave> ir:<ruta> ver forms texto`
   (órdenes en el propio archivo). Da selectores, formularios y textos visibles. Si la cuenta o el caso no existen, se crean
   primero con `preparar.php` (nunca a mano en la base, para que el guion los vuelva a crear igual).
3. **Escribir el tramo o el guion** con las plantillas de abajo y las reglas de narración.
4. **Ensayo en seco**: `python tools/tutoriales/ensayo.py <guion.yaml> [n_tramo] [--vertical] [--fotos]` (`--vertical`: vista de celular; `--fotos`: una
   foto por párrafo). Ejecuta cada tramo sin voz y dice
   `TRAMO OK` o `FALLA tramo n · acción → error`, con foto en `tutoriales_youtube/_trabajo/ensayo/`. Se repite hasta que
   todos pasen y se mira la foto final de cada tramo.
5. **Generar** con voz: `python tools/tutoriales/generar.py <prefijo>` (en segundo plano si son varios; uno a la vez, porque
   comparten la GPU de la voz, el sitio local y a veces las mismas cuentas). Las frases que Whisper no reconoce se
   repiten solas con otra semilla.
6. **Revisar** con `python tools/tutoriales/revisar_video.py <video.mp4|carpeta>`: duración, capítulos y una hoja de
   cuadros (`<id>.hoja.png`). Se mira cada hoja: sin páginas de error ni en blanco, menús encimados, resaltes fuera de
   lugar ni nombres reales donde van ficticios. Si algo falla, se corrige el tramo y se regenera ese video.
7. **Cerrar**: marcar ✅ en `CATALOGO.md`, `git add` solo de lo propio (nunca `-A`), commit y `python tools/subir/subir.py push`.
   Los videos no se versionan ni se publican al sitio; el enlace de YouTube se captura después en la configuración.

### Plantilla de un video simple (una sola función)

```yaml
modulo_titulo: Primeros pasos                 # nombre de la serie en la portada
titulo: Revisar tus notificaciones            # verbo en infinitivo; sale en portada y en YouTube
# pregunta: ¿Cómo revisar tus notificaciones?  # primera frase; se deduce del título si empieza con verbo
subtitulo: Lo que tienes por hacer y los mensajes que te llegaron.
descripcion: Dónde ver tus pendientes y tu bandeja de notificaciones en Traza FI.   # una frase, para YouTube
cursos: [Introducción a Traza FI]             # una o más rutas de capacitación o listas de reproducción
datos:
  correo: diego.ejemplo@uaemex.mx             # siempre ficticio, con «ejemplo»
  clave: Tutorial-2026!
antes:                                        # fuera de cámara
  - preparar: [cuenta, "{correo}", Diego Ejemplo Ramos, masculino, "{clave}", ICI, "6"]
  - sesion: ["{correo}", "{clave}"]
  - ir: ""
pasos:
  - decir: El número rojo en el menú te indica cuántas cosas tienes por atender. Entra a «Notificaciones».
    hacer:
      - menu: ["Notificaciones"]
  - decir: Arriba están tus pendientes por hacer. Con un clic llegas a cada uno.
    hacer:
      - resaltar: "h2:has-text('Pendientes')"
```

### Plantilla de un video por hito (une tramos)

```yaml
modulo_titulo: Titulación por Aprovechamiento académico
titulo: Iniciar tu trámite y presentar tu solicitud
subtitulo: Aprovechamiento académico · hito 1 de 2
descripcion: Cómo elegir la opción…, iniciar tu trámite, capturar tus datos, firmar la solicitud y subir sus documentos.
cursos: [Titulación por Aprovechamiento académico]
aviso: alumno.aprovechamiento.1               # opcional: se deduce de la carpeta en las series de titulación
datos:                                        # parametrizan los tramos: {usuario}, {modalidad}…
  usuario: teresa.ejemplo
  correo: "{usuario}@uaemex.mx"
  clave: Tutorial-2026!
  persona: Teresa Ejemplo Bernal
  genero: femenino
  modalidad: aprovechamiento
  modalidad_nombre: Aprovechamiento académico
tramos:
  - titulacion/iniciar
  - titulacion/solicitud_aprovechamiento
  # o con datos propios:  - {tramo: personal/ratificar_sinodo, datos: {escena: sinodo_previo, examen: examen previo}}
```

### Plantilla de un tramo (`tramos/<área>/<tramo>.yaml`)

```yaml
# Para qué sirve y qué datos usa (comentario obligatorio: el siguiente que lo reutilice lo necesita).
titulo: Tu oficio de sinodal                  # lo dice la voz en la tarjeta de capítulo y queda como capítulo de YouTube
antes:                                        # deja el caso listo, fuera de cámara, y entra con la cuenta de quien actúa
  - preparar: [personal, "{alumno}", oficio_sinodal, "{correo}"]
  - sesion: ["{correo}", "{clave}"]
  - ir: "titulacion/licenciatura"
pasos:
  - decir: Cuando te designan sinodal, te llega tu oficio por correo. Ábrelo desde tus Notificaciones.
    hacer:
      - menu: [Notificaciones]
      - resaltar: "main a[href*='/titulacion/sinodal/mio/']"
      - esperar: 1
      - clic: "main a[href*='/titulacion/sinodal/mio/']"
      - cargar: ""
  - decir: Presiona «Firmar de recibido». El acuse queda estampado en tu oficio.
    hacer:
      - clic: "form[action$='/firmar'] button"
      - cargar: ""
      - resaltar: ".flash"
      - esperar: 1
```

### Reglas de narración y de pantalla

- **Tú**, frases cortas (de dos a cuatro por paso, unas 25 a 45 palabras); el paso dura lo que su voz.
- Cuando se muestra el sitio, la acción ocurre en silencio mientras se explica el proceso: `resaltar` (y `esperar: 1`) antes de
  `clic`; `quitar_resaltes` antes de pasar a otra zona; `desplazar` hasta lo que se va a mostrar; `cargar` después de
  cada envío; terminar un tramo resaltando el mensaje de confirmación (`.flash`).
- Lo que se nombre de la pantalla va entre «comillas latinas» y escrito igual que ahí; no se dictan botones.
- El primer paso de un video del personal parte del aviso: «Cuando …, te llega un correo y un pendiente. Ábrelo desde tus
  Notificaciones». El del alumno parte de su página de titulación.
- Al final del tramo se dice qué sigue en el proceso (quién recibe qué), sin remitir a oficinas para pedir ayuda.
- Nada de dominio ni dirección del sitio; «correo institucional» sin subdominios; «Traza FI» para nombrar la plataforma.
- Siglas difíciles para la voz: agregar su pronunciación a `PRONUNCIACION` de `motor.py` (ya están Traza FI, UAEMéx, PDF y
  Vo. Bo.); el subtítulo conserva la escritura original.
- Selectores: preferir `form[action$='/…']`, `name=`, `href*=` y `:has-text('…')` a clases de estilo; `>> nth=0` cuando hay
  varios; nunca coordenadas.
- Personas: todas ficticias con «Ejemplo» en el nombre y en el correo, salvo las autoridades que autorizaron su nombre
  (`autoridades.local.json`). La misma persona y los mismos archivos en todos los videos de un caso.
- Escenarios separados: los videos de alumnos usan Computación (ICO) y sus cuentas; los del personal, Ingeniería Civil
  (ICI), la alumna Lorena y los profesores «Ejemplo» propios. Un video nuevo no reutiliza cuentas de otra serie si puede
  generarse a la vez que ella.

## Láminas animadas (estilo aprobado el 2026-12-22; en modo oscuro desde el 2026-12-24)

Los videos explicativos (por qué y cómo se organiza un proceso, no solo dónde hacer clic) intercalan **láminas animadas**
con las pantallas del sitio. El Subdirector Académico aprobó su estilo el 22 de diciembre de 2026 y pidió usarlo en
**todos** los videos que se generen: no se cambia por video.

**Archivos** (`tools/tutoriales/laminas/`):

- `estilo.css`: el estilo común. Ahí están la paleta, la tipografía, los componentes y las animaciones. No se copia ni se
  redefine en cada lámina.
- `laminas.js`: muestra la lámina y el paso que pide la dirección (`#A-3`: lámina A, paso 3) y permite recorrerlas a mano
  con las flechas derecha e izquierda.
- `_plantilla.html`: punto de partida de un archivo de láminas nuevo (se copia como `<tema>.html`).
- `acreditacion.html`: las láminas de los videos 27 y 28 (solo horizontal).
- `reinscripcion.html`: las de los videos 3 y 15; sirven de modelo para videos que salen en horizontal y en vertical.
- `*_proceso.html`: las láminas que explican el proceso (videos 1 a 26 y 33 a 39). Usan `estilo.css` y `proceso.css`; el título y la
  nota de cada archivo dicen a qué videos corresponden.
- `asistencia.html`, `justificantes.html` y `acuerdo.html`: las de los videos 29 a 32 (módulo Grupos), en los dos formatos.
- `cuenta`, `reuniones`, `espacios`, `firmas`, `avisos`, `titulacion`, `grado`, `comisiones`, `horario`, `tramites` (`.html`): las
  de los demás videos (qué lámina va en cada uno: `propuesta_animaciones.md`). Se arman con las «Piezas comunes» de `estilo.css`:
  `.cuerpo` (centra y agranda el contenido), `.est` (estaciones con `.via`, la línea por la que avanza el documento), `.reng`
  (renglones), `.tarj` y `.caja` (recuadros), `.reja` (cuadrícula), `.plazo` (barras de tiempo) y `.pila` (bloques que se relevan
  en el mismo lugar). `laminas.js` pone solo los escudos, el pie y los símbolos (`p`, `candado`, `abierto`, `tel`, `correo`,
  `campana`, `cal`, `hoja`, `lista`, `reloj`, `sello`, `firma`).

**Acción del guion:** `lamina: [archivo, lámina-paso]`, por ejemplo `- lamina: [acreditacion, E-3]`. Pone
`laminas/<archivo>.html` encima de la página del sitio, en ese paso; si ya está puesta, solo avanza el paso, y lo que entra lo hace con animación. Un
párrafo puede llevar varias (`E-1`, `E-2`). La lámina se quita sola con la siguiente acción visible en el sitio, o en una palabra
exacta con `- sitio: "palabra"`; lo capturado en un formulario sigue ahí. En los videos por tramos, los pasos que van antes del
primer capítulo se escriben en `panorama:` (sin tarjeta ni voz de capítulo). Cada párrafo que cambia de idea cambia
de paso o de lámina: la pantalla no se queda quieta mientras se habla.

**Cámara simulada:** `camara: [código, código…]` sustituye la cámara de la página por una imagen que acerca un QR impreso cada 3 s;
la página los lee con su lector de siempre. Va antes de presionar «Abrir la cámara».

**Datos del módulo Grupos:** las acciones `preparar: [gru_…]` están en `tools/tutoriales/preparar_grupos.php` (grupos, clases con
asistencias, firmas y justificantes de cuentas de ejemplo; solo en bases locales).

**Identidad gráfica** (Manual de Identidad Gráfica UAEMéx 2025-2029; la misma de los avisos de la Facultad):

- **Modo oscuro** (decisión del 2026-12-24 para todas las animaciones, promocional incluido): fondo verde casi negro con piso en
  perspectiva, letra blanca y filetes amarillo claro. Los colores están en el bloque «MODO OSCURO» de `estilo.css`; los papeles y
  formatos que se dibujan se quedan claros con tinta oscura. No se escriben colores sueltos en una lámina: se usan las variables.
  Ningún otro color, salvo cuando la lámina reproduce algo real (los colores del tablero, las celdas amarillas de un
  Excel).
- Tipografía: solo DM Sans, en normal o negrita. Sin cursivas.
- Sin emojis ni esquinas muy redondeadas (3 px). Los recuadros llevan un filete dorado a la izquierda;
  la idea final va en una banda verde con letra blanca; cada título lleva una barra amarilla debajo.
- En cada lámina: escudos de la UAEMéx y de la Facultad arriba a la derecha, en su versión para fondo oscuro y sin placa detrás
  (`public/assets/img/identidad/escudo-*-negativo.png`, del «Negativo 1» oficial de Difusión Cultural), y al pie
  «TRAZA FI · FACULTAD DE INGENIERÍA · ADMINISTRACIÓN 2026-2030», el logo FI 360 y un filete dorado.
- Personas: el peón `#p` (o `#ps`), sin rostro, con el color del papel: `--c1` verde, `--c2` dorado, `--c3` ocre y
  `--verde` para la autoridad. Se nombran por su papel, no por nombre propio.

**Tamaños mínimos** (la lámina mide 985 × 554 y se amplía 1.3 veces a 1280 × 720): título 32 px, subtítulo 19 px, texto de
recuadros y listas 18 a 20 px, descripciones bajo un avatar 16.5 px, etiquetas de una línea de tiempo 15 px. Si no cabe,
se quita texto o se divide en dos láminas; no se reduce la letra.

**Ritmo (decisión del 2026-12-22):** la lámina avanza con la explicación, no antes. Cuando un párrafo recorre varios pasos,
cada `lamina` lleva como tercer dato la palabra de la voz con la que debe entrar: `- lamina: [acreditacion, D-2, "del responsable"]`;
el motor la sincroniza igual que un clic con el nombre de su botón. Al terminar un párrafo con lámina el motor deja 1.2 s más
de silencio para terminar de leerla (`PAUSA_LAMINA`; `pausa: 2` en el paso lo cambia). Un paso de lámina no lleva más texto
del que se alcanza a leer mientras se oye su frase.

**Tiempo mínimo a la vista (2026-12-23):** ninguna lámina, ni ninguno de sus pasos, dura menos de 3 s ni menos de lo que se tarda en
leer: 1 s más una cuarta parte de sus palabras, y al menos 2 s después de que entra su última pieza (`LAMINA_MINIMO` y
`LAMINA_LECTURA` en `motor.py`). Si detrás hay un cambio de cuenta o de página, la imagen se queda congelada en la lámina; si hace
falta más tiempo, el motor agrega silencio **entre** párrafos, nunca dentro de uno. Al grabar imprime el tiempo de cada
lámina y marca «REVISAR» la que no llegue.

**Videos que también salen en vertical** (vista de celular de 520 × 575): ahí la lámina mide 400 × 442 y `estilo.css` ajusta
los tamaños solo. Sus láminas se arman con rejillas y porcentajes (`.trio`, `.duo` y la pieza que viaja de
`reinscripcion.html` son el modelo), nunca con posiciones fijas en píxeles, y se revisan en los dos tamaños. Las de
`acreditacion.html` solo sirven en horizontal. El archivo debe llevar `<meta name="viewport" content="width=device-width, initial-scale=1">`
(ya está en `_plantilla.html`); sin él, en vertical la lámina sale diminuta.

**Movimiento:** todo entra animado y nada aparece de golpe. `data-p="n"` hace aparecer un bloque en el paso n y `data-h="n"` lo
oculta después de ese paso; dentro de
él, `class="pop" style="--i:n"` hace entrar las piezas una tras otra. Clases listas: `crece` (líneas y barras que se
dibujan), `sube` (columnas), `late` y `pulso` (llamar la atención), `cae` (algo que se pierde), `teclea` (texto que se
escribe), `escanea` (línea que recorre), `flecha` (se mueve sola). Para mover una pieza entre pasos, la sección recibe
`data-paso="n"` y la clase `pN`: la posición se escribe en el `<style>` de ese archivo con `.lamina[data-l=X][data-paso="n"]`.

**Contenido:** una idea por lámina y frases cortas; la lámina acompaña a la voz, no la repite completa. Solo afirma lo que
ya está decidido. Sin dominio del sitio ni nombres de personas reales.

**Revisión:** antes de ensayar, abrir el archivo en el navegador y recorrer todos los pasos con las flechas, a 1280 × 720:
sin texto encimado ni cortado. El ensayo (`ensayo.py`) debe confirmar que
el panel de avatares y los subtítulos se ven bien sobre ellas.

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
subdominios, sin remitir a una oficina para pedir ayuda. Sin frase de cierre (ver «Estructura de todo video»).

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

## Pantalla al ritmo de la voz

Cada acción de un paso espera a que la narración nombre su botón u opción (el texto de `has-text(…)`, de `texto`, de la
opción elegida o la última opción de `menu`). Los tiempos por palabra salen de Whisper (`palabras_voz.py`, una vez por
toma, en `<clave>.palabras.json`); las acciones sin nombre se reparten entre las ancladas. Si la pantalla no alcanza una
mención (carga de página, cambio de sesión, escritura larga), el motor inserta silencio en la voz **solo antes de que
empiece el párrafo**, nunca dentro de él ni a mitad de una palabra, y vuelve a grabar (hasta `TUTORIALES_INTENTOS_SYNC`,
3). Las pausas aprendidas quedan en `_trabajo/sincronia_pausas.json`. Un retraso dentro del párrafo que no se arregla con
la pausa previa (p. ej. una página lenta justo después de la mención anterior) se queda y se reporta. En `menu`, el
botón del menú, cada grupo y la opción esperan cada uno a su propia palabra; un grupo que la voz no nombra se abre a lo más 0.3 s antes de
la opción. Si la acción usa solo un selector (`button[value=…]`), el
motor lee en la página el texto del botón o la etiqueta del campo y espera a que la voz lo diga; ninguna acción se adelanta a la anterior. Ninguna acción se ve antes de su palabra: `Grabador.visto()` espera justo antes de cada efecto visible. Cada video deja
`<nombre>_sincronia.json` con el desfase de **todas** las acciones (`palabra: null` si la voz no la nombra; los pasos del menú salen como
«(paso previo)») y el motor nombra cada una que pase de `TUTORIALES_TOLERANCIA_SYNC` (0.3 s). No hace falta revisar el video cuadro por cuadro.

Comprobaciones automáticas: `voz_grabada.py` deja 0.25 s antes de la primera palabra y 0.4 s después de la última
(`--relimpiar` vuelve a limpiar todas las tomas); `revisar_bordes` detiene el video si una toma empieza a menos de 0.1 s
de voz (medido por el volumen, −40 dB) o si su última palabra acaba a menos de 0.2 s del final, y `montar` lo detiene si
dos párrafos se enciman. Si una acción falla, la pantalla de ese momento queda en `_trabajo/falla.png`. En los campos de
fecha el clic va al inicio del campo, para que lo tecleado empiece en el primer segmento aunque el campo sea angosto.

**Fijar la palabra que espera una acción (2026-12-23):** si la voz no dice el nombre del control, se agrega `voz: "palabra"` debajo de la acción
(`- elegir: ["#rt-h0", "10:00"]` y, alineado con `elegir`, `voz: "10"`, como la escribe la transcripción). Las palabras de hasta tres letras deben
coincidir exactas. En `menu`, la opción se busca después del nombre de sus grupos («Avisos y agenda» → «Mi agenda»). Una página que tarda se
carga detrás de una lámina con `ir` justo después de ella. Al revisar el reporte, mirar también las acciones con `palabra: null`: pueden adelantarse
sin contar en el máximo.

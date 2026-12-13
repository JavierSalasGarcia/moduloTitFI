# Tutoriales en video

Los videos no se graban ni se editan a mano: salen de un **guion** (YAML) que dice qué narrar y qué hacer en pantalla.
`tools/tutoriales/generar.py` sintetiza la voz, recorre el sitio local con el navegador, graba la pantalla y monta el video
con portada, cierre, subtítulos y el texto para YouTube. Si una pantalla cambia, se vuelve a generar el video con un comando.

## Uso

1. Sitio local en marcha (`.claude/launch.json`, puerto 8090) con su base de pruebas `plataforma_fi`. **Nunca producción.**
2. Voz de Piper (piloto): `pip install piper-tts pyotp` y el modelo `es_MX-claude-high.onnx` con su `.onnx.json`
   (repositorio `rhasspy/piper-voices` de Hugging Face) en `../trazafi-tutoriales-voces/`, fuera del repositorio, o donde diga
   `TUTORIALES_VOZ`.
3. Generar:

```
python tools/tutoriales/generar.py                    # lista los guiones
python tools/tutoriales/generar.py todos              # todos
python tools/tutoriales/generar.py 02_                # los que empiezan así
python tools/tutoriales/generar.py --solo-voz todos   # solo la voz (para revisar el texto)
```

Navegador: el Chromium de Playwright o, si no está, Chrome o Edge instalados (`TUTORIALES_CANAL` para forzar uno).

## Voz clonada (Chatterbox, español de México)

**Voz de todos los tutoriales** (decisión del 2026-12-13): voz clonada con Chatterbox a 16 bits; es la voz por
omisión. Piper queda solo para pruebas que no se publican (`TUTORIALES_MOTOR_VOZ=piper`). Usa el ajuste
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

`tools/tutoriales/guiones/<actor>/<modulo>/<NN_funcion>.yaml` (plan y avance en `tools/tutoriales/CATALOGO.md`). Un
video por función, corto, en **tú**, e **independiente**: prepara sus datos y entra con su propia cuenta ficticia, sin
depender de otro video. Actor, módulo e `id` salen de la ruta (nombres visibles en `ACTORES` de `motor.py`). Campos:

- `titulo`, `subtitulo`, `descripcion`, `modulo_titulo`, `cursos` (lista, para las listas de reproducción), `intro` y
  `cierre` (opcionales).
- `datos`: valores que los pasos usan como `{correo}`.
- `antes`: acciones sin grabar (preparar la base, iniciar sesión, abrir la página).
- `pasos`: cada uno con `decir` (narración; también es el subtítulo) y `hacer` (acciones). El paso dura lo que su voz, más
  una pausa breve; si la acción tarda más, la voz espera.

Acciones: `sesion: [correo, clave]` (entra fuera de cámara), `subir: [elemento, nombre.pdf, título, persona]`, `menu: [grupo, opción]`, `texto`, `ir`, `clic`, `escribir: [selector, texto]`, `elegir: [select, opción visible]`, `marcar`, `resaltar`,
`desplazar`, `esperar: segundos`, `esperar_a: selector`, `cargar`, `leer: [selector, variable]`, `codigo_totp: variable`
y `preparar: [acción, …]` (`tools/tutoriales/preparar.php`).

La pronunciación de siglas (Traza FI, UAEMéx, PDF, Vo. Bo.) se corrige en `PRONUNCIACION` de `motor.py`; el subtítulo
conserva la escritura original.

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

- **Primeros pasos** (lo común a todos): crear la cuenta, restablecer la contraseña, verificación en dos pasos; siguen
  iniciar sesión, perfil, instalar la app y avisos, «Por firmar».
- Luego, por **actor y tarea**: el alumno por modalidad de titulación (escenas comunes más las propias de la modalidad);
  el personal (coordinación, jefatura, Subdirección, Dirección, asesoría, revisión, sínodo) por función; Posgrado por actor;
  después cada módulo. Los videos por actor dan por hecho que ya iniciaste sesión y remiten a Primeros pasos.
- Otra voz (Azure, ElevenLabs) es otra clase con `frase(texto) -> (wav, duración)` en `motor.py`, elegida en `nueva_voz()`.

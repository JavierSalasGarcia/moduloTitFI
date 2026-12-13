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

## Salida (carpeta para YouTube)

`tutoriales_youtube/<serie>/<NN_tarea>.mp4` (1920 × 1080, H.264 y AAC), con su `.srt` (subtítulos; YouTube los acepta tal
cual) y su `.txt` (título y descripción para pegar). La carpeta no se versiona. `tutoriales_youtube/_trabajo/` guarda la voz
en caché (por texto: si la frase no cambia no se vuelve a sintetizar) y los cuadros de la última grabación.

## Guiones

`tools/tutoriales/guiones/<serie>/<NN_tarea>.yaml`. Un video por tarea, corto, en **tú**. Campos:

- `id`, `serie`, `serie_carpeta`, `titulo`, `subtitulo`, `descripcion`, `intro` y `cierre` (opcionales).
- `datos`: valores que los pasos usan como `{correo}`.
- `antes`: acciones sin grabar (preparar la base, iniciar sesión, abrir la página).
- `pasos`: cada uno con `decir` (narración; también es el subtítulo) y `hacer` (acciones). El paso dura lo que su voz, más
  una pausa breve; si la acción tarda más, la voz espera.

Acciones: `ir`, `clic`, `escribir: [selector, texto]`, `elegir: [select, opción visible]`, `marcar`, `resaltar`,
`desplazar`, `esperar: segundos`, `esperar_a: selector`, `cargar`, `leer: [selector, variable]`, `codigo_totp: variable`
y `preparar: [acción, …]` (`tools/tutoriales/preparar.php`).

La pronunciación de siglas (Traza FI, UAEMéx, PDF, Vo. Bo.) se corrige en `PRONUNCIACION` de `motor.py`; el subtítulo
conserva la escritura original.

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
- Para cambiar de voz (Azure, ElevenLabs) basta reemplazar la clase `Voz` de `motor.py`: el resto no cambia.

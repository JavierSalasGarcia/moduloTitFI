# Catálogo de tutoriales en video

Plan y avance (`guiones/<actor>/<serie>/<NN_video>.yaml`). La carpeta del guion decide dónde queda el video
(`tutoriales_youtube/<actor>/<serie>/`) y su renglón en `tutoriales_youtube/catalogo.csv` (campo `cursos` para las listas
de reproducción). Todo audio es la voz grabada del Subdirector Académico; nunca la clonada ni Piper.

Las secuencias que se entregan a cada actor están en [`CAPACITACION.md`](CAPACITACION.md). Al generar videos también se
crea `tutoriales_youtube/capacitacion.csv`, con un renglón por curso y video para poder filtrar y compartir cada ruta.

## Cómo se arma un video

- **Un video por hito del proceso de la persona**, no por pantalla ni por etapa: quien ve la serie de su caso encuentra pocos
  videos, cada uno con una etapa completa del trámite (por ejemplo, en Tesis: protocolo, examen previo, examen definitivo).
- **Cada serie es independiente**: un alumno ve solo la de su modalidad. Nunca se le remite al video de otra modalidad.
- **Tramos reutilizables**: internamente un video une varios tramos (`tramos/<área>/<tramo>.yaml`), cada uno grabado aparte y
  separado por una tarjeta de capítulo; la descripción de YouTube lleva los capítulos. Lo común a varias modalidades (capturar
  datos, atender una observación, firmar, la toma de protesta…) es un solo tramo que se graba en cada video con el trámite de
  esa modalidad (los datos del video lo parametrizan) y con la misma narración, así que la voz se sintetiza una sola vez.
- Reglas de redacción: tú; frases cortas; sin dominio ni dirección del sitio; «correo institucional» sin subdominios; sin
  remitir a una oficina para pedir ayuda; personas y correos ficticios con «ejemplo».

- **Para el personal, por hito y para todas las modalidades**: la Coordinación de carrera, los revisores y los sinodales
  reciben solicitudes de modalidades mezcladas, así que su serie sigue los mismos hitos que la del alumno (protocolo, examen
  previo, examen definitivo) y muestra lo que cambia entre modalidades donde aplica, sin un video por modalidad.

## Dos catálogos: interno y publicado

- **Interno** (este archivo y `tramos/`): los clips sueltos con los que se arman los videos. No se publican.
- **Publicado** (YouTube): solo los videos completos por hito, para alumnos y para cada actor. Cada uno tiene una **clave
  de aviso** (columna `aviso` de `catalogo.csv`; en el guion, `aviso:` cuando no se deduce de la carpeta). Ya en YouTube,
  su enlace se pega en Titulación → Configuración → Videos tutoriales, y desde entonces cada aviso del sitio (correo y
  Notificaciones) lleva el video de lo que se le pide a quien lo recibe (`Services\VideosTutoriales`):
  - al alumno, `alumno.<modalidad>.<hito>`: el del hito en que va su trámite;
  - a la Coordinación de carrera, `coordinador.1` (turnar un protocolo a revisores, revisiones completas, recordatorios),
    `coordinador.2` (ratificar el sínodo del previo) y `coordinador.3` (ratificar el jurado del definitivo);
  - `revisor.1` (asignación de un protocolo), `firmante.firmar` (asesoría y quien firma con enlace), `sinodal.oficio`
    (oficio de citación), `autoridad.firmas` (Jefatura y Subdirección: oficio de aprobación del tema) y
    `personal.protocolos` / `personal.seguimiento` (Titulación).

## Catálogo vigente (2026-12-23): 33 guiones

Sustituye al plan anterior de unos 125 videos, cuyos guiones se retiraron. Todos están en la herramienta para grabar la voz
(`/herramientas/voz-tutoriales`), que toma los textos de `narraciones.py`: un guion nuevo se agrega a su lista `VIDEOS`, se
corre el script, se hace commit y se publica. Del 14 en adelante son la segunda tanda, en orden de urgencia; todos se
ensayaron completos en el sitio local (`ensayo.py`) y su video se genera cuando esté grabada la voz.

| # | Pregunta | Para | Guion (`guiones/…yaml`) | Párrafos |
|---|---|---|---|---|
| 1 | ¿Cómo activar tu cuenta de Traza FI? | alumnos | `alumno/reinscripcion/01_activar_tu_cuenta` | 10 |
| 2 | ¿Cómo consultar tu fecha de reinscripción y tu plan de estudios? | alumnos | `alumno/reinscripcion/02_consultar_tu_fecha_y_tu_plan` | 8 |
| 3 | ¿Cómo solicitar altas y bajas de unidades de aprendizaje? | alumnos y coordinaciones | `alumno/reinscripcion/03_solicitar_altas_y_bajas` | 12 |
| 4 | ¿Cómo convocar una reunión? | todos | `todos/reuniones/01_convocar_una_reunion` | 11 |
| 5 | ¿Cómo programar varias reuniones de una vez y que otra persona las presida? | coordinaciones | `coordinacion/reuniones/01_convocar_varias_reuniones_con_presidente` | 11 |
| 6 | ¿Cómo apartar un auditorio o una sala? | profesores y personal | `profesor/espacios/01_apartar_un_auditorio_o_una_sala` | 11 |
| 7 | ¿Cómo firmar documentos y verificar un PDF firmado? | quien firma | `todos/firmas/01_firmar_y_verificar_un_pdf` | 10 |
| 8 | ¿Cómo publicar un aviso o un evento? | quien publica | `personal/avisos/01_publicar_un_aviso_o_un_evento` | 13 |
| 9 | ¿Cómo titularte con trabajo escrito? | alumnos y quienes intervienen | `alumno/titulacion/01_titularte_con_trabajo_escrito` | 32 |
| 10 | ¿Cómo titularte sin trabajo escrito? | alumnos y quienes intervienen | `alumno/titulacion/02_titularte_sin_trabajo_escrito` | 18 |
| 11 | ¿Cómo obtener tu grado de posgrado? | alumnos de posgrado y Estudios Avanzados | `posgrado_alumno/grado/01_obtener_el_grado` | 36 |
| 12 | ¿Qué hacer si te designan asesor, revisor o sinodal? | profesores | `profesor/titulacion/01_revisor_asesor_y_sinodal` | 20 |
| 13-A | ¿Cómo validar y cotejar documentos? | personal de Titulación | `personal/titulacion/01_validar_y_cotejar_documentos` | 9 |
| 13-B | ¿Cómo validar y cotejar documentos? | personal de Estudios Avanzados | `personal/posgrado/01_validar_y_cotejar_documentos` | 8 |
| 14 | ¿Cómo activar tu cuenta de profesor y consultar tus oficios? | profesores | `profesor/primeros_pasos/01_activar_tu_cuenta_y_ver_tus_oficios` | 8 |
| 15 | ¿Cómo revisar las solicitudes de altas y bajas de tus alumnos? | coordinaciones | `coordinacion/reinscripcion/01_revisar_altas_y_bajas` | 9 |
| 16 | ¿Cómo atender los protocolos y los sínodos de titulación de tu licenciatura? | coordinaciones | `coordinacion/titulacion/01_protocolos_y_sinodos` | 15 |
| 17 | ¿Cómo postularte a una comisión del Plan de Desarrollo? | profesores | `profesor/comisiones/01_postularte_a_una_comision` | 8 |
| 18 | ¿Cómo subir la evidencia de tu comisión y reunir a sus integrantes? | integrantes de una comisión | `profesor/comisiones/02_subir_la_evidencia_de_tu_comision` | 8 |
| 19 | ¿Cómo formar una comisión del Plan de Desarrollo y enviarla a los Consejos? | coordinaciones | `coordinacion/comisiones/01_formar_y_cerrar_una_comision` | 8 |
| 20 | ¿Cómo capturar tu Plan Horario? | profesores con plaza PTC, MT, TA o IxM | `profesor/horario/01_capturar_tu_plan_horario` | 9 |
| 21 | ¿Cómo guardar tu garabato de firma para no dibujarlo cada vez? | quien firma | `todos/firmas/02_guardar_tu_garabato` | 7 |
| 22 | ¿Cómo tener Traza FI en tu teléfono y recibir sus notificaciones? | todos | `todos/telefono/01_traza_fi_en_tu_telefono` | 8 |
| 23 | ¿Cómo pedir una constancia y consultar las que ya tienes? | todos; pedirla, personal y coordinaciones | `todos/constancias/01_pedir_y_consultar_constancias` | 8 |
| 24 | ¿Cómo seguir y firmar el trámite de grado de tus asesorados de posgrado? | directores de tesis, sinodales y Coordinación de Estudios Avanzados | `profesor/posgrado/01_seguir_y_firmar_el_tramite_de_grado` | 8 |
| 25 | ¿Cómo presentar un asunto a los Consejos y consultar el acuerdo? | profesores y coordinaciones | `coordinacion/consejos/01_presentar_un_asunto_a_los_consejos` | 10 |
| 26 | ¿Cómo emitir, firmar y dar seguimiento a un oficio de tu área? | coordinaciones y departamentos | `personal/oficios/01_emitir_firmar_y_seguir_un_oficio` | 10 |
| 27 | ¿Cómo trabajamos la acreditación entre todos, durante todo el año? | coordinaciones y profesores | `coordinacion/acreditaciones/01_trabajar_la_acreditacion_entre_todos` | 29 |
| 28 | ¿Qué necesitamos que revises del catálogo de acreditación de tu carrera? | coordinaciones de Mecánica y de Computación | `coordinacion/acreditaciones/02_revisar_el_catalogo_de_tu_carrera` | 17 |
| 29 | ¿Cómo pasar lista con código QR y qué ganas al usarlo? | profesores | `profesor/grupos/01_pasar_lista_con_codigo_qr` | 21 |
| 30 | ¿Qué haces con un justificante si no pasas lista con Traza FI? | profesores | `profesor/grupos/02_justificantes_sin_pasar_lista` | 16 |
| 31 | ¿Qué pasa con un justificante si pasas lista con Traza FI? | profesores | `profesor/grupos/03_justificantes_si_pasas_lista` | 14 |
| 32 | ¿Para qué sirve el acuerdo de evaluación y cuál de sus tres modalidades te conviene? | profesores | `profesor/grupos/04_acuerdo_de_evaluacion` | 23 |
| 33 | ¿Cómo revisar y ajustar tu planeación didáctica? | profesores | `profesor/grupos/05_planeacion_didactica` | 12 |
| 34 | ¿Cómo entregar las evidencias de tu curso? | profesores | `profesor/grupos/06_evidencias_del_curso` | 6 |
| 35 | ¿Cómo registrar tu disponibilidad para el próximo semestre? | profesores | `profesor/grupos/07_disponibilidad_proximo_semestre` | 6 |
| 36 | ¿Cómo ver los temas y las fechas de examen de tus materias? | alumnos | `alumno/clases/01_temas_examenes_y_parciales` | 5 |
| 37 | ¿Cómo administrar las clases del semestre desde la Subdirección Académica? | Subdirección Académica | `personal/clases/01_administrar_las_clases` | 8 |
| 38 | ¿Cómo preparar el pago de los exámenes extraordinarios y a título a los profesores? | Dirección, Subdirecciones y Contabilidad | `personal/pagos/01_pagar_los_examenes` | 14 |
| 39 | ¿Cómo mandar a firma cualquier PDF? | profesores, coordinaciones y personal | `profesor/firmas/01_mandar_un_pdf_a_firma` | 14 |
| 40 | ¿Cómo consultar tus pagos de exámenes y los alumnos que pagaron? | profesores | `profesor/pagos/01_consultar_tus_pagos_de_examenes` | 7 |

Del 33 al 37 (2026-12-23) son de «Mis clases»: sin láminas; sus datos de ejemplo los arma el caso `gru_clases` de `preparar_grupos.php`. Se recorrieron en el
sitio local con `tools/manual_sitio/capturas.py`; falta el ensayo con tiempos (`ensayo.py`) y grabar la voz. El 29, el 31 y el 32 cambiaron con el menú
«Mis clases»: sus párrafos nuevos hay que grabarlos.

Del 29 al 32 (2026-12-23) son del módulo Grupos: llevan muchas láminas (`laminas/asistencia.html`, `justificantes.html` y `acuerdo.html`), sus datos de ejemplo
los arma `preparar_grupos.php` y ya se ensayaron completos en horizontal y en vertical. La cámara del 29 es simulada (acción `camara`).

El 27 y el 28 son videos explicativos con láminas animadas (`docs/TUTORIALES_VIDEO.md`, «Láminas animadas»), solo en
horizontal (`generar.py --horizontal`). El 3 lleva desde el 2026-12-22 un párrafo inicial y láminas del recorrido de la solicitud (`laminas/reinscripcion.html`); hay que
volver a ensayarlo y regenerarlo en sus dos formatos. **El 27 y el 28 todavía no se han ensayado** en el sitio local: falta correr `ensayo.py`, corregir
selectores y `preparar_acreditaciones.php`, y comprobar la acción `lamina` del motor.

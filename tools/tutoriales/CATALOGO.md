# Catálogo de tutoriales en video

Plan y avance (`guiones/<actor>/<serie>/<NN_video>.yaml`). La carpeta del guion decide dónde queda el video
(`tutoriales_youtube/<actor>/<serie>/`) y su renglón en `tutoriales_youtube/catalogo.csv` (campo `cursos` para las listas
de reproducción). Todo audio se genera con la voz clonada (Chatterbox es-mx-latam a 16 bits); nunca con Piper.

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

Estado: ✅ hecho · 🔧 en curso · ⬜ pendiente.

## todos · Para todos (videos por función; ya independientes)
- cuenta: ✅ 01 crear tu cuenta · ✅ 02 restablecer tu contraseña · ✅ 03 verificación en dos pasos ·
  ✅ 04 iniciar sesión · ⬜ 05 entrar con huella o rostro (passkey) · ⬜ 06 cerrar sesión en otros dispositivos
- perfil: ✅ 01 tus datos · ⬜ 02 preferencias de avisos · ⬜ 03 Traza FI en tu teléfono · ⬜ 04 tu correo institucional adicional
- inicio: ✅ 01 tu página de inicio y el menú · ✅ 02 preguntar qué necesitas · ✅ 03 notificaciones
- avisos: ✅ 01 avisos y eventos · ✅ 02 tu agenda · ✅ 03 auditorios y salas
- apoyo: ✅ 01 pedir apoyo a un área · ⬜ 02 ¿a dónde acudir?
- firmas: ⬜ 01 firmar un documento pendiente · ⬜ 02 verificar un PDF firmado
- constancias: ⬜ 01 pedir una constancia · ⬜ 02 consultar tus constancias firmadas
- comunidad: ✅ 01 directorio · ✅ 02 encuestas · ✅ 03 foro · documentos: ✅ 01 tus enlaces
- otros: ⬜ reuniones · ⬜ formularios · ⬜ fila (turno)

## alumno · Titulación de licenciatura: una serie por modalidad, un video por hito (32 videos)

Tramos (`tramos/titulacion/`), todos ensayados: iniciar · solicitud_aprovechamiento · documentos_toma_de_protesta ·
atender_observacion · toma_de_protesta_y_resultado · solicitud_egel · resultado_egel · solicitud_creditos ·
estudios_avanzados · protocolo (capturar, cronograma, firmar) · revision_del_protocolo (observaciones del comité y versión
corregida) · aprobacion_del_tema · solicitud_de_revision (conclusión, coasesoría si aplica, similitud y trabajo) ·
fecha_y_sinodo (previo o definitivo, según datos) · sinodo_asignado · voto_y_sustentacion · documentacion_final (con las
evidencias propias de la modalidad) · examen_definitivo_y_resultado.

Sin trabajo escrito:
- titulacion_aprovechamiento: ✅ 01 iniciar tu trámite y presentar tu solicitud · ✅ 02 documentación y toma de protesta
- titulacion_egel: 🔧 01 iniciar y solicitar el EGEL · 🔧 02 registrar tu examen y tu resultado · 🔧 03 documentación y
  toma de protesta
- titulacion_creditos: 🔧 01 iniciar y solicitar la opción · 🔧 02 acreditar tus estudios avanzados · 🔧 03 documentación
  y toma de protesta

Con trabajo escrito, tres videos por modalidad (mismos tramos; cambian los datos del guion: protocolo, similitud, campo a
corregir, coasesoría, evidencias del examen definitivo):
- titulacion_tesis: ✅ 01 tu protocolo, entrega y revisión · 🔧 02 trámite para tu examen previo · 🔧 03 trámite para tu
  examen definitivo
- titulacion_tesina · titulacion_articulo · titulacion_ensayo · titulacion_memoria · titulacion_aplicacion ·
  titulacion_autoempleo · titulacion_residencia: 🔧 01 · 🔧 02 · 🔧 03 (guiones listos y ensayados; en generación)

Otros del alumno (una serie aparte): ⬜ justificantes · ⬜ expediente de formación integral · ⬜ cambiar de modalidad o dejar
el trámite.

## egresado · ⬜ registrarte sin correo institucional · ⬜ seguir tu trámite de titulación

## Personal de titulación: por hito, para todas las modalidades

Videos publicados que acompañan a los avisos (clave de aviso entre paréntesis). Se graban con su propio escenario
(`preparar.php comite` y `personal`): Ingeniería Civil, la alumna Lorena y profesores «Ejemplo» que no usan los videos de
alumnos, para poder generarse sin cruzarse con ellos:
- coordinacion/titulacion (Coordinación de carrera): 🔧 01 protocolos: enviar a revisores y dar el resultado
  (`coordinador.1`) · 🔧 02 examen previo: ratificar el sínodo (`coordinador.2`) · 🔧 03 examen definitivo: ratificar el
  jurado (`coordinador.3`)
- profesor/titulacion: 🔧 01 revisar un protocolo en doble ciego (`revisor.1`) · 🔧 02 firmar como asesor
  (`firmante.firmar`) · 🔧 03 tu oficio de sinodal (`sinodal.oficio`)
- subdireccion/titulacion: 🔧 01 firmar los documentos de titulación en «Por firmar» (`autoridad.firmas`), con el
  nombre real del Subdirector Académico, que autorizó usarlo (va en `autoridades.local.json`, no versionado)
- profesor (otros): ⬜ mis asesorados y pendientes
- direccion/titulacion: 🔧 01 firmar en «Por firmar» lo que lleva la firma del Director (guion ensayado; nombre real autorizado)
- Jefatura de Evaluación Profesional: 🔧 01 Vo. Bo. del oficio de aprobación del tema (guion ensayado; nombre ficticio «Ejemplo»)
- titulacion (personal): ⬜ protocolos recibidos y dictámenes que requieren al coordinador (`personal.protocolos`) ·
  ⬜ seguimiento y rezagos (`personal.seguimiento`) · ⬜ validar documentos y atender trámites · ⬜ cotejo de originales ·
  ⬜ fecha de toma de protesta y resultado · ⬜ oficios · ⬜ constancias (e históricas) · ⬜ expedientes a Servicios
  Escolares · ⬜ accesos de egresados
- subdireccion / direccion: ⬜ firmar oficios y constancias por lote · ⬜ emitir un oficio · ⬜ grupos de destinatarios ·
  ⬜ seguimiento de asuntos · ⬜ aviso oficial con adjuntos

## posgrado_alumno · Graduación de posgrado: una serie por modalidad, un video por hito (12 videos)
Modalidades: proyecto_terminal, tesis, trabajo_terminal, articulos. Cada una: ⬜ 01 reúne tus requisitos (hasta el oficio de
cotejo) · ⬜ 02 propón tu sínodo y la fecha · ⬜ 03 invitaciones, examen y cierre.
- posgrado_tutor: ⬜ mis asesorados · ⬜ voto y firmas · posgrado_coordinacion: ⬜ validar trámites · ⬜ firmas ·
  ⬜ configuración

## profesor · personal · administracion · consejos
- ⬜ perfil académico · ⬜ oficios recibidos · ⬜ comisiones · ⬜ presentar un asunto a los Consejos · ⬜ mis comisiones de Consejos
- ⬜ cuentas y acceso · ⬜ permisos y coordinaciones · ⬜ accesos especiales · ⬜ puestos y relevos · ⬜ estructura académica ·
  ⬜ registro de acciones · ⬜ Consejos: actas y comisiones · ⬜ ingesta de documentos · ⬜ concursos

## Total estimado: unos 125 videos
Para todos 29 · licenciatura alumno 32 (+3 otros) · egresado 2 · personal de titulación 23 · posgrado 12 + 5 ·
profesores, administración y Consejos 14.

# Catálogo de tutoriales en video

Plan y avance (`guiones/<actor>/<serie>/<NN_video>.yaml`). La carpeta del guion decide dónde queda el video
(`tutoriales_youtube/<actor>/<serie>/`) y su renglón en `tutoriales_youtube/catalogo.csv` (campo `cursos` para las listas
de reproducción). Todo audio se genera con la voz clonada (Chatterbox es-mx-latam a 16 bits); nunca con Piper.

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

## Personal de titulación (videos por función; sirven a todas las modalidades)
- asesor: ⬜ aceptar una asesoría · ⬜ firmar el protocolo · ⬜ revisar un protocolo (comité) · ⬜ voto aprobatorio ·
  ⬜ firmar como sinodal · ⬜ mis asesorados y pendientes
- coordinacion: ⬜ ratificar sínodo y jurado · ⬜ protocolos recibidos · ⬜ seguimiento y rezagos · ⬜ evidencias por carrera ·
  ⬜ publicar un aviso o evento
- titulacion: ⬜ validar documentos y atender trámites · ⬜ cotejo de originales · ⬜ fecha de toma de protesta y resultado ·
  ⬜ oficios · ⬜ constancias (e históricas) · ⬜ expedientes a Servicios Escolares · ⬜ accesos de egresados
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

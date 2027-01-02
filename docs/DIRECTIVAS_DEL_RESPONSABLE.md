# Directivas del responsable, comportamiento y arquitectura

Resumen de lo que el responsable del sitio (Subdirección Académica) ha decidido en los chats de trabajo de diciembre de 2026, y de
cómo quedaron las funciones. **Leerlo al empezar un chat, después de `AGENTS.md`.** Si algo contradice a un documento más viejo,
vale lo de aquí. El detalle de cada módulo está en el documento que se cita. Repositorio público: sin nombres, correos ni casos.

## 1. Cómo quiere que se trabaje

- **Hacer el cambio completo:** código, prueba, commit, push, publicación, manual, MCP y tutoriales. No responder «no tengo acceso» sin
  correr `subir.py estado`.
- **Respuestas breves y en español llano:** primero el resultado, luego lo que falta. Un reporte por petición. Lo pendiente de su
  aprobación va como una pregunta concreta al final.
- **Mostrar una muestra antes de producir muchos:** enseñar un oficio antes de generar cientos.
- **Comprobar antes de afirmar.** Si algo no se probó, decirlo. Cuando pregunta «¿esto reduce funciones?», comparar la versión anterior
  con la nueva, papel por papel.
- **Lo que ya corrigió una vez es regla permanente** en todo el sitio, la ayuda y los tutoriales, no solo en la pantalla que señaló.
- **Datos ficticios solo en la base local.** Nunca en producción.
- **Las autoridades, con sus nombres de producción** (2026-12-27): también en pruebas y muestras locales, quien firma es el titular vigente real,
  no una cuenta inventada.
- **Los párrafos ya grabados con su voz no se cambian sin avisarle,** porque tendría que volver a grabarlos.
- **Todo proceso muestra su ruta visual** (2026-12-30): la trazabilidad es la esencia del nombre «Traza». Los pasos y quién hace cada uno se ven
  desde que se inicia, en su bandeja y en su página principal, no solo en el trámite abierto (`docs/DISENO_VISUAL.md`, `App\Core\RutasProceso`).

## 2. Correos, avisos y firmas

- **Siempre que a alguien le toque hacer algo, le llega una notificación en Traza FI** (29-dic-2026): leer un aviso, revisar o firmar un
  documento, aprobar, responder, corregir. Vale para todo módulo, actual o nuevo. Se crea en el momento del evento con
  `App\Core\PorHacer::avisar()` (`docs/GUIA_MODULOS.md`), a quien le toca y a nadie más. Tenga o no activadas las del
  teléfono, cuenta en el círculo al entrar. Lo abierto a todas las cuentas (encuestas, votaciones de concursos) aparece en «Pendientes» y
  suma al círculo, pero no manda notificación al teléfono de todos mientras él no lo pida.
- **La notificación va con un correo** (29-dic-2026), porque apenas se están registrando las personas. La cuenta admite 1000 correos al día:
  estos avisos se detienen en 800 en 24 horas y el resto espera, para que siempre salgan códigos, accesos y firmas. **Los envíos masivos (más de
  30 personas) no mandan correo desde Traza FI**: él los manda desde otra cuenta, como los de comisión de DIDEPA.
- **Los correos de Traza FI no se detienen en vacaciones** (29-dic-2026; sustituye lo dicho el 24-dic): registro, contraseñas, códigos, firmas,
  Titulación, Posgrado, Constancias, Consejos y todo aviso salen en el momento. **Lo que él manda al profesorado desde Outlook** (oficios de
  DIDEPA y de firmas) sí espera: se deja preparado y se envía cuando él lo pide.
- **Todo envío a firma avisa también por correo**, porque hay quien no tiene habilitadas las notificaciones de Traza (24-dic-2026;
  `docs/FIRMAS_UNICA.md`).
- **Un PDF puede llevar la firma de la misma persona en varios lugares**: se elige cada lugar y se firma una sola vez.
- Los oficios de comisión salen del correo institucional de la Subdirección (Outlook), no de la cuenta de Traza FI. Al enviarlos, cada
  profesor recibe una notificación en Traza.
- «Corregir firma» y «Emitir de nuevo en sustitución» no envían nada por sí solos. Los oficios en espera de firma no se alteran, firman ni envían.
- **Trato en los oficios:** el grado si se conoce; si no, «Profr.» o «Profra.» según el sexo registrado; si tampoco se conoce, solo el
  nombre. Nunca «Profr(a).».
- Los oficios se consultan en «Avisos y eventos → Oficios». La trama que protege la firma se aplica al firmar, no antes.
- **Lugar de la firma** (2-ene-2027): todo lo hecho en Traza trae por diseño el lugar de cada firmante; quien emite no lo indica. En los PDF que se suben ya hechos, cada firmante elige dónde
  firma y sin eso no se firma. Firman en lote el Subdirector, el Director y la Coordinadora de Estudios Avanzados, nadie más.
- **Entrega** (2-ene-2027): ya firmados, oficios, comisiones y constancias llegan al buzón de cada implicado. Antes se buscan sus correos, para que se sepa a quién le van a llegar.
- **Firmar varios oficios juntos** (1-ene-2027; sustituye a «mismo tipo y mismo lugar»): cada oficio guarda el lugar de cada firma, para no abrirlos uno por uno.
  Quien firma ve las miniaturas y confirma que las revisó.
- **Borradores compartidos** (1-ene-2027): el Subdirector y su asistente los ven y editan en la misma pantalla, cada quien ve lo que cambió la otra persona, se pegan tablas, se buscan, y
  se distingue cuántos son borradores y cuántos ya están firmados. Lo que sale de un acta queda como borrador editable.
- **Folios** (1-ene-2027): la Dirección usa `FI/DIR/{n}/{AAAA}` desde el 100 (1 a 99, papel); comisiones `SA/COM` y constancias `SA/CONST`; lo demás de la Subdirección, y Titulación, `ACAD/FI`.
  Ningún número se usa dos veces.
- **En oficios, dictámenes y formatos de Titulación se escribe «UAEMEX»,** nunca «UAEM», que es la de Morelos (1-ene-2027).
- Los trámites se firman con garabato: no escribir «electrónicamente» mientras la firma electrónica no esté autorizada.

## 3. Interfaz

- **Listas largas: un solo cuadro** donde se escribe y se elige. Jamás un «Filtrar…» aparte (`combo()` en `ux.js`).
- **Nada de «acceso restringido»:** lo que la persona no puede usar no le aparece.
- **Profesores: interfaz sumamente intuitiva.** No están familiarizados con estas herramientas: pasos numerados, una frase que
  diga qué hacer, botones grandes y nada que se escriba si se puede elegir (así quedó «Mis clases», `docs/MIS_CLASES.md`).
- **Pantallas del profesor: pocas opciones por vista y nada que se teclee** (2026-12-25): la entrada muestra solo la lista y el botón de agregar; dentro, una ruta de pasos en el orden en que se usan, sin repetir en una página lo que ya está en otra, y con la ruta completa de migas. Lo que se acomoda (temas, parciales) se arrastra como tarjetas, con «Deshacer» y «Restablecer»; nada de listas desplegables enormes ni cuadros de texto. Los botones se ven como botones, del mismo tamaño y sin contraste exagerado.
- **Grupos** (2026-12-25): la asignatura sale de los planes de estudio, nunca de un catálogo aparte; el grupo es siempre de quien lo abre y solo la Subdirección o la administración abren grupos de otros, desde su panel. El profesor puede borrar su grupo con advertencia. El salón no se captura. Ningún parcial va en la primera semana de clases.
- **Ayuda, guiones y MCP se actualizan cuando el responsable ya vio la pantalla en producción y dio el visto bueno** (2026-12-25), no antes.
- **«Mis clases» está en el primer nivel del menú y es igual para todos** (2026-12-24): dentro, «Mis asistencias» (lo que cursa:
  materias, porcentaje de asistencia, QR y justificantes) y «Mis grupos» (lo que imparte). Cada cuenta ve la que le toca; quien cursa y
  además da clases ve las dos. No hay nombres distintos por caso.
  Los demás grupos y opciones del menú no se renombran.
- **Mostrar solo lo que toca:** un formulario aparece cuando se eligió la opción que lo necesita (así quedó el acuerdo de evaluación).
- El WhatsApp del perfil es opcional y, con la casilla de consentimiento, solo lo ve la Subdirección Académica.
- «Buscar en las actas» de los Consejos: quien los gestiona y quien es titular de la Dirección.

## 4. Manuales y ayuda

- Un cambio visible actualiza en el mismo trabajo manual, PDF, recetas del MCP y tutoriales (`docs/MANUAL.md`).
- La ubicación en el menú se comprueba con el menú real; posgrado no está dentro de Titulación.
- No mostrar la dirección del sitio en PDF, capturas ni videos.
- Los PDF de ayuda explican **todas** las funciones de su público, no una muestra (2026-12-24). Diseño sobrio: escudos en la portada y
  marca de agua muy tenue en el interior, sin competir con el texto.
- Al explicar comisiones y acreditaciones se resalta el riesgo de no hacerlas, sin nombrar a ningún programa ni decir que alguno no se acreditó.
- Las capturas de su pantalla **nunca muestran sus chats ni sus proyectos** (Antigravity u otras aplicaciones): se oculta la barra lateral y se recorta (2026-12-25).
- La página `/manual` solo enlista la categoría de cada PDF y un botón con el icono de descargar (2026-12-25).
- Los manuales son **personalizados**: nunca dicen «si eres profesor», «si tu cargo lo incluye» ni nada dirigido a otro público (2026-12-25).
  Se separa con `:::roles` y lo vigila `generar.py --verificar` (`docs/MANUAL.md`, «Texto por rol»).
- **Todos** los manuales explican cómo recibir notificaciones en Android, iPhone, Mac y PC (2026-12-25): tema `notificaciones-dispositivos.md`,
  con `pdf: siempre`. Un PDF nuevo también lo lleva.
- **Nombres en la ayuda de los pagos de exámenes** (2026-12-27), en manual, láminas y pantallas: los alumnos van como «XXXX XXXXXXX XXXXXXXX» o con líneas
  gruesas, nunca con un nombre, ni inventado; el profesor se llama «Profesor Ejemplo NNNN»; los importes se ven como
  «$XX.00» (acción `ocultar_importes` del guion) y el periodo es 2027A.
- Titulación: 28 PDF. Un manual por opción o modalidad solo para quien se titula o gradúa, y uno general por cada otro papel.

## 5. Tutoriales en video (`docs/TUTORIALES_VIDEO.md`)

- **Solo su voz grabada; nunca la clonada ni Piper** (25-dic-2026: «Todo es con mi voz grabada, no la clonada»). Sin frase de cierre y sin pausas dentro de los párrafos.
- **Todos los videos llevan la mejora de estudio en la voz** (2026-12-27; `voz_estudio.py`). Las tomas nuevas se procesan solo cuando él lo pide,
  nunca con una tarea programada.
- **Ninguna acción se ve antes de que la voz la nombre, ni más de 0.3 s después.** Incluye pasos del menú y botones sin nombre en el guion.
- Cada paso de una lámina dura al menos 3 s y lo que se tarde en leerla. Si las palabras van muy juntas, se ancla a una posterior.
- Que no sean una secuencia de clics: las láminas explican el procedimiento, legibles también en vertical.
- El reporte `_sincronia.json` lista todas las acciones. `palabra: null` significa que la voz no la nombra: revisar esas también, porque
  pueden adelantarse sin aparecer como falla.
- No se graba y se generan PDF a la vez. Los videos no se publican en el sitio. **No mandarle videos por correo hasta nuevo aviso**
  (2026-12-24).
- Todas las animaciones van en modo oscuro: el promocional y las láminas de los videos que sigan (2026-12-24). Los escudos van en su
  versión para fondo oscuro, nunca sobre una placa blanca.

## 6. Comportamiento de funciones que suele preguntarse

| Función | Qué hace | Qué no hace |
|---|---|---|
| Mis clases: fecha de un examen | Al fijarla o cambiarla avisa dentro de Traza solo a los alumnos de esos grupos (y al profesor si la puso la Subdirección); aparece en «Mi Calendario» | No manda correo ni push; si la fecha queda igual no avisa |
| Mis clases: planeación del profesor | La que guarda es solo suya por asignatura y le sirve de patrón en otros semestres; los parciales van donde marca el calendario escolar | No cambia la planeación de la Facultad ni la de otros profesores |
| Mis clases: evidencias | Una carpeta ZIP de hasta 10 MB o un enlace de lectura, más el aviso de lo que va en papel al folder bolsa | No las ven los alumnos |
| Mis clases: alerta de asistencia | A partir de 5 sesiones avisa una vez, dentro de Traza, al alumno que baja de 80 % y le dice cuántas clases necesita para recuperarlo; el profesor lo ve «En riesgo» y la Subdirección en «Alerta temprana», junto con sus parciales | No manda correo ni push; no aplica en posgrado; no usa los umbrales de extraordinario ni título |
| Mis clases: relación de asistencia | El profesor la ve en PDF y la manda a su propia firma en «Firmas» | No avisa a nadie ni se envía a Servicios Escolares |
| Mis clases: calificación del parcial | La anota el alumno si quiere; la ve tutoría (Subdirección) para apoyarlo durante el semestre | No es la calificación oficial ni la ve el profesor |
| Reunión con un grupo de destinatarios | Invita a todos los miembros. Queda en borrador; al confirmar la convocatoria, les envía correo | No avisa a nadie mientras es borrador |
| Solicitud (`/tickets`) a un grupo | Registra a todos como destinatarios; cada uno puede abrirla y responder | Notificación a todos y correo si son 30 o menos. Se rechaza si ningún destinatario tiene área; se resuelve agregando un área en «Para» |
| Grupos de destinatarios | Se crean una vez y se reutilizan, en el sitio y por MCP | No se llenan solos con el NAB o el CAP registrados en Estructura académica |
| Correo a un grupo (por MCP) | Da la lista para Outlook y un borrador editable en el chat | Traza FI no lo envía: lo manda la persona desde su Outlook |

- **Acuerdos de evaluación, asistencia y justificantes** (`docs/ACUERDOS_DE_EVALUACION.md`): el grupo firma en 8 días; el QR del alumno es uno
  por semestre; en Teams se cuenta presente a quien estuvo al menos el 50 % del tiempo promedio; el justificante se pide a más tardar una semana después
  del evento y la coordinación tiene una semana para responder. Los grupos se cargan por CSV al cerrar las inscripciones.
- **Tableros** (`/metas/tablero`, `/acreditaciones/tablero`): avance logrado contra lo programado a la fecha, con semáforo.
- **Acreditaciones:** abierto a todo el profesorado para consultar y postularse; el alumnado no lo ve.

- **Exámenes previos y definitivos (licenciatura y posgrado):** son presenciales. En línea solo en circunstancias especiales, con la opción
  deshabilitada por omisión: la habilita el área después de que la persona explica su situación. El periodo de solicitudes y la modalidad se
  configuran en «Periodo y modalidad de exámenes», que ve y edita la Subdirección Académica (24-dic-2026,
  `docs/EXAMENES_PERIODO_Y_MODALIDAD.md`).

- **Acreditaciones** (2026-12-25): a los HH. Consejos entra un solo oficio de comisión por carrera con todos los criterios del año; la constancia de
  cumplimiento es una por carrera; se capturan las cédulas del CACEI y el consolidado es un PDF anual y otro de ciclo.
- **«Mis enlaces»** (2026-12-25): arriba de la lista personal todos ven la página de legislación universitaria de la UAEMéx
  (`EnlacesController::PARA_TODOS`); nadie la edita ni la borra.
- **Menú «Documentos»** (2026-12-25): de «Archivo y biblioteca» solo queda «Carpetas de Teams», como entrada sola. El archivo documental y la
  biblioteca de PDF no se muestran en el menú.

## 7. MCP: arquitectura y límites (`docs/MCP.md`)

- El asistente entra con la llave de una persona y **todo pasa por el `Router` con sus mismos permisos**: ve y hace lo que esa persona puede
  en el navegador, y menos en firma, acceso y seguridad. No hay herramientas que consulten la base por su cuenta.
- **Escribir exige dos pasos:** vista previa y confirmación. `previa` en el manifiesto es solo para rutas que no escriben.
- **Llaves:** cualquier persona, también el alumnado, la solicita en Herramientas → «Llave MCP»; la administración o la Subdirección aprueba en
  Administración → «Llaves MCP»; **la genera su dueño, nunca quien aprueba**. Se ve una vez, dura 90 días y no viaja por notificación ni correo.
- La llave no firma, ni ve o cambia el garabato guardado.
- **El alumnado no recibe datos de otros alumnos** en ninguna lista, en el sitio ni por MCP (`BuscadorPersonas::soloAlumno` y `sinCompaneros`).
  La restricción es solo para cuentas cuyo único papel es alumno: **a personal, coordinaciones y profesorado no se les reduce nada**. Toda lista
  nueva de personas usa ese filtro, y en el servidor también se valida lo que se recibe.
- **Correos a grupos** (2026-12-28): `trazafi_grupos` y `trazafi_correo_lienzo` dan la lista para Outlook y un borrador editable; Traza FI no envía. Los correos de alumnos: la
  administración, el Subdirector Académico y su asistente, todos; cada coordinación, los de su programa; cada profesor, los de sus grupos; el alumnado, ninguno.
  `trazafi_personas` lleva los mismos límites (2026-12-28); es la excepción a «no se les reduce nada» del punto anterior.
- **El lienzo de oficios se abre siempre** que se pide redactar un oficio, sin que la persona lo mencione (2026-12-27).
- Lo leído del sitio se entrega marcado como texto ajeno. No recomendar la aprobación automática de acciones en el asistente.

## 8. Cómo se prueba

- **Permisos del MCP:** `tools/prueba_mcp_permisos.py`, siempre en una copia local con su propia base. Las cuentas de prueba necesitan el perfil
  completo: si no, todo redirige a completar el perfil y la prueba no demuestra nada.
- **Que nada se reduzca:** servir la versión anterior y la nueva con la misma base y comparar por papel (administración, Subdirección,
  coordinación, operativo, profesorado y alumnado).
- **Después de publicar:** `python -X utf8 tools/prueba_e2e.py`. Referencia del 2026-12-23: 309 pruebas, 0 fallas y 8 avisos.
- Para detectar cambios en la base se compara fila por fila; las sumas de verificación de MariaDB 10.4 no son confiables.

## 8 bis. Formatos oficiales de otras dependencias: copia fiel

Cuando un documento reproduce un formato oficial que no es de la Facultad (por ejemplo EXEXTIT001, relación de pago de exámenes
extraordinarios), el PDF y el Excel son copia fiel del original: mismas medidas, fondos, alineaciones y tipografía (Carlito por
Calibri). No se agregan leyendas, notas ni pies de página. Lo único permitido: repetir el encabezado en cada hoja y un número de
página pequeño y gris. Los nombres de los firmantes se capturan en la herramienta, no van en el código (2026-12-24).

En las herramientas de este tipo: la configuración va en su propia página, no en una ventana emergente; un solo archivo se descarga sin
comprimir y dos o más en ZIP; lo que se emite se elige por periodo y fechas, nunca por conceptos internos como «corte» (2026-12-24).
Las herramientas se hacen para usarse muchos años: sus textos no resumen ni mencionan los datos o periodos que haya cargados hoy («en
2026B hay pagos del… al…»); solo explican cómo se usa la función (2026-12-24).

## 8 ter. Tutoriales: el proceso, no los comandos

Los guiones se centran en el proceso y se ilustran con láminas; no recitan los comandos que cada quien puede ir haciendo por su cuenta. Si un
video enumera requisitos, los dice todos: la lista incompleta es un error (24-dic-2026).
Si una regla ya está definida en la plataforma, el guion la dice completa; nunca manda a preguntarla al asesor o al coordinador (24-dic-2026).
Vale para todos, aunque ya estén grabados: importa que sean claros para quien los ve (2026-12-24). Detalle en `docs/TUTORIALES_VIDEO.md`,
«Regla principal».

**Pagos de exámenes** (2026-12-29): solo los ven el Director, los dos Subdirectores y Contabilidad con sus asistentes. El profesorado no ve sus pagos,
ni la ayuda los menciona, hasta que haya autorización; la dan o la retiran el Director o cualquiera de los dos Subdirectores, en «Configuración».

## 9. Trabajo ajeno sin confirmar

En la copia local hay cambios de otros trabajos (histórico de Consejos y otros). No se agregan al commit, no se borran y no se publican. En
los archivos compartidos, como la bitácora y `construir_actualizar.php`, se confirma solo lo propio.

## 10. La ayuda se actualiza solo cuando se pide (2026-12-25)

Muchos cambios de un módulo o función se hacen antes de que quede terminado. Por eso **la ayuda (manual, capturas, PDF) NO se actualiza
automáticamente al publicar el sitio**: su actualización es siempre explícita, cuando el responsable lo pide. La tubería `tools/actualizar_ayuda.py`
es un comando que se corre a propósito; no se encadena al despliegue. Los videos de los tutoriales se enlazan por indirección: el sitio y el PDF
apuntan a `/ayuda/video/<clave>` y una tabla decide a qué video de YouTube lleva, para poder subir el enlace sin rehacer nada (`docs/AYUDA_VIDEOS.md`).

## 11. Casos del cuaderno (2026-12-29)

Los casos llegan a la Subdirección después de pasar por las coordinaciones: ellas no entran en ese flujo. La persona del caso ve las notas
y los archivos de la Subdirección con su fecha, para que conste el seguimiento. Samy tiene acceso a las evidencias.

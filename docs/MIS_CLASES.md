# Mis clases

«Mis clases» (`/herramientas/asistencias`, módulo `Grupos`) reúne en un solo lugar lo que un profesor hace con cada grupo, en el
orden en que lo usa. Sustituye a las entradas «Pasar asistencia» y «Acuerdos de Evaluación» del menú (las rutas de
`acuerdos-evaluacion/…` siguen vivas: se llega a ellas desde la tarjeta del grupo). Regla de diseño: **los profesores no están
familiarizados con estas herramientas**; cada pantalla dice qué hacer en una frase, usa pasos numerados y nunca pide escribir
lo que se puede elegir.

## Qué ve cada quien

| Quién | Dónde | Qué hace |
|---|---|---|
| Profesor | Grupo «Mis clases» del menú → «Mis grupos» (`herramientas/asistencias`) | Por grupo: 1 pasar asistencia, 2 planeación didáctica, 3 acuerdo de evaluación, 4 evidencias del curso. Al final: «Disponibilidad próximo semestre». |
| Alumno | Grupo «Mis clases» del menú → «Mis asistencias» (`herramientas/mis-asistencias`) → su materia (`acuerdos-evaluacion/materia/{id}`) y «Mi Calendario» | Porcentaje de asistencia por materia, QR del semestre, justificantes, temas y fechas del curso, fecha y hora de cada examen (categoría «Exámenes» del calendario) y anotar lo que sacó en cada parcial. |
| Subdirección Académica y administración | «Clases» (`clases/administracion`) | Abre y cierra la disponibilidad, carga exámenes por asignatura, ve el avance por carrera → asignatura → profesor y los parciales para tutoría. |

Quién administra: `Grupos::administra()` (admin o Subdirección Académica). A los demás la opción no les aparece y la ruta
responde «Página no encontrada».

## Planeación didáctica

- **Temas** (`cls_temas`): los temas de cada programa de estudios de los **planes vigentes** (2019 y 2024), por unidad. Se
  cargan del catálogo que arma `output/clases_catalogo/extraer.py` desde los PDF de `storage/planes/` y que sube
  `tools/clases/cargar_catalogo.php` (lee `storage/clases/catalogo/catalogo_*.json`; repetible).
- **Planeación patrón** (`cls_planeaciones` + `cls_planeacion_temas`): cada tema tiene su semana inicial y final, contadas en
  **semanas de tema** (1 a 18; la de la Facultad usa 13 = 15 semanas menos las dos de parcial). `profesor_id = 0` es la
  planeación por defecto de la Facultad; la que guarda un profesor es **solo suya** por asignatura, no toca la de la Facultad ni
  la de otros profesores y le sirve de patrón en los semestres siguientes. «Volver a la planeación de la Facultad» borra la suya.
- **Sobre el calendario** (`Clases::mapa`, `Clases::programa`): el patrón se sobrepone al semestre del grupo con
  `CalendarioEscolar::periodoDeClases()` y el horario del grupo (`cls_horarios`): se descuentan días sin labores y vacaciones, y
  las semanas de parcial se intercalan donde las marca el calendario escolar («Primer / Último periodo de evaluaciones
  parciales»). En la semana de parcial un día es el examen y otro la revisión. Lo que no cabe se muestra como «Ya no cabe en el
  semestre».
- **Asignatura del grupo** (`gru_grupos.asignatura_id`): se enlaza sola por nombre con el plan vigente de su carrera
  (`ClasesAdmin::vincularPorNombre`) o la elige el profesor (carrera → plan → asignatura).
- **Tema visto**: al pasar lista el profesor confirma «¿Qué se vio en esta sesión?» (`gru_sesiones.actividad`:
  clase, examen, revisión o no hubo clase; `cls_sesion_temas`). Vienen marcados los temas planeados para esa semana; si dio
  otro lo **elige** de la lista del programa, no lo escribe.
- **Planeado contra ejecutado** (`Clases::reporte`, `GET clases/{id}/reporte`, CSV): por tema, semana y fechas planeadas, fechas
  en que se vio, resultado (a tiempo, adelantado, atrasado, no visto) y la observación del profesor. Las planeaciones con sus
  observaciones sirven para valorar, en la próxima reestructuración del plan, si los contenidos se cubren en el tiempo planeado;
  las notas ayudan a la comisión a decidir qué modificar.

## Exámenes

- **Parciales** (`cls_examenes`, por grupo): el profesor elige una **clase de su horario dentro del periodo oficial** de
  parciales (`Clases::clasesParaExamen`); siempre quedan con fecha y hora. La Subdirección también puede fijarlos.
- **Ordinario, extraordinario y título** (`cls_examenes_asignatura`, por semestre y asignatura): los carga la Subdirección
  Académica en «Clases», capturando uno o con Excel (`ClasesAdmin::importarExamenes`; columnas programa, asignatura, tipo,
  fecha, hora, salón; si un renglón está mal no se guarda ninguno). Misma fecha y hora para todos los grupos de la asignatura.
- **Avisos**: toda carga o cambio manda una notificación dentro de Traza (`Notificaciones::crear`) solo a los alumnos aceptados
  de esos grupos y al profesor cuando la fecha la puso alguien más. Si no cambia nada, no se avisa. No hay push ni correo.
- **Calendario**: `Clases::examenesDe` alimenta «Mi Calendario» con la categoría «Exámenes» para alumnos y profesores.
- **Calificación del parcial** (`cls_calificaciones`): el alumno puede anotar lo que sacó (0 a 10, voluntario). Se guarda
  cifrada (`Cifrado`, contexto `cls_calificaciones.calificacion`) y solo la ven él y tutoría («Parciales para tutoría» del panel
  «Clases», de menor a mayor) para ofrecer apoyo dentro del semestre. No es la calificación oficial.

## Evidencias del curso

Es el «folder bolsa» que se entrega en Servicios Escolares, en digital (`cls_evidencias`, una fila por grupo;
`Services/Evidencias`). a) Digitales: **una sola carpeta ZIP de hasta 10 MB** (se valida que sea ZIP; queda en
`storage/clases/evidencias/<grupo>/`) **o un enlace** `https://` con permiso de lectura para quien lo tenga. b) En papel: casilla
y descripción breve; se entregan en Servicios Escolares en folder bolsa sellado. Sirven para las acreditaciones y para las
revisiones que solicitan los alumnos. Las ven el profesor del grupo y la Subdirección; nunca los alumnos.

## Disponibilidad próximo semestre

`Services/Disponibilidad`, tablas `cls_disponibilidad` y `cls_disponibilidad_asignaturas`. El profesor indica las asignaturas de
los planes vigentes que puede impartir, en cuáles tiene definitividad y los bloques de dos horas en que está disponible: 7–9 a
19–21 de lunes a viernes y hasta 13–15 el sábado. Si solo marca de 7 a 13 h se le avisa que son las horas de mayor demanda y se
le recomienda agregar más. La ventana la fija la administración en «Clases» (ajustes `clases_disponibilidad_periodo`, `_desde`,
`_hasta`); fuera de ella el formulario no se muestra y lo enviado queda de solo lectura.

## Alerta de asistencia y relación para firma

`Services/Riesgo.php` concentra las reglas: mínimo de 80 % (`MINIMO`, el mismo que ya pintaba la barra del alumno), a partir de 5 sesiones
(`MIN_SESIONES`) y nunca en posgrado.

- **Alumno.** «Mis asistencias» y la página de la materia dicen cuántas faltas le quedan para no bajar de 80 % o cuántas clases seguidas
  necesita para recuperarlo (`Riesgo::frase`). La primera vez que baja recibe una notificación dentro de Traza (`Riesgo::avisar`, columna
  `gru_alumnos.aviso_asistencia`, migración 141); si se recupera, la marca se quita y un nuevo descenso vuelve a avisar. No se manda correo.
  Se evalúa al guardar una lista (manual, Teams o en bloque) y al abrir la sesión siguiente, cuando la del QR ya quedó completa.
- **Profesor.** El paso 1 de su tarjeta dice cuántos alumnos van «En riesgo» y la página del grupo los nombra. En «Relación de asistencia»
  ve el PDF (`Services/RelacionAsistencia.php`: asistencias, justificadas, faltas y porcentaje por alumno) y con «Firmar la relación» lo deja
  en `/firmas` → «Por firmar» a su nombre, como único firmante y sin avisos (`gru_grupos.relacion_solicitud_id` guarda la última).
- **Subdirección Académica.** `clases/administracion/alerta` cruza la asistencia baja con los parciales que anotó cada alumno (abajo de 6,
  `PARCIAL_MINIMO`), primero quienes reúnen las dos señales, con descarga CSV; cada consulta queda en auditoría (`clases::alerta_temprana`).
  `clases/administracion/uso` muestra, grupo por grupo, sesiones y fecha de la última (al día, sin sesiones en 14 días, no ha pasado lista).
- Los umbrales de 60 % y 30 % (derecho a extraordinario y a título) **no** están programados: falta que el responsable confirme el artículo
  y los porcentajes vigentes antes de mostrarlos a los alumnos.

## Rediseño del 25 de diciembre de 2026 (vale sobre lo anterior de este documento)

- **Mis grupos:** la entrada lista solo los grupos y «Agregar grupo»; cada grupo abre una ruta de cuatro pasos (asistencia, acuerdo, planeación, evidencias) con «Listo» o «Falta». Las páginas llevan la ruta completa de migas.
- **Alta y baja de grupos:** la asignatura se elige de los planes de estudio (`Grupos::crearDePlan`); el grupo siempre es de quien lo abre. Subdirección y administración abren grupos de otros en `clases/administracion/grupos`. Ya no hay catálogo de grupos. El profesor borra su grupo con todo lo que tiene desde el final de la ruta (`Grupos::borrar`), con la advertencia de lo que se pierde.
- **Planeación:** tablero de semanas (solo las de clases del calendario); temas y parciales son tarjetas que se arrastran, con «−/+» para la duración de un tema, «Deshacer» y «Restablecer». Sin número de sesiones y sin cuadros de texto.
- **Parciales:** cada grupo decide cuántos (1 a 6, `gru_grupos.parciales`); «Redistribuir» los reparte al terminar cada parte del semestre; ninguno en la primera semana; el primero y el último advierten si salen del periodo del calendario, pero se permite. La hora es la de la clase de ese día; el salón no se captura. Al guardar se avisa solo de los que cambiaron (`Clases::guardarParciales`).
- **Horario:** lo editan el profesor y la Subdirección en «Cambiar el horario del grupo», sin salón.
- **Anotaciones:** al pasar lista, al confirmar el tema (`gru_sesiones.nota`); salen en el avance.
- **Descargas:** «Planeación (PDF)» y «Avance (PDF)» (`Services/PlaneacionPdf`), arriba de la planeación. El CSV se retiró.

## Pendiente

- Importar grupos **con su horario** desde Excel: seguimiento con fecha 20 de febrero de 2027 en
  `docs/PENDIENTES_PLATAFORMA.md`; antes de esa fecha no es pendiente. Hoy el horario lo captura el profesor.
- Editar en pantalla la planeación por defecto de la Facultad (hoy se recarga del catálogo).
- Programas de estudios que faltan en los planes vigentes: `output/programas_faltantes_planes_vigentes.md`.

## Pruebas

En local: migración `132_mis_clases.sql`, cargar el catálogo y recorrer «Mis clases» con una cuenta de profesor, una de alumno
y una de administración. `python tools/prueba_e2e.py` comprueba que la receta `clases` del MCP coincide con el controlador.

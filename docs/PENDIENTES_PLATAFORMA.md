# Pendientes de la plataforma

Lista única de lo que falta por hacer en Traza FI. **La IA la lee al empezar cada chat**, junto con `docs/CONTEXTO_DEL_SITIO.md`.
Al terminar un pendiente, quítalo de aquí y anótalo en la bitácora de CONTEXTO; al surgir uno nuevo, agrégalo con su fecha.
El repositorio es público: sin nombres, correos ni datos de personas. Estar en esta lista no autoriza a programarlo:
se hace cuando el responsable del sitio lo pide.

## Por programar

- **Mis clases** (`docs/MIS_CLASES.md`, publicado el 2026-12-23). Falta: importar los grupos **con su horario** desde Excel
  cuando la Subdirección los tenga (finales de enero de 2027; hoy el horario lo captura el profesor), editar en pantalla la
  planeación por defecto de la Facultad, y cargar los temas de los 79 programas de estudios que faltan en los planes vigentes
  (lista en `output/programas_faltantes_planes_vigentes.md`) y de las 14 asignaturas cuyo PDF no se pudo leer o quedó «por revisar».
- **Defectos de la auditoría QA del 2026-12-23** (informe local en `output/auditoria_qa_2026-12-23.md`, no versionado).
  Corregido y publicado el 2026-12-23: QR de la pantalla pública de la Fila, palabra larga que desbordaba el Foro y la
  búsqueda, mensaje de error en «Completa tu perfil» y migas de pan que llevaban a 404. Falta: desborde del Plan de
  Desarrollo, botón «Descargar certificado» con 503, un oficio de titulación sin archivo (HIS-IEL-387) y los menores del informe.

- **Reestructuraciones de planes de estudio** (2026-12-23). Falta una vista de seguimiento como las del Plan de Desarrollo
  y Acreditaciones. Antes de programarla hay que definir con el responsable las etapas, quién captura y quién valida.
  No se ha escrito nada.
- **Insignia exacta con la app cerrada.** Hoy `sw.js` suma uno por cada push. El número exacto exige calcular los pendientes
  de cada persona en el servidor y mandarlos en el push (`badge`).
- **Titulación y Posgrado conservan sus propias pantallas de firma**, aunque sus pendientes ya aparecen en `/firmas`.
- **Títulos `h1` repetidos** en algunas vistas de módulos: el layout ya pone el suyo.

- **MCP con el profesorado** (2026-12-23): cada persona solicita su llave en Herramientas → «Llave MCP». Falta probar con un reporte real de Teams
  en Antigravity y repetir la prueba de permisos del sistema de fila, que en la copia local no tiene base.

- **Tutoriales: sincronía** (2026-12-23). Se regeneran 12 videos anteriores con tolerancia de 0.3 s; falta revisar sus reportes y dar la lista
  final. En «Convocar varias reuniones», paso 1, la hora de inicio se elige 0.78 s antes de que la voz la diga, y en «Solicitar altas y
  bajas», paso 7, el menú se adelanta 0.4 s. `motor.py` acepta `voz: "palabra"` junto a una acción para fijar cuál espera: falta
  probarlo, usarlo en esos guiones y volver a grabar. Después, regenerar los PDF del manual, que aún no traen «Llave MCP».

## Por decidir

- **Correo a un grupo de destinatarios** (propuesto el 2026-12-23): vista previa, confirmación, registro y bloqueo de envíos al profesorado en
  vacaciones, en el sitio y por MCP. Hoy solo la convocatoria de reunión envía correo.
- **NAB y CAP como destinatarios:** los núcleos registrados están casi vacíos; hace falta la lista de integrantes.

- Qué ven los alumnos dentro de «Recursos» de Titulación.
- Fotografías de semitítulo: 3 con fondo blanco (lo que se le pide al pasante) o 2 con fondo gris claro (formato de integración del expediente). El Subdirector Académico lo verifica; después corregir sitio y manuales.

## Depende de otros o de una fecha

- **Finales de enero de 2027:** con los grupos y horarios del semestre 2027-A, cargarlos (Excel) y cargar las fechas de
  ordinario, extraordinario y título por asignatura en «Clases» (plantilla de Excel ahí mismo). Antes, abrir el periodo de
  disponibilidad de profesores cuando el responsable lo indique.
- **Acuerdos de evaluación** (`docs/ACUERDOS_DE_EVALUACION.md`): cargar los grupos con el CSV al cerrar las inscripciones, probar el escáner de asistencia con un celular real y registrar al titular de la Coordinación de Sistemas Energéticos Sustentables (mientras tanto, sus solicitudes de justificante llegan a la Subdirección).
- **6 de enero de 2027:** enviar los oficios de la comisión de cursos ya firmados, por Outlook, cuando el responsable lo pida.
  Nada se envía al profesorado en vacaciones.
- **Tutoriales:** faltan párrafos por grabar en los videos 7, 9, 21 y 26 (`/herramientas/voz-tutoriales`).
- **Firma electrónica de la Facultad:** sin aprobar; `FirmaElectronica::autorizada()` sigue en falso.
- **e.firma del SAT:** falta la primera firma real, registrar el RFC del titular y cargar los certificados.
- **Histórico de Consejos:** no se publica; requiere otro servidor.

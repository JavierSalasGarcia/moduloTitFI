# Pendientes de la plataforma

Lista única de lo que falta por hacer en Traza FI. **La IA la lee al empezar cada chat**, junto con `docs/CONTEXTO_DEL_SITIO.md`.
Al terminar un pendiente, quítalo de aquí y anótalo en la bitácora de CONTEXTO; al surgir uno nuevo, agrégalo con su fecha.
El repositorio es público: sin nombres, correos ni datos de personas. Estar en esta lista no autoriza a programarlo:
se hace cuando el responsable del sitio lo pide.

## Por programar

- **Diseño «Verde profundo»** (`docs/DISENO_VISUAL.md`, publicado el 2026-12-29). Falta, cuando el responsable lo pida: capturas del
  manual y de los tutoriales con el diseño nuevo, y las tres vistas que aún conservan tamaños propios de letra (Seguridad, Comisiones de
  los Consejos y la sesión de los Consejos).
- **Casos del cuaderno** (`docs/CASOS_DEL_CUADERNO.md`, publicado el 2026-12-29). Falta: que el responsable lo vea en producción y
  confirme los 5 días hábiles sin oficio antes del aviso; después, el tema de la ayuda.
- **Mis pagos de exámenes** (`docs/PAGOS_EXAMENES.md`, publicado el 2026-12-27; **oculto al profesorado desde el 2026-12-29** hasta tener
  autorización). Los tres costos ya están capturados. Falta, en este orden: subir otra vez el reporte de 2026A (para completar los nombres de los
  alumnos); confirmar a los profesores en «Configuración»; y, con la autorización, mostrarlo ahí mismo y regresarlo al manual del profesorado. Por programar: los pagos de los **exámenes profesionales fuera del horario
  de clase**, que la ayuda ya anuncia (definir de dónde sale la lista, el costo y cómo se comprueba el horario). También la receta del MCP y
  la voz del video 40 (8 párrafos).
- **Observatorio de vacantes** (`docs/OBSERVATORIO_VACANTES.md`, publicado el 2026-12-23). Falta: que el responsable pida las
  llaves gratuitas de Adzuna y Jooble y las escriba en `D:\SA\empleos\config.json`; decidir si la corrida se programa dos veces
  por semana en su computadora (`corrida.bat`); revisar con muestra a mano la clasificación por carrera; y la vista que cruza
  requisitos con los temas de los programas de estudio.
- **Mis clases** (`docs/MIS_CLASES.md`, publicado el 2026-12-23). Falta: editar en pantalla la planeación por defecto de la
  Facultad, y cargar los temas de los 79 programas de estudios que faltan en los planes vigentes (ya se pidieron a los
  coordinadores: `output/pendientes_coordinadores/`), con las ambigüedades y horas por semana que ellos resuelvan.
  La carga de grupos con horario **no es pendiente hasta el 20 de febrero de 2027** (ver «Depende de otros o de una fecha»).
- **Defectos de la auditoría QA del 2026-12-23** (informe local en `output/auditoria_qa_2026-12-23.md`, no versionado).
  Corregido y publicado el 2026-12-23: QR de la pantalla pública de la Fila, palabra larga que desbordaba el Foro y la
  búsqueda, mensaje de error en «Completa tu perfil» y migas de pan que llevaban a 404. Falta: desborde del Plan de
  Desarrollo, botón «Descargar certificado» con 503, un oficio de titulación sin archivo (HIS-IEL-387) y los menores del informe.

- **Acreditaciones, etapa 2b** (2026-12-25). Publicados la comisión anual con oficio y constancia, las cédulas del CACEI y el
  consolidado, con manual, guion y MCP 1.14.0 al día. Falta: que el Subdirector Académico grabe con su voz los
  29 párrafos del video 27 (`coordinacion/acreditaciones/01`; no tiene ninguno grabado y nunca se ha generado); recordatorios de corte; campos de las cédulas
  del CONAIC; impedir el envío de la comisión después de iniciado el año, si el responsable lo pide; ajustar con lo que
  devuelvan las coordinaciones (D5 a D7). Sin probar en producción con sesión.
- **GEA de ISES 5º periodo al catálogo de planes** (2026-12-25, oficio DEP/1175/2026). El responsable pidió dejarlo
  **pendiente hasta que las guías tengan el sello de la DEP** (hoy solo tienen opinión técnica favorable; falta su
  dictaminación por los Consejos Académico y de Gobierno). Son GEA del plan **ISES 2024 vigente**; las 7 UUAA ya tienen su
  Programa cargado, así que solo falta su `guia_evaluacion`. Cuando lleguen oficializadas: dejar cada PDF en
  `storage/planes/ISES/` con el nombre indicado, agregar su renglón al manifiesto y correr `tools/planes/cargar.py`
  (ver `docs/PLANES_DE_ESTUDIO.md`). Archivos esperados: `GEA_15991` Circuitos eléctricos y electrónicos,
  `GEA_15994` Mecánica de fluidos, `GEA_15993` Ingeniería térmica, `GEA_15992` Geometría solar y solarimetría,
  `GEA_15996` Tecnología del hidrógeno, `GEA_15995` Mecánica de materiales, `GEA_15214` Inglés 8 (estas dos últimas ya
  tenían GEA aprobada aparte). Los PDF están en un SharePoint privado de la UAEMéx; los aporta el responsable.
- **Reestructuraciones de planes de estudio** (2026-12-23). Falta una vista de seguimiento como las del Plan de Desarrollo
  y Acreditaciones. Antes de programarla hay que definir con el responsable las etapas, quién captura y quién valida.
  No se ha escrito nada.
- **Insignia exacta con la app cerrada.** Hoy `sw.js` suma uno por cada push. El número exacto exige calcular los pendientes
  de cada persona en el servidor y mandarlos en el push (`badge`).
- **Titulación y Posgrado conservan sus propias pantallas de firma**, aunque sus pendientes ya aparecen en `/firmas`.
- **Títulos `h1` repetidos** en algunas vistas de módulos: el layout ya pone el suyo.

- **MCP con el profesorado** (2026-12-23): cada persona solicita su llave en Herramientas → «Llave MCP». Falta probar con un reporte real de Teams
  en Antigravity y repetir la prueba de permisos del sistema de fila, que en la copia local no tiene base.

- **Videos 1 y 2 (activar la cuenta y fecha de reinscripción), 2026-12-29:** falta que el Subdirector Académico grabe 1 párrafo del 1 (el del registro, que pide
  escribir siempre el número de cuenta) y 9 del 2; después, procesar la voz, generar los videos, subirlos a YouTube y pegar su enlace en «Videos de tutoriales». El correo
  a todo el alumnado sobre la fecha de reinscripción espera el visto bueno del responsable y esos videos.
- **Videos de «Mis grupos» por regrabar (2026-12-25):** cambió el texto de 14 párrafos de los guiones `profesor/grupos` 01, 03, 04 y 05 (ruta por grupo, tablero de planeación, tercera modalidad del acuerdo). Hay que grabar esos párrafos con la voz grabada del Subdirector Académico y rehacer los cuatro videos. A la guía 31 (justificantes si pasas lista) le falta una captura: su recorrido se detiene en el paso de firma (falla anterior a este cambio).
- **Regrabar por «Servicios Escolares» (2026-12-25):** el departamento se renombró de «Control Escolar» a «Servicios Escolares» en todo el sitio (código, documentos, manual escrito, catálogos de acreditación, MCP y narración de tutoriales; publicado). Faltan **14 párrafos en 8 videos** por regrabar con la voz del Subdirector (ya aparecen con el texto nuevo en «Grabar la voz de los tutoriales»): activar cuenta (1), altas y bajas del alumno (2), revisar altas y bajas del coordinador (2), pagos de exámenes (2), entregar evidencias (1), titulación con escrito (1), sin escrito (2), grado de posgrado (3). También hay que **re-renderizar** esos videos (cambiaron sus láminas). No se tocaron registros históricos ni «SICDE».
- **Captura de paso faltante (reinscripción):** 1 de 530 pasos del manual quedó sin captura porque el servidor local no tiene **Ghostscript** (lo necesita el PDF del formato de reinscripción). Se resuelve instalando Ghostscript y corriendo `python tools/manual_sitio/capturas.py --faltantes`.
- **Capturas de pantalla por rol en el manual (piloto en curso, 2026-12-25):** `tools/manual_sitio/pantallas.py` toma una captura de cada pantalla del menú entrando con una cuenta de cada rol (así el manual de profesor no muestra opciones de admin) y el generador la coloca en «Tu menú, opción por opción». Hecho: profesor 65/65. **Falla el login del titular** (`subacademica@fi.uaemex.mx`) en Playwright; hay que arreglarlo para el manual de Subdirección. Pendiente extender a los demás roles, las ~105 pantallas de detalle, y reconstruir los PDF. El embed por rol en `generar.py::menu_md` está hecho pero **sin commitear** hasta cerrar el piloto; `pantallas.py` sí está commiteado (lo usa la tubería).
- **Videos de tutoriales por indirección — HECHO y publicado (2026-12-25):** `/ayuda/video/<clave>` → tabla `ayuda_videos` → YouTube; etiqueta «Ver el video» en la guía, en cada página con tutorial y en el PDF; pantalla de administración en Manual → «Videos de tutoriales» (titular/admin). Falta: **pegar las URL reales** cuando los videos estén en YouTube, y **sumar la herramienta al MCP** (receta en `Recetas.php` para listar/fijar el enlace de un tutorial, versión de `Servidor.php`, `docs/MCP.md` y manual), según la regla de AGENTS.
- **Tubería de la ayuda — HECHA (2026-12-25):** `python tools/actualizar_ayuda.py` encadena, a propósito (nunca en el despliegue), la regeneración de textos, las capturas que faltan (pasos y pantallas por rol), y el rehacer/publicar los PDF; detecta contra el último commit qué cambió en el menú y qué videos regrabar (`--solo-detectar` solo informa). Afinable: detección de pantallas por hash del HTML renderizado (hoy usa `--faltantes`).
- **PDF del manual:** al publicar «Mis clases», correr `python tools/manual_sitio/generar.py --catalogo --publicar` para que los 12 incluyan ese módulo y «Llave MCP». Antes no: describirían opciones que aún no están en el sitio (2026-12-23). Reconstruirlos también tras el renombre a «Servicios Escolares» y al cerrar el piloto de capturas por rol.

## Por decidir

- **Manual del MCP:** falta agregar los correos a grupos (`trazafi_grupos`, `trazafi_correo_lienzo`), cuando el responsable pida actualizar la ayuda.
- **Envío de correo a un grupo desde el sitio** (propuesto el 2026-12-23; por MCP ya hay lista y borrador desde el 2026-12-28, sin envío): vista previa, confirmación, registro y bloqueo de envíos al profesorado en
  vacaciones, en el sitio y por MCP. Hoy solo la convocatoria de reunión envía correo.
- **NAB y CAP como destinatarios:** los núcleos registrados están casi vacíos; hace falta la lista de integrantes.

- **Asistencia, umbrales de 60 % y 30 %** (2026-12-24): la alerta de asistencia usa solo el 80 %. Falta que el responsable confirme el
  artículo y los porcentajes vigentes para extraordinario y título antes de mostrarlos al alumno y en la relación de asistencia.
- **Relación de asistencia** (2026-12-24): el responsable no ha visto la muestra del PDF; decidir si además del profesor debe recibirla
  alguien (coordinación o Servicios Escolares). Hoy solo la firma el profesor y queda en `/firmas`.

- Qué ven los alumnos dentro de «Recursos» de Titulación.
- Fotografías de semitítulo: 3 con fondo blanco (lo que se le pide al pasante) o 2 con fondo gris claro (formato de integración del expediente). El Subdirector Académico lo verifica; después corregir sitio y manuales.

## Depende de otros o de una fecha

- **Seguimiento · 20 de febrero de 2027 · grupos con horario (Mis clases).** El responsable carga para esa fecha los grupos
  del semestre 2027-A con su horario. **Hasta el 20 de febrero de 2027 no se menciona ni se cuenta como pendiente**: no
  recordarlo, no listarlo en resúmenes y no programar nada por iniciativa propia. A partir de esa fecha: recibir su Excel,
  programar la importación de grupos con horario según sus columnas (hoy «Cargar grupos con Excel» no trae horario y lo
  captura cada profesor), cargar las fechas de ordinario, extraordinario y título en «Clases» y abrir la disponibilidad
  de profesores cuando lo indique.
- **Acuerdos de evaluación** (`docs/ACUERDOS_DE_EVALUACION.md`): cargar los grupos con el CSV al cerrar las inscripciones, probar el escáner de asistencia con un celular real y, cuando se registre quien coordina Sistemas Energéticos Sustentables, comprobar que el puesto se ligó (ya está anotado con su correo en «Puestos»; mientras tanto, sus solicitudes de justificante llegan a la Subdirección).
- **6 de enero de 2027:** enviar los oficios de la comisión de cursos ya firmados, por Outlook, cuando el responsable lo pida.
  Lo que se manda por Outlook al profesorado espera al fin de las vacaciones; los correos de Traza FI no se detienen.
- **Tutoriales centrados en el proceso (2026-12-24):** todos los guiones están reescritos con láminas (27 a 32 y P1 ya explicaban el proceso).
  Falta grabar la voz de los párrafos nuevos o cambiados, que «Grabar la voz de los tutoriales» lista en su página principal, y
  después generar los videos.
- **Videos ya hechos en modo oscuro:** decidir si se regeneran los 16 terminados (no hay que volver a grabar la voz).
- **Costos de los exámenes a título** (suficiencia y segundo curso): están en $0.00 en 2026A y 2026B; los da el responsable.
- **Firma electrónica de la Facultad:** sin aprobar; `FirmaElectronica::autorizada()` sigue en falso.
- **e.firma del SAT:** falta la primera firma real, registrar el RFC del titular y cargar los certificados.
- **Histórico de Consejos:** no se publica; requiere otro servidor.

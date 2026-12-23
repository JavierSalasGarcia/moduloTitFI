# Metas del Plan de Desarrollo (módulo `Metas`, migración 121)

Seguimiento de las 112 metas del Plan de Desarrollo 2026-2030 (Apertura Programática), con su programación trimestral de
2027-T1 a 2030-T3: la administración arranca en enero de 2027 (2026 fue de diagnóstico y planeación). Los valores de
una meta nunca bajan de un año a otro (salvo metas de reducir); las tareas del Departamento de TIC las atiende la
Subdirección Administrativa. Fuente: `docs/plan_desarrollo/desglose_metas.json` (y su resumen `desglose_metas.md`); reglas de holgura,
reparto entre coordinaciones y supuestos están en ese resumen.

## Dónde está

- **Gestión → Metas del Plan de Desarrollo** (`/metas`): lo que le toca al puesto de la sesión, con filtro por
  semestre (por omisión, el semestre en curso o 2027A si aún no empieza), año o toda la administración, y por área.
- **Gestión → Funciones de mi área** (`/funciones`): funciones del manual y proyectos del Anexo 1 que atiende el
  área (migración 120). Ya no es pestaña de «Mi perfil».
- `/metas/entrega/{id}`: una entrega programada (meta, actividades, evidencia esperada, envío del .zip, revisión, historial).
- `/metas/programacion/{id}`: cambiar puesto responsable, cantidades y fechas límite de una asignación, con bitácora.

## Puestos, no personas

Las metas se asignan a **puestos** (`Metas\Services\Puestos::PUESTOS`): las seis coordinaciones de docencia, Tutoría,
Evaluación Profesional, Inglés, Propedéuticas, Subdirección Académica, Investigación, Estudios Avanzados, Difusión Cultural,
Extensión y Vinculación, Educación Continua, TIC, Subdirección Administrativa, Planeación, Dirección y los dos titulares de
coordinación general. Ocupa el puesto quien es hoy su titular (Organización / Ajustes → Puestos) o, en docencia, el
coordinador vigente de la carrera; si cambia la persona, el sucesor hereda todo. La sola adscripción no basta.

## Quién ve y quién revisa

- Cada puesto ve lo suyo y lo de los puestos que supervisa (campo `superior`).
- **Quién valida las evidencias** (`Puestos::validador`, `Puestos::revisaEntrega`): si la tarea tiene comisión aprobada, la
  sube la comisión y la acepta o regresa con observaciones quien ocupa el puesto (la coordinación). Sin comisión, la sube la
  coordinación y la valida la **Subdirección Académica** si es una coordinación de docencia o Estudios Avanzados (Posgrado), y
  **Planeación** si es cualquier otra área (las de Planeación, la Dirección). La administración puede revisar cualquiera.
- **Tablero de la Subdirección Académica:** avance de las seis coordinaciones de docencia solo en metas cuya área del plan es
  la Subdirección Académica.
- **Planeación, Dirección y Subdirección Administrativa** (y administración) ven todas las metas de todas las áreas.
- **Configuran la programación:** Planeación, Subdirección Académica, Dirección y Subdirección Administrativa.

## Entregas y evidencias

Regla (acuerdo del 2026-12-21): la fecha límite es el **día 19 del mes en que termina el trimestre** (19 de marzo, 19 de junio,
19 de septiembre), para que dé tiempo de integrar los resultados; la del 4.º trimestre es el **1 de diciembre**, porque en diciembre
todo termina el día 12. En 2030 el 3.er trimestre, último de la administración, vence el **19 de agosto** (recordatorio el 11 de
agosto). Se aplicó a las 2,676 entregas 2027-2030 con registro en `pdm_bitacora` (`accion = 'fecha'`).
Ocho días antes (11 de marzo, junio y septiembre; 23 de noviembre) `Avisos` manda un recordatorio con lo que sigue sin evidencia
al titular del puesto o, si la tarea tiene comisión aprobada, a su Responsable y colaboradores.
Se sube un solo `.zip` de hasta 50 MB (se valida la firma ZIP) a `storage/metas/<id>/`, fuera de `public/`; se descarga solo
con la misma autorización. Estados: pendiente → enviada → aceptada, o con observaciones (se reenvía). Enviar avisa al
superior; revisar avisa al puesto. Todo queda en `pdm_bitacora` y en auditoría.

## Avisos

`Metas\Services\Avisos` (notificación de Traza con push, y correo), sin cron: se revisa una vez al día con las visitas
(manifiesto `pendientes`, a partir de las 7:00) y se envía después de responder. Al iniciar cada trimestre, lo programado;
desde la fecha límite, si sigue pendiente o con observaciones, un aviso por semana; con dos semanas o más de atraso, copia al
superior. `pdm_avisos` evita repetirlos. Nada se envía antes de 2027.

## Metas por confirmar

Las metas con `revisar = 1` (PD03-05, PD12-01, PD18-02, PD20-05) se señalan en pantalla con su nota.

## Recargar el desglose

`tools/cargar_metas_plan.php` (ver su encabezado) reemplaza metas, asignaciones y programación; se niega si ya hay
entregas enviadas o revisadas. Los cambios posteriores se hacen en `/metas/programacion/{id}`.

## Pantalla, tareas y comisiones (migración 122)

- `/metas`: un solo selector «Ver» (trimestre en curso por omisión; trimestre, semestre, año o toda la administración) y,
  si se ve más de un área, «Área». Con un área elegida solo se muestra esa área, desglosada por meta.
- Cada tarjeta es una **tarea**: la actividad con su evidencia. Si varias metas piden la misma actividad con la misma evidencia
  (PD02-03 y PD02-04; PD09-03 y PD09-05), es una sola tarea: la evidencia se sube y se revisa una vez para todas
  (`Metas::claveTarea`, `Metas::hermanas`). Lleva una barra de los trimestres del año en que se repite.
- Tableros con barras de planeado contra completado (completadas, por revisar, con observaciones, por hacer).
- `/metas/tarea/{id}`: lo que implica la tarea en el año (trimestre por trimestre) y el panel de su **comisión**.

## Comisiones (migraciones 122 y 123)

Una comisión (un **Responsable** y los colaboradores que decida la coordinación, sin máximo) atiende una tarea durante un año (`pdm_comisiones`, `pdm_comision_miembros`,
`pdm_propuestas`; `Metas\Services\Comisiones`). El módulo `/comisiones` es otro y sigue para los demás casos.

1. **Catálogo** (`/metas/catalogo`, `Metas\Services\Fichas`): un PDF por área en hoja membretada, una página por tarea de 2027
   con qué se hace, evidencia, vigencia, lo que se pide cada trimestre, metas y un QR en la esquina inferior derecha a
   `/metas/proponer/{id}`. Los catálogos de cada carrera y el de Posgrado (Estudios Avanzados) incluyen las tareas de otras
   áreas en las metas que comparten (Educación Continua, Inglés, Investigación…). Quien ocupa el puesto decide cuáles saca a
   comisión.
2. **Postulación:** con cuenta de Traza FI (obligatoria), cualquiera se postula desde el QR como Responsable o colaborador; a la
   coordinación le llega aviso. La coordinación decide el papel final (migración 125: `papel` en propuestas y miembros).
3. **Invitación:** quien ocupa el puesto invita a propuestos o a quien no se propuso (SelectorPersonas, `/metas/personas`);
   cada invitado acepta o rechaza en la misma página del QR y el panel lo refleja; si alguien rechaza, se invita a otro. Cuando a su
   juicio ya aceptaron suficientes, pulsa **«Cerrar comisión»** (exige exactamente un Responsable que aceptó): se retiran las
   invitaciones sin respuesta, se crea un **grupo de destinatarios** con solo los integrantes (a nombre del Responsable, visible
   para cada integrante; `pdm_comisiones.grupo_id`), el QR deja de aceptar postulaciones y muestra a los integrantes con su papel y correo
   institucional, y se avisa (bandeja y correo, con el enlace a los catálogos) a quienes se postularon y no quedaron.
4. **Consejos:** desde un mes antes del primer trimestre de la tarea (`Comisiones::envioDesde`), la coordinación firma y
   envía la solicitud (una por comisión, plantilla `metas_comision`) a la cartera de los HH. Consejos; las del 1.er trimestre
   de 2027 van a la sesión extraordinaria de enero o principios de febrero. Solo se envía una comisión cerrada.
5. **Aprobación:** con el aval de los Consejos, el Subdirector Académico la aprueba en el panel; queda bloqueada hasta
   concluir y se genera el **oficio de comisión** (un oficio con «Responsable: …» y «Colaboradores: …») que va a «Por firmar»: firma el Subdirector
   Académico como Secretario y luego el Director como Presidente de los H.H. Consejos Académico y de Gobierno.
6. **Cumplimiento:** la comisión sube las evidencias y la coordinación las acepta o regresa. Al aceptarse todas las del año
   va sola a la cartera la solicitud de **constancia** (`metas_cumplimiento`); con la validación de los Consejos, el Subdirector
   Académico la emite y va a firma con las mismas dos firmas.

La Subdirección Académica (y quienes ven todo) ve todas las comisiones en el catálogo.

**Código y plan de acción de las fichas (migración 124).** Cada ficha lleva un número grande con el prefijo del área (ICI, IME, ICO, IEL, ISES, IA; Posgrado POS; las demás áreas, las siglas de su puesto: DIF, EXT, EC, ING, INV, SAD) y su consecutivo en el catálogo (p. ej. «ICI-07»), y un código aleatorio de 4 caracteres
(`pdm_fichas`, sin 0/O ni 1/I/L) impreso en ella; el QR y las invitaciones llevan a `/metas/c/CODIGO` (no hay direcciones con
consecutivo). El **plan de acción** por trimestre (enfoque, acciones, qué va en el .zip, «Se coordina con la ficha ICI-07 · XK6C…»; las menciones «ficha PDxx-xx» del texto se convierten igual y
resultado esperado) vive en `app/Modules/Metas/datos/planes_2027.json`, por clave de tarea (`Comisiones::clave`), y solo se
imprime en el PDF; el sitio y la página del QR muestran lo básico. Las acciones de tareas parecidas se reparten para que dos
comisiones no hagan lo mismo. Cada ficha ocupa hasta dos páginas y el QR va al final de la última.

### Reuniones y evidencias de la comisión

- El Responsable ve «Convocar a reunión» en la tarea y en cada entrega: abre `/reuniones/nueva?comision=ID` prellenado con los
  integrantes, el asunto «Comisión ICI-07 · XK6C: n.º trimestre» y la descripción de la ficha (`Comisiones::datosReunion`; a quien no
  es el Responsable no se le prellena nada).
- Todos los integrantes de una comisión aprobada suben evidencias. Al subir, la descripción de lo que contienen los archivos es
  obligatoria (`nota_envio`, mínimo 10 caracteres) y se muestra en la entrega a la comisión y a quien revisa.
- Planes de acción de las 193 fichas de 2027 en `app/Modules/Metas/datos/planes_2027.json` (solo para el PDF). Fichas de
  acreditación: ICI CACEI (prórroga a junio de 2027); IME CACEI y ICO CONAIC vencen en diciembre de 2027 (visita y dictamen antes);
  IEL y ISES CIEES vigentes a 2029 (en 2027 solo seguimiento de recomendaciones); IA, carpeta de evaluabilidad sin organismo definido.

### Profesores sin puesto de área

- El menú «Gestión» (antes «Gestión de mi área») muestra «Metas del Plan de Desarrollo» a toda cuenta con rol de profesor
  (`Puestos::disponible`). Quien no tiene puesto ni administración (`Puestos::soloComisiones`) ve en `/metas` solo la vista
  `profesor`: «Mis comisiones» (`Comisiones::delProfesor`: postulaciones, invitaciones e integraciones con su papel, estado,
  entregas y enlace al panel) y los catálogos con sus PDF. No ve tableros de áreas ni metas de otros.
- La vista agrupa por tipo de meta; hoy el único es el Plan de Desarrollo 2026-2030. Otro tipo se agrega como otra entrada de `$tipos`.

## Tablero

`/metas/tablero` y `/metas/tablero/{codigo}` (`Services/Tablero.php`, `views/tablero*.php`). Lo ven Planeación, la Subdirección
Académica, la Dirección y la administración (`Puestos::veTablero`); a los demás no les aparece. Va de los ejes y proyectos (o las
áreas) a la meta, y de la meta a sus entregas y evidencias.

- **Avance = logrado ÷ programado a la fecha.** Lo programado son las entregas cuya fecha límite ya pasó; lo logrado, solo evidencias
  aceptadas. Una aceptada sin cantidad cuenta como lo programado.
- **Semáforo:** verde 90 % o más, amarillo de 70 a 89 %, rojo menos de 70 %. Gris: todavía no vence nada.
- **Metas de cantidad:** se suman. **De porcentaje o nivel:** vale el último dato aceptado, promediado entre las áreas. **De reducir**
  (PD02-20): la razón se invierte.
- Las asignaciones de apoyo se muestran, pero no suman.
- Proyecto, eje y área: promedio de sus metas ya iniciadas, cada una con tope de 100 %, para que una muy adelantada no tape a otra.

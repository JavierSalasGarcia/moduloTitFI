# Servidor MCP de TRAZAFI

MCP (Model Context Protocol) es el protocolo con el que un asistente de IA (Claude, por ejemplo) usa herramientas externas.
Este servidor permite operar TRAZAFI en lenguaje natural: consultar cualquier página y ejecutar cualquier acción que la persona
dueña de la llave pueda hacer en el navegador. Código: `app/Modules/Mcp/` (`Servidor`, `Llaves`, `Texto`), atendido en
`App::run` antes del router.

## Cómo funciona

- Dirección: `POST https://fingenieria.mx/mcp` con `Authorization: Bearer mcp_…` (MCP sobre HTTP, respuestas JSON, sin lotes).
  Para clientes que no envían cabeceras (conectores personalizados de Claude en web y celular) la llave puede ir en la
  dirección: `https://fingenieria.mx/mcp/k/mcp_…`. Esa dirección es un secreto: no se comparte ni se pega en documentos.
- La llave actúa como su dueño. Cada lectura y cada acción se ejecuta con el mismo `Router` del sitio: roles, concesiones,
  reglas internas de cada módulo, CSRF y auditoría son los de siempre. El MCP no tiene consultas propias a la base ni
  permisos propios: lo que la persona no ve en el navegador tampoco lo ve aquí.
- Siete herramientas para todos (más las dos de correos a grupos y las dos del lienzo de oficios, ver abajo): `trazafi_personas` y `trazafi_receta` (ver «Personas y grupos» y «Recetas»), `trazafi_inicio` (cuenta, menú y pendientes), `trazafi_buscar` (encontrar una función),
  `trazafi_rutas` (todas las rutas de un módulo), `trazafi_abrir` (leer una página: texto, tablas, enlaces y formularios con
  sus campos) y `trazafi_enviar` (ejecutar una acción, es decir, enviar un formulario).
- Confirmación en dos pasos: la primera llamada a `trazafi_enviar` no ejecuta nada y devuelve un código de seis caracteres
  ligado a esa ruta y a esos campos (10 minutos, un solo uso). El asistente muestra la acción a la persona y solo con su
  aprobación repite la llamada con el código.
- Vistas previas: un POST marcado `previa` en el manifiesto (tercer elemento de la ruta) solo muestra lo que se haría y no guarda nada
  en la base. `trazafi_enviar` lo ejecuta sin código (`mcp::previa` en auditoría); lo que se guarde después sí lo pide. **Nunca marcar
  `previa` una ruta que escriba, avise o envíe algo.**
- Fuera del MCP: las pantallas de acceso, contraseña, segundo factor y seguridad de la cuenta (módulos `auth` y
  `seguridad`), «entrar como otra persona», la subida de archivos y la descarga de archivos (se indica la dirección para
  abrirlos en el navegador).
- Excepción (1.18.0): con `archivo: true`, el PDF de un oficio y el de muestra de un lote llegan dentro de la respuesta como recurso
  (`Servidor::PDF_EN_ARCHIVO`, con los permisos de la misma ruta). Es para programas que los guardan o adjuntan, como Samy.
  Desde 1.21.0 vale también para los archivos de un caso de Seguimiento (`Servidor::TOKEN_EN_ARCHIVO`: PDF, JPG, PNG, DOCX, XLSX y
  PPTX), con la autorización del propio caso. Receta `caso`; `docs/CASOS_DEL_CUADERNO.md`.
- Auditoría: cada llamada queda como `mcp::inicio`, `mcp::buscar`, `mcp::rutas`, `mcp::abrir`, `mcp::enviar` (pendiente o
  confirmada) o `mcp::vedado`, además del registro normal de la ruta ejecutada.
- Límites: 20 intentos fallidos por dirección IP cada 15 minutos y 900 llamadas por llave cada 15 minutos.

## Personas y grupos (`trazafi_personas`, `Personas.php`)

Resuelve a quién se refiere la persona antes de una acción: «Javier Salas, de posgrado», «el coordinador de Ingeniería Mecánica»,
«los PTC (profesores de tiempo completo) de posgrado». Filtros: nombre, rol, programa, nivel, área, cargo, contratación y semestre
declarado; `que="areas"` y `que="programas"` devuelven ids de departamentos (con su titular) y de programas. Siempre devuelve
todas las coincidencias con su adscripción y le indica al asistente que pregunte cuando hay más de una.

Es la única herramienta que consulta la base sin pasar por una ruta, porque el sitio no tiene una búsqueda de personas con
estos filtros. Sus reglas: correo verificado; los alumnos llevan los mismos límites que los correos a grupos
(`GruposCorreo::alumnosVisibles`, 2026-12-28): la administración y el titular o asistente de la Subdirección Académica, todos; cada coordinación, los de su programa;
cada profesor, los aceptados en sus grupos; el resto del personal y el alumnado, ninguno; contratación y semestre, solo el personal; devuelve nombre, correo, rol, área, cargos vigentes y programas, nunca
expedientes ni trámites; en auditoría (`mcp::personas`) quedan los filtros usados, no el nombre buscado. De 25 a 100 resultados.

## Correos a grupos (`GruposCorreo.php`, `LienzoCorreo.php`, `lienzo/correo.html`, 2026-12-28)

«Manda un correo a todos los profesores de la Maestría en Inteligencia Artificial»: el asistente identifica el grupo, da la lista para Outlook y prepara un
borrador que la persona edita. **Traza FI no envía ni guarda el correo.**

- `trazafi_grupos`: profesores por programa, nivel o toda la Facultad (con filtro de contratación para el personal), propedéutico e inglés, Cuerpos Académicos, NAB, CAP,
  comités curriculares, coordinadores, personal de un área, grupos de destinatarios guardados y alumnos. Entrega `Nombre <correo>; …` o solo nombres, y el saludo.
- Un grupo se da por identificado solo si el nombre coincide completo con uno; si no, devuelve los parecidos y el asistente pregunta. Un grupo vacío se dice, no se inventa.
- **Profesores:** se juntan las cuentas y el directorio del último periodo (fichas sin cuenta), una fila por persona y un solo correo, de preferencia `@uaemex.mx`.
  Dos cuentas de personal con el mismo nombre completo se unen solo si a lo más una es `@uaemex.mx`; al alumnado nunca se le une por nombre.
- **Quién obtiene qué** (decisión del responsable, 2026-12-28): grupos de profesores y personal, toda cuenta que no sea solo de alumno. Alumnos: la administración y el titular o
  asistente de la Subdirección Académica, cualquiera; cada coordinación, los de su programa; cada profesor, los aceptados en sus grupos. Al alumnado no le aparecen las herramientas.
  De un grupo guardado se omiten los alumnos si la cuenta no puede obtener a todo el alumnado.
- `trazafi_correo_lienzo`: destinatarios (fichas con «×» y buscador), Para o CCO (CCO si son más de diez), asunto, saludo y mensaje, con botones para copiar cada parte. Lo editado
  se comparte con el asistente. Donde no hay lienzos, llega como texto. Samy puede dejarlo en Borradores de Outlook con `cco`.
- En vacaciones avisa que al profesorado no se le escribe desde Outlook.
- Consulta la base sin pasar por una ruta, como `trazafi_personas`. En auditoría (`mcp::grupos`, `mcp::correo`) quedan la clave del grupo y cuántas personas, nunca nombres ni el mensaje.

## Recetas (`trazafi_receta`, `Recetas.php`)

Los formularios que en el navegador se arman con JavaScript (selector de personas, tarjetas de reuniones) no muestran sus campos
al leer la página. Cada receta da la ruta, los campos que espera el controlador y sus reglas: `reunion` (`POST /reuniones`),
`mensaje` (`POST /tickets`), `aviso` (`POST /comunicados`), `metas` (consultar el tablero y revisar evidencias), `comision`
(comisiones del Plan de Desarrollo), `acreditacion` (tablero, postulaciones, comisión anual con oficio y constancia, cédulas y consolidado), `oficio` (redactar, mandar a firma y, desde 1.24.0, completar el correo de quien no lo ha recibido), `oficio_lote` (un oficio por profesor de una lista y, desde 1.19.0, quién ya pulsó «Ya lo hice» y, desde 1.20.0, a cuáles cursos asistirá cada quien en los lotes que proponen cursos; `docs/OFICIOS.md`, «Oficios por lote»), `justificante` (aprobar, negar o emitir justificantes de inasistencia), `grupo` (grupos de un profesor: agregarlos desde los planes de estudio o borrarlos, solicitudes de alumnos, alumnos en riesgo y relación de asistencia a firma), `acuerdo` (acuerdo de evaluación), `asistencia` (pasar lista en bloque), `clases` (Mis clases: planeación, parciales, tema visto, alerta temprana y pase de lista por grupo; ver `docs/MIS_CLASES.md`), `firma` (consultar y rechazar; firmar
se hace en el navegador) y `pagos` (pagos de exámenes extraordinarios: consultar por periodo o intervalo de fechas, añadir periodos y cambiar los costos y firmantes de cada uno; ver `docs/PAGOS_EXAMENES.md`) `examenes` (periodo de solicitudes y examen en línea de licenciatura y posgrado; ver `docs/EXAMENES_PERIODO_Y_MODALIDAD.md`), `reinscripcion` (desde 1.25.0: altas y bajas del alumno, asignaturas sugeridas desde 1.26.0 y traslapes permitidos por carrera; ver `docs/REINSCRIPCIONES.md`) y `video_tutorial` (fijar el enlace de YouTube de un tutorial de la ayuda; ver `docs/AYUDA_VIDEOS.md`). **Regla: cada función nueva o cambiada del sitio se revisa también aquí.** Al cambiar los campos de uno de esos controladores hay que
actualizar su receta; `tools/prueba_e2e.py` falla si un campo de la receta ya no aparece en el controlador o si su ruta no existe. Para agregar una
tarea compuesta nueva: una entrada en `Recetas::todas()` (el esquema toma las claves de ahí), su mención en la descripción de `trazafi_receta`, un ejemplo en el manual y subir `version` en `Servidor`.

Los avisos oficiales se segmentan también por semestre (`semestre_min`, `semestre_max`, guardados en el ajuste `comunicado_semestres_<id>`): no los ve el alumno que declaró otro semestre; quien no lo ha declarado sí.

## Lienzo de oficios (`LienzoOficio.php`, `lienzo/`, 2026-12-27)

Pantalla dentro del chat (extensión MCP Apps, `io.modelcontextprotocol/ui`) donde el oficio se ve y se edita **antes** de existir en Traza FI.

- **Quién lo tiene:** quien redacta oficios de la Subdirección Académica (`Areas::puedeRedactarEn('subdireccion')`): titular, asistente y concesión
  `consejos.gestor`. A las demás llaves no les aparecen ni las herramientas ni el recurso. Cada quien entra con su propia llave.
- `trazafi_oficio_lienzo` abre el lienzo con lo que redactó el asistente o, con `oficio_id`, con un borrador de oficio libre ya guardado. Los oficios en
  firma, los de lote y los justificantes no se abren ahí. `trazafi_oficio_vista` la usa el lienzo para las páginas del PDF (Ghostscript, PNG).
- **Se abre siempre, sin pedirlo** (2026-12-27): lo dicen las instrucciones, la herramienta y la receta. Además, si el programa declaró al conectarse que muestra
  lienzos y el asistente intenta crear un oficio con `trazafi_enviar`, no se guarda y se le manda abrir el lienzo. `origen` = `lienzo` (lo manda la página) o
  `sin_lienzo` (solo si la persona no lo quiere). En los programas que no muestran lienzos no cambia nada.
- Ambas pasan por el `Router` a `POST /oficios/subdireccion/previa`, marcada `previa`: no guarda nada.
- **Guardar** es el `trazafi_enviar` de siempre, con su código: el lienzo pide el código, muestra qué se hará y lo confirma cuando la persona pulsa
  «Sí, guardar». Queda como borrador, sin número y sin avisar a nadie; ahí lo ve toda el área. Desde el lienzo no se envía a firma.
- Al guardar cambios manda `version` (`actualizado_en`): si otra persona lo cambió mientras tanto, no se guarda y lo dice.
- Lo editado se comparte con el asistente (`ui/update-model-context`). Si el asistente trae otra versión, la persona puede volver a la suya.
- La página no pide nada a la red (la CSP del programa lo impide): membrete incrustado y datos por `tools/call`. El texto pegado se limpia en el lienzo y
  otra vez en el servidor.
- **Dónde se ve:** en programas con MCP Apps (aplicación de Antigravity, en el panel lateral; Claude). Donde no, llega el mismo oficio como texto.

## Asistencia en bloque y reporte de Teams (receta `asistencia`)

El MCP no recibe archivos. El asistente (Antigravity) lee el reporte de Teams en la computadora de la persona y envía los participantes
(nombre, correo, tiempo con unidades, rol) y el tiempo promedio; la regla del 50 % la aplica el servidor (`Grupos/Services/AsistenciaLote`).
Vista previa: `POST acuerdos-evaluacion/{id}/asistencia/previa`; guardado: `…/asistencia/guardar`, con la `clave` y el `resumen` que
devolvió la vista previa, así que se guarda exactamente la lista mostrada. Los nombres se buscan solo entre los alumnos aceptados del grupo;
si uno coincide con dos, la vista previa los muestra con su correo y no permite guardar. Reglas en `docs/ACUERDOS_DE_EVALUACION.md`.

## Llaves

- Formato `mcp_` + 48 hexadecimales; en la base solo su SHA-256 (`oficios_api_tokens`, nombre `MCP`). Se muestra una vez.
- **Herramientas → Llave MCP** (`/seguridad/mi-llave-mcp`, `MiLlaveController`): la persona la **solicita** diciendo para qué la usará; la
  administración o la Subdirección Académica la **aprueba o niega** en Llaves MCP (les llega notificación y pendiente); al aprobarse, la
  persona **genera su propia llave** de 90 días, que ve una sola vez. «Generar otra» revoca la anterior en la misma operación y no pide otra
  aprobación. Ve cuándo vence y su último uso, y puede revocarla. Generar exige haber iniciado sesión hace poco (`Auth::recienAutenticado`).
- Quién puede solicitarla: el ajuste `mcp_roles_solicitud` (roles separados por coma); sin él, todas las cuentas, también el alumnado.
  Nunca las de egresado externo, las de correo sin verificar ni «como otra persona»: a ellas no les aparece la opción.
- Solicitudes en `mcp_solicitudes` (migración 131, `Solicitudes.php`): manda la última de cada persona. Si la administración revoca una llave,
  la solicitud pasa a «retirada» y la persona debe pedirla de nuevo.
- También valen, sin solicitud, `mcp.cuentas` en `app/config.php` y el ajuste `mcp_cuentas` (correos separados por coma).
  Una llave equivale a una sesión sin segundo factor.
- **Administración → Llaves MCP** (`/seguridad/llaves-mcp`, `LlavesController`, rol admin y nunca «como otra persona»):
  genera llaves de 90 días, las lista y las revoca; quien ocupa la Subdirección Académica entra solo a responder solicitudes. La llave sale una sola vez, en la respuesta del formulario (`no-store`), con la
  configuración de Antigravity lista para copiar; exige haber iniciado sesión hace poco. Está en el módulo `seguridad`, vedado al MCP.
- Por consola, crear (90 días por omisión, máximo 365), guardándola sin mostrarla en pantalla:
  `python tools/subir/subir.py php -e "return App\Modules\Mcp\Llaves::crear(<usuario_id>, 90);"`
  y copiar el valor de `llave` a `tools/mcp/llave.local.txt` (no versionado).
- Listar: `…php -e "return App\Modules\Mcp\Llaves::listar();"`. Revocar: `…php -e "App\Modules\Mcp\Llaves::revocar(<id>); return 'ok';"`.

## Conectar un asistente

- Claude en web o celular: conector personalizado con la dirección `https://fingenieria.mx/mcp/k/<llave>`.
- Claude Desktop o Claude Code en la computadora: puente local `tools/mcp/trazafi_mcp.py` (Python 3.9+, sin dependencias),
  que lee la llave de `tools/mcp/llave.local.txt` o de `TRAZAFI_MCP_LLAVE`:
  `{"mcpServers": {"trazafi": {"command": "python", "args": ["D:\\Proyectos\\plataformaFI\\tools\\mcp\\trazafi_mcp.py"]}}}`

## Reglas para quien modifique el sitio

- Un módulo nuevo queda disponible en el MCP sin hacer nada: basta su manifiesto. Para que `trazafi_buscar` lo encuentre,
  describir sus secciones en la clave `consulta`.
- Los formularios deben seguir siendo formularios HTML normales (campos con `name`): así el MCP puede leerlos y enviarlos.
- La regla de `docs/ASISTENTE_JEV_GEMINI.md` (ningún modelo recibe registros) sigue vigente para el asistente de la página de
  inicio. El MCP es la excepción deliberada: el modelo lo usa una persona autorizada, con su propia llave y sus propios permisos.
- No agregar más herramientas que consulten la base directamente ni que salten el `Router`; `trazafi_personas` y los correos a grupos son las excepciones documentadas arriba.

## Prueba de punta a punta

`python tools/prueba_e2e.py` (opciones: `--sin-llave`, `--informe archivo.md`, `--limite N`). Sin sesión comprueba cabeceras de
seguridad, archivos internos no servidos, rutas que piden sesión, rechazo sin CSRF, módulos retirados y rechazo de llaves.
Con la llave recorre por MCP todas las opciones del menú y todas las páginas sin parámetros de los módulos de la cuenta, y
verifica los vedados y la confirmación en dos pasos. La única escritura es un comentario vacío a un ticket inexistente.

## Lo que una llave nunca hace (auditoría de 2026-12-23)

- **Firmar.** Toda ruta `…/firmar` y todo campo con una firma dibujada (`trazo…`) o una imagen incrustada se rechaza: la persona firma en el navegador.
  Tampoco ve ni cambia el garabato guardado ni pide enlaces para dibujarlo (`mi-garabato`, `trazo`, `trazo-enlace`, `trazo-estado`).
- **Abrir lo vedado con otra escritura.** La dirección se decodifica antes de revisarla y se vuelve a codificar al despachar; con `%` sobrante se rechaza.
- **Dar compañeros al alumnado.** `App\Core\BuscadorPersonas::soloAlumno()` y `::sinCompaneros()` son la regla de todo el sitio: el alumnado no recibe
  nombres ni correos de otros alumnos en listas, buscadores ni fichas de áreas (tickets, reuniones, grupos de destinatarios, grupos de firma,
  carpetas de Teams y directorio). A un compañero se le invita a una reunión con su correo completo. Toda lista nueva de personas usa esa regla.
- **Enumerar papeles internos.** El alumnado no filtra ni ve los roles de administración, operativo o biblioteca; encuentra a
  profesorado y titulares, 25 por consulta. `trazafi_receta` solo ofrece las recetas de secciones a las que la cuenta entra.

- **Obedecer textos ajenos.** Todo contenido del sitio va entre marcas con un número al azar que lo declaran dato y no instrucción. Los permisos no dependen
  de eso (los aplica el servidor), pero el asistente de alguien con más permisos podría leer un texto malicioso: el código de confirmación pasa por el
  asistente, así que la última barrera es que la persona lea y apruebe cada acción en su programa, sin aprobación automática.

## Prueba de permisos

`python tools/prueba_mcp_permisos.py --bases … --bd … --admin … --cuenta … --clave …` contra una **copia** local del sitio y de la base (se niega con
otra cosa). Con la cuenta de administración reúne direcciones reales de todos los módulos y, con la llave de `--cuenta`: `reglas` (lo de arriba,
llave revocada y vencida), `lectura` (cada dirección se abre con la llave y con la sesión web; la llave no puede abrir de más ni entregar datos de
otros alumnos) y `acciones` (envía confirmado cada formulario; ninguna fila ajena puede cambiar). Correrla con una cuenta de alumno y otra de
profesor después de tocar el MCP, los permisos o una lista de personas.

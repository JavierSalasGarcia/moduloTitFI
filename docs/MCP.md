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
- Siete herramientas: `trazafi_personas` y `trazafi_receta` (ver «Personas y grupos» y «Recetas»), `trazafi_inicio` (cuenta, menú y pendientes), `trazafi_buscar` (encontrar una función),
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
- Auditoría: cada llamada queda como `mcp::inicio`, `mcp::buscar`, `mcp::rutas`, `mcp::abrir`, `mcp::enviar` (pendiente o
  confirmada) o `mcp::vedado`, además del registro normal de la ruta ejecutada.
- Límites: 20 intentos fallidos por dirección IP cada 15 minutos y 900 llamadas por llave cada 15 minutos.

## Personas y grupos (`trazafi_personas`, `Personas.php`)

Resuelve a quién se refiere la persona antes de una acción: «Javier Salas, de posgrado», «el coordinador de Ingeniería Mecánica»,
«los PTC (profesores de tiempo completo) de posgrado». Filtros: nombre, rol, programa, nivel, área, cargo, contratación y semestre
declarado; `que="areas"` y `que="programas"` devuelven ids de departamentos (con su titular) y de programas. Siempre devuelve
todas las coincidencias con su adscripción y le indica al asistente que pregunte cuando hay más de una.

Es la única herramienta que consulta la base sin pasar por una ruta, porque el sitio no tiene una búsqueda de personas con
estos filtros. Sus reglas: correo verificado; al alumnado solo lo encuentra el personal (admin, titular, operativo,
coordinador); contratación y semestre, solo el personal; devuelve nombre, correo, rol, área, cargos vigentes y programas, nunca
expedientes ni trámites; en auditoría (`mcp::personas`) quedan los filtros usados, no el nombre buscado. De 25 a 100 resultados.

## Recetas (`trazafi_receta`, `Recetas.php`)

Los formularios que en el navegador se arman con JavaScript (selector de personas, tarjetas de reuniones) no muestran sus campos
al leer la página. Cada receta da la ruta, los campos que espera el controlador y sus reglas: `reunion` (`POST /reuniones`),
`mensaje` (`POST /tickets`), `aviso` (`POST /comunicados`), `metas` (consultar el tablero y revisar evidencias), `comision`
(comisiones del Plan de Desarrollo), `acreditacion`, `oficio` (redactar y mandar a firma), `justificante` (aprobar, negar o emitir justificantes de inasistencia), `grupo` (grupos de un profesor y solicitudes de alumnos), `acuerdo` (acuerdo de evaluación), `asistencia` (pasar lista en bloque) y `firma` (consultar y rechazar; firmar
se hace en el navegador). **Regla: cada función nueva o cambiada del sitio se revisa también aquí.** Al cambiar los campos de uno de esos controladores hay que
actualizar su receta; `tools/prueba_e2e.py` falla si un campo de la receta ya no aparece en el controlador o si su ruta no existe. Para agregar una
tarea compuesta nueva: una entrada en `Recetas::todas()` (el esquema toma las claves de ahí), su mención en la descripción de `trazafi_receta`, un ejemplo en el manual y subir `version` en `Servidor`.

Los avisos oficiales se segmentan también por semestre (`semestre_min`, `semestre_max`, guardados en el ajuste `comunicado_semestres_<id>`): no los ve el alumno que declaró otro semestre; quien no lo ha declarado sí.

## Asistencia en bloque y reporte de Teams (receta `asistencia`)

El MCP no recibe archivos. El asistente (Antigravity) lee el reporte de Teams en la computadora de la persona y envía los participantes
(nombre, correo, tiempo con unidades, rol) y el tiempo promedio; la regla del 50 % la aplica el servidor (`Grupos/Services/AsistenciaLote`).
Vista previa: `POST acuerdos-evaluacion/{id}/asistencia/previa`; guardado: `…/asistencia/guardar`, con la `clave` y el `resumen` que
devolvió la vista previa, así que se guarda exactamente la lista mostrada. Los nombres se buscan solo entre los alumnos aceptados del grupo;
si uno coincide con dos, la vista previa los muestra con su correo y no permite guardar. Reglas en `docs/ACUERDOS_DE_EVALUACION.md`.

## Llaves

- Formato `mcp_` + 48 hexadecimales; en la base solo su SHA-256 (`oficios_api_tokens`, nombre `MCP`). Se muestra una vez.
- Solo para cuentas autorizadas: `mcp.cuentas` en `app/config.php` o el ajuste `mcp_cuentas` (correos separados por coma).
  Una llave equivale a una sesión sin segundo factor: se autoriza a pocas personas y con vigencia corta.
- **Administración → Llaves MCP** (`/seguridad/llaves-mcp`, `LlavesController`, solo rol admin y nunca «como otra persona»):
  genera llaves de 90 días, las lista y las revoca. La llave sale una sola vez, en la respuesta del formulario (`no-store`), con la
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
- No agregar más herramientas que consulten la base directamente ni que salten el `Router`; `trazafi_personas` es la excepción documentada arriba.

## Prueba de punta a punta

`python tools/prueba_e2e.py` (opciones: `--sin-llave`, `--informe archivo.md`, `--limite N`). Sin sesión comprueba cabeceras de
seguridad, archivos internos no servidos, rutas que piden sesión, rechazo sin CSRF, módulos retirados y rechazo de llaves.
Con la llave recorre por MCP todas las opciones del menú y todas las páginas sin parámetros de los módulos de la cuenta, y
verifica los vedados y la confirmación en dos pasos. La única escritura es un comentario vacío a un ticket inexistente.

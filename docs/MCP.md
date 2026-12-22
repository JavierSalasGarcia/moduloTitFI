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
- Cinco herramientas: `trazafi_inicio` (cuenta, menú y pendientes), `trazafi_buscar` (encontrar una función),
  `trazafi_rutas` (todas las rutas de un módulo), `trazafi_abrir` (leer una página: texto, tablas, enlaces y formularios con
  sus campos) y `trazafi_enviar` (ejecutar una acción, es decir, enviar un formulario).
- Confirmación en dos pasos: la primera llamada a `trazafi_enviar` no ejecuta nada y devuelve un código de seis caracteres
  ligado a esa ruta y a esos campos (10 minutos, un solo uso). El asistente muestra la acción a la persona y solo con su
  aprobación repite la llamada con el código.
- Fuera del MCP: las pantallas de acceso, contraseña, segundo factor y seguridad de la cuenta (módulos `auth` y
  `seguridad`), «entrar como otra persona», la subida de archivos y la descarga de archivos (se indica la dirección para
  abrirlos en el navegador).
- Auditoría: cada llamada queda como `mcp::inicio`, `mcp::buscar`, `mcp::rutas`, `mcp::abrir`, `mcp::enviar` (pendiente o
  confirmada) o `mcp::vedado`, además del registro normal de la ruta ejecutada.
- Límites: 20 intentos fallidos por dirección IP cada 15 minutos y 900 llamadas por llave cada 15 minutos.

## Llaves

- Formato `mcp_` + 48 hexadecimales; en la base solo su SHA-256 (`oficios_api_tokens`, nombre `MCP`). Se muestra una vez.
- Solo para cuentas autorizadas: `mcp.cuentas` en `app/config.php` o el ajuste `mcp_cuentas` (correos separados por coma).
  Una llave equivale a una sesión sin segundo factor: se autoriza a pocas personas y con vigencia corta.
- Crear (90 días por omisión, máximo 365), guardándola sin mostrarla en pantalla:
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
- No agregar herramientas que consulten la base directamente ni que salten el `Router`.

## Prueba de punta a punta

`python tools/prueba_e2e.py` (opciones: `--sin-llave`, `--informe archivo.md`, `--limite N`). Sin sesión comprueba cabeceras de
seguridad, archivos internos no servidos, rutas que piden sesión, rechazo sin CSRF, módulos retirados y rechazo de llaves.
Con la llave recorre por MCP todas las opciones del menú y todas las páginas sin parámetros de los módulos de la cuenta, y
verifica los vedados y la confirmación en dos pasos. La única escritura es un comentario vacío a un ticket inexistente.

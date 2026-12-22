---
titulo: Usar Traza FI con un asistente de IA (MCP)
resumen: Conectar Antigravity a Traza FI con tu llave y pedirle consultas y acciones en lenguaje natural.
requiere: mcp
orden: 90
pdf: mcp
---
# Usar Traza FI con un asistente de IA (MCP)

MCP (Model Context Protocol, protocolo con el que un asistente de inteligencia artificial usa herramientas externas) permite pedirle a un asistente, con tus palabras, lo que harías con clics: «¿qué tengo por firmar?», «muéstrame los avisos de esta semana», «redacta un oficio para los profesores de tiempo completo».

El asistente actúa **como tú**. Usa tu misma cuenta, ve exactamente lo que tú ves en el navegador y no puede hacer nada que tú no puedas. Toda acción que cambia algo (guardar, enviar, firmar, publicar, eliminar) te pide confirmación antes de ejecutarse.

Este manual usa **Antigravity**, el entorno de Google, porque es gratuito con una cuenta de Google (con límites de uso). Sirve cualquier otro asistente compatible con MCP.

## 1. Qué necesitas

- Una cuenta de Traza FI **autorizada para MCP**. Hoy solo algunas cuentas lo están; la autorización la da la administración de la plataforma (sección 8).
- Tu **llave MCP**: un texto que empieza con `mcp_` y que te entrega la administración una sola vez. Equivale a tu sesión sin segundo factor: guárdala como una contraseña.
- Antigravity instalado en tu computadora.

> La llave no se pega en chats, documentos ni correos. Si crees que alguien la vio, pide que la revoquen y que te den otra.

## 2. Instalar Antigravity

1. Entra a [antigravity.google](https://antigravity.google) y descarga el instalador para tu sistema (Windows, macOS o Linux).
2. Instálalo y ábrelo. Inicia sesión con tu cuenta de Google.
3. Abre cualquier carpeta de trabajo; puede ser una carpeta vacía llamada, por ejemplo, `TrazaFI`. Antigravity trabaja sobre una carpeta, aunque para usar Traza FI no necesitas archivos.

![Pantalla inicial de Antigravity con el panel del agente a la derecha](captura:mcp/antigravity-inicio)

## 3. Conectar Traza FI

1. En el panel del agente presiona **…** (arriba a la derecha) y elige **MCP Servers**. En la aplicación Antigravity 2.0 está en **Settings → Customizations → Installed MCP Servers**.
2. Elige **Manage MCP Servers** y después **View raw config**. Se abre el archivo `mcp_config.json`.
3. Deja el archivo así, poniendo tu llave en lugar de `mcp_TU_LLAVE`. Si ya tenía otros servidores, agrega solo el bloque `"trazafi"` dentro de `"mcpServers"`.

```
{
  "mcpServers": {
    "trazafi": {
      "serverUrl": "https://fingenieria.mx/mcp",
      "headers": {
        "Authorization": "Bearer mcp_TU_LLAVE"
      }
    }
  }
}
```

4. Guarda el archivo y presiona **Refresh** en la lista de servidores. Debe aparecer **trazafi** con cinco herramientas.

![Archivo mcp_config.json con el servidor trazafi](captura:mcp/antigravity-config)

![Lista de servidores MCP con trazafi activo y sus cinco herramientas](captura:mcp/antigravity-servidores)

### Alternativa: el puente local

Si tu red no permite la conexión directa, o prefieres no escribir la llave en ese archivo, usa el puente que viene con el proyecto. Requiere Python 3.9 o posterior y lee la llave del archivo `tools/mcp/llave.local.txt`:

```
{
  "mcpServers": {
    "trazafi": {
      "command": "python",
      "args": ["D:\\Proyectos\\plataformaFI\\tools\\mcp\\trazafi_mcp.py"]
    }
  }
}
```

## 4. Las cinco herramientas

No necesitas nombrarlas: el asistente elige cuál usar. Sirve conocerlas para entender lo que te muestra.

| Herramienta | Qué hace | ¿Cambia algo? |
|---|---|---|
| `trazafi_inicio` | Dice quién eres, tu menú y tus pendientes. | No |
| `trazafi_buscar` | Encuentra una función por palabras. | No |
| `trazafi_rutas` | Lista todas las páginas y acciones de un módulo. | No |
| `trazafi_abrir` | Lee una página: datos, tablas, enlaces y formularios. | No |
| `trazafi_enviar` | Envía un formulario: crear, guardar, firmar, publicar, eliminar. | Sí, con confirmación |

## 5. Tu primera conversación

Escribe en el panel del agente:

```
Usa Traza FI y dime quién soy, qué tengo pendiente y qué puedo hacer.
```

Antigravity te pedirá permiso para usar la herramienta la primera vez; acéptalo. La respuesta resume tu cuenta, tus roles, tu menú y tus pendientes.

![Respuesta del agente con el menú y los pendientes de la cuenta](captura:mcp/antigravity-primera-consulta)

## 6. Ejemplos por rol

Las frases son ejemplos; escribe como hablas.

### Para cualquier cuenta

- «¿Qué notificaciones tengo sin leer?»
- «¿Qué documentos esperan mi firma?»
- «Muéstrame los avisos y eventos de esta semana.»
- «¿Dónde pido una constancia?»
- «¿Qué reuniones tengo mañana?»

### Profesorado

- «¿Qué oficios me han dirigido este mes?»
- «¿Tengo protocolos por revisar en titulación?»
- «¿Está libre el Auditorio 120-A el jueves de 10 a 12?»
- «Muéstrame mi plan horario y dime cuántas horas llevo en docencia.»

### Coordinaciones

- «Lista las solicitudes de altas y bajas que siguen en revisión.»
- «¿Qué protocolos de mi carrera esperan que los turne a revisores?»
- «Prepara una solicitud a los Consejos con este texto y enséñamela antes de enviarla.»

### Personal y titulares

- «¿Qué solicitudes de apoyo tiene mi área por atender?»
- «Redacta un oficio para todos los profesores con este asunto y este texto; déjalo en borrador.»
- «¿Cuántos trámites de titulación están en validación?»
- «Publica este aviso solo para alumnos de Ingeniería en Computación.»

### Administración

- «Busca en el registro de acciones lo que se hizo por MCP hoy.»
- «¿Cuántas cuentas siguen sin verificar su correo?»
- «¿Qué módulos existen y cuántas rutas tiene cada uno?»

## 7. Acciones: siempre con tu confirmación

Cuando pides algo que cambia datos, pasa esto:

1. El asistente prepara la acción y Traza FI **no la ejecuta**: devuelve un resumen con la ruta, los campos y un código de seis caracteres.
2. El asistente te muestra ese resumen y te pregunta si procede.
3. Solo si respondes que sí, repite la acción con el código y entonces se ejecuta.

Ejemplo (los nombres de los campos son ilustrativos; el asistente usa los que muestra el formulario):

```
Tú:        Agrega a Mis enlaces el calendario escolar: https://www.uaemex.mx/calendario
Asistente: Voy a enviar esto a Traza FI:
           POST /enlaces
           titulo = Calendario escolar
           url = https://www.uaemex.mx/calendario
           ¿Lo confirmo?
Tú:        Sí.
Asistente: Listo. El enlace quedó en Mis enlaces.
```

El código vale 10 minutos, una sola vez y solo para esa acción con esos datos. Si cambias algo, se genera otro.

> Lee el resumen antes de aceptar, sobre todo en lo que no se puede deshacer: firmar, publicar un aviso, enviar un oficio a firma, eliminar.

## 8. Lo que no se puede hacer por MCP

- Cambiar tu contraseña, tu segundo factor o cualquier ajuste de seguridad de la cuenta.
- Entrar como otra persona.
- Subir archivos. Se suben en el navegador.
- Descargar archivos. El asistente te da la dirección para abrirlos en el navegador.
- Firmar con garabato: el trazo de la firma se dibuja en el navegador o en el teléfono.

## 9. Administración de llaves

Solo la administración de la plataforma, desde la computadora del proyecto.

| Tarea | Comando |
|---|---|
| Autorizar una cuenta | Agregar su correo a `mcp.cuentas` en `app/config.php`, o al ajuste `mcp_cuentas` (correos separados por coma). |
| Crear una llave de 90 días | `python tools/subir/subir.py php -e "return App\Modules\Mcp\Llaves::crear(ID, 90);"` |
| Ver las llaves | `python tools/subir/subir.py php -e "return App\Modules\Mcp\Llaves::listar();"` |
| Revocar una llave | `python tools/subir/subir.py php -e "App\Modules\Mcp\Llaves::revocar(ID); return 'ok';"` |

La llave se muestra una sola vez, al crearla; en la base solo queda su huella. Entrégala a su dueño por un medio seguro y con la vigencia más corta que sirva. Cada llamada queda en el registro de acciones con el prefijo `mcp::`.

## 10. Si algo falla

| Lo que ves | Causa y solución |
|---|---|
| El servidor no aparece o marca error al conectar | Revisa que `mcp_config.json` sea JSON válido (comillas y comas) y presiona Refresh. |
| «Llave ausente, vencida, revocada o de una cuenta no autorizada» (401) | La llave está mal copiada, venció o tu cuenta no está autorizada. Pide una nueva. |
| «Demasiados intentos» (429) | Hubo varios intentos con una llave incorrecta. Espera 15 minutos. |
| «Límite de uso de la llave alcanzado» (429) | El asistente hizo demasiadas llamadas seguidas. Espera unos minutos. |
| «Página no encontrada» | Esa función no existe o tu cuenta no tiene acceso a ella, igual que en el navegador. |
| «El código no corresponde a esta acción o ya venció» | Pasaron más de 10 minutos o cambiaron los datos. Pide la acción de nuevo. |
| El asistente dice que no puede abrir una pantalla de seguridad | Es intencional: se hace en el navegador. |

## 11. Buenas prácticas

- Pide primero que te **muestre** y después que **haga**.
- Para tareas largas, pide un borrador y revísalo en el navegador antes de enviarlo.
- No pegues en el chat datos personales de terceros que no sean necesarios.
- Recuerda que lo que el asistente lee de Traza FI viaja al proveedor del asistente; úsalo con la misma reserva que cualquier herramienta externa.

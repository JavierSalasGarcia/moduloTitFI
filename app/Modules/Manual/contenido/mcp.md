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

- Tu cuenta de Traza FI con el correo verificado.
- Tu **llave MCP**: un texto que empieza con `mcp_`. La solicitas y la generas tú en {{menu:seguridad/mi-llave-mcp}}:
  1. Escribe para qué la usarás y presiona **Solicitar llave MCP**.
  2. La administración o la Subdirección Académica responde; te llega una notificación.
  3. Si se aprobó, entra de nuevo y presiona **Generar mi llave**. Se muestra una sola vez y dura 90 días.
- Equivale a tu sesión sin segundo factor: guárdala como una contraseña.
- **No actives la aprobación automática** en tu asistente. Lo que lee en el sitio puede traer textos escritos por otras personas; revisa cada acción antes de aceptarla.
- Antigravity instalado en tu computadora.

> La llave no se pega en chats, documentos ni correos. Si crees que alguien la vio, revócala en esa misma página y genera otra. Al generar otra, la anterior deja de servir; no necesitas una nueva aprobación.

## 2. Instalar Antigravity

1. Entra a [antigravity.google](https://antigravity.google) y descarga el instalador para tu sistema (Windows, macOS o Linux).
2. Instálalo y ábrelo. Inicia sesión con tu cuenta de Google.
3. Arriba del cuadro de mensaje, abre la lista de proyectos y elige **No Project**, al final: para usar Traza FI no necesitas archivos. En Antigravity IDE abre una carpeta vacía llamada, por ejemplo, `TrazaFI`.

![Pantalla inicial de Antigravity, con el cuadro para escribirle al agente](captura:mcp/antigravity-inicio)

## 3. Conectar Traza FI

1. Abre el archivo `mcp_config.json` con el Bloc de notas u otro editor de texto. En la aplicación Antigravity está en tu carpeta de usuario, dentro de `.gemini`, en la carpeta `config`.
2. En Antigravity IDE se abre desde el panel del agente: presiona **…** (arriba a la derecha), **MCP Servers**, **Manage MCP Servers** y **View raw config**.
3. Deja el archivo así, poniendo tu llave en lugar de `mcp_TU_LLAVE` y, en lugar de `DIRECCION_DE_TRAZA_FI`, la dirección con la que abres Traza FI en tu navegador, sin `https://` y solo hasta antes de la primera diagonal. Si ya tenía otros servidores, agrega solo el bloque `"trazafi"` dentro de `"mcpServers"`.

```
{
  "mcpServers": {
    "trazafi": {
      "serverUrl": "https://DIRECCION_DE_TRAZA_FI/mcp",
      "headers": {
        "Authorization": "Bearer mcp_TU_LLAVE"
      }
    }
  }
}
```

4. Guarda el archivo. En la aplicación, abre **Settings → Customizations** y, en **Installed MCP Servers**, presiona **Refresh**. Debe aparecer **trazafi** con siete herramientas.

![Archivo mcp_config.json con el servidor trazafi](captura:mcp/antigravity-config)

![Lista de servidores MCP con trazafi activo y sus siete herramientas](captura:mcp/antigravity-servidores)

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

## 4. Las siete herramientas

No necesitas nombrarlas: el asistente elige cuál usar. Sirve conocerlas para entender lo que te muestra.

| Herramienta | Qué hace | ¿Cambia algo? |
|---|---|---|
| `trazafi_inicio` | Dice quién eres, tu menú y tus pendientes. | No |
| `trazafi_buscar` | Encuentra una función por palabras. | No |
| `trazafi_rutas` | Lista todas las páginas y acciones de un módulo. | No |
| `trazafi_personas` | Encuentra personas por nombre y por datos complementarios; también áreas y programas. | No |
| `trazafi_receta` | Indica cómo armar una reunión, un mensaje, un aviso o un oficio, llevar tus grupos y su acuerdo de evaluación, pasar lista, resolver una solicitud de justificante, formar comisiones, revisar metas y acreditaciones, y atender lo que tienes por firmar. | No |
| `trazafi_abrir` | Lee una página: datos, tablas, enlaces y formularios. | No |
| `trazafi_enviar` | Envía un formulario: crear, guardar, firmar, publicar, eliminar. | Sí, con confirmación |

## 5. Tu primera conversación

Escribe en el panel del agente:

```
Usa Traza FI y dime quién soy, qué tengo pendiente y qué puedo hacer.
```

Antigravity te pedirá permiso para usar la herramienta. Elige **Yes, allow this time** y presiona **Submit**. La respuesta resume tu cuenta, tus roles, tu menú y tus pendientes.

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
- «Registra asistencia a todos los del grupo de Microprocesadores, excepto a Rodrigo.»
- «Pasa lista con este reporte de Teams.» (adjuntas el archivo en Antigravity)
- «¿Qué alumnos de Microprocesadores van abajo de 80 % de asistencia?»
- «Acepta a los alumnos que pidieron entrar a mi grupo de Métodos Numéricos.»
- «Arma el acuerdo de evaluación de Microprocesadores: parciales 50, proyecto 30 y tareas 20.»
- «¿Qué justificantes aprobados hay en mis grupos esta semana?»

### Coordinaciones

- «Lista las solicitudes de altas y bajas que siguen en revisión.»
- «¿Qué protocolos de mi carrera esperan que los turne a revisores?»
- «Prepara una solicitud a los Consejos con este texto y enséñamela antes de enviarla.»
- «¿Qué solicitudes de justificante tengo por resolver?»
- «Emite un justificante para estos cinco alumnos que van al torneo universitario del 8 al 10 de marzo.»

### Personal y titulares

- «¿Qué solicitudes de apoyo tiene mi área por atender?»
- «Prepara un oficio para cada profesor de esta lista, con un texto según su situación; enséñame un ejemplo antes de crearlos.»
- «De los oficios de renovación de firma, ¿quién ya avisó que lo hizo y quién falta?»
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

## 8. Tareas con personas y grupos

Aquí es donde el asistente ahorra más trabajo: tareas que a mano exigen buscar a cada persona, abrir varias pantallas y capturar lo mismo muchas veces.

### Cómo identifica a una persona

Cuando nombras a alguien, el asistente busca en Traza FI y te muestra **todas** las coincidencias con su adscripción. Si hay más de una, te pregunta cuál; nunca elige por su cuenta. Puedes acotar desde el principio con un dato complementario:

| Dato | Ejemplos de cómo decirlo |
|---|---|
| Rol | «el profesor…», «la alumna…», «el coordinador…» |
| Nivel | «de posgrado», «de licenciatura» (por el programa en que estudia o imparte clases) |
| Programa | «de Ingeniería en Computación», «de la MIAA» |
| Área | «de Servicios Escolares», «de la Coordinación de Docencia de Ingeniería Mecánica» |
| Cargo | «el titular de…», «el coordinador de…», «la asistente de…» |
| Contratación | «PTC» (profesor de tiempo completo), «de asignatura», «técnico académico» |
| Semestre | «de sexto semestre» (solo quienes lo declararon en su perfil) |

Al alumnado solo lo puede buscar el personal (administración, titulares, personal operativo y coordinaciones). La contratación y el semestre también son solo para el personal.

### Ejemplo 1: una reunión con una persona que tiene homónimos

```
Tú:        Agenda una reunión con Juan Ejemplo en algún momento del próximo jueves, de 9 am a 2 pm,
           para revisar el plan de trabajo.
Asistente: Encontré 3 cuentas con ese nombre:
           1. Juan Ejemplo Pérez · Profesor · Titular de Coordinación de Docencia de Ingeniería Mecánica · PTC
           2. Juan Ejemplo Ruiz · Profesor · docente en ICO
           3. Juan Ejemplo Soto · Alumno · programa IEL
           ¿Con cuál?
Tú:        Con el PTC.
Asistente: Voy a crear este borrador de reunión:
           Asunto: Revisión del plan de trabajo
           Invitado: Juan Ejemplo Pérez
           Horarios posibles: jueves 24 de diciembre, 9-10, 10-11, 11-12, 12-13 y 13-14
           Presides tú. ¿Lo confirmo?
Tú:        Sí.
Asistente: Borrador creado. Todavía no se avisa a nadie. ¿Envío la convocatoria?
Tú:        Sí, envíala.
Asistente: Convocatoria enviada. El invitado marcará en qué horas puede y tú fijas la definitiva.
```

Si hubieras dicho desde el inicio «con Juan Ejemplo, el PTC» o «con Juan Ejemplo, de posgrado», el asistente habría encontrado una sola coincidencia y solo te pediría confirmarla. El intervalo se convierte en franjas de una hora: los invitados responden en cuáles pueden.

### Ejemplo 2: escribirle a quien ocupa un cargo

```
Tú:        Escribe un mensaje al coordinador de Ingeniería Mecánica: necesito la lista de grupos
           del próximo semestre antes del viernes.
Asistente: El titular de la Coordinación de Docencia de la Licenciatura en Ingeniería Mecánica es
           Juan Ejemplo Pérez. En Traza FI esto se envía como solicitud de apoyo, con folio y seguimiento:
           Para: Juan Ejemplo Pérez
           Asunto: Lista de grupos del próximo semestre
           Descripción: Necesito la lista de grupos del próximo semestre antes del viernes.
           Prioridad: media
           ¿La envío?
Tú:        Sí.
Asistente: Solicitud enviada. Su respuesta te llegará a Notificaciones.
```

Traza FI no tiene mensajes privados: escribirle a alguien es abrir una solicitud en «Pedir apoyo a un área», que se canaliza al área de esa persona. No hace falta saber quién ocupa el cargo hoy; el asistente lo consulta.

### Ejemplo 3: un aviso para un público, hasta por semestre

```
Tú:        Manda un aviso a todos los alumnos de sexto semestre de Ingeniería en Computación:
           el laboratorio de redes estará cerrado el lunes por mantenimiento.
Asistente: Preparé este aviso oficial como borrador:
           Título: Laboratorio de redes cerrado el lunes
           Para: solo alumnos · programa Ingeniería en Computación · 6.° semestre
           Lo verán los alumnos de ese programa que declararon 6.° semestre en su perfil y también
           quienes no han indicado su semestre. ¿Lo guardo como borrador para que lo revises?
Tú:        Sí.
Asistente: Borrador guardado. Al publicarlo se notificará a ese público. ¿Lo publico?
```

Un aviso oficial se dirige por tipo de persona (alumnos, profesores o ambos), por nivel, por programa y, para el alumnado, por semestre. El semestre es el que cada alumno declara en {{menu:perfil}}: quien declaró otro semestre no recibe el aviso; quien no lo ha declarado sí, porque no se puede saber si le corresponde. Solo pueden emitir avisos los titulares y el personal de un área y la administración.

### Ejemplo 4: pasar lista a todos, excepto a algunos

```
Tú:        Registra asistencia a todos los del grupo de Microprocesadores, excepto a Rodrigo.
Asistente: ¿De qué día y a qué hora fue la clase?
Tú:        Hoy a las 9.
Asistente: En el grupo hay dos alumnos llamados Rodrigo:
           1. Rodrigo Ejemplo Ávila · grupo01.ejemplo@alumno.uaemex.mx
           2. Rodrigo Ejemplo Bravo · grupo11.ejemplo@alumno.uaemex.mx
           ¿Quién faltó?
Tú:        Rodrigo Ávila.
Asistente: Microprocesadores CO-01, hoy a las 09:00. Presentes: 42. Sin asistencia: Rodrigo Ejemplo Ávila.
           Todavía no se guarda nada. ¿La guardo?
Tú:        Sí.
Asistente: Asistencia guardada.
```

También sirve al revés («hoy solo vinieron Ana, Beto y Carla») y para corregir una clase que ya registraste («ponle asistencia a Eva en la clase de ayer»). Los nombres se buscan solo entre los alumnos aceptados de ese grupo.

### Ejemplo 5: pasar lista con el reporte de Teams

1. En Teams abre la reunión, entra a «Asistencia» y descarga el reporte.
2. En Antigravity adjunta el archivo en el panel del agente. También puedes guardarlo en la carpeta que tienes abierta y escribir su nombre.
3. Pide lo que necesitas:

```
Tú:        Pasa lista con este reporte de Teams en mi grupo de Microprocesadores.
Asistente: El reporte es de la clase de hoy a las 09:00. El tiempo promedio conectado fue de 1 h 5 min,
           así que cuenta como presente quien estuvo al menos 32 minutos.
           Presentes: 38. Sin asistencia: 5 (2 estuvieron menos de ese tiempo y 3 no se conectaron).
           Una persona del reporte no está en tu grupo: Juan Ejemplo Soto.
           Todavía no se guarda nada. ¿La guardo?
Tú:        Sí.
Asistente: Asistencia guardada.
```

El archivo no se sube a Traza FI: el asistente lo lee en tu computadora y envía el nombre, el correo y el tiempo de cada participante. Traza FI aplica la regla de la mitad del tiempo promedio y reconoce a los alumnos por su correo. Compara los totales con tu reporte antes de aceptar. El mismo reporte no se registra dos veces.

> El contenido del reporte pasa por el proveedor del asistente. Si prefieres que no salga de la plataforma, súbelo directamente en la página del grupo (en {{menu:herramientas/asistencias}}, paso 3 de tu grupo), con «Importar el reporte de Teams».

### Ejemplo 6: justificantes de inasistencia

```
Tú:        ¿Qué solicitudes de justificante tengo por resolver?
Asistente: Tienes una: Ana Ejemplo Bravo, evento académico externo, del 8 al 10 de marzo. Vence mañana.
           Los documentos los revisas en el navegador; esta es la página.
Tú:        Ya los revisé. Apruébalo.
Asistente: Al aprobarlo se justifican sus faltas de esas fechas en todas sus materias, se avisa a sus
           profesores y el oficio queda en tu «Por firmar». ¿Lo apruebo?
Tú:        Sí.
Asistente: Aprobado. Falta tu firma, que se hace en el navegador.
```

Solo los resuelve quien firma los oficios de la coordinación o de la Subdirección Académica. Un alumno con justificante aprobado no se marca como presente: su falta ya cuenta como justificada en el porcentaje.

### Más tareas que a mano son engorrosas

Todas se resuelven igual: el asistente arma la lista, te la muestra y actúa solo cuando la apruebas.

- «Convoca a los profesores de tiempo completo que dan clase en posgrado a una reunión el viernes de 10 a 12.»
- «¿Qué profesores de tiempo completo imparten clase en la Maestría en Inteligencia Artificial Aplicada?»
- «Agenda tres reuniones con los titulares de las coordinaciones de docencia: lunes, miércoles y viernes de la próxima semana, de 12 a 14, una por tema: horarios, tutorías y titulación.»
- «Abre una solicitud a Servicios Escolares con copia al coordinador de Ingeniería Civil sobre las actas pendientes.»
- «¿Quién es el titular de cada coordinación de docencia? Dame nombre y correo.»
- «Lista a los alumnos de Ingeniería en Electrónica que declararon estar en octavo semestre.»
- «Invita a esa misma lista a una reunión informativa el martes de 13 a 14.»
- «Publica como borrador un aviso solo para profesores de posgrado sobre la entrega de planes de trabajo.»

Una búsqueda devuelve hasta 25 personas y, si se lo pides, hasta 100. Para grupos mayores conviene un aviso dirigido al público completo o un grupo de destinatarios guardado en Traza FI.

## 9. Lo que no se puede hacer por MCP

- Cambiar tu contraseña, tu segundo factor o cualquier ajuste de seguridad de la cuenta.
- Entrar como otra persona.
- Subir archivos. Se suben en el navegador. La excepción es el reporte de Teams, que el asistente lee por ti (sección 8, ejemplo 5).
- Escanear el QR de los alumnos: se hace con el celular, en {{menu:herramientas/asistencias}}.
- Pedir un justificante, porque lleva documentos: el alumno lo hace en el navegador.
- Descargar archivos. El asistente te da la dirección para abrirlos en el navegador.
- Publicar un evento con cartel, o adjuntar PDF a un aviso.
- Firmar con garabato: el trazo de la firma se dibuja en el navegador o en el teléfono.

## 10. Administración de llaves

En {{menu:seguridad/llaves-mcp}}, la administración de la plataforma y la Subdirección Académica responden las **Solicitudes**: leen el motivo y presionan **Aprobar** o **Negar**, con una nota opcional. La persona genera después su propia llave; nadie más la ve.

La administración, además, puede generar una llave para una cuenta autorizada y revocar cualquiera. Si revoca una, la persona tiene que solicitarla de nuevo.

1. Elige la cuenta autorizada y presiona **Generar llave de 90 días**.
2. Copia la llave o la configuración de Antigravity en ese momento: no se vuelve a mostrar.
3. En **Llaves emitidas** ves cuándo vence cada una y cuándo se usó por última vez; **Revocar** la cancela de inmediato.

También se puede desde la computadora del proyecto:

| Tarea | Comando |
|---|---|
| Autorizar una cuenta | Agregar su correo a `mcp.cuentas` en `app/config.php`, o al ajuste `mcp_cuentas` (correos separados por coma). |
| Crear una llave de 90 días | `python tools/subir/subir.py php -e "return App\Modules\Mcp\Llaves::crear(ID, 90);"` |
| Ver las llaves | `python tools/subir/subir.py php -e "return App\Modules\Mcp\Llaves::listar();"` |
| Revocar una llave | `python tools/subir/subir.py php -e "App\Modules\Mcp\Llaves::revocar(ID); return 'ok';"` |

La llave se muestra una sola vez, al crearla; en la base solo queda su huella. Entrégala a su dueño por un medio seguro y con la vigencia más corta que sirva. Cada llamada queda en el registro de acciones con el prefijo `mcp::`.

## 11. Si algo falla

| Lo que ves | Causa y solución |
|---|---|
| El servidor no aparece o marca error al conectar | Revisa que `mcp_config.json` sea JSON válido (comillas y comas) y presiona Refresh. |
| «Llave ausente, vencida, revocada o de una cuenta no autorizada» (401) | La llave está mal copiada, venció o tu cuenta no está autorizada. Genera otra, o solicítala de nuevo si la administración la revocó. |
| «Demasiados intentos» (429) | Hubo varios intentos con una llave incorrecta. Espera 15 minutos. |
| «Límite de uso de la llave alcanzado» (429) | El asistente hizo demasiadas llamadas seguidas. Espera unos minutos. |
| «Página no encontrada» | Esa función no existe o tu cuenta no tiene acceso a ella, igual que en el navegador. |
| «El código no corresponde a esta acción o ya venció» | Pasaron más de 10 minutos o cambiaron los datos. Pide la acción de nuevo. |
| El asistente dice que no puede abrir una pantalla de seguridad | Es intencional: se hace en el navegador. |

## 12. Buenas prácticas

- Pide primero que te **muestre** y después que **haga**.
- Para tareas largas, pide un borrador y revísalo en el navegador antes de enviarlo.
- No pegues en el chat datos personales de terceros que no sean necesarios.
- Recuerda que lo que el asistente lee de Traza FI viaja al proveedor del asistente; úsalo con la misma reserva que cualquier herramienta externa.

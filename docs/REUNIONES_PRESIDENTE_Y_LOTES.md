# Reuniones: presidente, lotes y disponibilidad

El módulo `Reuniones` (`/reuniones`) convoca reuniones por **sondeo de horario**: quien convoca propone franjas de una hora, las personas
marcan en cuáles pueden y **el presidente** elige la definitiva. No se agregó ninguna migración: el presidente es el campo ya existente
`reuniones.organizador_id` (y la fila de `reuniones_participantes` con `tipo = 'organizador'`).

## Presidente

- Por omisión **preside quien convoca**.
- Administradores, coordinadores y quienes tienen un posgrado asignado en `/reuniones/coordinadores` pueden designar presidente a otra persona.
  Se elige **entre las personas invitadas** (lista que se llena sola con los chips) y, en cada reunión del lote, se puede poner a alguien distinto.
  Cualquier otra persona que mande `presidente_id` es ignorada (`ReunionesController::puedeDesignarPresidente`).
- Solo el presidente confirma el horario definitivo, recuerda a quienes no responden y finaliza la reunión.
- Quien convoca sin presidir (el `creador_id`) **sigue viendo y puede enviar la convocatoria**, aunque no sea participante; no vota ni escribe en el chat.

## Convocar en lote (`/reuniones/nueva`)

1. **Personas**: grupos guardados, chips con `SelectorPersonas` (internas o correo externo), presidente y posgrado opcional (el posgrado ya no es obligatorio).
2. **Reuniones**: de 1 a 20 tarjetas (asunto, descripción, fechas, cuadrícula de horas 8–20). «Agregar otra reunión» copia fechas y horas de la
   anterior; hay «omitir fines de semana», «marcar de HH a HH en todos los días», clic en el día para marcarlo completo y hasta 31 días por reunión.
   Cada tarjeta puede tener otro presidente.
3. **Revisar**: resumen y «Crear reuniones». Una sola reunión abre su detalle; varias abren `/reuniones/lote?ids=…`.

`/reuniones/{id}`→«Crear reuniones similares» abre el formulario con asunto, descripción, personas y presidente de esa reunión
(`/reuniones/nueva?copiar=ID`; las fechas y horas se capturan de nuevo).

Todo se crea como **borrador** (`precargada` si quien crea es coordinador). `/reuniones/lote` (también «Enviar convocatorias pendientes» en `/reuniones`)
envía las convocatorias marcadas con `Services/ConvocatoriaService`: **cada persona recibe un solo correo** con todas sus reuniones y su enlace de
respuesta; el presidente recibe el aviso de que preside, con enlace a la plataforma.

## Convocar varias en tabla (`/reuniones/tabla`)

Solo para coordinaciones de docencia y de posgrado (`Services/TablaReuniones::puede`: administración, rol coordinador, posgrado
asignado en `/reuniones/coordinadores` o puesto vigente, no de asistente, en una Coordinación de Docencia, «Coordinadores de
Docencia» o la Coordinación de Estudios Avanzados). A quien no puede, ni el botón ni la ruta le aparecen.

- Periodo y horas comunes a todo el lote (misma cuadrícula: omitir fines de semana, «en todos los días», hasta 31 días y 120 horas).
- Tabla: cada fila es una reunión (hasta 20): asunto, presidente (siempre con cuenta) y columnas de convocados (se agregan y quitan).
  Cada celda busca por nombre o correo entre las cuentas activas; si la persona no tiene cuenta, un modal pide nombre y correo y
  queda como **externo**. Si el correo capturado ya es de una cuenta, se usa la cuenta.
- **Importar CSV**: una reunión por renglón (asunto, correo del presidente, correos de convocados); coma o punto y coma, UTF-8 o
  Latin-1, encabezado opcional; hasta 512 KB. Se lee en el navegador y **no se sube ni se guarda**. Los correos sin cuenta quedan en
  amarillo hasta que se corrigen o se captura el nombre del externo; con celdas amarillas no se puede crear. «Descargar plantilla
  CSV» se genera en el navegador con correos ficticios.
- Antes de crear: revisión (filas incompletas, personas repetidas en la fila, presidente entre los convocados) y resumen. El
  servidor repite todas las validaciones. Se crean como borrador y `Despues` envía las convocatorias tras responder
  (`ConvocatoriaService`: un correo por persona con todas sus reuniones; el presidente, el aviso de que preside).
- Si el envío falla, las reuniones quedan como borrador en «Enviar convocatorias pendientes».

## Al confirmar el horario

`ConfirmacionNotifier` avisa por correo a todos los participantes y, a los que tienen cuenta (presidente y quien convoca
incluidos), crea la notificación «Reunión confirmada: <asunto>» con fecha, hora y enlace a la reunión en el panel de
Notificaciones; `Notificaciones::crear` la manda además por push a sus dispositivos suscritos (solo a esas personas).
La reunión confirmada aparece en «Mi agenda». En la reunión (y en el enlace del externo) hay dos botones: «Descargar
calendario ICS» y «Agregar a Outlook / Teams», que abre en Outlook web (cuenta institucional) un evento nuevo ya lleno
(`IcsReunion::enlaceOutlook`: asunto, inicio y fin con zona horaria, descripción y enlace a Traza FI); ahí la persona puede
activar «Reunión de Teams» y guardarlo. Traza FI no escribe en la cuenta de Microsoft de nadie.

## Invitados externos: solo disponibilidad

El enlace con token (`/reuniones/invitacion/{token}`, 32 bytes aleatorios guardados como SHA-256, vence a los 30 días) le muestra
al externo (participante sin cuenta) el asunto, la descripción, su cuadrícula de disponibilidad y, una vez confirmada, la fecha y el
ICS. No ve ni escribe en el chat (`mensajesExternos` y `guardarMensajeExterno` lo rechazan) ni ve a los demás participantes. Las
personas con cuenta que abren el mismo tipo de enlace desde su correo conservan el chat.

## Responder disponibilidad

Cuadrícula única (`views/_cuadricula_disponibilidad.php`, la misma para cuentas y para enlaces externos): se marcan las franjas en las que **sí** se
puede, con «Puedo en todas», «Limpiar» y «día»; un solo botón guarda y el resto queda como «no disponible». Una sola notificación al presidente.
Rutas: `POST /reuniones/{id}/disponibilidad-multiple` y `POST /reuniones/invitacion/{token}/disponibilidad-multiple`. Al guardar se marca
`respondio_en`, con lo que la invitación sale de «pendientes».

## Panel del presidente

En `/reuniones/{id}` (estados convocada / en respuesta): «mejor opción» con quién puede, quién no y quién no ha respondido, ranking de los 8
mejores horarios con «Confirmar» en un clic (pide confirmar si falta alguien; el presidente puede confirmar sin que todos coincidan) y, debajo, la
cuadrícula con selección de bloques consecutivos para reuniones de varias horas. «Recordar a N personas» (`POST /reuniones/{id}/recordar`) manda un
correo a quienes no han respondido, como máximo uno cada 2 horas. El presidente cuenta como disponible en todas las franjas.

## Correcciones incluidas

- Un coordinador no podía convocar (se exigía un posgrado que el formulario no capturaba).
- Los formularios del enlace externo no llevaban `_csrf` y se rechazaban con 419.
- Las respuestas de cuentas internas no marcaban `respondio_en`.

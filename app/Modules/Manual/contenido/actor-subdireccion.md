---
titulo: Subdirección Académica
resumen: Todas las funciones de la Subdirección Académica: firmas, oficios, Consejos, titulación y grado, clases, metas y acreditación.
roles: titular
orden: 33
pdf: subdireccion
condicion: App\Modules\Grupos\Services\Grupos::administra
funciones: todas
omite: herramientas/mis-asistencias, titulacion/licenciatura, posgrado
guias: 26, 7, 21, 25, 37, 38, 13-A, 13-B, 8, 4, 6, 19, 23, 22
---
# Subdirección Académica

La Subdirección Académica firma oficios y autorizaciones de titulación y de grado, emite los oficios académicos y coordina los asuntos para los HH. Consejos.

## Sus pantallas

| Tarea | Dónde |
|---|---|
| Firmar oficios, autorizaciones y constancias | {{menu:firmas}}, «Por firmar» |
| Redactar, numerar, enviar a firma y firmar oficios | {{menu:oficios/subdireccion}} |
| Oficios en lote (misma fecha y formato) | {{menu:oficios/subdireccion}} |
| Sesiones, actas y dictámenes de los Consejos | {{menu:consejos}} |
| Seguimiento de casos y de oficios recibidos | {{menu:asuntos}} |
| Metas del Plan de Desarrollo y comisiones | {{menu:metas}} |
| Plan horario de los profesores | {{menu:plan-horario/ptc}} |
| Clases del semestre: avance, disponibilidad de profesores, fechas de examen y parciales para tutoría | {{menu:clases/administracion}} |
| Pago de exámenes extraordinarios y a título a los profesores: formatos, concentrado y etiquetas | {{menu:herramientas/pagos-examenes}} |
| Periodo para recibir solicitudes de examen y exámenes en línea, licenciatura | {{menu:titulacion/configuracion/examenes}} |
| Periodo para recibir solicitudes de examen y exámenes en línea, posgrado | {{menu:posgrado/configuracion/examenes}} |
| Avisos oficiales y eventos | {{menu:eventos}} |

## Oficios

1. En {{menu:oficios/subdireccion}} se redacta el oficio: asunto, destinatarios y cuerpo. Los destinatarios pueden ser personas o grupos (por ejemplo, todos los profesores).
2. Al enviarlo a firma se reserva el siguiente número de la serie.
3. El titular lo firma o lo devuelve con observaciones.
4. Firmado, llega a sus destinatarios en «Oficios» y queda en el archivo.

**Borradores.** El botón «Borradores» de {{menu:oficios/subdireccion}} abre la lista a un lado y el oficio en la hoja al otro. Ahí trabajan quien redacta y quien firma:

- Arriba de la lista ves cuántos hay en Borradores, En firma y Firmados. El buscador encuentra por número, persona, asunto o texto, y «Acta o sesión» deja solo los oficios de esa sesión.
- Escribe directamente en la hoja: se guarda solo. Las flechas pasan al oficio anterior o al siguiente.
- Una tabla se copia de Word o Excel y se pega. Con el cursor dentro de ella aparecen los botones para agregar o quitar filas y columnas.
- «Cambió desde que lo viste» marca los que modificó otra persona; al abrirlo, lo agregado sale en verde y lo quitado, tachado. «Cambios» guarda todas las versiones y permite volver a una anterior.
- Si dos personas escriben a la vez en el mismo oficio, nada se pierde: la segunda ve las dos versiones y elige.
- Solo se edita lo que está en borrador. Uno en firma primero se regresa a borrador: conserva su número y se firma otra vez.

**Fecha del oficio.** Normalmente es la del día en que se envía a firma. Si escribes otra, decide también la leyenda del año y el año del folio.

**Lotes.** Los oficios que se hicieron juntos ocupan un solo renglón: púlsalo para ver los que contiene. La lista empieza por los creados más recientemente; puedes ordenarla por fecha de creación, fecha del oficio o número.

**Cursos elegidos.** En los oficios que proponen cursos, como la comisión DIDEPA, el renglón del lote tiene el enlace «Recibidos y cursos elegidos»: quién confirmó de recibido, a cuáles cursos asistirá cada quien y quién falta. Cada profesor lo responde desde el código de su oficio, sin cuenta, y Traza FI le recuerda cada curso 3 días antes de que inicie.

**Firmar en lote.** Lo hacen quienes encabezan la Subdirección Académica, la Dirección y la Coordinación de Estudios Avanzados. Marca la casilla de un lote para firmarlo completo, o ábrelo y elige sus oficios. Antes de firmar ves la página de firma de cada oficio seleccionado, con el recuadro donde quedará tu garabato, y marcas la casilla que confirma que lo revisaste. Pueden ser oficios distintos, con una o dos firmas: cada uno usa su propio lugar. Si alguna firma no quedó bien, «Mover» la cambia y la deja guardada.

**Lugar de la firma.** En los oficios hechos en Traza FI cada firma ya tiene su lugar, sobre el nombre de quien firma. Quien redacta no lo indica. Si la tuya no quedó bien, al firmar puedes cambiarla con «Mover mi firma»; nadie más la mueve. En un PDF que alguien subió a {{menu:firmas}} cada quien elige dónde va la suya.

**A quién le llega.** En la hoja del borrador, «A quién le llega al firmarse» guarda a las personas implicadas, por ejemplo a quienes integran una comisión. No se imprime. Con la última firma, cada quien lo recibe en su bandeja de Oficios y por correo. En el oficio firmado ves a quién le llegó y puedes reintentar los envíos que fallaron.

**Personas sin correo o sin cuenta.** Si a alguien le falta correo, puedes escribirlo al firmar o después, en «Entregas pendientes» de la página de oficios. Si el documento ya está firmado, se le envía en ese momento. Quien no tiene cuenta recibe el PDF y un enlace personal para descargarlo sin registrarse. También puedes descargar el PDF, mandarlo por otro medio y marcar «Ya lo entregué por otro medio». En el oficio ves si lo descargó desde su enlace, y puedes reenviarlo, corregir su correo o anular el enlace. El enlace no caduca: quien lo tenga puede descargar el documento hasta que lo anules.

**Comisiones y constancias.** Al emitir el oficio eliges el tipo de documento: cada uno lleva su propia numeración (SA/COM y SA/CONST). Si firma primero la Dirección, lleva el folio de la Dirección.

**Corregir una firma.** En el oficio firmado, «Corregir firma» te deja mover el recuadro y firmar de nuevo con el mismo número. La versión anterior queda anulada en el historial y el código de verificación solo reconoce la nueva. Si el oficio ya se entregó, el botón dice «Emitir de nuevo en sustitución»: no se manda ningún correo hasta que presiones «Avisar al destinatario».

La guía «¿Cómo emitir, firmar y dar seguimiento a un oficio de tu área?» lo muestra completo.

## Titulación y grado

Titulación de licenciatura y Obtención de grado están siempre a la vista de la Subdirección. Los documentos que requieren su firma (por ejemplo, el oficio de aprobación del tema) llegan a «Por firmar» igual que cualquier otro.

## Asistencia por MCP

La cuenta de la Subdirección puede operar el sitio en lenguaje natural con un asistente de IA: ver el tema «Usar Traza FI con un asistente de IA (MCP)».

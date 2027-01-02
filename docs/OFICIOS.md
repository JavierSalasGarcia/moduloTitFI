# Emitir oficio: oficios por área

Una sola entrada de menú, **«Emitir oficio»** (`/oficios/subdireccion`, la URL se conserva por los correos, QR y la API), para toda dependencia con titular vigente en *Puestos y relevos*: la Subdirección Académica, las Coordinaciones de Docencia, la de Estudios Avanzados, los Departamentos, etc. Cada área emite sus oficios de la misma forma que la Subdirección.

## Reglas
- **Área = columna `serie` de `ofs_oficios`.** `subdireccion` (dept. 24) y `jefatura` (Evaluación Profesional y Grado) conservan sus contadores históricos (`ACAD/FI/NNN/AAAA`, `FI/DEPyG/NNN/AAAA`); el resto usa `dep_<id del departamento>` y el formato `FI/<siglas>/NNN/AAAA` (Coordinaciones de Docencia: `FI/CD-<licenciatura>/NNN/AAAA`). Los formatos se pueden cambiar con el ajuste `titulacion_oficio_formato_<serie>`. Contadores en `tit_oficio_series`.
- **Quién redacta y envía a firma:** el titular y las personas con puesto vigente en el área (asistente); en la Subdirección, además, quien tenga `consejos.gestor`; administración ayuda a cualquier área menos la Subdirección. **Firma:** solo el titular vigente del área (`Areas::firma`). Un oficio de otra área responde 404.
- **Tipo de firma:** la e.firma del SAT solo está implementada para la Subdirección (y sigue apagada hasta que `FirmaElectronica::autorizada()`); las demás áreas firman con firma autógrafa. El sello de la Subdirección solo se estampa en sus oficios.
- Los oficios en firma aparecen en `/firmas` → «Por firmar» de quien los firma.
- Lógica en `app/Modules/Oficios/Services/Areas.php` y `OficiosAccess`. Migración 091: `ofs_oficios.plantilla` (`libre`, `justificante`) y `datos` (campos de la plantilla).

## Quién firma un oficio de la Subdirección (2027-01-01)
- En un oficio libre redactado en la Subdirección se elige en **«Quién firma»** (`Services/Firmas`): la Subdirección; la Subdirección y la Dirección; solo la Dirección; o
  cualquiera de las dos con la Coordinación de Estudios Avanzados. Máximo dos firmas. La casilla de los H. H. Consejos cambia el cargo a Secretario o Presidente.
- **Solo la Dirección, o la Dirección primero:** el oficio pasa a la serie de la Dirección (su folio y su «Por firmar»), pero la Subdirección lo sigue viendo y editando
  (`datos.firmas.de`). Con número asignado ya no puede cambiar de serie: se cancela y se emite otro.
- **Dos firmas, en orden:** el número es del área que firma primero. La segunda persona recibe aviso y lo ve en «Por firmar» cuando ya firmó la primera; antes puede abrirlo,
  no firmarlo ni editarlo. El garabato de la primera queda cifrado en `ofs_trazos` y el PDF se arma, se entrega y el garabato se borra con la segunda. Editar, devolver o
  reabrir deja sin efecto la primera firma. Solo firma autógrafa; «Corregir firma» no aplica: se reabre.
- Todo va en `ofs_oficios.datos.firmas` (`de`, `segunda`, `consejos`, `tipo`, `lugar`, `turno`, `primera`).
- **Tipo de documento:** oficio (`ACAD/FI`), comisión (`SA/COM/{n}/{AAAA}`) o constancia (`SA/CONST/{n}/{AAAA}`). Las dos últimas tienen contador propio desde 001 cada año
  (series `sa_com` y `sa_const` de `tit_oficio_series`), pero la columna `serie` sigue siendo `subdireccion`: mismos permisos, firmante y sello. `Firmas::serieNumero` dice de
  dónde sale el número. Si firma primero la Dirección, el folio es el de la Dirección. Con número asignado ya no cambia de tipo. Migración 153: la unicidad es por folio completo.
- Una comisión o constancia que por poco no cabe en una hoja se arma sola con el formato compacto (`OficiosSub::pdf`), para que las firmas no queden solas en la segunda.
- **Lugar de cada firma** (regla del 2027-01-02): todo documento hecho en Traza lo trae por diseño, sobre el nombre de cada quien. Quien redacta no lo indica. Cada firmante puede mover solo la suya, en su turno (`/{id}/lugar-firma`, `Firmas::mueve`). Si el PDF no dice dónde va, no se firma (`OficiosSub::cajaAutomatica`). Lo movido
  se guarda en `firmas.lugar` y lo respetan la firma individual y la de lote. Al cambiar el texto vuelve al automático, porque la hoja se acomoda de nuevo.
- **Folios de la Dirección:** `FI/DIR/{n}/{AAAA}`; empiezan en **100** cada año; del 1 al 99 se reservan para papel, fuera de la plataforma (ajuste `titulacion_oficio_inicio_<serie>`).
- **Ningún número se repite:** `NumeroOficio` salta los que ya llevan un oficio de las áreas, de Titulación o de los Consejos, también cancelados, y el «primer número» que se
  escribe al generar dictámenes solo adelanta el contador, nunca lo regresa.
- Prueba local: `php tools/prueba_firmas_oficios.php [carpeta]`.

## Borradores
- `/oficios/subdireccion/borradores` (`BorradoresController`, `Services/Borradores`, `Services/Versiones`, `public/assets/js/oficios-borradores.js`; migración 154): lista con conteos por estado,
  búsqueda y filtro por acta; a un lado, el oficio en la hoja. La usan quienes redactan en el área. Editar no manda notificaciones.
- **Guardado automático** (`POST …/{id}/borrador`): va con `token`, la huella del contenido que la persona tiene a la vista. Si otra persona guardó antes, responde 409 con la comparación y no guarda
  nada; la persona elige. La pantalla pregunta cada 10 s si algo cambió y se actualiza sola si no hay nada sin guardar.
- **Versiones** (`ofs_versiones`, contenido cifrado): nacen con el primer cambio. Los guardados seguidos de una persona (15 min) son una sola mientras nadie más la haya visto. `ofs_vistas` guarda la
  última versión que vio cada quien: de ahí sale «Cambió desde que lo viste». Toda edición, también por formulario o MCP, pasa por `OficiosSub::guardar` y deja versión.
- **Solo se edita lo que está en borrador.** `POST …/{id}/a-borrador` regresa uno en firma: conserva el número y deja sin efecto la primera firma.
- **Fecha fija, acta y caso** de un oficio libre: `datos.fecha`, `datos.acta` y `datos.caso` (campos `fecha_oficio`, `acta`, `caso` al crear o actualizar). La fecha decide la leyenda y el año del folio;
  con número asignado no puede pasar a otro año.
- Prueba local: `php tools/prueba_borradores_oficios.php`.

## Implicados: a quién le llega un oficio firmado (2027-01-02, migración 155)

- Lista aparte del destinatario impreso (`Services/Implicados`, `ofs_oficios.datos.implicados`, correos cifrados, hasta 40). Se edita en la hoja del borrador y por MCP con `implicados`.
- Con la última firma, nunca antes, `Entrega::aImplicados` da a cada quien su notificación, su lugar en la bandeja de Oficios y un correo propio con el PDF; nadie ve los correos de los demás. El área recibe un resumen.
- `ofs_entregas` guarda el resultado por persona y por versión del PDF: lo enviado no se repite, un fallo no detiene a los demás y `POST /{id}/entregas/reintentar` solo le escribe a quien falló. «enviando» sin terminar no se repite solo, porque no se sabe si salió.
- Sin lista, un oficio se entrega como siempre: al destinatario, con copia al área.
- `POST /oficios/subdireccion/implicados/previa` busca los correos de una lista de nombres en el directorio y las cuentas. No guarda nada y nunca elige entre dudosos.
- Prueba: `php tools/prueba_entrega_oficios.php` (no envía correos).

### Personas externas (2027-01-02, migración 156)

Para quien no tiene cuenta en Traza FI. No se le crea una.

- **Capturar el correo que falta** (`Services/Entregas`, `EntregasController`, permiso `OficiosAccess::puedeEntregar`: quien redacta el oficio y quienes lo firman; no da permiso de editar nada más):
  al firmar, en `/oficios/subdireccion/entregas` o en el oficio. Antes de la última firma solo se guarda; después se le envía en ese momento y solo a esa persona. Nunca es obligatorio para firmar.
- **Entregado por otro medio**: se descarga el PDF y se marca (`ofs_entregas.estado = otro_medio`); se puede regresar a pendiente.
- **Enlace personal** (`Services/Externos`, `ofs_enlaces`): quien no tiene cuenta recibe el PDF adjunto y `/oficios/entrega/{token}`, que abre solo ese documento, sin registro. No caduca (decisión del responsable).
  En la base queda la huella del token, nunca el token. Abrir la página no descarga: se descarga con el botón (POST), que cuenta y anota la primera vez en el historial.
  Deja de servir si se anula o si el oficio ya no es esa versión firmada (reabierto, sustituido o cancelado). Cada reenvío manda un enlace nuevo; «Anular enlace» apaga todos los de esa persona en ese oficio; corregir su correo anula los anteriores.
- **Catálogo**: su correo queda cifrado en `ofs_destinatarios` y la búsqueda de implicados la reconoce la próxima vez.
- **Aviso a la Coordinación de Estudios Avanzados** (solo si da la segunda firma): un correo con todo lo pendiente, por acta y persona, y una notificación. En lote sale al terminar la tanda. En los demás casos no hay cron:
  sale con la primera visita al sitio de cualquier persona, 10 minutos después de la última firma (`Entregas::revisar`, en `layouts/app.php`). Por eso ya no recibe el resumen de cada oficio. `ofs_entregas.aviso_area_en` evita repetirlo.

## Oficios por lote (un mismo asunto, un oficio por persona)
- `Services/Lote::crear($lote, $opciones, $personas, $usuarioId)` crea los borradores (plantilla interna `lote`, no se elige en el formulario; opciones en `ofs_oficios.datos`, sin migración). Es todo o nada y se puede repetir: quien ya tiene un oficio no cancelado de ese lote no recibe otro. No aparta números: eso ocurre al enviar a firma.
- Opciones: `fecha` fija (también decide el año del número y la leyenda), `compacto` (una página: letra de 10 pt y tablas de 8 pt; `tabla_pesos` = proporción de columnas) y `entrega_externa` (**al firmarse no sale correo ni notificación**; `Entrega::enviar` devuelve `externa`).
- Con `avisar` (`datos.avisar`, MCP 1.20.1, `Services/AvisoLote`) la entrega externa sí deja una notificación en Traza FI, nunca correo, cuando el oficio aparece en la bandeja: al firmarse o, si se firmó antes de su fecha, ese día con la primera visita al sitio. Queda como `aviso` en el historial y `…/avisar` ya no la repite.
- Tratamiento (`Lote::tratamiento`): título si lo hay; si no, «Profr.» o «Profra.» según el sexo registrado; sin ninguno, solo el nombre. **Nunca «Profr(a).»**. En el cuerpo, `{comisionado}` concuerda en género.
- Un oficio firmado con fecha posterior no aparece en la bandeja de Oficios del destinatario hasta ese día.
- **Desde un asistente** (`LoteController`, `Services/LoteEntrada`, receta `oficio_lote`): recibe la lista de nombres con su situación y un texto por situación, y
  busca los nombres completos en el directorio de profesores. Un nombre que coincide con varios no se resuelve: se devuelve para que la persona elija. Quien no está en
  el directorio lleva el nombre de la lista y queda sin correo. Un `{dato}` sin valor detiene todo.
  `POST /oficios/subdireccion/lote/previa` (no guarda; con `muestra`, el PDF de una situación), `POST …/lote` (borradores; `actualizar=1` cambia los que siguen en
  borrador), `GET …/lote/{clave}` (avance) y `POST …/lote/{clave}/avisar` (aviso dentro de Traza FI a quienes ya recibieron el suyo por fuera; ni antes de la fecha del oficio ni dos veces).
- **«Ya lo hice»** (`Services/Confirmacion`, MCP 1.19.0): cada oficio de lote firmado tiene un enlace personal sin cuenta, `/oficios/confirmar/{id}-{firma}`, que va en el
  correo y, si el lote se crea con `confirmar=1` (`datos.confirmar`), también en el PDF, con código QR y leyenda que se pulsa. Como el PDF se reenvía o se imprime, la página
  muestra lo mínimo: número, asunto e iniciales, nunca el nombre ni la fecha. `/oficios/confirmar/muestra` es la página de ejemplo (a ella lleva el PDF de muestra) y no registra nada.
  A quien no ha entrado le recomienda registrarse; **lo que ahí se anuncia debe existir para el profesorado** (los pagos solo se anuncian si ya hay profesores confirmados y costo
  capturado, `PagosProfesor::anuncio`). El enlace no se guarda: es un HMAC con la llave del sitio, así que **rotar la llave activa invalida los enlaces ya enviados**.
  Abrirlo no registra nada (algunos correos abren solos los enlaces); el botón sí. Funciona desde la fecha del oficio. Queda en `ofs_historial` como `confirmado` y sale en
  `GET …/lote/{clave}`; `POST …/lote/{clave}/confirmar` lo marca o quita a mano. Sin migración. Prueba: `php tools/prueba_confirmacion_oficios.php`.
- **Recibido y elección de cursos** (`Services/Cursos`, MCP 1.20.0; comisión DIDEPA 2027): si `datos.cursos` trae los cursos que propone el oficio (`clave`, `titulo`, `linea`, `modalidad`,
  `inicio`, `fin`, `horario`, `sesiones` = `[[fecha, hora, hora]]` si tiene horario fijo) y `datos.inscripcion` la dirección donde se inscriben, el mismo enlace personal muestra «Confirmar de
  recibido» y sus cursos para marcar a cuáles asistirá: por lo menos dos, uno de didáctica o digital y otro de disciplinar o transversal. Puede solo dar por recibido y elegir después, y cambiar su
  elección. **No inscribe a nadie**: la página lo dice. Ejemplo: `/oficios/confirmar/muestra-cursos`. El formulario de lotes no captura estos datos; se ponen con `subir.py php`.
  - Se guarda en `ofs_historial`, sin migración: `confirmado`, `cursos` (claves; vale el último) y `recordado` (una por curso).
  - Agenda: `…/{token}/calendario` descarga un `.ics` (cada sesión o, sin horario fijo, el día en que inicia y el día en que termina) y los cursos salen en el calendario de Traza FI de quien tiene cuenta.
  - Recordatorio: 3 días antes del inicio, un solo aviso por persona, en Traza FI; **a quien no tiene cuenta activa también por correo** desde la plataforma. Sin cron: lo dispara la primera visita del día
    con sesión desde las 8:00 (`Cursos::revisar`, ajuste `oficios_cursos_recordados`). Lo que falla se intenta al día siguiente.
  - Resultado: `/oficios/subdireccion/lote/{clave}/cursos` (enlace «Recibidos y cursos elegidos» en el renglón del lote) y `cursos_elegidos` en `GET …/lote/{clave}`.
  - En un oficio de una página el código va a la izquierda del espacio de firma (`OficioPdf::codigoFirma`), sin ocupar renglones ni llegar al garabato. Prueba: `php tools/prueba_cursos_oficios.php`.
- Códigos QR con leyenda en el cuerpo (`datos.qr` = `{url, texto}` y el de «Ya lo hice», `OficioPdf::codigos`): uno a todo el ancho o dos en columnas. Se escanean en el papel y se
  pulsan en el PDF; con firma autógrafa la hoja queda como imagen y `FirmaAutografa` vuelve a poner esas zonas (`enlaces`).
- Revisión, envío a firma y firma en lote (con sello y trama) son los de siempre. Miniaturas, casilla del lote, «Corregir firma» y emisión en sustitución: `docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`.

## Lista de oficios
- `Services/Listado` agrupa, ordena y pagina (50 renglones por página; un lote cuenta como uno) lo que `OficiosSub::lista` entrega según los permisos. Los oficios con
  el mismo `datos.lote` y la misma área forman un renglón cerrado; `public/assets/js/oficios-lotes.js` lo abre al pulsarlo. Un oficio suelto nunca se agrupa por parecido.
- Parámetros de `/oficios/subdireccion`: `orden` (`creacion_desc` de inicio, `creacion_asc`, `fecha_*`, `numero_*`), `estado`, `area`, `q`, `pagina` y `abrir` (lote abierto).
  Al buscar, los lotes salen abiertos y solo con lo que coincide.
- «Firmar en lote» usa los mismos grupos y `?lote=<serie>/<lote>` llega con ese lote elegido. Si solo hay un lote pendiente, llega marcado; si hay varios tipos, nada
  llega marcado. En `/firmas` → «Por firmar», un lote es un solo renglón con su total y abre esa pantalla.

## Lienzo en el chat
- La Subdirección ve y edita el oficio en el asistente antes de guardarlo como borrador (`docs/MCP.md`, «Lienzo de oficios»). `POST /oficios/subdireccion/previa` no guarda nada; `actualizar` acepta `version` para no pisar el cambio de otra persona.

## Plantillas y justificantes
- Al emitir se elige la plantilla (`Plantillas`): **Oficio libre** o **Justificante de faltas de alumnos** (periodo, motivo, lista «nombre; cuenta; grupo» y anexos PDF/JPG/PNG, hasta 6). El texto del justificante ya viene redactado; los anexos se pegan al final del mismo PDF (`Plantillas::unirAnexos`), así que la firma los cubre. Se guardan en `ofs_adjuntos`; los campos capturados, en `ofs_oficios.datos`.
- El módulo `Justificantes` ya no tiene menú ni pantallas: `/justificantes` y `/justificantes/nuevo` redirigen a la plantilla; solo se conserva la descarga de los PDF viejos (`jus_oficios`, sin registros en producción).
- «Archivo de oficios anteriores» (`/oficios`, oficios subidos por cada departamento) sale como botón de la lista de «Emitir oficio».
- **Pestaña «Justificantes»** (`/oficios-justificantes`, módulo Grupos): la coordinación aprueba o niega solicitudes de los alumnos y emite justificantes; el oficio se redacta solo (plantilla interna `justificante_acuerdo`, no se elige en el formulario). Reglas en `docs/ACUERDOS_DE_EVALUACION.md`.

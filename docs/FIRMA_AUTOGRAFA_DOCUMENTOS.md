# Firma autógrafa (garabato) de documentos y verificación por huella

Todo lugar donde alguien firma ofrece **dos opciones**: firma electrónica y firma autógrafa (garabato). La firma electrónica
(e.firma del SAT en Oficios, PAdES en Firmas) **se muestra pero deshabilitada** mientras no esté autorizada
(`App\Core\FirmaElectronica::autorizada()`, ajuste `firma_electronica_autorizada`: `0` por omisión, `1` la habilita; se cambia con
`python tools/subir/subir.py php -e "..."`). El servidor también la rechaza (403) si no está autorizada.

## Dos modalidades de garabato

| | Oficios de la Subdirección | Módulo Firmas (cualquier PDF, uno o varios firmantes) |
|---|---|---|
| Qué se estampa | Garabato + sello + QR + trama antialteración, quemados en la imagen de cada página (`Oficios\Services\FirmaAutografa`, Ghostscript) | Solo el garabato, con nombre, fecha y código, superpuesto en el recuadro que elige cada firmante; **sin QR ni trama** (`Firmas\FirmaAutografaPdf`, FPDI) |
| El PDF queda | Imagen por página | Con su texto (se conserva) |
| Verificación | `/oficios/verificar/{codigo}` y el QR | `/verificar-pdf` (pública) |

## Firmas: cómo funciona

1. En `/firmas/{id}` quien tiene el turno elige «Firma autógrafa (garabato)»: coloca en cada documento el recuadro de su firma
   («Dónde va tu firma»: PDF.js, `FirmaArea.visor` de `titulacion-firma-area.js`; se mueve, se cambia de tamaño y muestra en gris dónde
   firmaron los demás) y dibuja en el lienzo o en el celular (ver «Relevo al celular»).
2. `FirmasController::firmarAutografa` estampa el garabato en **todos los documentos vigentes** de la solicitud (anexos incluidos, no la
   hoja de firmas), en el recuadro de cada documento (`areas`, JSON `{documento: {p,x,y,w,h}}` en puntos; sin él, abajo a la derecha de la última página, apiladas). Si FPDI no puede leer el PDF, se normaliza antes con
   Ghostscript. Luego avanza la ruta (secuencial o paralela) y regenera la hoja de firmas.
3. Cada firma queda en `firma_autografas` (migración 089): código de 16 caracteres, firmante, orden, huella SHA-256 del PDF **antes** y
   **después** de estamparla, página, posición y recuadro (`area`, migración 129). `firma_documentos.archivo_firmado` apunta al último PDF.
   **Varios lugares:** si el PDF lleva la firma de la persona en más de un sitio, «+ Firmar también en otro lugar» agrega recuadros (hasta 20
   por documento, en cualquier página); se firma una sola vez y el garabato queda en todos, con un solo código y una sola huella. `areas`
   acepta un recuadro o una lista por documento, y `firma_autografas.area` guarda lo mismo (un objeto o una lista). No aplica a los
   acuerdos de evaluación, donde el recuadro ya está asignado, ni a Titulación.
4. El PDF lleva el registro en sus metadatos (Info): `TrazaFI_Firma_N` (código · fecha · firmante · huella previa), `TrazaFI_Codigo`,
   `TrazaFI_Registro` (folio) y `TrazaFI_Verificacion` (URL). Son informativos: lo que prueba la integridad es la huella guardada.

## Formatos con varias firmas en Titulación (área delimitada)

A diferencia de los oficios, donde la firma va siempre en el mismo lugar, en los formatos de titulación con varios firmantes (protocolo,
solicitudes con Vo. Bo. del asesor, voto aprobatorio, coasesoría) **cada firmante delimita en el PDF el recuadro de su firma**: la pantalla
`titulacion/firma/mia/{id}` muestra el documento con PDF.js, sugiere un recuadro sobre su línea (movible y redimensionable, o se traza otro
arrastrando) y pide el garabato, aquí o por QR (`Firmas\Trazo` con `contexto = 'titulacion'`). `Titulacion\Services\FirmaArea` ajusta el
garabato dentro del recuadro con nombre, rol, fecha y código, y registra la huella en `firma_autografas` con `contexto = 'titulacion'`
(`solicitud_id` es el id de `tit_firmas_externas`). `/verificar-pdf` filtra la cadena por contexto y toma el folio del trámite.

## Posgrado: el mismo recuadro y garabato

`Posgrado\Services\Firmas::firmar` recibe `area` y `png` y usa `Titulacion\Services\FirmaArea::estampar` con contexto `posgrado`
(`solicitud_id` = `pos_firmas.id`, `documento_id` = `pos_generados.id`). El recuadro usado se guarda en `pos_firmas.caja.area`; si
la caja tiene sellos en varias hojas, se estampa en todas. Quien firma por enlace sin cuenta dibuja en la pantalla; el relevo por QR
es solo con sesión.

## Relevo al celular (QR)

`OficioTrazo.celular({boton, pad, csrf, enlace?, estado?})` muestra el QR de un solo uso (10 min) y carga lo que se dibuja en el teléfono en
el **mismo lienzo**: desde ahí se revisa, se borra, se guarda y se firma igual que si se hubiera dibujado en la computadora. El trazo
viaja cifrado y se borra de la base en cuanto llega (`Trazo::entregar`). Sin rutas propias usa el relevo personal
(`/firmas/mi-garabato/enlace` y `/estado`, contexto `personal`), que sirve en cualquier pantalla con sesión: Mi perfil, oficios por lote,
corregir firma y altas y bajas. Una pantalla de firma nueva solo agrega el botón y esa llamada.

## Oficios: lugar fijo, lote y corrección

- El garabato va centrado sobre el nombre de quien firma (`OficiosSub::cajaFirma`), o donde se haya guardado antes de firmar (`/{id}/lugar-firma`, `Firmas::lugar`); el sello lo acompaña
  y, con dos firmas, se queda entre las dos. Altas y bajas también tienen lugar fijo.
- **Quién firma en lote** (2027-01-02): solo los titulares de la Subdirección Académica, la Dirección y la Coordinación de Estudios Avanzados, en su turno (`OficiosAccess::puedeFirmarEnLote`, comprobado también al firmar).
- **PDF subidos a `/firmas`**: nadie sabe dónde va la firma, así que cada firmante confirma el lugar con «Mi firma va aquí» y el servidor rechaza la firma sin él. No aplica si el recuadro ya viene asignado (acuerdos de evaluación).
- **Lote** (`/oficios/subdireccion/firmar-lote`): miniatura de la página de firma de cada oficio seleccionado con su recuadro (la vista previa
  responde `X-Firma-Caja`; se cargan solo las visibles) y casilla obligatoria de que se revisó el lugar de la firma en cada uno; pueden ser de distinto tipo y lugar, también para quien firma en segundo turno. «Mover» abre el lugar de esa firma. El servidor exige la casilla
  (`confirma_lote`). Cambiar la selección la desmarca.
- **Corregir firma** (`/{id}/corregir-firma`): quien firma mueve el recuadro (`ofs_oficios.firma_caja`) y firma de nuevo con el mismo número y
  código. El PDF anterior se conserva en `storage/oficios_sub` y su huella y archivo quedan en el historial como versión anulada;
  `/oficios/verificar` solo reconoce la nueva y avisa que hubo otra. **Nunca envía correos ni notificaciones.**
- Si ya se entregó (`OficiosSub::entregado`: salió el correo o ya está en la bandeja del destinatario) la misma pantalla lo **emite de nuevo en
  sustitución**. El aviso al destinatario es un botón aparte; en oficios de entrega
  externa deja la notificación y el correo se manda por fuera.

## Verificación pública (`/verificar-pdf`)

Se sube el PDF (no se guarda), se calcula su SHA-256 y se busca en `firma_autografas.sha256_despues`:

- **Íntegro**: coincide con una versión registrada; muestra la cadena de firmas hasta esa versión (y avisa si es intermedia).
- **Modificado**: no coincide, pero el PDF trae un código `TrazaFI_Codigo` registrado: salió de la plataforma y alguien lo alteró.
- **No está en el registro**: no coincide y no trae código.

Límite: 25 MB y 30 consultas por IP cada 10 minutos. Quien edite el PDF fuera de la plataforma puede borrar la imagen del garabato,
pero la huella ya no coincidirá, y eso es lo que detecta la verificación.

## Garabato guardado (toda persona con cuenta)

Quien firma no tiene que dibujar el garabato (ni usar el celular) en cada firma. Bajo cualquier lienzo
(`OficioTrazo.montar`: Firmas, oficios de la Subdirección —uno y por lote—, formatos de Titulación y Posgrado) aparecen, para
toda cuenta, «Usar mi garabato guardado», «Guardar este garabato para próximas firmas» y «Quitar el garabato guardado»; si ya hay
uno guardado se carga solo. En «Mi perfil» → «Mi garabato de firma» se guarda, cambia o quita sin esperar un documento (no aparece con
«Entrar como…»). Es una conveniencia: el estampado, el código y la huella SHA-256 son los mismos que con un trazo nuevo.

- Quién puede: toda persona con sesión propia (profesores, alumnos, personal; decisión del Subdirector Académico, 2026-12-21;
  `GarabatoGuardado::permitido`). La primera vez dibuja y elige «Guardar este garabato…»; después se carga solo y puede limpiarlo y
  dibujar otro.
- Firma por ausencia con «Entrar como…»: se ofrece el garabato guardado de la persona; si no tiene, la administración lo dibuja.
  El punto antes del nombre y el registro en `firma_ausencias` se mantienen.
- No se ofrece en las firmas por enlace sin cuenta (Titulación `firma_externa`, Posgrado `firma/t/{token}`), que marcan
  la página con `data-sin-garabato-guardado` para que el lienzo no lo pida aunque el navegador tenga otra sesión abierta.
- Dónde: `usuario_garabatos` (migración 100), **cifrado** con `App\Core\Cifrado` (contexto `usuario_garabatos.png#<usuario>`); solo su
  dueño lo lee (`GET /firmas/mi-garabato`) y puede guardarlo o quitarlo (`POST /firmas/mi-garabato[/quitar]`, con CSRF y auditoría).
- No aplica a firmas por enlace sin cuenta ni a las páginas del celular (`sinGuardado: true`).

## Firma por ausencia («Entrar como…»)

La administración puede firmar y acusar por otra persona con «Entrar como…» (decisión de la Subdirección Académica, 2026-12-20: hay
profesores a quienes se les dificulta hacer el trámite). No se bloquea en ningún módulo. `App\Core\FirmaAusencia` concentra las dos reglas:

- **En el documento** lo único que cambia es un punto antes del nombre de quien firma («.DRA. FULANA»): `FirmaAusencia::nombre($nombre, $firmanteId)`.
  No se agrega ninguna leyenda. Las firmas automáticas o de otra persona no llevan punto aunque haya una sesión así abierta.
- **En la base** queda la nota en `firma_ausencias` (migración 114): módulo y registro de la firma, por quién se firmó, quién lo hizo,
  fecha y huella del PDF: `FirmaAusencia::registrar(...)`, además de la bitácora (`firma::por_ausencia`).

## Reglas para quien agregue otra pantalla de firma
- Estampa el nombre con `FirmaAusencia::nombre` y llama a `FirmaAusencia::registrar` al guardar la firma (ver «Firma por ausencia»).

- Muestra siempre las dos opciones; la electrónica deshabilitada con `FirmaElectronica::AVISO` mientras no esté autorizada.
- Reutiliza el lienzo (`public/assets/js/oficios-trazo.js`) y el relevo por QR; no guardes el garabato por tu cuenta: la única copia guardada es la de abajo.
- Si el PDF sale de la plataforma, registra su huella SHA-256 final para que `/verificar-pdf` pueda comprobarlo.

## Plazo y recuadro asignado

`firma_solicitudes.vence_en` cierra la solicitud en esa fecha (`vencida`): quien no firmó queda sin firma. `firma_firmantes.area` fija el recuadro de cada firmante y no se puede mover (`fijo` en `titulacion-firma-area.js`; el servidor ignora otro lugar). Los usan los acuerdos de evaluación. Con más de 8 firmantes la lista va plegada.

## Oficio enviado desde el QR del cuaderno (2026-12-29)

La persona firma su propio oficio en `/public/fila/sa/reg.php?…`: `Asuntos\OficioPersona` valida el garabato y lo estampa con `FirmaArea`,
con contexto `asuntos`. `/verificar-pdf` lo reconoce sin mostrar el folio del caso. `docs/CASOS_DEL_CUADERNO.md`.

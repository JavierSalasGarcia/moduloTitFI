# Firma autógrafa (garabato) de documentos y verificación por huella

Todo lugar donde alguien firma ofrece **dos opciones**: firma electrónica y firma autógrafa (garabato). La firma electrónica
(e.firma del SAT en Oficios, PAdES en Firmas) **se muestra pero deshabilitada** mientras no esté autorizada
(`App\Core\FirmaElectronica::autorizada()`, ajuste `firma_electronica_autorizada`: `0` por omisión, `1` la habilita; se cambia con
`python tools/subir/subir.py php -e "..."`). El servidor también la rechaza (403) si no está autorizada.

## Dos modalidades de garabato

| | Oficios de la Subdirección | Módulo Firmas (cualquier PDF, uno o varios firmantes) |
|---|---|---|
| Qué se estampa | Garabato + sello + QR + trama antialteración, quemados en la imagen de cada página (`Oficios\Services\FirmaAutografa`, Ghostscript) | Solo el garabato, con nombre, fecha y código, superpuesto en la página elegida; **sin QR ni trama** (`Firmas\FirmaAutografaPdf`, FPDI) |
| El PDF queda | Imagen por página | Con su texto (se conserva) |
| Verificación | `/oficios/verificar/{codigo}` y el QR | `/verificar-pdf` (pública) |

## Firmas: cómo funciona

1. En `/firmas/{id}` quien tiene el turno elige «Firma autógrafa (garabato)»: dibuja en el lienzo o escanea el QR para dibujar en el
   celular (`Firmas\Trazo`, tabla `firma_trazos`, enlace de un solo uso de 10 min, trazo cifrado que se borra al usarse).
2. `FirmasController::firmarAutografa` estampa el garabato en **todos los documentos vigentes** de la solicitud (anexos incluidos, no la
   hoja de firmas), en la página y posición elegidas; varias firmas se apilan. Si FPDI no puede leer el PDF, se normaliza antes con
   Ghostscript. Luego avanza la ruta (secuencial o paralela) y regenera la hoja de firmas.
3. Cada firma queda en `firma_autografas` (migración 089): código de 16 caracteres, firmante, orden, huella SHA-256 del PDF **antes** y
   **después** de estamparla, página y posición. `firma_documentos.archivo_firmado` apunta al último PDF.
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
uno guardado se carga solo. Es una conveniencia: el estampado, el código y la huella SHA-256 son los mismos que con un trazo nuevo.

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

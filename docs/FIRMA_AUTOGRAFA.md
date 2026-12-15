# Firma autógrafa de los oficios de la Subdirección

Alternativa a la e.firma del SAT (`docs/CONTEXTO_DEL_SITIO.md`, «Oficios de la Subdirección»). Al firmar en `/oficios/subdireccion/{id}/firmar` el titular elige:

- **Firma electrónica (e.firma)**: PAdES, como siempre.
- **Firma autógrafa con sello**: garabato dibujado en la pantalla (dedo, lápiz o ratón) o, desde la computadora, en el celular mediante un QR.

## Qué queda en el PDF

`FirmaAutografa::estampar` rasteriza el oficio con Ghostscript (200 ppp) y sobre cada página funde, en este orden: sello de la Subdirección → garabato (azul de bolígrafo) → trama → (opcional) QR. Cada página se reensambla como una sola imagen JPEG. Consecuencias:

- La firma y el sello **no son objetos del PDF**: no hay imagen que extraer o reutilizar.
- **Trama antialteración**: dos familias de ondas entrecruzadas de 1 px, ~0.55 mm entre líneas, opacidad ≈ 6 %, casi invisible. Es determinista (semilla = número de oficio + código + página): se puede regenerar. Cualquier retoque (tapar y reescribir texto, pegar) corta la trama; al ampliar o subir el contraste se ve el hueco (probado con el oficio 460).
- **Microtexto** con el número y código del oficio alrededor de la firma (ilegible a simple vista).
- El **QR** de verificación ya viene en el pie de los oficios de la plataforma; `FirmaAutografa` puede dibujarlo (opción `qr`) en PDF que no lo traigan.
- La huella SHA-256 del PDF queda en `ofs_oficios.sha256`; `/oficios/verificar/{código}` compara el archivo recibido.
- Costo: el texto deja de ser seleccionable y el archivo pesa ~1 MB por hoja.

## Piezas

- `Services/FirmaAutografa.php` (estampado, `limpiarTrazo`, `trama`), `Rasterizador.php` (Ghostscript por `proc_open`, sin shell; variable `TRAZAFI_GS`), `Sello.php`, `Trazos.php`.
- `OficiosSub::pdfAutografa`, `OficioPdf::generar(..., &$marcas)` (devuelve dónde quedó el bloque de firma).
- `SubdireccionController`: `trazoEnlace`, `trazoEstado`, `firmaAutografa`, `trazoPagina`, `trazoRecibir`. Vistas `sub_firmar.php` (selector), `sub_trazo.php` (celular). JS `public/assets/js/oficios-trazo.js`.
- Migración 086: `ofs_oficios.tipo_firma` y `ofs_trazos`.

## Reglas

- **El sello no se versiona** (repositorio público): se sube en Configuración, se le quita el fondo (`Sello::normalizar`) y se guarda cifrado en `storage/oficios_sub/sello.dat`.
- **El garabato no se guarda** (salvo el garabato guardado de quien firma muchos documentos: `docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`, «Garabato guardado»). Relevo celular → computadora: enlace de un solo uso (10 min, solo su huella SHA-256 en BD) y página pública sin sesión que solo puede *depositar* un trazo; este queda cifrado en `ofs_trazos` hasta 30 min, **solo la sesión del titular lo confirma** y se borra al usarse.
- Solo firma el titular; el estampado exige oficio `en_firma`, sello cargado y Ghostscript.
- Al firmar se registran los destinatarios (`Destinatarios::indexar`) igual que con la e.firma.
- Prueba sin base de datos: `php tools/prueba_firma_autografa.php oficio.pdf trazo.png sello.png salida.pdf [semilla] [--firma=x,y,w,h] [--sello=x,y,w,h] [--qr=url]`.
- Pendiente: firma autógrafa en lote; verificación automática de la trama al subir una copia.

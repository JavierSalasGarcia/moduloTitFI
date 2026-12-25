# Herramientas

Grupo de menú «Herramientas» (`InterfaceUi::GRUPOS`), visible para toda cuenta con sesión, también sin verificar y de egresado.
Conserva su nombre aunque tenga una sola opción (`'siempre' => true`). Su portada es `seccion/herramientas`; la cuenta de egresado
entra directo a la herramienta.

Una herramienta nueva es una ruta `herramientas/<nombre>` en `app/Modules/Herramientas/module.json` (entrada de `menu`, de `consulta` y ruta).

## Asistencias

`herramientas/asistencias` (personal) y `herramientas/mis-asistencias` (alumnado), aunque su ruta empieza con `herramientas/`, van en el menú en el grupo raíz «Mis clases» (`InterfaceUi::grupoDe`): el personal lo ve como enlace directo y el alumnado como grupo con «Mis asistencias» dentro. Las dos son del módulo Grupos y sí guardan datos: `docs/ACUERDOS_DE_EVALUACION.md`.

## Generador de QR (`/herramientas/qr`)

- Se genera en el navegador con `public/assets/js/herramienta-qr.js` y `public/assets/vendor/qrcode/qrcode.js` (MIT, copia local).
- **Nada se envía ni se guarda:** no hay POST, tabla, bitácora de contenido ni almacenamiento del navegador; los campos de datos no
  llevan `name`. La imagen del centro se lee en el dispositivo. Mantenerlo así.
- Tipos: enlace, Wi-Fi, contacto (vCard 3.0), WhatsApp, evento (iCalendar, hora local), ubicación, correo, teléfono, SMS y texto.
  Un teléfono de 10 dígitos lleva +52.
- Con imagen al centro la corrección es siempre H y el código es de 29 módulos o más.
- Salida: PNG de 512 a 4096 px, SVG, copiar y, en celular, compartir.

## Observatorio de vacantes (`/herramientas/vacantes`)

Estadísticas de anuncios de trabajo de ingeniería: mapa, filtros y tableros. No es bolsa de trabajo. Detalle en `docs/OBSERVATORIO_VACANTES.md`.

## Pagos de exámenes (`/herramientas/pagos-examenes`)

Solo el Director, la Subdirección Académica, la Subdirección Administrativa y el Departamento de Contabilidad. Con el reporte de referencias de Control Escolar arma la relación de pago
de exámenes extraordinarios por carrera, el concentrado por profesor y las etiquetas para sobres. Detalle en `docs/PAGOS_EXAMENES.md`.

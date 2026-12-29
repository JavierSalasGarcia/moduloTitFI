# Casos del cuaderno con QR

La Subdirección Académica anota en papel, en hojas que llevan un código QR distinto cada una. La persona del caso (alumno o profesor) lo
escanea, entra con su cuenta y envía desde ahí su oficio. El caso se abre solo si no existía y queda en «Seguimiento de casos» (módulo
`Asuntos`, migración 151). **Las coordinaciones no participan:** el caso ya pasó por ellas antes de llegar a la Subdirección (2026-12-29).

## Qué hace la persona

1. Escanea el QR (`/public/fila/sa/reg.php?SA-…`) y entra a Traza FI.
2. Escribe el asunto, qué pasó y qué solicita. Sus datos salen de su perfil. Puede agregar evidencias.
3. Revisa el oficio en PDF, dibuja su firma en pantalla y lo envía. También puede subir uno ya firmado.
4. Con el mismo QR ve después el estado del caso, las notas y los archivos de la Subdirección con su fecha, y lo que ella envió.

Límite: 5 envíos al día por persona. Código: `OficioPersona.php`, `OficioPersonaPdf.php`, vistas `oficio.php`, `persona.php` y `_oficio.php`.
La huella del PDF firmado se guarda en `firma_autografas` con `contexto = 'asuntos'`; `/verificar-pdf` no muestra el folio del caso.

## Quién ve qué

| Situación | Qué ve al abrir el QR |
|---|---|
| Hoja impresa sin caso | La plantilla del oficio |
| Caso abierto, persona sin vínculo | Solo la plantilla, sin decirle que ya hay un caso |
| Envió oficio y falta confirmarla | Lo que ella envió |
| Confirmada, o el caso se abrió con su oficio | Estado, notas y archivos de la Subdirección con fecha, y lo suyo |
| Folio desconocido, dado de baja o caso cerrado sin vínculo | «Página no encontrada» |

- Tener la hoja no basta para ver notas: por eso, si el caso ya existía, quien lo lleva confirma o descarta a la persona en la ficha
  («Personas del caso con cuenta»). También puede agregar a alguien sin esperar su oficio.
- Nadie ve lo que envió otra persona del mismo caso.
- «Solo para la Subdirección» (`reservada`) oculta una nota con sus archivos a la persona del caso. Se marca al guardarla o después.
- Las notas anteriores al 2026-12-29 también las ve la persona cuando se confirma; la ficha dice cuántas son antes de confirmar.
- El vínculo es por cuenta (`asunto_expediente_personas`), nunca por nombre.

Avisos con `PorHacer`: a quien lleva el caso cuando llega un oficio, y a la persona cuando hay una nota visible. El texto es genérico.

## Hojas impresas

El sitio solo acepta oficios de hojas que imprimió la oficina: guarda la huella SHA-256 de cada folio en `asunto_folios_impresos`, nunca el
folio. Después de imprimir un lote: `python tools/sa/registrar_folios.py <folios_….txt>`. Otra oficina se activa con `recibe_oficios` en
`app/config.php`.

## Samy

- **Foto de la hoja** (`POST /api/asistente/casos/hoja`): la guarda en el caso de su QR, y si no existía lo abre.
- **Evidencias:** tiene acceso completo, por decisión del responsable. Las trae por MCP (`trazafi_abrir` con `archivo: true`).
- **Vigilancia:** `GET /api/asistente/casos` agrega `oficio` (id del último evento de oficio), `por_confirmar`, `hoja` (el caso es de una hoja
  impresa) y `habiles_abierto`. Con eso
  avisa de oficios nuevos y, una sola vez, de casos con 5 días hábiles sin oficio.
- Samy no se publica ni se versiona; su manual es local.

## Prueba

`python tools/prueba_casos_qr.py` contra una **copia** local del sitio y de la base (se niega con otra cosa). Las opciones están en el archivo.

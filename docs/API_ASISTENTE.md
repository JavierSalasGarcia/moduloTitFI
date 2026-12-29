# API del asistente personal (solo lectura)

`GET /api/asistente/resumen` con `Authorization: Bearer <llave>`. Código: `app/Modules/Notificaciones/ApiResumen.php`,
atendido en `App::run` antes del router.

- Solo acepta llaves de `oficios_api_tokens` cuyo nombre sea `Samy` (se crean y revocan como las de `docs/OFICIOS_API.md`).
- Devuelve `notificaciones` (sin leer, 30 días, de la persona dueña de la llave y de sus otras cuentas: ids en el ajuste
  `api_asistente_cuentas_<id del dueño>`, separados por coma; sin repetidas) y `oficios_por_firmar` (solo si esa persona
  es quien firma por la Subdirección Académica). No marca nada como leído ni escribe datos del sitio.
- Cada consulta queda auditada como `api_asistente_resumen`.

## Abrir un caso: `POST /api/asistente/casos`

Misma llave; su dueño debe estar en `asuntos.oficinas.SA.gestores`. `multipart/form-data`: `asunto` (≤500), `descripcion`
(≤2000, se cifra como avance), `personas` (JSON de nombres), `proximo` (AAAA-MM-DD, opcional) y `archivo` (PDF o DOCX,
opcional). El caso queda visible solo para el dueño y sus otras cuentas, se audita como `api_asistente_caso` y responde
`folio` y `url`. Código: `app/Modules/Asuntos/ApiCasos.php`.

## Seguimiento por número corto

El número de un caso es su `id` (se ve en Seguimiento, en la ficha y en el aviso de fecha cumplida).
`GET /api/asistente/casos` (abiertos), `GET /api/asistente/casos/{n}` (últimos cuatro avances) y
`POST /api/asistente/casos/{n}/avances` (`texto` y/o `proximo`). Solo casos donde alguna cuenta del dueño tiene acceso.

Cada caso trae además `oficio` (id del último evento de oficio enviado desde el QR, o nulo), `hoja` (tiene hoja impresa), `por_confirmar` y `habiles_abierto`. Los avances
admiten `reservada=1` (la persona del caso no los ve).

`POST /api/asistente/casos/hoja` (`folio`, `archivo` con la foto, `texto`, `reservada`): guarda la foto en el caso de esa hoja, o lo abre.
Rechaza folios que no son del cuaderno, dados de baja o de casos ajenos. `docs/CASOS_DEL_CUADERNO.md`.

## Tickets de oficios recibidos

Un ticket es un expediente de la oficina `OF` (`asuntos.oficinas`), con la misma numeración que los casos.
`POST /api/asistente/casos` con `tipo=ticket`; tanto al abrir como en `…/{n}/avances` admite `archivos[]` (hasta 15, con las
extensiones y el tamaño de `archivos` en la configuración) y `compartir=1`, que da acceso a las cuentas del ajuste
`api_asistente_comparte_<id del dueño>`. Los avances admiten `estado`: `en_seguimiento`, `en_espera` (enviado a la
secretaría) o `cerrado` (ya se envió por la plataforma externa).

## Buzón cifrado: `POST /api/asistente/buzon`

Para que un dispositivo de la persona (su teléfono) le deje mensajes a su asistente, que corre en una computadora sin
dirección pública. Código: `app/Modules/Notificaciones/ApiBuzon.php`, atendido en `App::run` antes del router.

- `POST /api/asistente/buzon` con la llave «deja» y `{"cargas": ["<base64>", …]}` (hasta 100 mensajes de 2000 caracteres).
- `POST /api/asistente/buzon/recoger` con la llave «recoge»: entrega todo lo guardado y vacía el buzón.
- Las llaves no están en `oficios_api_tokens`: son dos textos al azar cuya huella SHA-256 se guarda en los ajustes
  `buzon_asistente_deja` y `buzon_asistente_recoge` (se ponen con `subir.py php`). Sin esos ajustes el buzón no existe.
  La llave del teléfono solo sirve para dejar; no abre ninguna otra parte del sitio.
- Los mensajes llegan cifrados de extremo a extremo (el sitio no tiene la clave) y se guardan como texto opaco en
  `storage/buzon_asistente/cola.txt`, fuera de `public_html`, solo hasta que se recogen; como mucho 5000.
- Sin llave válida responde «no encontrado», como cualquier dirección inexistente. No escribe en la base.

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

## Tickets de oficios recibidos

Un ticket es un expediente de la oficina `OF` (`asuntos.oficinas`), con la misma numeración que los casos.
`POST /api/asistente/casos` con `tipo=ticket`; tanto al abrir como en `…/{n}/avances` admite `archivos[]` (hasta 15, con las
extensiones y el tamaño de `archivos` en la configuración) y `compartir=1`, que da acceso a las cuentas del ajuste
`api_asistente_comparte_<id del dueño>`. Los avances admiten `estado`: `en_seguimiento`, `en_espera` (enviado a la
secretaría) o `cerrado` (ya se envió por la plataforma externa).

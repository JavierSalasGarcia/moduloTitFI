# API del asistente personal (solo lectura)

`GET /api/asistente/resumen` con `Authorization: Bearer <llave>`. Código: `app/Modules/Notificaciones/ApiResumen.php`,
atendido en `App::run` antes del router.

- Solo acepta llaves de `oficios_api_tokens` cuyo nombre sea `Samy` (se crean y revocan como las de `docs/OFICIOS_API.md`).
- Devuelve `notificaciones` (sin leer, 30 días, de la persona dueña de la llave y de sus otras cuentas: ids en el ajuste
  `api_asistente_cuentas_<id del dueño>`, separados por coma; sin repetidas) y `oficios_por_firmar` (solo si esa persona
  es quien firma por la Subdirección Académica). No marca nada como leído ni escribe datos del sitio.
- Cada consulta queda auditada como `api_asistente_resumen`.

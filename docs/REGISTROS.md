# Registros por fechas (`/registros`, módulo `Registros`)

Vista de la administración y del Subdirector Académico (`PadronController::puedeValidar`) con cuántos alumnos y profesores se registraron
entre dos fechas, por día, semana o mes. Solo totales: nunca nombres ni correos. Sin migración ni acciones; por MCP se lee con
`trazafi_abrir registros?desde=AAAA-MM-DD&hasta=AAAA-MM-DD&agrupar=dia`.

- **Qué es un registro:** cuenta activa con fila en `cuenta_verificacion` (la persona la creó o la activó), en la fecha de esa fila. No cuentan
  las que solo dio de alta la administración ni las de egresado externo. Profesor: ficha en `profesores`, rol `profesor` o declaración; alumno:
  rol `alumno`; el resto no se cuenta. El tipo es el de hoy, no el del día del registro.
- **Decisión del responsable (2026-12-29):** el sitio no guarda ni pregunta por qué medio llegó cada persona, ni registra difusiones. Él lleva
  aparte esa relación y la compara con las fechas de aquí. No agregarlo.

Prueba (solo local): `php tools/prueba_registros.php`.

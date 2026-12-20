# Cuentas con el correo sin verificar

Una cuenta cuyo correo no se ha verificado (`cuenta_verificacion.verificado_en` vacío) no ve documentos ni trámites en ningún módulo,
porque muchos se reconocen por el correo: quien se registrara con el correo de otra persona vería los suyos.

- `AccessControl::sinDocumentos()` dice si la sesión está en ese caso. `Router` lo aplica antes de entrar al módulo: si la clave está en
  `AccessControl::CON_DOCUMENTOS` (o la ruta en `RUTAS_CON_DOCUMENTOS`) muestra `errores/sin_verificar` con los pasos. **Un módulo nuevo
  con documentos o trámites de personas se agrega a esa lista.**
- Las rutas públicas (verificar un folio, enlaces con código aleatorio) siguen igual.
- `Pendientes`, `PorFirmar` y el resumen de Inicio no listan nada para esas cuentas.
- Siguen disponibles: inicio, avisos y eventos, enlaces, planes de estudio, perfil y verificación. No pueden escribir.
- Pasos (franja superior, página de aviso y `/cuenta/verificar`): pedir el código, buscarlo también en spam, capturarlo; si el correo está
  mal, escribir a la Subdirección Académica. El plazo de 7 días no cambia.
- Con «Entrar como…» la administración ve y actúa aunque la persona no haya verificado: `AccessControl::pending()` es falso en ese caso.

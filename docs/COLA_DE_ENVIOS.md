# Envíos masivos en segundo plano y caché por petición

## Notificaciones push: cola escalonada

Todo push pasa por `Push::aUsuarios()`. Al terminar la petición, `App\Core\Despues` envía primero la respuesta
(`litespeed_finish_request`). Después, `Push::despachar()` guarda lo pedido como un **lote** en `push_cola`
(migración 118) y `ColaPush::procesar()` manda lo que ya toca, en tandas de 40, durante unos 25 segundos.

- **Escalonamiento:**
  - Si el lote llega a 500 personas suscritas o menos, todo sale de inmediato.
  - Si llega a más, se reparte por la inicial del apellido paterno (A, B, C… Ñ… Z, y al final los nombres sin letra
    reconocible). Entre un grupo y el siguiente pasan 5 minutos.
  - Ajustes, que se editan con `subir.py php`: `push_umbral_escalonar` (500) y `push_minutos_entre_grupos` (5).
  - No se ordena por fecha de reinscripción.
- **Inicial del apellido:** se toma `profesores.apellido1` si la cuenta está ligada al directorio. Si no, se toma del
  nombre de la cuenta, que se registra como «Nombre(s) Apellido1 Apellido2»: la penúltima palabra, sin «de», «la» ni
  «del».
- **Reintentos:** un fallo temporal se reintenta a los 2, 4, 8 y 16 minutos. Al quinto fallo queda como «fallido».
  Si el navegador responde 404 o 410, la suscripción se borra y la notificación queda como «descartado».
  Una tanda que quedó «enviando» más de 10 minutos vuelve a la fila.
- **Quién procesa lo pendiente:**
  - La petición que creó el lote.
  - Cualquier visita al sitio, a lo más una vez por minuto (`ColaPush::alPasar()` en `App::run`).
  - El cron opcional del hosting:
    ```
    curl -s https://fingenieria.mx/notificaciones/envios/procesar > /dev/null
    ```
    Es una ruta pública que solo responde «ok» y procesa a lo más una vez cada 30 segundos.
- **Privacidad:** el texto del push se borra de la cola al enviarse. Las filas se eliminan a los 60 días.
- **Avance:** en `/notificaciones/envios/avance` (menú ADMINISTRACIÓN → «Envíos de notificaciones», solo
  administración) se ven, por envío, las personas, las enviadas, las pendientes, las fallidas y la hora del siguiente
  grupo.

## Qué ya no hace esperar a quien publica

- **Avisos oficiales:** `AvisoController::notificar()` calcula quién puede ver el aviso, recorriendo a todas las
  personas suscritas, después de responder.
- **Fechas de reinscripción:** al subir el CSV, `Citas::notificar()` solo cuenta a quién avisar. Las notificaciones de
  bandeja y su push se crean después de responder.
- **Eventos:** el push de `Clasificacion::notificarPush()` entra a la cola.

Los correos se siguen enviando uno por uno. No hay correos masivos: los avisos llegan por la bandeja y por push.

## Caché durante la petición

`App\Core\CacheSolicitud` recuerda, solo durante la petición, consultas que se repetían decenas de veces por página:

- `Puestos::cuentasDe`;
- `Autoridades::coordinadorDocencia` y el titular de departamento;
- `Acceso::tiene`;
- `Identidad::correosDeUsuario`.

Cualquier escritura en la base (INSERT, UPDATE, DELETE…), un commit o un rollback la vacía (`GuardPDO` y
`GuardStatement`), así que un cambio de puesto o de concesión se ve en la siguiente lectura. No se comparte entre
personas ni entre peticiones.

`ModuleManager::descubrir()` guarda los manifiestos ya validados en `storage/cache/modulos.php`. Ese archivo se
regenera solo cuando cambia algún `module.json`, `ModuleManager.php` o `Roles.php`.

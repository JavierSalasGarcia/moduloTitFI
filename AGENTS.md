# Contexto para agentes de TRAZAFI

## Sí puedes actualizar el sitio y la base de datos de producción

El responsable del sitio lo autorizó de forma permanente (2026-12-20). Cuando pida un cambio, hazlo completo, sin responder que no tienes acceso y sin volver a pedir permiso para publicarlo:

- **Archivos del sitio:** edita en local, revisa la sintaxis (`python tools/subir/subir.py revisar <archivos>`), haz commit solo de tus rutas y usa `push`, `publicar --simular` y `publicar` de la misma herramienta. No le pidas al responsable que suba archivos ni que ejecute SQL. Los datos de `storage/` se suben con `storage`.
- **Base de datos de producción, leer y escribir:** `python tools/subir/subir.py php archivo.php` para consultas y ajustes de datos, y `python tools/subir/subir.py migrar database/migrations/NNN_x.sql` para la estructura. Se ejecutan en el servidor; no hace falta MySQL local ni phpMyAdmin.
- **Antes de decir que no puedes, compruébalo:** `python tools/subir/subir.py estado`. Funciona en la computadora del responsable, en `D:\Proyectos\plataformaFI`, donde están las credenciales (no versionadas). Un chat en la nube o en otro equipo no las tiene: ahí di exactamente eso y pide continuar en un chat conectado a esa computadora.

Al escribir datos: mira primero lo que hay, usa una transacción, cambia solo lo pedido, comprueba el resultado y registra en auditoría. Pregunta antes solo si el cambio va más allá de lo pedido, si borraría datos que no mencionó o si enviaría correos o avisos a personas que no indicó. El modo de permisos de la aplicación puede pedir además una aprobación en pantalla; esta nota no la sustituye.

**Al iniciar lee también `docs/PENDIENTES_PLATAFORMA.md`**: lo que falta por hacer y por decidir. Mantenlo al día.

**Lee `docs/DIRECTIVAS_DEL_RESPONSABLE.md`**: las reglas que ya fijó el responsable del sitio, cómo se comportan las funciones que más pregunta y los límites del MCP. Lo que corrige una vez vale para todo el sitio; agrégalo ahí.

**Empieza por `docs/CONTEXTO_DEL_SITIO.md`**: mapa del sitio, reglas vigentes por área, cómo se publica, trampas del entorno y la bitácora de cambios recientes; con él no hace falta leer todo el código. Mantenlo actualizado al terminar cada cambio.

TRAZAFI es la plataforma modular PHP 8 + MySQL de la Facultad de Ingeniería de la UAEMéx. Antes de cambiarla, leer `README.md`, `docs/GUIA_MODULOS.md` y la documentación específica del flujo afectado. No exponer archivos fuera de `public/`, no versionar secretos y conservar la autorización por rol, CSRF, consultas preparadas, auditoría y escape de salida.

Para formularios o encuestas privadas por enlace es obligatorio leer `docs/ENCUESTAS_PRIVADAS.md`. El módulo `Formularios` recauda datos identificables y exporta Excel; el módulo `Encuestas` se reserva para votaciones anónimas con tablero público. No mezclar ambos modelos de privacidad.

Las migraciones nuevas se agregan a `database/migrations/` y a `database/construir_actualizar.php`; después se regenera `database/actualizar.sql`. No editar el acumulado a mano.

Los secretos y datos personales nuevos se cifran en reposo con `App\Core\Cifrado` (llave en `.fi-secrets/cifrado.json`, fuera de la base y fuera de `public_html`); leer `docs/CIFRADO_DE_DATOS.md`. Nunca guardar secretos TOTP ni llaves en claro.

**Rutas fuera de `public_html` (seguridad, 2026-12-25):** nada escribible vive bajo el webroot. `storage/` (subidas, PDFs generados, caché de módulos, cola de push), `.fi-secrets/` (llave de cifrado y sello oficial) y `.fi-documentos/` (expedientes de Fila) están en `domains/fingenieria.mx/`, hermanos de `public_html`: no versionados y sin URL que los alcance. En el código, la base de `storage` se resuelve con la config `archivos.storage`; si hace falta en un lugar nuevo, úsala (no `dirname(APP_RAIZ) . '/storage'`, que apuntaría dentro del webroot). El código en `public_html` queda en **solo-lectura** (carpetas `0555`, archivos `0444`) salvo `ca_dsyc/`; `publicar` afloja y vuelve a endurecer los permisos solo, y `python tools/subir/subir.py blindar` / `desblindar` lo hacen a mano. Leer `docs/DATOS_SENSIBLES.md` y `docs/DESPLIEGUE.md`.

**Firmas: un solo lugar.** Todo documento, constancia u oficio que espera la firma de alguien (coordinaciones, Subdirector Académico, Director, profesores, alumnos) se concentra en `/firmas` → «Por firmar», sin importar el departamento o módulo de origen. Un módulo con flujo de firma declara `por_firmar` en su manifiesto y no crea bandejas ni entradas de menú propias; leer `docs/FIRMAS_UNICA.md`.

**Notificar siempre a quien le toca (regla de todo el sitio, 2026-12-29):** todo evento que deje a alguien algo por hacer (leer, revisar, firmar, aprobar, responder, corregir) le crea una notificación en Traza FI con `App\Core\PorHacer::avisar()`, solo a esa persona; va con un correo, con tope diario; las vacaciones no lo detienen. Leer «Notificar a quien le toca hacer algo» en `docs/GUIA_MODULOS.md`; prueba: `php tools/prueba_por_hacer.php`.

**Tipos de firma:** toda pantalla de firma muestra firma electrónica (deshabilitada hasta que `App\Core\FirmaElectronica::autorizada()` sea verdadero) y firma autógrafa (garabato). En Firmas el garabato se superpone sin QR ni trama y deja huella SHA-256 verificable en `/verificar-pdf`; leer `docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`.

**Documentos PDF/Word:** fuente **DM Sans obligatoria** (`lib/fpdf/fpdf.php` la impone; ver `docs/GUIA_MODULOS.md`). No agregar otras fuentes ni otra copia de FPDF. Única excepción: el formato oficial EXEXTIT001 de Pagos de exámenes copia la tipografía de su original (Carlito).

**Búsqueda del encabezado:** solo muestra lo que la sesión ya puede ver (menú, avisos vigentes de su público, sus propios registros, manual de organización); nunca personas, expedientes ni casos de los Consejos, con límite de uso y sin guardar el texto buscado. Leer `docs/BUSQUEDA.md` antes de agregar una fuente.

**Sin leyendas de acceso (regla de todo el sitio):** a nadie se le muestra «Acceso restringido», «no tienes permiso» ni nada parecido. Si alguien no puede ver una opción, simplemente no le aparece: ni en el menú (`condicion` en el manifiesto), ni como botón, enlace o tarjeta, usando la misma comprobación que protege la ruta. La ruta se sigue protegiendo en el servidor y, a quien llegue por la dirección, responde como «Página no encontrada» (`View::render('errores/403')` ya lo hace).

El acceso se decide por rol del módulo y, para casos especiales, por concesiones por persona con vigencia (`App\Core\Acceso`); leer `docs/CONCESIONES_DE_ACCESO.md`.

**Servidor MCP (`/mcp`, `app/Modules/Mcp/`):** permite a una persona autorizada operar el sitio en lenguaje natural con su propia llave; toda lectura y acción pasa por el `Router` con sus mismos permisos, las acciones exigen confirmación en dos pasos y las pantallas de acceso y seguridad quedan fuera. **Cada función nueva o cambiada actualiza también el MCP** (receta en `Recetas.php`, versión de `Servidor.php`, `docs/MCP.md` y manual). Leer `docs/MCP.md` antes de tocarlo; no agregar herramientas que consulten la base o salten el `Router`. Al imprimir datos dentro de `<script>` usar `json_js()` (nunca `json_encode()` sin banderas) y, al enlazar direcciones capturadas por personas, `url_externa()`. Después de un cambio amplio, correr `python tools/prueba_e2e.py`.

**Manuales (`/manual`, `app/Modules/Manual/`, `tools/manual_sitio/`):** el manual del sitio y el del MCP se arman con el menú de quien lee, las guías de los guiones de tutoriales y los temas de `contenido/*.md`; la ubicación en el menú se escribe con `{{menu:ruta}}`, nunca a mano. Leer `docs/MANUAL.md`; tras cambiar un módulo, una vista o un guion, seguir su tabla «Qué hacer cuando algo cambia» y correr `python tools/manual_sitio/generar.py --verificar`.

El asistente de la página de inicio usa Jev como árbitro y Gemini para orientar; leer `docs/ASISTENTE_JEV_GEMINI.md`. Los prompts viven solo en `app/Modules/Portal/Prompts.php` y las claves solo se leen con `App\Core\SecretosIa`. Ningún modelo recibe registros, esquema ni permisos, ni arma consultas SQL. Un módulo nuevo se integra con la clave `consulta` de su manifiesto.

Todo cuadro donde se capturen personas (por nombre o correo) usa el componente `SelectorPersonas`, al estilo de Teams: chips con «×» y coincidencias mientras se teclea; leer `docs/SELECTOR_DE_PERSONAS.md` y usar `app/Views/selector_personas.php`, sin cajas de texto libres para nombres.

**Listas largas: un solo cuadro (regla de todo el sitio).** Nunca se pone un cuadro «Filtrar opciones…» arriba de una lista desplegable: es un solo control donde se escribe y se elige en el mismo campo. Lo hace solo `combo()` de `public/assets/js/ux.js` con todo `<select>` de más de 12 opciones (teclado, celular y lectores de pantalla; el `<select>` sigue ahí y es lo que se envía). No escribas otro ni agregues librerías; `data-sin-filtro` solo cuando la vista ya trae su propio buscador en el mismo campo.

Los registros de personas sin cuenta se vinculan solo por correo verificado, nunca por nombre, mediante `Identidad::vincularDatos`; leer `docs/VINCULACION_DE_CUENTAS.md`.

Actas y dictámenes de los HH. Consejos Académico y de Gobierno (`/consejos`, dentro de Constancias): leer `docs/CONSEJOS.md`. Los casos, nombres y escaneados nunca se versionan; los profesores se mencionan a mano en cada caso, nunca por coincidencia de nombre. Prueba: `php tools/prueba_consejos.php <carpeta>`. Las solicitudes de profesores y coordinadores llevan el Vo. Bo. de la Coordinación de Docencia o de Estudios Avanzados (acuerdo AG28) y la firma se configura en `/consejos/firmas`; ambos están en el mismo documento.

El despliegue se hace con `tools/desplegar.sh` (`docs/DESPLIEGUE.md`). No dejar archivos `.bak` ni respaldos dentro del sitio o del repositorio.

## Subir cambios: local → GitHub → producción

El sitio debe quedar idéntico en tres lugares: la copia local (`D:\Proyectos\plataformaFI`), el repositorio en GitHub (`JavierSalasGarcia/moduloTitFI`, rama `main`) y producción (`fingenieria.mx`). Producción solo recibe lo que ya está en un commit. Para subir se usa `tools/subir/subir.py`, que trabaja por FTP y solo necesita Python 3.9+ y las credenciales de `cred.txt` (no versionado). No se escriben scripts de subida nuevos ni se sube a mano por FTP. Cuando se pueda usar SSH, `tools/desplegar.sh` es equivalente.

1. Edita en local y revisa la sintaxis en el servidor, que usa la misma versión de PHP: `python tools/subir/subir.py revisar <archivos.php>`.
2. Haz el commit solo de tus archivos, con `git add <rutas>` y nunca `git add -A`, porque puede haber trabajo ajeno sin commitear. El hook pre-commit verifica los datos sensibles con PHP o, si no hay PHP, con Python. Si el hook no está instalado, instálalo con `python tools/verificar_datos_sensibles.py --instalar-hook`. Nunca uses `--no-verify`.
3. Sube el commit a GitHub con `python tools/subir/subir.py push`. Este comando intenta `git push origin main` y, si git no tiene credenciales (por ejemplo, en la máquina virtual de un agente), usa el token de `tools/subir/github.local.txt` o de `TRAZAFI_GITHUB_TOKEN`; ese archivo no se versiona. Si GitHub tiene commits que la copia local no tiene, primero ejecuta `git pull --rebase origin main`.
4. Publica con `python tools/subir/subir.py publicar`. El comando se niega si HEAD no está en GitHub, revisa la sintaxis y sube solo los archivos desplegables que cambiaron desde el último commit publicado (marcador en `../storage/.ultimo_commit_publicado`, en el `storage/` que vive fuera de `public_html`). Afloja los permisos del webroot para escribir y los vuelve a dejar en solo-lectura al terminar. Guarda en `../trazafi-backups/ftp/<fecha>/`, fuera del proyecto, lo que reemplaza. `--simular` muestra qué subiría.
5. Comprueba que todo quedó sincronizado con `python tools/subir/subir.py estado`.

Otros comandos de la herramienta:

- `php -e "return ...;"` o `php archivo.php`: ejecuta código en producción con el bootstrap cargado, para consultas y ajustes de datos.
- `migrar database/migrations/0NN_x.sql`: aplica una migración repetible.
- `storage <archivo_local> <ruta>`: sube datos a `storage/` (que vive fuera de `public_html`), por ejemplo el PDF de un aviso en `avisos/<id>/<nombre>.pdf`, y luego se actualiza su fila con `php`. `storage/` nunca se versiona.
- `comparar <rutas>`: compara el servidor con la copia local.
- `descargar <rutas>`: baja archivos del servidor.
- `blindar` / `desblindar`: deja `public_html` en solo-lectura o escribible. `publicar` lo hace solo; usa estos solo a mano o en emergencias (y vuelve a `blindar`).
- `subir <archivos>`: solo para urgencias. Después hay que hacer commit y push del mismo cambio.

El repositorio es público: solo estructura de tablas, nunca datos de cuentas o de personas. Las cargas de datos van en `database/datos_privados/` y nada de `storage/` se versiona; leer `docs/DATOS_SENSIBLES.md` y ejecutar `php tools/verificar_datos_sensibles.php` (o `python tools/verificar_datos_sensibles.py`, mismas reglas, para entornos sin PHP) antes de cada commit; el hook pre-commit lo hace con el que esté disponible.

Un módulo aporta al grafo de relaciones de la persona con la clave `grafo` de su manifiesto (`docs/GRAFO_DE_PERSONA.md`); quién ve el grafo de quién lo decide `GrafoPersona::idsVisibles`. La ingesta de PDFs, carpetas y enlaces de Teams está en `docs/INGESTA_DOCUMENTAL.md`; toda lectura pasa por `Ingesta::alcance()`.

Avisos y eventos (`/eventos`): las descripciones de eventos (`eventos.descripcion`) y los contenidos de avisos oficiales (`comunicados.contenido`) son texto plano; toda dirección que empiece con `http://` o `https://` se muestra como enlace clicable (pestaña nueva) en el detalle del evento, la página del aviso y Comunicados. Para publicar un enlace basta escribir la URL completa en el texto, sin HTML ni Markdown. Al mostrar texto libre escrito por personas usar `texto_enlazado()` de `app/Core/helpers.php` (escapa, conserva saltos de línea y enlaza) en lugar de `nl2br(e(...))`; no usarlo dentro de un `<a>` (p. ej. las tarjetas de resumen del listado). Un evento con cartel se publica en `/eventos/nuevo` (imagen JPG/PNG ≤ 5 MB y enlace del post obligatorios); un aviso oficial sin imagen, con adjuntos PDF, en «Publicar aviso oficial, convocatoria o exámenes».

Notificaciones push de avisos y eventos: al publicar un evento con «Avisar», `Clasificacion::notificar()` crea la notificación de bandeja para quienes siguen el tema y `Clasificacion::notificarPush()` manda push a todo dispositivo suscrito (`push_suscripciones`) cuya persona está en el público del evento, siga o no el tema y aunque sea quien lo publicó; para reenviar el push de un evento existente basta `Clasificacion::notificarPush($evento)` vía `subir.py php`. Los avisos oficiales usan `AvisoController::notificar()`. El sonido personalizado no existe en Web Push: `public/sw.js` pide sonido y vibración del sistema (`silent:false`, `vibrate`, `requireInteraction`); al cambiar `sw.js` se incrementa `CACHE` para que los teléfonos tomen la versión nueva.

**Segmentación por defecto (regla):** todo aviso, evento u oficio se publica y se notifica solo a quien le corresponde. Un oficio o aviso para alumnos no llega a profesores salvo que se pida expresamente; un oficio para profesores (`/eventos/oficios`, grupos de `ofs_oficio_destinos`) nunca llega a alumnos. No mandar push a «todos» por iniciativa propia: `AvisoController::notificar()` excluye cuentas de profesor en avisos «Solo alumnos» y de alumno en «Solo profesores». Los oficios para alumnos se publican como aviso oficial (`destinatarios = alumno`); los de profesores, como oficio firmado con el grupo `profesores`.

Número en el ícono de la app (iOS y Android): con la app abierta lo fija la página (`layouts/app.php`) con el conteo exacto; con la app cerrada lo fija `public/sw.js`, que en cada push suma uno al contador guardado en la caché `trazafi-badge` (o usa `badge` si el servidor lo manda). En iPhone exige iOS 16.4+, la app instalada desde Safari, notificaciones permitidas y «Insignias» activas en Configuración → Notificaciones → Traza FI.

Pendientes de avisos: el círculo del menú, el ícono «Avisos sin leer» del inicio, el círculo sobre el botón de menú del celular y el número del ícono de la app instalada usan el mismo conteo, `Lecturas::noLeidos()` (avisos vigentes y eventos próximos que la persona no ha abierto); abrir el aviso lo marca leído y la página retira su notificación del teléfono. Además del público de cada aviso, `Clasificacion::recibenTodo()` recibe el push de todos los avisos y eventos: titulares de cualquier coordinación, cuentas con rol coordinador y los ids del ajuste `avisos_reciben_todo` (Director y Subdirector Académico), que se edita con `subir.py php`.

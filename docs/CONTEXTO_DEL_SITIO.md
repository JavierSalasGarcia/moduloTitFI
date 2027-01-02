# Contexto del sitio (TRAZAFI) para empezar un chat sin leer todo el código

Documento de arranque para una IA (o persona) que va a modificar el sitio. **Léelo primero**; después lee solo la guía del módulo que
toques (tabla del §7). **Lee también `docs/PENDIENTES_PLATAFORMA.md`** (lo que falta y lo que está por decidir). Actualízalo al terminar cualquier cambio que altere navegación, permisos, reglas o archivos clave.
Última actualización: 2026-11-23 (recoge todos los cambios hechos en la sesión de noviembre de 2026).

## 1. Qué es y cómo está armado

- PHP 8 + MySQL, módulos en `app/Modules/<Modulo>/` con manifiesto (`module.json` o `module.php`): `clave`, `roles`, `menu`, `rutas`,
  `consulta` (catálogo para la búsqueda y el asistente), `pendientes`, `por_firmar`, `vinculacion`, `grafo`. Contrato: `docs/GUIA_MODULOS.md`.
- Núcleo en `app/Core/` (Auth, Database, ModuleManager, InterfaceUi, Router, Audit, AccessControl, Cifrado, Titulos, PorFirmar…).
- Diseño común: `app/Views/layouts/app.php` (encabezado, buscador, menú lateral, migas, h1). Estilos `public/assets/css/app.css` y
  `ux.css` (accesibilidad y móvil); comportamiento común `public/assets/js/ux.js`; service worker `public/sw.js`.
- Sitio en producción: fingenieria.mx. Reglas de seguridad: consultas preparadas, CSRF, roles, auditoría, escape de salida, datos
  personales cifrados (`docs/CIFRADO_DE_DATOS.md`). El repositorio es **público**: nunca datos de personas en commits.

## 2. Cómo se publica (siempre así; no escribir scripts de subida)

1. Editar en local (`D:\Proyectos\plataformaFI`). 2. `python tools/subir/subir.py revisar <archivos.php>` (sintaxis en el servidor).
3. `git add <rutas>` (nunca `-A`; hay archivos ajenos sin versionar) y `git commit` con la línea `Co-Authored-By` de la sesión.
4. `python tools/subir/subir.py push` → `publicar` → `estado` (los tres deben quedar iguales: local, GitHub, producción).
5. Migraciones: archivo en `database/migrations/NNN_*.sql` + registro en `database/construir_actualizar.php` + `php database/construir_actualizar.php`
   (regenera `actualizar.sql`) + `python tools/subir/subir.py migrar database/migrations/NNN_*.sql`. Última: `085_puestos_pendientes.sql`.
6. Consultas en producción (solo lectura, para diagnosticar): `python tools/subir/subir.py php -e 'return \App\Core\Database::todas("SELECT …");'`.
   La tabla de auditoría no se llama `auditoria`; si cruzas correos entre tablas, usa `COLLATE utf8mb4_unicode_ci`.

Trampas de entorno (Windows): el PHP local **no tiene mbstring** (no ejecutes vistas con `mb_*` en local; usa `php -l`); en heredocs de
Bash/Python se **pierden las barras invertidas** (`\App\…`, `\b`, `\1`): escribe esos archivos con la herramienta Write o arma las `\` con
`chr(92)`; no lances `python -` sin script (abre un REPL y bloquea); los archivos mezclan LF/CRLF, respeta el que ya tengan.

**El MCP va al día con el sitio (regla, 2026-12-23).** Toda función nueva o cambiada se revisa también en `app/Modules/Mcp`: una tarea
de varios pasos lleva su receta en `Recetas::todas()`, se sube la versión de `Servidor` y se actualizan `docs/MCP.md` y el manual
del MCP. Escribir por MCP siempre pide confirmación y nunca permite más que la cuenta dueña de la llave.

## 3. Navegación y menú (dónde se decide qué ve cada persona)

- `ModuleManager::menu()` toma las entradas de cada manifiesto filtradas por rol, concesión y `condicion`. `InterfaceUi::menu()` las
  reparte en **grupos** según el primer segmento de la ruta: Inicio, Trámites y seguimiento, Titulación, **Constancias**, **Consejos**,
  Avisos y agenda, Fila, Comunidad, Concursos, Recursos (grupo por omisión: cuidado, es un «cajón») y Administración.
  `InterfaceUi::NAMES` renombra las rutas de un solo segmento. El campo `grupo` de una entrada crea subtítulos dentro del grupo.
- **Menú lateral** (`layouts/app.php`): un grupo con varias opciones es un **acordeón** (`<details class="nav-grupo">`) con su icono y sus
  opciones secundarias; con una sola opción, enlace directo. Se abre solo el grupo activo. Las páginas `seccion/<slug>` siguen existiendo
  (migas de pan) pero ya no estorban en el menú.
- **Sin leyendas de acceso**: lo que alguien no puede ver no le aparece (menú, botones, enlaces); por la dirección responde «Página no encontrada» (`View::render` convierte `errores/403`). Ver `AGENTS.md`.
- **Orden**: todo el menú va alfabético en cada nivel por el nombre que se ve (sin acentos ni mayúsculas, `InterfaceUi::claveAlfabetica`), salvo las tres primeras del menú, fijas: «Inicio», «Mi perfil» y «Notificaciones»; ningún nombre se repite entre niveles (grupo, combo, subtítulo, entrada): si chocan, `InterfaceUi::TITULOS_MENU` renombra la entrada. «Avisos y agenda» reúne Avisos y eventos, Oficios, Mi agenda y Auditorios y salas; en un mismo nivel las entradas sueltas y los combos se intercalan, y dentro de un bloque las entradas sin subtítulo van antes de los subtítulos.
- **Titulación y Recursos** (`directo` en `InterfaceUi::GRUPOS`): en el menú lateral son acordeón de tres niveles (grupo → combo → subcombo → entradas) y su página de tarjetas con descripción (`seccion/<slug>`) se abre con «Ver todo, con descripciones». Tres niveles: combo → subcombo → entrada, asignados en `InterfaceUi::NIVELES` (por ruta; `recursos/*` para los recursos dinámicos) y en orden alfabético en cada nivel, sin distinguir acentos. Una entrada nueva sin fila en `NIVELES` queda suelta al inicio: agregarla ahí (combo, subcombo, descripción).
- **Centros con pestañas** (`App\Core\Pestanas`, guía en `docs/GUIA_MODULOS.md` «Pestañas»): varias páginas de una misma tarea son **una sola entrada de menú** y, dentro, una barra de pestañas bajo el título (que pasa a ser el nombre del centro). Cada pestaña aparece solo si su ruta está en el menú de la persona (misma comprobación de roles, concesiones y `condicion`); con menos de dos visibles no hay centro ni barra. Las direcciones no cambian. Centros vigentes: **Mi perfil** (Mis datos · Académico · Avisos y teléfono, como paneles de la misma página con `#p-…`; Seguridad de mi cuenta; Funciones de mi área), **Avisos y eventos** (+ Mi expediente de formación integral, Evidencias por carrera), **Oficios** (Recibidos · Emitir oficio · Archivo de oficios anteriores), **Mi agenda** (Calendario · Reuniones), **Firmas de documentos** (Por firmar · Mis solicitudes · Grupos de firmantes · Grupos de destinatarios · Mi firma · Verificar un PDF), **Constancias** (Constancias firmadas · Pedir una constancia), **Sesiones y actas** (Sesiones · Buscar en las actas), **Directorio** (Titulares y áreas · Estructura académica), **Concursos** (Actuales · Pasados · Gestión) y, en Titulación, «Consultar constancias y registros» y «Capturar y generar constancias». Una página nueva hermana de otra se agrega como pestaña en `Pestanas::CENTROS`, no como entrada de menú suelta.
- **Titulación de licenciatura** y **Obtención de grado** (posgrado) son grupos distintos: otro flujo, otra oficina (Departamento de Titulación / Coordinación de Estudios Avanzados) y otros formatos; ninguna pestaña mezcla uno y otro. Posgrado: «Mi trámite de grado», «Mis asesorados» (director o codirector de tesis) y **Validar trámites de grado** (Trámites por validar · Seguimiento y rezagos · Configuración).
- **Titulación de licenciatura** es un grupo plano (sin combos), una entrada por tarea: **Mi trámite** (Mi trámite · Estado de mi trámite), **Me toca atender** (Mis pendientes · Mis asesorados · Seguimiento de casos · Protocolos por revisar · Mi comité de revisión), **Protocolos** (Recibidos · En curso y registrados · Seguimiento y rezagos), **Validar trámites** (Trámites por validar · Expedientes a Servicios Escolares · Accesos de egresados), **Configuración** (Plazos y ajustes · Comités y estructura · Textos de constancias), «Consultar constancias y registros», «Capturar y generar constancias» y Libros para donación. Los dos de constancias sustituyen a `Titulacion/views/_pestanas.php` (eliminado). En pantalla no se menciona Excel ni libros: se habla de «archivo histórico».
- Ningún grupo usa hoy combos de `InterfaceUi::NIVELES` (solo título, descripción y «-»); fuera de un grupo «directo» se ignora el `grupo` del manifiesto.
- **Grupos del menú** (`InterfaceUi::GRUPOS` y `grupoDe`, 2026-12-12): Inicio · Administración (Ajustes, Personas y permisos, Registro de acciones) · Avisos y agenda (Avisos y eventos, Oficios, Mi agenda, Auditorios y salas) · Comunidad · Consejos · Documentos (Archivo y biblioteca, recursos dinámicos, Mis enlaces, Mi grafo) · Obtención de grado · Gestión de mi área (Seguimiento de casos, Profesores, Formularios, Accesos especiales, Cambios de perfil por validar y Plan de Desarrollo, para quien no los tiene dentro de «Personas y permisos») · Titulación de licenciatura · Trámites (Pedir apoyo, Turnos de atención, Firmas, Constancias; Oficios pasó a «Avisos y agenda» el 2026-12-21). Ya no existen los grupos Fila, Constancias, Concursos ni Recursos: `seccion/<slug anterior>` redirige al grupo nuevo (`SeccionController::ANTERIORES`). Un centro va en el grupo de su primera pestaña visible. «¿A dónde acudir?» salió del menú (el buscador del encabezado lleva a `/busqueda` con Enter). Los avisos por correo dicen «Trámites → Constancias» y «Consejos → Menciones en Consejo».
- **Títulos**: el diseño pone un único h1; las migas muestran solo el camino. `App\Core\Titulos::quitarRepetido` retira de la vista el
  encabezado que repite el h1. Una vista no debe repetir el título (`docs/GUIA_MODULOS.md`, «Títulos de página»).
- **Buscador del encabezado**: campo en el encabezado (lupa en celular, tecla `/` o `\`); al escribir sugiere avisos vigentes
  (`/busqueda/sugerencias`) y accesos del menú; Enter abre `/busqueda?q=`, página de resultados (opciones, registros propios, avisos,
  áreas responsables). Reglas de seguridad en `docs/BUSQUEDA.md`. Para que una pantalla se encuentre, su manifiesto debe tener `consulta`
  con descripción y `palabras`; la ruta también cuenta como texto (`Busqueda/BusquedaController::coincidencias`).
- **Nombres acordados** (no volver a los anteriores): «Presentar un asunto a los Consejos», «Pedir una constancia», «Constancias firmadas»,
  «Pedir apoyo a un área» (tickets), «Comisiones de trabajo» (Comunidad), «Menciones en Consejo», «Buscar en Traza FI».
- **Móvil**: áreas táctiles de 44 px (`ux.css`); el menú hamburguesa y «Salir» se ampliaron. Las tablas `.tabla` se vuelven tarjetas en
  celular salvo con `data-no-cards`; el mejorador genérico de listas se desactiva con `data-no-tools`; el filtro de selects largos con
  `data-sin-filtro`; los formularios con `data-draft` guardan borrador, y con `data-draft-auto` lo hacen siempre y en silencio.

## 4. Reglas de negocio vigentes por área

**Aviso de privacidad**
- Uno solo para todo el sitio: el integral de la UAEMEX (número 05, aprobado el 16 de abril de 2026), en
  `public/assets/docs/aviso-de-privacidad.pdf`. Lo enlazan la entrada, el menú, formularios, concursos y
  `titulacion/licenciatura/blanco/privacidad`. Para actualizarlo se reemplaza ese archivo.
- `/acerca` (pública; menú y entrada): quién crea y opera Traza FI, su trámite de uso oficial y el correo para incidencias
  y mejoras (el remitente `correo.remitente`). Va aparte del aviso oficial.

**Verificación del correo** (`AccessControl`, migración 078)
- Cuenta sin verificar (fila en `cuenta_verificacion` con `verificado_en` vacío): solo consulta; todo POST y toda escritura SQL se rechazan.
- El plazo de 7 días (`PLAZO_DIAS`) arranca la primera vez que ve el aviso (`aviso_plazo_en`; franja de `layouts/app.php` y `cuenta/verificar`).
  La suplantación no lo arranca. Verlo de nuevo no lo reinicia.
- Vencido el plazo, el Router solo permite `cuenta/verificar`, `cuenta/reenviar` y `logout`. No se borra la cuenta; al verificar entra de nuevo.
- Las cuentas sin fila en `cuenta_verificacion` (altas anteriores o de la administración) cuentan como verificadas.
- «Pendientes» avisa de las cuentas de profesor por confirmar a quien puede enlazarlas, incluido el Subdirector Académico.

**Datos de perfil obligatorios** (`Perfil\DatosRequeridos`, aplicado en `Core\Router`; vista `perfil/completar`)
- Se piden a alumnado y profesorado **con el correo verificado**; mientras falte algo, toda ruta privada (salvo `auth` y `seguridad`) lleva a
  `perfil/completar`. Quedan fuera: administración, titulares, operativos, coordinadores sin rol de profesor, egresados externos, cuentas
  sin verificar y la suplantación. Si la base falla (p. ej. sin la migración 075) no se bloquea a nadie.
- Alumnado: género, carrera o programa y, en licenciatura, **semestre más avanzado** (1.° a 10.°) o «Ya concluí mis estudios»
  (`aviso_preferencias.semestre`/`periodo`/`concluyo_estudios`). El semestre se confirma cada periodo escolar. No se exige a quien tiene un
  trámite de titulación en curso o en pausa.
- Profesorado: género, al menos un programa donde imparte (solo si el directorio y `programa_profesores` no dicen ninguno) y, si tiene ficha
  en el directorio, categoría y número de empleado.
- **Solo el alumnado captura una sola vez** (grado, género y carrera), con advertencia en pantalla; el semestre (y «concluí») sí lo
  actualiza. Cambiar lo capturado es una solicitud (`Perfil\Cambios`, tabla `perfil_cambios`, datos y motivo cifrados, una pendiente
  por persona) que valida **la Administración o el Subdirector Académico** (basta uno) en `/perfil/cambios`.
- **El profesorado edita sus datos sin validación**: grado, género, categoría, número de empleado, SNII, PRODEP y los programas
  donde participa (`Perfil\Adscripciones`; las responsabilidades académicas asignadas no se quitan ahí).
- **WhatsApp opcional** (`Perfil\Whatsapp`, tabla `usuario_whatsapp`, migración 126, 2026-12-21): alumnado y profesorado lo registran en «Mi perfil» con casilla de aceptación
  y fecha; cifrado; borrar el número retira el consentimiento. Solo para notificaciones académicas: no va en directorio, búsquedas, exportaciones ni
  «Entrar como», y nunca es obligatorio. Solo lo ve la Subdirección Académica (titular y asistente, no la administración) en Gestión → «WhatsApp registrados» (`/perfil/whatsapp`). Aún no se envía nada por WhatsApp.

**Consejos** (`docs/CONSEJOS.md`)
- Administración, el Subdirector Académico, su asistente y quien tenga la concesión `consejos.gestor` ven «Consejos» y «Buscar en
  las actas» y gestionan (`ConsejosAccess::esGestor`). Los oficios de la Subdirección no se abren a Administración
  (`ConsejosAccess::esDeSubdireccion`). Profesores y coordinaciones ven solo «Presentar un asunto a los
  Consejos» y «Menciones en Consejo».
- Solicitud (profesores/coordinaciones): sin filtro en «Tipo de trámite»; el campo **Solicitud** es solo enunciado (sin listas ni tablas:
  `Html::sinTablasNiListas`, y la barra del editor no ofrece tablas ni listas); no existe el editor de «Documentos y/o antecedentes»: el acta
  siempre dice «Oficio de solicitud» y los anexos se enlistan solos. El **apartado del acta** no lo captura quien solicita: profesor → P,
  coordinación → AG (`SolicitudController::grupoPorDefecto`); la Subdirección lo cambia en la solicitud (`POST consejos/solicitudes/{id}/apartado`)
  o al editar un caso (renumera en el nuevo apartado). En el formulario de caso de la Subdirección, antecedentes sí admite listas y tablas.
- Manual de captura actualizado (`Consejos/views/manual.php`).

**Constancias**
- Menú: «Constancias firmadas», «Pedir una constancia». «Por firmar» salió del menú (va a la bandeja única de Firmas).
- «Constancias firmadas» (`IndiceController`, `Services/Indice`): tabla única, minimalista, solo firmadas, con columnas Departamento, Emisión
  y Firma ordenables. **Cada persona ve solo las constancias que se le extendieron** (`alcancePropio`, `solo_recibidas`): no las que firmó,
  solicitó o emitió su departamento. El nombre de la constancia es el enlace de descarga.
- «Pedir una constancia»: formato libre (sin plantillas), la persona es quien solicita (nombre y correo de su cuenta, sin campos),
  firmantes acotados a titulares de coordinaciones/coordinadores de programa, Subdirector Académico y Director (`Firmantes::paraConstancias`,
  sin buscador), evidencia opcional (tabla `cst_adjuntos`, `Services/Adjuntos`, `AdjuntoController`; una fila nueva solo aparece al elegir archivo).
- El firmante puede **devolver sin firmar pidiendo evidencia o datos** (`FirmaController::devolver`); el solicitante corrige y reenvía.

**Firmas** (`docs/FIRMAS_UNICA.md`): bandeja única «Por firmar» en `/firmas`. Todo flujo de firma declara `por_firmar` en su manifiesto
(`Core\PorFirmar`); registrados: Constancias, Titulación, Posgrado. Lo que llega depende del firmante designado, no del departamento.
Coordinadores y personal ven «Firmas de documentos»; **los alumnos no** (ni «Grupos de destinatarios»; las rutas siguen abiertas por enlace).

**Titulación, quién la ve** (`TitulacionAccess::alumnoElegible`/`veOpciones`, se comprueba en el servidor): el alumnado de licenciatura
desde 7.° semestre (declarado en el periodo vigente) o con estudios concluidos; no pierden el acceso quien ya tiene trámite ni los egresados
externos. Crear un trámite pide confirmación (`views/confirmar_inicio.php`). Quien cursa el último semestre puede iniciar y subir su protocolo
(en «Año de egreso» anota el previsto). Administración ve todas las entradas del módulo y atiende todos los comités, pero **el dictamen lo
firma solo quien encabeza el comité**. Cada actor sigue viendo lo de su ámbito.

**Titulación**: el menú ya no repite «Firmas pendientes», «Posgrado: firmas» ni «Mis constancias» (están en Firmas y en Constancias firmadas).
Los alumnos no ven «Seguimiento de casos» (menú y redirección a «Mis pendientes»); sí «Mi trámite», «Estado» y «Mis pendientes».

**Fila / Plan**: profesores y alumnos ven solo las filas de oficinas con la función configurada (al menos un horario activo, `FilaController::paneles`)
y sin pestañas «Para que yo atienda»; el Plan de Desarrollo salió del menú de profesores y alumnos (`Plan/module.php`).

**Reuniones**: «Convocar reuniones» guarda el borrador siempre (`data-draft-auto`); `/reuniones` es una tabla y las reuniones en borrador,
canceladas, finalizadas o pasadas salen en gris (`.reunion-inactiva`) con la leyenda «(no activa)». Se convocan **en lote** con un **presidente**
(el `organizador_id`; por omisión quien convoca) que fija el horario con el panel de coincidencias; las personas marcan su disponibilidad en una
sola cuadrícula; un correo por persona para todo el lote. Leer `docs/REUNIONES_PRESIDENTE_Y_LOTES.md`.

**Notificaciones / app instalada**: guía «Traza FI en tu teléfono» con los pasos de iOS 26 (botón ⋯ → Compartir → Agregar a pantalla de inicio →
«Abrir como app web») y un paso 3 que diagnostica y prueba el número del icono. Insignia: con la app abierta la fija la página
(`layouts/app.php`, conteo exacto del menú, también guardado en la caché `trazafi-badge`); con la app cerrada la fija `public/sw.js`
(`trazafi-v4`), que suma 1 por push. En iPhone requiere iOS 16.4+, app instalada desde Safari, notificaciones permitidas e «Insignias» activas.
Al cambiar `sw.js`, subir la versión de `CACHE`.

**Ajustes → Usuarios** (`Ajustes/views/usuarios.php`): un solo campo de búsqueda ancho con filtro inmediato (sin acentos), tabla con
encabezados ordenables, páginas de 50, tabla real también en celular, y **el nombre abre la edición** de la cuenta (no hay columna Acciones).

**Documentos (PDF y Word)**: todo en **DM Sans** (obligatorio): `lib/fpdf/fpdf.php` (capa sobre tFPDF) sustituye cualquier fuente base; ver
`docs/GUIA_MODULOS.md` («Documentos PDF y Word»). Reglas del oficio nuevo de la Subdirección (aún por construir): serie única `ACAD/FI/{n}/{AAAA}`
con 3 dígitos y reinicio anual (el último usado en 2026 fue el 446), firmante siempre el titular de la Subdirección Académica con su **e.firma del SAT**
(se pide en cada firma y **nunca se almacena**; independiente de la firma electrónica de la Facultad, aún no aprobada), leyenda de `LemaAnual`,
lienzo solo con negritas/cursivas y tabla pegada con Ctrl+V, interlineado sencillo y 0.8 pt después de cada párrafo, destinatarios reutilizables,
QR de verificación.

## 5. Estado observado en producción (2026-11-23), para no volver a investigarlo

- Ingesta (documentos indizados): 0 carpetas, 0 documentos, 0 concesiones. Los casos y dictámenes de los Consejos nunca pasan por la búsqueda.
- «Oficios enviados» (`/oficios`) funciona (tabla y archivos OK) pero hay solo 2 registros de prueba de la Subdirección Académica; la
  secretaria de la Subdirección **no tiene cuenta** (falta usuario Operativo en el departamento Subdirección Académica) y la tabla
  `tit_asistentes` está vacía.
- La vista del grafo de relaciones es más ancha que la pantalla en celular (desplazamiento horizontal); pendiente si molesta.

## 6. Pendientes y decisiones abiertas

La lista vigente está en `docs/PENDIENTES_PLATAFORMA.md`; lo de abajo es el detalle anterior.

- Titulación y Posgrado conservan pantallas de firma propias (se abren desde la bandeja única).
- Las vistas con un h1 propio distinto del título del diseño conservan dos h1 (mejorable para lectores de pantalla).
- Número de insignia exacto con la app cerrada requeriría calcular pendientes por persona en el servidor y mandarlos en cada push.
- Revisar qué más debería ver un alumno en Titulación y el «cajón» Recursos.

## 7. Dónde leer más (solo lo del módulo que toques)

| Tema | Documento |
|---|---|
| Contrato de módulos, títulos de página | `docs/GUIA_MODULOS.md` |
| Consejos (actas, dictámenes, solicitudes) | `docs/CONSEJOS.md` |
| Firmas únicas | `docs/FIRMAS_UNICA.md` |
| Búsqueda | `docs/BUSQUEDA.md` |
| Titulación y Posgrado | `docs/TITULACION.md` |
| Donación de libros y rol Bibliotecario | `docs/DONACION_LIBROS.md` |
| Puestos y relevos (una cuenta por persona) | `docs/PUESTOS.md` |
| Planes de estudio (documentos por asignatura y buscador) | `docs/PLANES_DE_ESTUDIO.md` |
| Fila | `docs/fila.md` |
| Asistente de inicio (Jev/Gemini) | `docs/ASISTENTE_JEV_GEMINI.md` |
| Concesiones de acceso | `docs/CONCESIONES_DE_ACCESO.md` |
| Cifrado y datos sensibles | `docs/CIFRADO_DE_DATOS.md`, `docs/DATOS_SENSIBLES.md` |
| Ingesta de documentos | `docs/INGESTA_DOCUMENTAL.md` |
| Despliegue | `docs/DESPLIEGUE.md` |
| Instrucciones para agentes y flujo de publicación | `AGENTS.md` |

## 8. Bitácora de cambios (sesión de noviembre de 2026)

Orden aproximado; cada línea indica archivos clave.

1. **Consejos**: solicitud sin antecedentes ni apartado, sin tablas/listas en la solicitud, sin filtro en «Tipo de trámite», apartado por rol y
   ajustable por la Subdirección (`SolicitudController`, `AsuntoController`, `Services/Html`, `Services/Plantillas`, `views/solicitud_form|asunto_form|solicitud_ver|_herramientas|_editor_js|manual`).
2. **Menú de Constancias** simplificado y reubicación de Consejos y Titulación a su propio grupo (`InterfaceUi`, manifiestos).
3. **Constancias firmadas** (tabla, orden, solo recibidas, minimalista) y **Pedir una constancia** (libre, firmantes acotados, evidencia, devolución) — migración 069.
4. **Bandeja única de firmas** (`Core/PorFirmar`, `por_firmar`, `docs/FIRMAS_UNICA.md`).
5. **Titulación y Posgrado**: menú depurado; alumnos sin Seguimiento de casos ni Firmas.
6. **Agenda/Reuniones**: orden, borrador siempre guardado, tabla con inactivas en gris (`ux.js`, `Reuniones/views`).
7. **Revisión UX**: renombres, buscador del encabezado, áreas táctiles (`layouts/app.php`, `ux.css`).
8. **Menú principal en acordeón** conservando los iconos (`layouts/app.php`, `ux.css`).
9. **Fila y Plan** para profesores y alumnos.
10. **Títulos sin repetir** (`Core/Titulos`, migas).
11. **Búsqueda**: resultados directos, sugerencias de avisos, límite de uso, sin guardar el texto, palabras clave de Ajustes (`Busqueda/*`, `docs/BUSQUEDA.md`).
12. **Consejos solo para gestores** (`ConsejosAccess`).
13. **App instalada**: guía iOS 26, insignia con la app cerrada, diagnóstico (`Notificaciones/views/guia_app.php`, `public/sw.js`).
14. **Usuarios** (Ajustes): tabla ordenable con filtro inmediato y edición por nombre.
16. **DM Sans en todos los PDF y Word** (`lib/fpdf/*`, `Titulacion/Services/Hoja::renglones`, `Consejos/Services/Word.php`, plantilla del dictamen).
15. Carpeta `consejos/` (material de contexto con datos personales) excluida en `.gitignore`.

### Oficios de la Subdirección Académica (módulo `Oficios`, 2026-11-23)

- Rutas `/oficios/subdireccion*`. Redactan: titular, su asistente y quien tenga `consejos.gestor`; firma solo el titular (`SubdireccionFirma::esSubdirector`).
- **Número de oficio único** `ACAD/FI/{n 3 dígitos}/{AAAA}`: serie `subdireccion` en `tit_oficio_series` (`NumeroOficio::reservar`), compartida con los dictámenes de Consejos y Titulación; reinicia cada año (último 2026 = 446). El número se asigna al **enviar a firma**.
- Cuerpo en lienzo (`oficios-lienzo.js`): solo negritas/cursivas; las tablas se pegan con Ctrl+V (sin controles de tabla). PDF con `OficioPdf` (DM Sans, hoja membretada, QR, leyenda de `LemaAnual`, interlineado 1, 0.8 pt tras párrafo, cargo en mayúsculas en dos líneas, sin línea de firma).
- **Firma con e.firma (FIEL) del SAT**: la .cer/.key/contraseña se procesan solo en el navegador (`oficios-firma.js` + node-forge), se piden en cada firma y nunca se envían ni guardan; el servidor recibe el certificado público y la firma CMS, y la incrusta como PAdES (`Pades`, `Cms`). El RFC del titular se registra cifrado (Configuración) solo para comprobar que la e.firma es suya y **nunca se muestra** ni aparece en el PDF. Independiente de la firma electrónica de la Facultad.
- Kit de confianza: la administración carga los certificados del SAT en Configuración (`ofs_confianza`); `/oficios/confianza` (público) los ofrece con la guía para Acrobat. Sin ellos, Adobe muestra «identidad desconocida».
- Verificación pública por QR: `/oficios/verificar/{código}` (compara además la huella SHA-256 del PDF en el navegador).
- Migración 070. Pendiente real: registrar el RFC del titular y cargar los certificados del SAT; primera firma real a cargo del Subdirector.

#### Firma autógrafa con sello (migración 086, 2026-12-11)

El titular elige en `/firmar` entre e.firma y **firma autógrafa**: garabato (en pantalla o por QR desde el celular) + sello de la Subdirección + trama antialteración + QR, **quemados** en la imagen de cada página del PDF (Ghostscript + GD + FPDF). El sello se carga cifrado en Configuración (no se versiona). Detalle y reglas: `docs/FIRMA_AUTOGRAFA.md`.

#### Destinatarios de los oficios: personas, correos y alumnado (migración 087, 2026-12-11)

El formulario elige destinatarios del catálogo y grupos, personas con `SelectorPersonas` (por nombre o correo, también correos sin cuenta, que ven el oficio al verificar ese correo) y **alumnado por semestre y programa**. El menú «Oficios» (`/eventos/oficios`) ya está abierto a todos los roles. Detalle: `docs/OFICIOS_DESTINATARIOS.md`.

#### Firma de oficios con e.firma (FIEL): contexto técnico para otra IA

Archivos: `public/assets/js/oficios-firma.js` (UMD, usa `vendor/forge.min.js`), `Oficios/Services/{Pades,Cms,OficiosSub,OficioPdf}.php`, `SubdireccionController` (`firmar`, `firmaPreparar`, `firmaGuardar`), vista `sub_firmar.php`.

Flujo (3 pasos, todo con CSRF y solo el titular):
1. En el navegador, `OficioFiel.abrir(.cer, .key, contraseña)` descifra la llave PKCS#8 (la contraseña y la llave nunca se envían ni se guardan; los campos se vacían al salir de la página) y valida vigencia, `keyUsage` y que la llave corresponda al certificado. Envía a `/firma/preparar` **solo el certificado público** (base64 DER).
2. El servidor valida el certificado (vigencia, firma digital, emisor SAT, RFC igual al registrado), arma el PDF final con el sello y `Pades::preparar` añade, como actualización incremental, el campo de firma `/adbe.pkcs7.detached` con 8192 bytes reservados; devuelve el PDF y el `ByteRange`. El navegador firma localmente esos bytes (CMS/PKCS#7 desprendido, SHA-256) con `OficioFiel.firmar`.
3. `/firma/guardar` recibe solo el hex de la firma: `Pades::incrustar`, `Cms::verificar` (parser DER propio + `openssl_verify`), compara la serie del certificado, `Cms::cadena` contra `ofs_confianza` (si hay certificados cargados), guarda el PDF en `storage/oficios_sub/`, actualiza `ofs_oficios` (sha256, cert_serie, cert_nombre, cadena_estado) y audita.

Reglas que no deben romperse:
- La FIEL **no se almacena** y se pide en cada firma; el procesamiento es en el navegador.
- El RFC del titular se guarda cifrado (`Cifrado`, ajuste `oficios_rfc_titular`), solo para comparar; **nunca** se muestra en pantalla ni en el PDF ni en la verificación pública.
- Es independiente de la firma electrónica de la Facultad (aún no aprobada); no mezclar con `Firmas`/constancias salvo la bandeja `por_firmar`.
- Cualquier cambio al PDF después de firmar invalida la firma: el PDF firmado es inmutable; para corregir hay que cancelar y emitir otro.
- Adobe muestra «identidad desconocida» mientras no tenga instalados los certificados raíz del SAT (kit en `/oficios/confianza`); la firma es igualmente íntegra. La verificación pública `/oficios/verificar/{código}` no depende de Adobe.
- Probado con OpenSSL (`openssl cms -verify`) y pyHanko usando un certificado de prueba; **no** con una e.firma real del SAT (pendiente: primera firma real del Subdirector, registrar su RFC y cargar los certificados del SAT en Configuración).
- Dependencia de terceros: node-forge (licencia en `public/assets/js/vendor/forge.LICENSE.txt`).

#### Oficios de la Subdirección → «Avisos y eventos → Oficios» (migración 071)

- Ruta `/eventos/oficios` (módulo Eventos, controlador `Oficios\RecibidosController`): tabla Fecha · Número de oficio (enlace al PDF firmado, `/eventos/oficios/{id}/pdf`) · Asunto, con filtro. Chip «Oficios» junto a «Avisos y eventos».
- Destinatarios (`ofs_destinatarios`): personas o **grupos** (`tipo='grupo'`, `grupo`): `profesores` (todos), `ptc`, `medio_tiempo`, `asignatura`, `tecnico_academico` y `programa:{id}` (uno por programa). Una persona puede ir enlazada a `profesor_id` (directorio) o `usuario_id`; el selector del lienzo sugiere profesores del directorio y los agrega ya enlazados.
- Al **firmar** se llena `ofs_oficio_destinos` (`Destinatarios::indexar`): grupo → clave; persona → usuario o profesor (si no está enlazada, se busca por nombre con `Profesores::porNombre`, solo si hay una coincidencia). La visibilidad se calcula al consultar (`Destinatarios::recibidos`/`leDirige`): cuenta, directorio (`profesores.usuario_id`, así un profesor que se registra después ve sus oficios) y grupos de la persona (rol `profesor`, `profesores.categoria`, `programa_profesores`).
- Límite conocido: «Tiempo completo/medio tiempo/asignatura/técnicos» dependen de `profesores.categoria`, que el profesor captura en «Mi perfil» (al 2026-11-23, 61 de 371 la tienen). Quien no la haya capturado solo verá los oficios de «Todos los profesores» o de su programa.
- Trampa de producción: no usar `? = ''` en SQL (mezcla de intercalaciones); filtrar en PHP.

#### API de Oficios de la Subdirección con token (migraciones 072 y 073, 2026-11-23)

- `POST /api/oficios/subdireccion` (multipart, `Authorization: Bearer ofi_…`) crea el borrador en `ofs_oficios` (y con `enviar=1` lo deja en firma con el número de la serie única); `POST /api/oficios/subdireccion/{id}/adjuntos` agrega anexos. Se atiende en `App::run` antes del router (sin sesión ni CSRF); la API **nunca firma**. Quien tiene el token debe poder redactar (`ApiOficios::puedeRedactar`: titular, asistente en `tit_asistentes` o concesión `consejos.gestor`).
- Anexos: tabla `ofs_adjuntos`, archivos en `storage/oficios_sub/adjuntos/`; se ven y descargan en la ficha (`/oficios/subdireccion/{id}/adjunto/{aid}`) y **no** se unen al PDF firmado. `OficiosSub::comoActor()` fija el autor sin sesión. Tokens: `oficios_api_tokens` (solo huella SHA-256). Detalle: `docs/OFICIOS_API.md`.

### Perfil obligatorio y Titulación por semestre (migración 075, 2026-12-04)

- Reglas en el §4. Archivos: `Perfil/DatosRequeridos.php`, `Perfil/views/completar.php`, `Core/Router.php`, `Titulacion/TitulacionAccess.php`,
  `TramiteController`, `ManualesController`, `ComisionController`, `Eventos/Clasificacion::guardarEstudios`.
- Prueba: `php tools/prueba_perfil_titulacion.php` (revierte todo).
- Al publicar, la migración se aplica **antes** que el código. Pendiente: los guiones de
  `tools/manual_titulacion/` y los manuales PDF aún no contemplan la captura del perfil ni la confirmación. Posgrado no cambió.

### Datos de perfil de una sola captura (migración 076, 2026-12-04)

- Reglas en el §4. Archivos: `Perfil/Cambios.php`, `Perfil/views/{cambios,completar,index}.php`, `PerfilController`, `DatosRequeridos::guardar`.
- Prueba: `php tools/prueba_perfil_titulacion.php`.

### SNII, PRODEP y Cuerpos Académicos (migración 077, 2026-12-04)
- El profesorado contesta **primero** SNII y perfil deseable PRODEP (sí/no; con «sí», fecha inicial y final del
  nombramiento), tanto en la captura obligatoria como al inicio de «Mi perfil» (`Perfil\Reconocimientos`,
  `views/reconocimientos_campos.php`). El profesor los actualiza cuando quiera.
- Se guardan cifrados en `profesor_reconocimientos` (por ficha del directorio o, sin ficha, por cuenta).
- Cuerpos Académicos: el grupo sigue en `firma_grupos`/`firma_grupo_miembros`; `ca_datos` (clave, grado, LGAC, vigencia) y
  `ca_integrantes` (padrón, líder; nombres cifrados) en `Perfil\CuerposAcademicos`. Al enlazarse una cuenta con su ficha entra
  sola a su CA (proveedor `vinculacion`). El líder no se edita desde la interfaz ni amplía permisos.
- Padrones (SNII mayo 2026, PRODEP abril 2026, CA mayo 2026 y actualizaciones de CA-325, CA-92 y CA-65): carga privada y
  repetible en `database/datos_privados/077_*` (no versionada). Quien no está en el directorio de profesores solo figura por
  nombre en su CA y captura sus reconocimientos al registrarse. Correcciones: `077b_correcciones.php`.
- Fichas sin RFC (marca `SINRFC####`, `CargaRrhh::SIN_RFC`): altas desde los padrones. Cuando RR. HH. cargue el RFC se
  reconocen por número de empleado o nombre y la marca se reemplaza. Sin correo en la ficha, la cuenta se enlaza si la
  persona marca «Soy profesor(a)» y RR. HH. confirma; mientras tanto no se le piden datos de alumno. Las funciones de profesor exigen
  correo verificado (`Identidad::verificado`); con correo de alumno no se puede declarar ni enlazar como profesor
  (`docs/VINCULACION_DE_CUENTAS.md`). Los enlaces los confirman administración, responsables de RR. HH. y el
  Subdirector Académico (este sin subir archivos ni cambiar correos). `CargaRrhh::enlazar`
  llama a `Identidad::vincularDatos`.

### Documentos por enviar, checklist y cotejo (posgrado y licenciatura, migración 098, 2026-12-14)

- Los PDF se suben en cualquier orden, sin esperar a capturar los datos, y quedan «Por enviar» (estado `borrador`): el personal no los ve hasta «Enviar a validación». Devolver exige motivo; el estudiante lo ve, sube la corrección y vuelve a enviar. Cada trámite muestra la lista «Documentos que te faltan» (`_checklist.php` en ambos módulos). En licenciatura el protocolo y lo que dictamina la comisión salen de inmediato, en su etapa.
- Posgrado: «Cotejado con el original» por documento (`cotejado_por`/`cotejado_en`); el acta de nacimiento exige confirmar el código QR. Certificados y cédulas (`sube => titulacion` en `Catalogo`) no los sube el egresado: el personal de titulación los carga ya sellados en `/posgrado/copias`. El sínodo se captura como borrador antes del cotejo (se envía a firma después). Menú «Estado de mi trámite de grado» (`/posgrado/estado`). Relación de pago de sinodales EXREC001 desde la validación (ajustes `posgrado_pago_sinodal`, `posgrado_centro_costo`).
- El papel **Apoyo a Grado** se asigna eligiendo la dependencia `apoyo_a_grado` en Ajustes → Usuarios (principal o rol adicional) o como titular en Puestos y relevos.

### Posgrado: formatos en digital, firma con garabato y expediente (2026-12-14)

- La plataforma genera los formatos de `formulariosPosgrado`; nadie descarga, firma en papel y vuelve a subir. Todo firmante (enlace personal, sesión, Coordinación y Dirección) marca en el PDF el recuadro de su firma y dibuja su garabato (`views/_garabato.php`, mismo componente que Titulación; huella con contexto `posgrado` en `/verificar-pdf`). En documentos de varias hojas el recuadro se repite en cada una. La Coordinación ya no firma por lote: abre cada documento (`/posgrado/firmas/{id}`).
- Cada trámite lista sus oficios generados para descargar (`_oficios.php`) y el expediente digital en ZIP (`/posgrado/tramite/{id}/expediente-zip`).
- Fecha y hora del previo y del definitivo están bloqueadas hasta que la documentación queda validada (definitivo: cotejada). Al programar se exige que entre la validación y el examen quepan los días hábiles del sínodo (`Flujo::fechaTrasValidacion`).
- Sin juegos de copias: la tesis y el resumen se suben en PDF (ya no 3 USB ni impreso). En certificados y cédulas el egresado lleva su original y una copia: se coteja, se sella, se escanea y se sube (titulación o Apoyo a Grado). El egresado nunca la sube ni la reemplaza: la ve en solo lectura cuando el personal la carga. El acta de nacimiento es un PDF con código QR: no hay original ni copia que cotejar. Las fotografías siguen siendo físicas.
- El sínodo se busca con `GET /posgrado/personas`. Pendiente: no hay plantilla del «Formato de revisión para autorización de evaluación», sigue siendo de Apoyo a Grado.

### Expedientes de la Subdirección y «Seguimiento» (módulo `Asuntos`, migración 081, 2026-12-09)

- El expediente se abre con su QR (`/fila/sa/reg.php?SA-…`) o desde **Gestión de mi área → Seguimiento de casos** (`/asuntos`), que ven los gestores de la
  oficina (`AsuntosAccess::esGestorDeAlguna`) y lista **solo** los casos cuya lista de acceso incluye su correo.
- Ficha: miniaturas con visor y descarga; avances de seguimiento (fecha por omisión hoy, nunca futura; texto cifrado en
  `asunto_expediente_avances`); «Tomar foto» con la cámara (la foto se reduce en el teléfono y sale sin ubicación); **Cerrar / Reabrir caso**.
- **Próxima fecha de seguimiento** (opcional, de hoy en adelante): al llegar, aparece en Notificaciones (pendiente + aviso y push, texto
  genérico) solo a quien la programó y mientras conserve el acceso. No hay cron: `Asuntos\Recordatorios` se dispara con las visitas al sitio
  a partir de las 7:00. Un avance sin fecha nueva da por atendida la vencida; cerrar el caso la quita.
- Ver y descargar pasan por la misma autorización del caso (`AsuntosAccess::puedeVer`); los archivos siguen en `storage/`.
- «Persona(s) del caso» (admite nombres sin cuenta; uno por línea en la base) y «Personas con acceso» usan `SelectorPersonas` con el
  buscador `GET /asuntos/personas` (solo gestores de expedientes).
- La ficha vive en `fila/…` por los QR, pero menú y migas la ubican en Gestión de mi área → Seguimiento de casos (`rutaMenu`/`migaPadre` en `layouts/app.php`).
- **Eliminar caso** (con confirmación): borrado definitivo de datos, avances y archivos; queda la auditoría. El folio queda **dado de baja** (`asunto_folios_retirados`, migración 082): las hojas con QR impreso no se reutilizan.

### Identidad gráfica (2026-12-05)

- Tres recursos y nada más: flor rectora como marca de agua tenue (acceso, páginas públicas e inicio), filete verde/oro (tarjeta de acceso, barra superior y pie) y pie con las tres marcas (`app/Views/identidad_pie.php`, incluido por los tres layouts).
- El logo de Traza FI no se sustituye; las marcas institucionales no se recolorean. Imágenes en `public/assets/img/identidad/`, estilos en el bloque «Identidad gráfica institucional» de `app.css`. No se imprimen.

### Reglas de seguridad que no deben romperse (2026-12-05)

- Las contraseñas iniciales que alguna vez estuvieron en el repositorio no abren ninguna cuenta (`Auth::claveRetirada`).
  Las altas desde `/alumnos` se crean con contraseña aleatoria: la persona define la suya con «¿Olvidaste tu contraseña?».
  Nunca escribir contraseñas, ni de demostración, en código, documentos o semillas.
- Cambiar la contraseña cierra las demás sesiones de esa cuenta (`huella` en `AccessControl::user` / `refresh`).
- Toda consulta o acción sobre objetos de una persona (sitios y carpetas de Teams, llaves de acceso, suscripciones push)
  filtra por el id de la cuenta en sesión, no por un dato que llegue en la petición.
- Una dirección escrita por una persona a la que el servidor vaya a conectarse pasa por `App\Core\RedSegura`
  (solo https hacia direcciones públicas, redirecciones revisadas y tamaño máximo).
- Un enlace que verán otras personas se valida como `http(s)`; un valor dentro de JavaScript en un atributo va con
  `e(json_encode(...))`, nunca `'<?= e() ?>'`.
- Todo CSV con texto de personas escribe cada fila con `csv_fila()`.
- Las filas de usuarios que viajan al HTML no llevan `password_hash`, `totp_secret` ni `outlook_ics_url`.
- Los enlaces que se mandan por correo toman el dominio de la configuración, no de la cabecera `Host`.
- Una sesión solo vale en la instalación que la creó (marca `_instalacion` en `app/bootstrap.php`): las copias del sitio
  en el mismo servidor comparten la carpeta de sesiones. No quitarla.
- Sin correo verificado no se consulta el directorio de personas (lista de rutas en `app/Core/Router.php`): al agregar
  una pantalla o búsqueda que liste personas, incluirla.
- Registrar o quitar el segundo factor exige haber entrado en los últimos 30 minutos (`Auth::recienAutenticado`).
- Los topes por IP son amplios porque el campus sale por pocas direcciones; el tope fino va por cuenta o por correo.
- Los topes de contraseña cuentan solo fallos; un dispositivo donde la cuenta ya entró tiene tope propio
  (`App\Core\DispositivoConocido`, no inicia sesión ni omite factores): así nadie bloquea la cuenta de otra persona.
- `ca_dsyc/` (visor estático, no versionado) se entrega solo con sesión y correo verificado, por `Portal/VisorCaController`;
  el `.htaccess` raíz deja pasar directo únicamente los ejecutores `_x_*.php` de `subir.py`.

### Tickets de oficios recibidos (oficina `OF`)

Los oficios que llegan a la Subdirección se siguen como expedientes de la oficina `OF` (`asuntos.oficinas`), con la misma
bitácora y numeración que los casos. Samy los abre desde el correo (`POST /api/asistente/casos` con `tipo=ticket`), sube
varios archivos, los pone `en_espera` al mandarlos a la secretaría (`compartir=1`, ajuste `api_asistente_comparte_<id>`) y los
cierra cuando salen por SICOINS. No es el módulo `Tickets` (apoyo entre áreas). Detalle en `docs/API_ASISTENTE.md`.

### API del asistente personal (2026-12-10)
- `GET /api/asistente/resumen` (solo lectura, llave «Samy», auditada): notificaciones sin leer de su dueño (y de sus otras cuentas, ajuste `api_asistente_cuentas_<id>`) y, si es quien firma por la Subdirección, oficios por firmar. Ver `docs/API_ASISTENTE.md`.
- Casos por asistente (`Asuntos\ApiCasos`): abrir (con transcripción adjunta), listar, ver y registrar avances en `/api/asistente/casos`. El **número corto** del caso es `asunto_expedientes.id` y se muestra en Seguimiento, la ficha y el aviso de fecha cumplida.

### Carpeta local `Samy/` (2026-12-09)
- Trabajo local de un asistente de voz: no se versiona (`Samy/.gitignore`) ni se publica (excluida también en `tools/sync_produccion.py`).

### Mis enlaces: guardar y agregar (2026-12-11)
- La validación de la dirección en `EnlacesController` tenía una expresión regular rota (`\\]` en cadena PHP dejaba abierta la clase), así que agregar y editar fallaban siempre. Corregido: una diagonal inversa literal en una cadena PHP de comillas simples dentro de `[...]` se escribe `\\\\`.
- Lista compacta: cada enlace muestra solo su título (abre en pestaña nueva), un ojo para ver descripción, dirección, copiar y eliminar, y un lápiz para editar.

### Donación de libros y rol «Bibliotecario» (módulo `Libros`, migración 083, 2026-12-11)
- `/titulacion/libros`: una lista por licenciatura y posgrado. El egresado ve la suya; cada coordinación de carrera y la de Estudios Avanzados capturan libros y ejemplares requeridos (solo los suyos); el **Bibliotecario** (rol de cuenta nuevo, se asigna en Usuarios) registra quién donó. Por defecto se requieren 2 ejemplares de cada libro.
- El comprobante de la Biblioteca se emite en otra plataforma, en papel; el egresado lo sube a su trámite y ese requisito es el que detiene la titulación o el grado. El trámite recomienda comprar con tiempo (desde la solicitud de examen previo).
- Las cuentas de egresado externo ven Titulación y esta lista. Datos cargados desde los formatos de revisión bibliográfica de las seis licenciaturas; las listas de posgrado empiezan vacías. Detalle: `docs/DONACION_LIBROS.md`.
- Un rol nuevo exige: `Core\Roles`, los dos `enum` de la base, los manifiestos de las áreas que deba ver y las etiquetas (Usuarios, encabezado, Perfil).

### Estructura de comisiones de protocolos (2026-12-11)

`/titulacion/estructura` (administración): un encargado por licenciatura y los integrantes del comité de revisores, elegidos con `SelectorPersonas` entre cuentas activas (ya no por nombre y correo escritos). Detalle en `docs/TITULACION.md`.

### Puestos y relevos (módulo `Puestos`, migración 084, 2026-12-11)
- Meta: cada persona entra con su cuenta personal y los puestos (titular, asistente) se relevan sin cambiar de cuenta; la cuenta genérica pasa a ser el correo del puesto. Etapas 1 a 4 hechas: `/ajustes/puestos` (admin) registra los nombramientos con fechas en `departamento_responsables` (se agregó el puesto `asistente`) y el correo del puesto (`departamentos.correo_puesto`). **El puesto vigente define los permisos** (`Core\Puestos::aplicar`, invocado por `AccessControl::user` en cada petición): titular y equivalentes entran como `titular` de esa dependencia, el asistente como `operativo`; el puesto sustituye el rol titular/operativo y la dependencia de la cuenta, conserva el de profesor y no toca a administración, coordinadores de posgrado, bibliotecarios ni alumnado. La Subdirección, Dirección y Jefatura de Titulación firman por puesto, no por correo (`SubdireccionFirma::esCuentaDelSubdirector` para llaves de API). En un relevo la pantalla muestra lo que deja pendiente quien sale y permite pasar constancias por firmar y carpetas de Ingesta (`Puestos/Relevo.php`). Quien aún no tiene cuenta se anota con su correo y el puesto se liga al verificarlo (`Puestos/Pendientes.php`, migración 085). Plan de la etapa 5 y cuidados: `docs/PUESTOS.md`.
- Decisiones: el asistente tiene puesto propio (sin firmar); lo creado para la dependencia pasa al sucesor; quien deja el puesto pierde el acceso ese día; las cuentas genéricas conviven dos semanas con la personal antes de desactivarse.

### Oficios: un solo destinatario, correo con PDF y firma (migraciones 087 y 088, 2026-12-11)
- El oficio tiene **un solo destinatario** (nombre, cargo y correo; el nombre usa el buscador universal y llena el correo de la cuenta) y c.c.p. solo impresas (`Services/Destinatarios`, `Services/OficiosSub::guardar`, `views/sub_form`). Al firmar (e.firma o garabato) `Services/Entrega::enviar` manda el correo con el **PDF firmado adjunto** al destinatario, con copia (cc) al titular de la Subdirección, a quien redactó y a quien firmó, y lo deja en su bandeja de Oficios (`Destinatarios::indexar`, solo por correo verificado). Sin correo o si falla, las tres personas reciben aviso con el PDF. `HostingerMailer::enviarCompleto` admite cc y adjuntos. El titular puede **reabrir** un oficio firmado (`OficiosSub::reabrir`) para corregirlo y volver a firmarlo; el correo siguiente dice que sustituye al anterior.
- El sello de la Subdirección mide 37.4 x 46.3 mm (`OficiosSub::pdfAutografa`).

### Oficios por lote (2026-12-21)
- `Oficios/Services/Lote`: un oficio por persona con fecha fija, formato de una página y, si se pide, sin correo ni notificación al firmarse (entrega externa). Sin migración (usa `plantilla = 'lote'` y `datos`). Primer uso previsto: comisión DIDEPA 2027, con fecha 6 de enero de 2027 y envío por Outlook; los 378 oficios quedaron en firma el 2026-12-21 (`ACAD/FI/001/2027` a `378/2027`); el 6 de enero, al enviarlos, se avisa a cada profesor en Traza FI. Reglas en `docs/OFICIOS.md`.

### Firma autógrafa de documentos y verificación por huella (migración 089, 2026-12-11)
- Toda pantalla de firma ofrece firma electrónica (deshabilitada mientras `App\Core\FirmaElectronica::autorizada()` sea falso; ajuste `firma_electronica_autorizada`, 0 por omisión, también bloquea la e.firma de Oficios en el servidor) y firma autógrafa. En `/firmas/{id}`: lienzo o QR al celular, estampa el garabato (sin QR ni trama) en todos los PDF vigentes con FPDI (`Firmas/FirmaAutografaPdf`, `FirmasController::firmarAutografa`, `Firmas/Trazo`), guarda en `firma_autografas` la huella SHA-256 antes y después y escribe el registro en los metadatos del PDF. `/verificar-pdf` (pública, `Firmas/VerificarPdfController`) compara un PDF subido con ese registro: íntegro, modificado o no registrado. Ver `docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`.

### Emitir oficio: oficios por área (módulo `Oficios`, migración 091, 2026-12-12)
- La entrada «Oficios de la Subdirección» pasó a ser **«Emitir oficio»** (misma URL `/oficios/subdireccion`), abierta a toda dependencia con titular vigente: cada área tiene su serie y numeración, firma su titular (autógrafa; e.firma solo la Subdirección) y redactan el titular y su asistente. Detalle: `docs/OFICIOS.md`.
- Justificantes: es una **plantilla** de «Emitir oficio» (periodo, motivo, alumnos y anexos en el mismo PDF); desaparecieron las entradas «Justificar faltas de alumnos» y «Oficios de la Subdirección», y «Oficios enviados» pasó a «Archivo de oficios anteriores» dentro de la lista. Lo pueden emitir las Coordinaciones de Docencia o la Subdirección, cada una con su numeración y su firma.

### Comunidad: Directorio y Estructura académica en lectura (2026-12-12)
- Menú **Comunidad** (junto a Foro, Encuestas y Comisiones): **Directorio** (`/directorio`, titulares, correos y funciones; solo la administración ve y edita «Módulos» por titular) y **Estructura académica** (`/directorio/estructura`, lectura para toda la comunidad: programas, profesores, CA, NAB y CAP). La edición sigue en `/ajustes/organizacion` (Administración, solo `admin`); la lectura reutiliza la misma página y le quita formularios y botones (`$soloLectura`).

### Auditorios y salas en una sola pantalla (`/espacios`, migración 093, 2026-12-12)
- Se fundieron «Calendario» y «Administrar espacios» (una sola entrada «Auditorios y salas», abierta también al alumnado): selector del lugar, calendario del mes, horas del día en colores por tipo y arrastre con el dedo para apartar o liberar. Tipos con anticipación máxima (examen 2 meses y con programa; evento académico 8 días; coloquio/congreso/taller 1 mes; clase 2 días), ligado con un evento de «Avisos y eventos» y botón «Añadir a mi agenda». Editores por lugar con el buscador universal, solo visible para quien administra. Detalle: `docs/ESPACIOS.md`.

### «Avisos y eventos» en una sola pantalla (2026-12-12)
- Se eliminó la «Biblioteca de eventos» (`/eventos/biblioteca` redirige a `/eventos`). `/eventos` muestra un carrusel por categoría (Avisos oficiales, Convocatorias, Exámenes y los formatos de evento); en cada uno va primero lo vigente y lo concluido o vencido sale en gris. Publicar y editar está al final y solo para quien puede.
- Administrar un aviso oficial exige poder emitir desde su área (`Comunicados\Avisos::puedeGestionar`): antes bastaba tener la adscripción, también siendo alumno.

### Navegación: centros con pestañas (2026-12-12)
- Fases 1 y 2 de `docs/revision-navegacion-2026-12-12.md`: componente único de pestañas (`App\Core\Pestanas`, estilos `.centro-pestanas` en `ux.css`, paneles en `ux.js`) y fusión de páginas hermanas en un solo centro (lista en el §3). Una cuenta de administración pasa de ~82 a ~57 entradas de menú; un profesor queda con ~24 y un alumno con ~22.
- `InterfaceUi::menu` llama a `Pestanas::agrupar` antes de repartir en grupos; la entrada del centro suma los contadores de las que reúne (Mi agenda cuenta las reuniones). `layouts/app.php` marca activa la entrada en cualquiera de sus pestañas, usa el nombre del centro como h1 y pinta la barra; las pestañas que salieron del menú siguen en las sugerencias del buscador del encabezado (`.nav-atajos`).
- Se quitaron de las vistas las pestañas y botones que repetían la barra (Firmas: bandejas, «Mi firma», «Grupos», «Volver a firmas»; Avisos: chips; Oficios recibidos: encabezado propio; Consejos: h1 y botón «Buscar en las actas»; Emitir oficio: botón del archivo).
- Corregido: `/directorio/estructura` dibujaba la vista vacía del Directorio (la ruta es del módulo Directorio y `Controller::vista` busca por el módulo de la ruta); ahora pide `organizacion:index`.
- Fase 3 (mismo día): grupos reorganizados (ver §3, «Grupos del menú») y tres centros nuevos: **Archivo y biblioteca** (Archivo documental · Biblioteca de PDF y enlaces · Carpetas de Teams · Agregar a la biblioteca), **Personas y permisos** (Permisos y coordinaciones · Cuentas y acceso · Puestos y relevos · Accesos especiales · Profesores · Cambios de perfil por validar) y **Ajustes** (Generales · Inteligencia artificial · Recursos del menú · Estructura académica). Administración pasa de ~57 a ~49 entradas (Titulación incluida).
- Fase 5 (en parte): sugerencias de profesores (`titulacion-profesores.js`, modo «sugerir» de `SelectorPersonas`, nuevo `data-prof-con-grado`) en asesor/coasesor de la gestión del trámite, director/revisores/sinodales de la captura de constancias y director/codirector/tutor/sínodo de Posgrado.
- Fase 4: Titulación en cinco centros nuevos (ver §3); el grupo deja de tener combos. Administración queda en ~37 entradas en total.
- Fase 5 (resto): sugerencias de cuentas en asistentes de firma (`Titulacion/views/firmas.php`) y firmante del archivo de oficios (`Oficios/views/_campos.php`), ambos con `/oficios/subdireccion/personas` (sin permiso no hay sugerencias y se escribe a mano); palabras clave de la biblioteca como elementos con «×» (`input[data-etiquetas]` en `ux.js`: el campo original guarda el texto separado por comas, el servidor no cambia); Ajustes → IA acepta el enlace del registro (`…/tickets/12`, `…/reuniones/7`) y explica un dato inválido; borrador opcional (`data-draft`) en Pedir una constancia y en los datos y el sínodo de Posgrado.
- Corregido: `/ingesta/nueva` mostraba «Tu cuenta no puede ingresar documentos…» a quien llegaba por la dirección; ahora responde «Página no encontrada».
- Queda fuera: el comité sin cuenta de `Titulacion/views/estructura.php` (archivo con trabajo en curso sin commit).

### Formatos de titulación y grado contra los oficiales (2026-12-13)
- Revisión de todos los formatos de licenciatura (fi.uaemex.mx/titulacion) y de posgrado (`formulariosPosgrado/` y guías de requisitos) contra lo que genera la plataforma. Corregido:
- **Un solo autor**: Tesis y Autoempleo ya no dicen «hasta tres pasantes».
- **Coasesor solo en Tesis, Artículo y Residencia** (`Titulacion\Catalogo::MODALIDADES_COASESOR`), como los protocolos oficiales y la solicitud para coasesorar. En las demás modalidades el protocolo no pide coasesor, «Solicitudes y formatos adicionales» no ofrece la coasesoría y `Flujo::tieneCoasesor` es falso.
- **Solicitud para coasesorar**: sin «Vo.Bo.» sobre el coasesor; el único Vo.Bo. es el del responsable de la escuela incorporada, como en el oficial.
- **Carta de presentación** (incorporadas): la indicación remite a «Solicitudes y formatos adicionales», donde se genera llenada.
- **Artículo especializado**: la documentación final ya no pide el reporte de similitud; los requisitos oficiales lo sustituyen por la constancia de índices.
- **Posgrado, oficio de solicitud de evaluación de grado**: lleva el modelo de tesis (tradicional o por artículo; se captura con la propuesta de sínodo y, si no, toma el del previo) y el sínodo conforme al Art. 65 del REA, como pide la guía. `faltantesSinodo` exige el modelo.
- Segunda vuelta (posgrado completo y detalles de licenciatura): la integración de expediente de posgrado cabe en una hoja, como el oficial; el voto aprobatorio rotula «Asesor - Revisor»; cada modalidad muestra su extensión mínima (Artículo 10, Ensayo 35, las demás 60 cuartillas, con su artículo del REP); la nota de la solicitud de revisión trae completa la constancia de Memoria (dos años continuos); las solicitudes de EGEL solo traen Civil, Mecánica, Computación y Electrónica (`Catalogo::CARRERAS_EGEL`). Invitaciones, acuse, notificación, cotejo, constancias y no adeudo de posgrado ya coincidían con sus machotes, salvo lo adaptado a la firma en línea.
- Tercera vuelta (decisiones del 2026-12-13): **recepción de protocolos** del 7 de enero al 20 de noviembre (`Catalogo::recibeProtocolos`); fuera del periodo no se envía el primer protocolo (las correcciones sí) y la etapa lo avisa; dictamen en 20 días hábiles. **Fecha de nacimiento** obligatoria y en el protocolo. **Art. 5**: anexos marcados (currículum; oficio del tema y de prórroga en trabajos escritos) y el currículum se sube como documento (`cv_art5`). **Escuelas incorporadas**: la solicitud de autorización trae los 14 anexos del formato oficial, marcados según la modalidad y lo que el pasante subió. Prórroga: un año (sin cambio). El nombre del título lo imprime el sistema (sin cambio).
- **Nadie firma lo dirigido a sí mismo** (2026-12-13, migración 096): si el Subdirector Académico es sinodal, revisor o asesor, su oficio a sinodal y sus constancias los firma la Dirección (`Autoridades::esSubdirector`, por cuenta o correo); en posgrado, si quien firma por la Coordinación de Estudios Avanzados está en el sínodo o dirige la tesis, su invitación y sus constancias los firma la Dirección (rol `direccion_fi` en `pos_firmas`), y el Director las ve en `/posgrado/firmas` y en «Por firmar».
- **Solo cuentas personales** (2026-12-13): se desactivaron las cuentas genéricas de la Subdirección Académica y de Extensión y Vinculación y las de prueba de la Dirección y la Subdirección; la Subdirección ya no tiene correo del puesto y su llave «Samy» pasó a la cuenta personal del Subdirector. `oficinas.*.gestores` y el `sub` de Web Push usan solo el correo personal. Quien aún no tiene cuenta (entre ellos el Director) tiene su puesto anotado en `/ajustes/puestos` y se liga al verificar su correo; mientras tanto los oficios de la Dirección no imprimen ningún nombre de reserva.
- **Tutoriales en video** (2026-12-13): `tools/tutoriales/` genera los videos desde guiones YAML (voz grabada del Subdirector Académico, grabación del sitio local con Playwright, montaje con ffmpeg, subtítulos y texto para YouTube) en `tutoriales_youtube/`, que no se versiona. Organizados por actor, módulo y función (`tutoriales_youtube/<actor>/<modulo>/`, `catalogo.csv` para listas de reproducción); la voz se verifica frase por frase con Whisper. Plan en `tools/tutoriales/CATALOGO.md`. Leer `docs/TUTORIALES_VIDEO.md`.
- **Rutas de capacitación y firmas por autoridad** (2026-12-14): `tools/tutoriales/CAPACITACION.md` ordena los videos por actor y `capacitacion.csv` los normaliza por curso. Dirección y Jefatura ya tienen guiones ensayados con casos aislados. La bandeja interna de Titulación identifica el rol firmante, explica su acción y filtra la bitácora por Dirección, Jefatura o Subdirección.

### Videos tutoriales en los avisos de titulación (2026-12-13)

- Cada aviso de titulación (correo y Notificaciones, todo lo que pasa por `Titulacion\Services\Correo::enviar`) lleva el enlace de YouTube del video que explica lo que se le pide a quien lo recibe: al pasante, el del hito en que va su trámite y su modalidad; a la Coordinación de carrera, revisores, firmantes, sinodales, autoridades y personal, el de su papel (`Services\VideosTutoriales`). Los enlaces se capturan en Titulación → Configuración → Videos tutoriales (ajustes `tutorial_video_<clave>`, solo YouTube con https); sin enlace, el aviso sale como antes. Ver `docs/TUTORIALES_VIDEO.md`.
- El cuerpo de las notificaciones y el HTML de los correos de titulación usan `texto_enlazado()`, así que las direcciones quedan clicables.

### Tutoriales de titulación de licenciatura por hito (2026-12-13)

- Una serie por modalidad y un video por hito (con trabajo escrito: protocolo, examen previo, examen definitivo); cada video une varios tramos reutilizables de `tools/tutoriales/tramos/titulacion/` con portadilla de capítulo, y el guion de cada modalidad solo cambia los datos. 32 videos de alumno en `tools/tutoriales/guiones/alumno/titulacion_*`. Ver `docs/TUTORIALES_VIDEO.md`.
- `Catalogo::recibeProtocolos()` acepta `titulacion.recepcion_protocolos_siempre` de `app/config.local.php` para grabar fuera del periodo de recepción, **solo con el servidor de desarrollo de PHP** (`PHP_SAPI === 'cli-server'`); en producción no tiene efecto.
- `preparar.php` deja el trámite con protocolo observado o aprobado por el comité, sínodo o jurado ratificado (cinco profesores «Ejemplo») y fecha de examen libre; `motor.py` suma `rellenar`, `cronograma` y `elegir_primera`, y ajusta la portadilla al tamaño de los cuadros (si no, ffmpeg se queda colgado).

### Asesores: «Mis asesorados» en licenciatura y posgrado (2026-12-12)
- **Licenciatura** (`/titulacion/asesorados`, pestaña de «Me toca atender»): quien aparece como asesor o coasesor en el protocolo (por correo, el vigente o uno anterior verificado; nunca por nombre: `Services\Asesorias`) ve a cada asesorado con su etapa, lo que falta de su expediente y su siguiente paso. Abre el expediente (`TitulacionAccess::puedeVer`) y puede llenar los datos y subir los PDF de la etapa en curso (`puedeCapturar`); firmar, confirmar, «No me aplica» y dejar el trámite siguen siendo del pasante (`puedeEditar`). Los campos de la asesoría (nombre, correo, grado y género del asesor y coasesor) no los cambia la asesoría. Todo queda en la bitácora con su nombre. Doble ciego: la asesoría ve lo mismo que el pasante, nunca a los revisores.
- **Posgrado** (`/posgrado/asesorados`, grupo «Obtención de grado»): el director o codirector de tesis (correo capturado por el egresado; `PosgradoAccess::rolDireccion`, `PosgradoRepository::dirigidos` descifra y compara) ve a sus asesorados, abre su expediente, captura sus datos y sube sus PDF (`puedeCapturar`). Los datos de la dirección de tesis, pedir el voto, firmar, proponer el sínodo y el folio del SICDE siguen siendo del egresado.
- **Doble ciego reforzado:** ni el pasante ni su asesoría conocen a los revisores, y el revisor no sabe de quién es el protocolo hasta que se aprueba y se emite su constancia. `TitulacionAccess::veRevisores` (Titulación, supervisión, responsable del comité y Coordinador de Docencia de la carrera) decide quién ve los nombres; `Services\DobleCiego::constanciaReservada` oculta las constancias de los revisores en la ruta del trámite y en sus descargas (antes el pasante podía verlas ahí); `participa()` cuenta a un revisor solo con el protocolo aprobado (antes podía abrir la ruta del trámite durante la revisión); los anexos de los revisores se guardan sin autor (`DobleCiego::limpiarMetadatos`: PDF, .docx y .odt; ya no se acepta .doc). Detalle en `docs/TITULACION_DOBLE_CIEGO.md`.

### Coasesoría a los Consejos, firma con área delimitada y observaciones con aviso (migración 095, 2026-12-12)
- **Coasesoría**: al firmar asesor y coasesor, la solicitud va sola a la cartera de los Consejos (`Titulacion\Services\Coasesoria`, `consejos_solicitudes.tit_*`); el trámite muestra caso, acuerdo y dictamen (el escaneado se copia al expediente). La Subdirección puede devolverla a Titulación con razón. Ya no la valida el Departamento.
- **Firma con área**: en los formatos con varias firmas cada firmante (pasante incluido) marca en el PDF el recuadro de su firma y dibuja su garabato (o por QR); `Titulacion\Services\FirmaArea` lo estampa y registra la huella en `firma_autografas` con `contexto = 'titulacion'`; `/verificar-pdf` lo reconoce. Protocolo y «Revisión de protocolo» pasan a la hoja membretada.
- **Validación automática** de `revision_firmada`, `sustentacion_firmada` y `voto_aprobatorio` al firmar el último.
- **Observaciones**: razón obligatoria, correo + notificación, pendiente «Corregir» y recordatorio cada 7 días (licenciatura y posgrado).
- **Concesión `posgrado.personal`** agregada al catálogo. Detalle y tabla de pasos obviados en `docs/TITULACION.md`.
- **Carta del Repositorio Institucional**: la plataforma llena el formato oficial de la UAEM tal cual (carta y hoja de datos del autor; autorización, validada al firmarse, o excepción con evidencia del embargo). Un solo autor siempre: sin coautor. El domicilio de la hoja de datos se guarda cifrado.

### Biblioteca: número de cuenta y programa de cada donación; coasesor de licenciatura ante los Consejos (migración 094, 2026-12-12)
- **Donaciones**: la Biblioteca registra número de cuenta y nombre (cifrados) y el programa para el que se dona (`lib_donaciones.programa_id`). Cada trámite cuenta solo las donaciones de su nivel (quien donó en licenciatura dona otro libro para el grado). El registro se ve en el expediente: pasante, asesor y coasesor (licenciatura); egresado, director y codirector (posgrado); y en las pantallas de validación. Detalle: `docs/DONACION_LIBROS.md`.
- **Coasesor en licenciatura**: aviso rojo en el expediente y documento obligatorio `solicitud_coasesoria` en «Desarrollo del trabajo escrito» (después de aprobado el protocolo, antes de solicitar la fecha del previo); lo firman asesor y coasesor por correo y lo valida Titulación para los H.H. Consejos Académico y de Gobierno. El formato `coasesoria` ahora va dirigido al secretario de ambos Consejos. Detalle: `docs/TITULACION.md` (Asesor y coasesor).

### Examen previo de posgrado en la plataforma, recordatorios y vigencia FISE (2026-12-12)
- **Examen previo** como momento 0 del trámite de grado, según la guía «Requisitos para exámenes previos» de la CEA: el egresado o su director proponen fecha, hora, modalidad (presencial o en línea), modelo de tesis y sínodo (3 a 7); el director firma en línea la solicitud dirigida a la CEA y cada sinodal su visto bueno (formato de la CEA); Apoyo a Grado valida los requisitos (registro de protocolo, autenticidad y folio de egresados se comparten con el definitivo), programa (10 días hábiles desde la recepción total, o justificación), la Coordinación firma invitaciones y acuse, cada sinodal acusa en línea y Apoyo a Grado registra la realización (Libro de Exámenes Previos; en línea, con el reporte final). Previo presentado fuera: el egresado declara la fecha. Sin migración. Detalle: `docs/POSGRADO_PREVIO.md`.
- **Recordatorios** (`Posgrado\Services\Recordatorios`): egresado, director/codirector y Apoyo a Grado ven «Quién falta» y mandan recordatorio a firmantes (enlace nuevo), Coordinación, Apoyo a Grado o egresado; uno cada 12 horas por destinatario.
- **FISE al programar el definitivo** (licenciatura y posgrado): ya no es impedimento; quien no tenga vigencia a la fecha del examen recibe aviso urgente para registrarla 5 días naturales antes (`Perfil\FirmaUaemex::revisarParaExamen`).
- Requisitos del definitivo cotejados con «Requisitos para exámenes de grado» de la CEA: están los 26; las fotografías óvalo miñón son 7, como dice ese documento (las «3» son las memorias USB).

### Donación de libros, rezagos, los dos exámenes de posgrado y elección de revisores (2026-12-12)
- **Donación de libros** (licenciatura y posgrado): el expediente recomienda comprar con anticipación desde que se abre (en licenciatura ya no espera a la solicitud de examen previo) y aclara que la donación puede hacerse otro año: el registro de la Biblioteca (`lib_donaciones`) es de la cuenta y no caduca (`Libros/views/_consejo.php`, `_aviso_tramite.php`, ayuda de `contra_recibo_donacion` y `donacion_libro`).
- **Rezagos en licenciatura**: `/titulacion/trazabilidad` («Seguimiento y rezagos», pestaña de Protocolos; `Services\Trazabilidad`): todos los trámites de todas las carreras con semáforo por días hábiles sin movimiento y «en manos de». Titulación y supervisión ven todo y abren el expediente; responsables de comité y coordinadores, sus carreras; los revisores, solo folios (doble ciego). Detalle en `docs/TITULACION.md`.
- **Rezagos en posgrado**: `/posgrado/seguimiento` («Seguimiento y rezagos», pestaña de «Validar trámites de grado»; `Posgrado\Services\Rezagos`), para Apoyo a Grado, la Coordinación de Estudios Avanzados (titular y personal de `posgrado.departamentos`) y supervisión: semáforo por días hábiles sin movimiento (ajustes `posgrado_traza_ambar`/`posgrado_traza_rojo`, 10 y 20; 3 y 6 si el paso le toca a Apoyo a Grado), momento, siguiente paso, director y enlace al expediente.
- **Posgrado, dos exámenes**: el **examen previo** y el **examen definitivo** (examen de grado); desde el 12 de diciembre el previo también se tramita en Traza FI (ver la sección siguiente). Inicio, momentos, siguiente paso, avisos y expediente lo dicen así (`Posgrado\Catalogo::momentos`, `Flujo`, `views/inicio.php`).
- **Elección de revisores por licenciatura** (`RevisionRepository::modo`, sin configuración): si el comité tiene integrantes fijos de dónde escoger, se **sortean** entre ellos (el responsable aprueba o ajusta); si no tiene ninguno, el responsable los **elige a mano** con el buscador (quedan como invitados, fuera del sorteo). Cambia solo al agregar o retirar integrantes en Estructura; si con sorteo ya no queda nadie disponible, se completa a mano. Hoy en producción: Mecánica al azar (3 integrantes), Civil a mano (solo responsable). La tabla `tit_comision_modo` (migración 090) quedó sin uso.

### Posgrado: el examen previo es obligatorio antes del examen de grado (2026-12-14)
- Se quitó el atajo «ya presenté mi previo fuera de Traza FI»: sin el previo registrado por Apoyo a Grado no hay voto, cotejo, sínodo ni programación del definitivo. Sínodo de 5 propietarios y 2 suplentes con un solo propietario externo al programa; programar no admite salvedades y exige 10 días hábiles. Detalle y pendientes en `docs/POSGRADO_PREVIO.md`.

### Posgrado: voto de codirector y tutor, plazos del Art. 53 y presidencia del sínodo (migración 097, 2026-12-14)
- El voto aprobatorio lo firman director, codirector y tutor (los que existan). El requisito `art53` dejó de declararse: se calcula con la fecha de registro de la última calificación (`Flujo::tramoArt53`) y la confirma Apoyo a Grado en el cotejo. Presidente y secretario se asignan por antigüedad (`Posgrado\Services\Presidencia`; fecha de ingreso en el visto bueno). Detalle en `docs/POSGRADO_PREVIO.md`.
- Manuales de Posgrado actualizados (explican el examen previo y estas reglas). Los PDF se compilan a `storage/manuales/posgrado/` y se suben aparte.

### Cotejo en línea, comités de posgrado y sínodo por programa (migración 099, 2026-12-15)
**Cotejo en línea (licenciatura y posgrado).** El sustentante ya no va varias veces a la Facultad: sube el escaneo de sus documentos (legible, tamaño carta, por ambos lados cuando corresponda) y el **día del examen previo** lleva el original y una copia; el personal de Apoyo a Titulación / Apoyo a Grado coteja, sella y **agrega la copia cotejada** al trámite (el estudiante solo la ve, de solo lectura). En posgrado los certificados y cédulas llevan `sello` y la copia es el documento `clave@sello` (`CopiasController`); sin ella no se cierra el cotejo (`GestionController`) ni «Requisitos completos» (`$ev['porSello']`). En licenciatura `Catalogo::CON_COTEJO` marca los documentos con cotejo y `Titulacion/Flujo.php` solo exige el cotejo para avanzar cuando ya hay fecha de previo. La nota «Copias en tamaño carta, legibles…» era texto propio del módulo (no viene de fi.uaemex.mx/titulacion) y se reescribió con este modelo.
**Programa de posgrado.** El egresado elige su programa de la lista de los que oferta la Facultad (`c[programa_id]`); el nivel se deduce del programa.
**Comités y protocolo** (`/posgrado/comites`, menú «Posgrado: comités y protocolos», solo Coordinación de Estudios Avanzados, administración y coordinadores de programa con `programa_responsables`). Se registran número de cuenta, nombre, programa y asesor, coasesor y tutor (opcional) con `SelectorPersonas`; se guardan en `pos_comites`/`pos_comite_miembros` (migración 053; nombre y cuenta cifrados) y la 099 les agrega `usuario_id` por integrante y el protocolo registrado ante la SC. Al subir el protocolo (PDF) se marca validado el requisito `registro_protocolo` de ese egresado (por programa y cuenta) y ya no se le pide; los datos del comité llegan al trámite bloqueados (`Services/Comites.php`).
**Sínodo.** Cada integrante elige su tipo (asesor, coasesor, tutor, miembro del NAB, profesor UAEMéx externo al programa, externo a la UAEMéx); se quitó la casilla repetida de «externo». Los del NAB salen de `programa_organo_miembros` (los que están en «Mi perfil»). En **Posgrado → Configuración → Sínodo por programa** (`pos_programa_sinodo`) se habilita, por programa, qué integrantes del comité pueden estar en el previo y en el definitivo y cuántos. En licenciatura el coasesor no puede ser sinodal (`Flujo::coasesorEnSinodo`, en `AgendaExamen::solicitar` y `Jurado::firmarAsignacion`).
**Avance.** El trámite de posgrado muestra arriba una barra general «N de M requisitos listos» como la de licenciatura.

### Garabato guardado para quien firma muchos documentos (migración 100, 2026-12-15)
Los coordinadores de carrera, la Coordinación de Estudios Avanzados, el Director, el Subdirector Académico y administración pueden **guardar su garabato** (cifrado, tabla `usuario_garabatos`) y reutilizarlo en toda firma autógrafa (Firmas, oficios de la Subdirección, formatos de Titulación y Posgrado) sin dibujarlo cada vez ni usar el celular: botones bajo el lienzo en `oficios-trazo.js`, rutas `/firmas/mi-garabato` (`GarabatoController`, `App\Core\GarabatoGuardado`). Ver `docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`. **Revisión del sitio de titulación (2026-12-15):** todos los formatos y solicitudes de fi.uaemex.mx/titulacion (solicitudes por modalidad, los 8 protocolos, prórroga, cambios, coasesoría, cartas del Repositorio, datos del título, autorización de evaluación y oficios de aprobación, revisores, impresión y jurado) ya los genera la plataforma con los datos capturados; no falta ninguno. Las cartas «2 tesistas» no aplican (un solo autor).

### Sínodo de posgrado: composición y regla de plan (migración 101, 2026-12-15)
En posgrado los dos exámenes llevan **cinco propietarios y dos suplentes** (siempre) y la etapa no se puede finalizar si la composición está mal; lo capturado se guarda en cada intento y el definitivo parte de lo del previo. Reglas (`Comites::problemasComposicion`, usadas por la captura y por `Flujo::faltantes*`): a lo más **un externo al NAB entre los propietarios, uno entre los suplentes y dos en total** (externo = «profesor de la UAEMéx externo al programa» o «externo a la UAEMéx»); el director, el codirector y el tutor del egresado son las opciones por omisión y cualquier miembro del NAB del programa también puede ser propietario. **Regla del plan curricular** (`pos_programa_sinodo.solo_uno_director`, editable en Posgrado → Configuración): en **MCI, DCI, DCTBC y MIAA** solo puede ser propietario el director o el codirector, no ambos (se muestra una nota al llenar los formatos); en **MICS y MMT** pueden estar los dos. La migración carga esto una sola vez al crear la columna. En posgrado se dice **Director y Codirector** (en licenciatura, Asesor y Coasesor).

### Consejos: editar la redacción del caso mientras se proyecta (2026-12-16)
En la pantalla de sesión de ambos Consejos, la solicitud y los antecedentes se corrigen ahí mismo con «✎ Editar» (también en modo proyección), con el mismo Guardar, Deshacer y cola local de los acuerdos. Sin ruta ni migración nuevas: `SesionController::guardar` acepta `solicitud_html` y `antecedentes_html`. Detalle: `docs/CONSEJOS.md`.

### Planes de estudio (migración 103, 2026-12-16)
- Documentos → **Planes de estudio** (`/planes`, módulo `Planes`): plan curricular de cada licenciatura y, por asignatura y semestre, un icono por documento (programa de estudios, guía de evaluación, guía pedagógica, guion instruccional). Buscador dinámico de asignaturas entre carreras, con filtros por carrera y por tipo de documento. Lo ve toda cuenta con sesión.
- PDF en `storage/planes/` (no versionados); se cargan con `tools/planes/cargar.py` a partir de `tools/planes/catalogo.txt` y `storage/planes/manifiesto.json`. Ver `docs/PLANES_DE_ESTUDIO.md`.
- Planes anteriores (migración 104, 2026-12-17): selector de plan en cada carrera (`/planes/ico?plan=2004`); Plan F2 2004 de ICI, ICO, IEL e IME y Plan F3 de ISES, por semestre (trayectoria ideal) y optativas por línea, igual que los vigentes, con leyenda de plan anterior y sin mezclarse con el vigente ni con el índice del buscador.

### Enlaces compartidos a páginas con sesión (2026-12-17)
- Quien abre sin sesión un enlace a cualquier página protegida ve en el inicio de sesión «Para ver la sección «X» necesitas iniciar sesión…» y, al entrar (contraseña, código, biometría o activación de cuenta), vuelve a esa misma página con su consulta (`Router::despachar`, `Auth::recordarDestino`). Solo se recuerdan rutas internas y aperturas de página (`Auth::esNavegacion`), nunca llamadas en segundo plano ni URL externas.
- Planes de estudio: lo ve toda cuenta registrada con cualquier rol; las cuentas de egresado con correo personal (`egresado_externo`) quedan fuera, como en todo módulo distinto de Titulación.

### Cuentas repetidas en «Validar registros» (2026-12-21)
- Cada cuenta se nombra por su correo y se recomienda cuál conservar. Siempre se conserva la del correo verificado, valen los datos de SICDE y hay una sola cuenta por estudiante (`Padron/views/_conciliar.php`, `docs/PADRON_ALUMNOS.md`).

### Insignia de notificaciones y guiones 14 a 26 (2026-12-21)
- La insignia de Notificaciones usa el mismo conteo que la lista y se recalcula después de cada acción (`Router::despachar` borra `$_SESSION['_pendientes']` en cada POST).
- Tutoriales: el catálogo vigente son 26 videos (27 guiones, el 13 en 13-A y 13-B), en `tools/tutoriales/CATALOGO.md`; sustituye al plan de unos 125. Los textos se leen y graban en `/herramientas/voz-tutoriales`. Ahí salen en gris los videos con todos sus párrafos grabados. Los 26 llevan láminas animadas que explican el procedimiento (cuáles y dónde: `tools/tutoriales/propuesta_animaciones.md`); todos los guiones se ensayaron el 2026-12-22.

### Garabato en el perfil, lugar de la firma y corrección de oficios (2026-12-22)
- «Mi garabato de firma» en Mi perfil; lo dibujado en el celular llega al mismo lienzo en todas las pantallas (`OficioTrazo.celular`), también en oficios por lote y altas y bajas.
- «Firmas de documentos»: cada firmante coloca su recuadro en cada PDF (`firma_autografas.area`, migración 129). Oficios por lote: miniaturas y casilla obligatoria. «Corregir firma» y «Emitir de nuevo en sustitución», sin envíos automáticos. Ver `docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`.

### Tableros, llaves MCP y MCP 1.2.0 (2026-12-23)
- `/metas/tablero` (Planeación, Subdirección Académica, Dirección y administración): avance logrado contra lo programado a la fecha, con semáforo, por eje, área y meta. Reglas en `docs/METAS_PLAN_DESARROLLO.md`, «Tablero». `/acreditaciones/tablero`: lo mismo por carrera; esos puestos entran al módulo solo a consultar.
- `/seguridad/llaves-mcp` (solo administración): generar, ver y revocar llaves MCP de 90 días. La llave se muestra una vez. Vive en `seguridad` porque el MCP tiene vedado ese módulo.
- Recetas nuevas del MCP: `metas`, `comision`, `acreditacion`, `oficio` y `firma`.
- Tutoriales: ninguna lámina dura menos de lo que se tarda en leer (`docs/TUTORIALES_VIDEO.md`, «Ritmo»).
- **Rutas de menú en los guiones y manual del sitio** (2026-12-23): ocho párrafos de los videos 11, 12, 13-A y 13-B corregidos según el menú real; un grupo con una sola opción se ve con el nombre de esa opción (`InterfaceUi::navegacion`) y «Mi trámite de grado» solo queda dentro de «Obtención de grado» cuando ya hay trámite. Tras cambiar un guion: `narraciones.py`, `tools/manual_sitio/guias.py` y renombrar o repetir las capturas de `public/assets/manual/pasos/`. Los 12 PDF del manual se regeneraron con capturas.
- **Acreditaciones abierto a todo el profesorado** (2026-12-23, `Seguimiento::puedeEntrar`): ve carreras, marcos, SEAES, catálogo y «Me toca», y se postula en `/acreditaciones/c/{codigo}`. Tableros por carrera, evidencias y cortes siguen siendo solo de quien participa; el alumnado no ve el módulo. Guías «Comisiones del Plan de Desarrollo» y «Acreditaciones» en `Manual/contenido/`.
- `subir.py` renueva la conexión FTP cada 60 archivos: el servidor la corta tras unos cientos de operaciones.
- **Manuales de Titulación: 28 PDF** (2026-12-23): licenciatura, 11 del pasante por opción y 8 generales por papel; posgrado, 9. Se generan con `tools/manuales_publicar.sh licenciatura` y se suben a `storage/manuales/`; las direcciones viejas redirigen al general.
- **Trámite de titulación: textos de firma y copias** (2026-12-23): dice que se firma con garabato (nunca «electrónicamente» ni «por ti») y que el cotejo no pide copias. Las fotografías de semitítulo siguen con dos datos distintos (`Catalogo::presencialBase`: 3, fondo blanco; `ExpedienteFinal`: 2, fondo gris claro) hasta que el Subdirector Académico confirme.
- **Acuerdos de evaluación, asistencia y justificantes** (2026-12-23, módulo `Grupos`, migración 130, `docs/ACUERDOS_DE_EVALUACION.md`): el profesorado lleva sus grupos en Documentos → «Acuerdos de evaluación» (código o QR para unirse, acuerdo con rubros a firma del grupo por 8 días) y pasa asistencia en Herramientas (QR semestral del alumno, a mano o reporte de Teams); el alumnado ve «Mis asistencias» y pide justificantes, que la coordinación aprueba o niega en Oficios → «Justificantes». Las solicitudes de Firmas aceptan plazo (`vence_en`, estado «vencida») y recuadro asignado (`area`). El rol profesor entra a «Emitir oficio» solo si firma por un área.
- **«Buscar en las actas» también para el Director** (2026-12-23, `ConsejosAccess::buscaEnActas`): quien sea titular de la Dirección la ve en su menú y busca en todas las reuniones; no abre la reunión ni el caso, que son de quien gestiona, así que la página no le muestra esos enlaces.
- **Tutoriales 29 a 32, módulo Grupos** (2026-12-23): pasar lista con QR, justificantes (sin y con lista en Traza FI) y acuerdo de evaluación con sus tres modalidades; 74 párrafos, ya en la herramienta de voz y sin grabar. Datos de ejemplo en `tools/tutoriales/preparar_grupos.php`; ensayo de celular con `ensayo.py --vertical --fotos`.
- **Pasar lista por MCP** (2026-12-23, `Grupos/Services/AsistenciaLote`, MCP 1.4.0): recetas `grupo`, `acuerdo` y `asistencia` (todos excepto, solo, agregar, quitar y reporte de Teams que lee el asistente). La marca `previa` en una ruta del manifiesto permite al MCP mostrar una vista previa sin código; nunca se pone en una ruta que escriba. Los nombres ambiguos se preguntan.
- **Listas largas en un solo cuadro** (2026-12-23, regla permanente): todo `<select>` de más de 12 opciones se convierte en un campo donde se escribe y se elige (`combo()` en `public/assets/js/ux.js`, estilos `.ux-combo` en `ux.css`). Nunca un «Filtrar opciones…» separado arriba de la lista. El `<select>` queda como valor del formulario y conserva `required`, `change` y los cambios por programa; `data-sin-filtro` lo excluye. Las listas de casillas (`select[multiple]`) y los buscadores de tablas son otra cosa y no cambian.
- **Acuerdo de evaluación: primero la forma** (2026-12-23, `Grupos`): al agregar un acuerdo solo se ven las tres formas; el formulario de rubros aparece únicamente en «Armarlo aquí», y en las otras dos, el archivo. En las formas con firma también firma el profesor, en el primer recuadro, y «Descargar con las firmas» entrega el PDF al profesor y a los alumnos.
- **Llaves MCP desde Herramientas** (2026-12-23, `Mcp/Solicitudes`, `Mcp/MiLlaveController`, migración 131, MCP 1.5.0): cualquier cuenta solicita su llave en «Llave MCP», la administración o la Subdirección Académica la aprueba en «Llaves MCP» y la persona la genera; se muestra una vez, dura 90 días y al generar otra la anterior deja de servir. Auditoría de permisos: la llave no firma ni ve el garabato guardado, el alumnado no recibe datos de otros alumnos en ninguna lista (`BuscadorPersonas::sinCompaneros`) y lo leído del sitio va marcado como texto ajeno. Prueba: `tools/prueba_mcp_permisos.py`, siempre en una copia local.
- **Directivas del responsable** (2026-12-23): reglas de uso, comportamiento de funciones y límites del MCP reunidos en `docs/DIRECTIVAS_DEL_RESPONSABLE.md`; cada corrección nueva se agrega ahí.
- **Correcciones de la auditoría QA** (2026-12-23): la pantalla pública de la Fila dibuja su QR con la biblioteca del propio sitio (`fila/publico/estatico/qrcode.js`, que `FilaGateway` sirve; la CSP no admite código de otros dominios); una palabra más larga que su renglón se parte en vez de ensanchar la página (`overflow-wrap` en `app.css`); «Completa tu perfil» muestra el motivo cuando rechaza los datos; y las migas de pan y los «← volver» solo enlazan rutas que la persona puede abrir (`ModuleManager::enlazable()`: la ruta existe y, si es entrada de menú, está en el suyo).
- **Mis clases** (2026-12-23, `Grupos/ClasesController`, `ClasesAdminController`, `Services/Clases`, `ClasesAdmin`, `Evidencias`, `Disponibilidad`, migración 132, MCP 1.6.0, `docs/MIS_CLASES.md`): «Pasar asistencia» ahora es «Mis clases» y reúne por grupo asistencia, planeación didáctica (temas del programa de estudios por semana, sobre el calendario escolar y sin festivos), acuerdo de evaluación y evidencias (ZIP de 10 MB o enlace); al final, la disponibilidad del próximo semestre. Los parciales se fijan en una clase dentro del periodo oficial; ordinario, extraordinario y título los carga la Subdirección por asignatura (captura o Excel) en el panel nuevo «Clases», que también abre la disponibilidad y muestra el avance por carrera, asignatura y profesor. Toda fecha de examen avisa dentro de Traza y sale en «Mi Calendario». El alumno ve temas y fechas y puede anotar su parcial para tutoría (cifrado). La entrada «Acuerdos de Evaluación» salió del menú: se abre desde la tarjeta del grupo. Catálogo de planeaciones por defecto: `tools/clases/cargar_catalogo.php`.
- **Observatorio de vacantes** (2026-12-23, `Herramientas/HerramientasController`, `views/vacantes.php`, `public/assets/js/vacantes.js`, `public/assets/empleos/geo/`, `docs/OBSERVATORIO_VACANTES.md`): «Observatorio de vacantes» en Herramientas muestra qué piden los empleadores a las ingenierías, con mapa por república, zona centro, Estado de México y CDMX y por municipio, filtros y tableros de requisitos, salarios, nivel, experiencia e inglés. Es estadístico: sin empresas, anuncios ni enlaces para postularse. Los datos los captura y limpia un recolector fuera del sitio (`D:\SA\empleos`, Portal del Empleo) y se publican como `storage/empleos/visor.json`; el sitio no captura ni guarda nada de esto.
- **Observatorio de vacantes: contexto de Data México** (2026-12-23, `views/vacantes.php`, `public/assets/js/vacantes.js`, `docs/OBSERVATORIO_VACANTES.md`): el visor agrega «Tamaño del campo profesional» con personas ocupadas (ENOE), egresados (ANUIES) y empresas por sector (DENUE) por carrera, para la zona o las entidades elegidas; viene en la clave `contexto` de `storage/empleos/visor.json`, que arma `D:\SA\empleos` con la API abierta de Data México. Adzuna quedó conectada pero apagada (plan de prueba).
- **Pagos de exámenes** (2026-12-23, `Herramientas/PagosExamenes`, `PagosExamenesDocs`, `PagosExamenesController`, migración 133, MCP 1.7.0, `docs/PAGOS_EXAMENES.md`): «Pagos de exámenes» en Herramientas, solo para las subdirecciones Académica y Administrativa. Se sube el `datos.xlsx` del reporte de referencias de Servicios Escolares (Organismo + Periodo; tarda ~2.5 min con cualquier filtro) y arma por cortes, sin repetir pagos, el cuaderno por carrera (PDF y Excel del formato EXEXTIT001), el concentrado por profesor y 10 etiquetas por hoja para los sobres, con cuaderno, renglón y página de cada monto. No guarda datos de alumnos.
- **Periodo y modalidad de los exámenes** (2026-12-24, `docs/EXAMENES_PERIODO_Y_MODALIDAD.md`): página de configuración de Titulación y de
  Obtención de grado, que ve y edita la Subdirección Académica: cuándo se reciben solicitudes de examen previo y definitivo, y en línea
  deshabilitado salvo que se habilite en el trámite (`Titulacion\Services\ReglasExamen`, migración 139, receta `examenes` del MCP).
  Desde la migración 140, en el examen de grado de posgrado puede autorizarse además a **un vocal a distancia** con el examen presencial (Art. 67 Bis
  del REA).
- **Todos los tutoriales explican el proceso** (2026-12-24): guiones 1 a 3, 6, 8 a 10, 12 a 26 y 33 a 38 reescritos con láminas
  `tools/tutoriales/laminas/*_proceso.html` (`docs/TUTORIALES_VIDEO.md`). En Tesis, el examen previo va antes que los documentos y el
  cotejo. Escena nueva `reins_autoriza` en `preparar_reinscripcion.php`. Falta grabar la voz de los párrafos nuevos.
- **Correos en vacaciones y voz de los tutoriales** (2026-12-24): todo el correo de Titulación, Posgrado, Constancias y Consejos espera al
  regreso (`App\Core\CorreoRetenido`, migración 138, `docs/FIRMAS_UNICA.md`), salvo los accesos de egresados. «Grabar la voz de los
  tutoriales» muestra en su página principal lo que hay que volver a grabar y borra el audio de los textos que cambiaron
  (`docs/TUTORIALES_VIDEO.md`).
- **Correo a quien le toca firmar, firma en varios lugares y tutoriales por proceso** (2026-12-24): `App\Core\AvisoFirma` avisa en Traza FI
  y por correo en Firmas, acuerdos de evaluación, comisiones de Metas y oficios; en vacaciones el correo espera al regreso para todos
  (tabla `avisos_firma`, migración 137, `docs/FIRMAS_UNICA.md`). Una firma puede ir en varios recuadros del mismo PDF
  (`docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`). En «Convocar varias en tabla» ya se puede teclear la fecha final. Guiones 4, 5, 7 y 11 reescritos y
  39 nuevo, con láminas (`docs/TUTORIALES_VIDEO.md`).
- **Guía y guion de «Pagos de exámenes», láminas en modo oscuro** (2026-12-24): guía 38 del manual con su guion
  `personal/pagos/01_pagar_los_examenes` y escenario ficticio `tools/tutoriales/preparar_pagos.php`. Un guion puede llevar `condicion:`
  (método estático) y entonces la guía solo la ve quien pasa esa comprobación (`Manual::guias`). Los pagos se eligen por periodo y, si
  se quiere, por intervalo de fechas de pago: ya no hay cortes. Las láminas de los tutoriales (`tools/tutoriales/laminas/`) pasan a modo
  oscuro en `estilo.css`, con los escudos en negativo; los videos ya hechos conservan el estilo claro hasta que se regeneren.
- **Calendario, Firmas y exportación de personas** (2026-12-24): en «Mi Calendario» cada elemento trae su `enlace` (reunión, examen de
  materia, examen de titulación o evento) en lugar de abrir siempre `eventos/{id}`; el rol coordinador ya puede pedir firmas
  (`FirmasController::ROLES_CREADORES`), y «Coordinadores / Personal Administrativo» exporta también a quien coordina un posgrado.
- **Coordinaciones de posgrado en «Personas y permisos»** (2026-12-24): una cuenta marca uno o varios posgrados («Posgrados que coordina»)
  y `AjustesController::guardarPosgrados()` cambia solo lo marcado o desmarcado, con cualquier rol principal. Antes, guardar la cuenta de
  quien coordinaba varios, o tenía rol de profesor, le quitaba sus coordinaciones. También se pusieron al día textos de ubicación en
  Titulación, Consejos, Matriz de prioridades, Teams, Firmas, Metas y Formularios.
- **Manual con todas las funciones explicadas y PDF rediseñados** (2026-12-24, `docs/MANUAL.md`): cada opción del menú tiene su
  explicación en `Manual/contenido/funciones/` (75), con partes por rol (`:::roles`); `--verificar` da error si falta una. Los PDF de
  oficina (Subdirección Académica, Jefatura de Titulación, egresados) llevan sus funciones una por una y el de cada rol solo las que ese
  público usa. El tema de la Subdirección solo lo ve la Subdirección. Portada con escudos y marca de agua tenue
  (`tools/manual_sitio/diseno/`).
- **Mis clases: alerta de asistencia y relación para firma** (2026-12-24). `Grupos\Services\Riesgo` (mínimo 80 %, desde 5 sesiones, no
  en posgrado): el alumno ve cuántas faltas le quedan y recibe un aviso en Traza cuando baja; el profesor ve «En riesgo» en su tarjeta y en
  el grupo, y manda a su firma la relación de asistencia en PDF (`RelacionAsistencia`); la Subdirección tiene `clases/administracion/alerta`
  (asistencia cruzada con parciales) y `clases/administracion/uso` (qué grupos pasan lista). Migración 141. MCP 1.11.1. `docs/MIS_CLASES.md`.
- **«Mis clases» del alumnado, grupo propio del menú** (2026-12-24, `InterfaceUi::GRUPOS` y `grupoDe`): la cuenta de alumno tiene en el
  primer nivel del menú «Mis clases» y, dentro, «Mis asistencias» (`herramientas/mis-asistencias`: materias con porcentaje de asistencia,
  QR y justificantes). El profesorado ve el mismo grupo con «Mis grupos» dentro (`herramientas/asistencias`, antes llamada «Mis clases»): el menú es igual
  para todos y quien cursa y además da clases ve las dos opciones. Las rutas no cambiaron y ningún otro grupo u opción se renombró. Guiones 29 a 36, manual, capturas y recetas `justificante` y `clases` del MCP (1.10.2) al día.

### Mis grupos: ruta por grupo, tablero de planeación y parciales por grupo (migraciones 143 a 145, 2026-12-25)
- «Mis grupos» (`herramientas/asistencias`) lista solo los grupos y «Agregar grupo»; cada grupo abre su ruta de cuatro pasos (`herramientas/asistencias/{id}`, `views/clase.php`). El paso 1 lleva a asistencia y alumnos (`acuerdos-evaluacion/{id}`) y el paso 2 al acuerdo (`acuerdos-evaluacion/{id}/acuerdo/ver`). Todas las páginas llevan la ruta completa de migas (`migaPadre` acepta varios niveles).
- Un grupo se abre eligiendo la asignatura de los planes de estudio (`Grupos::crearDePlan`), siempre a nombre de quien lo abre; la Subdirección y la administración abren grupos de otros en `clases/administracion/grupos`. No hay catálogo de grupos (migración 143). El profesor puede borrar su grupo con todo lo que tiene (`POST acuerdos-evaluacion/{id}/borrar`, `Grupos::borrar`).
- Planeación didáctica (`views/planeacion.php`): tablero con una columna por semana real de clases; temas y parciales son tarjetas que se arrastran (o se tocan y «Pasar aquí»), con «Deshacer» y «Restablecer». Cada grupo decide cuántos parciales aplica (`gru_grupos.parciales`, 1 a 6, migración 145); «Redistribuir» los reparte al terminar cada parte del semestre; ninguno va en la primera semana; fuera del periodo del calendario solo se advierte. La hora del parcial es la de la clase de ese día y el salón no se captura. `Clases::guardarParciales` avisa solo de los que cambiaron.
- Anotaciones: se escriben al confirmar el tema de la sesión (`gru_sesiones.nota`, migración 144), no en la planeación. «Planeación (PDF)» y «Avance (PDF)» (`Services/PlaneacionPdf`) sustituyen al CSV.
- MCP 1.13.0: recetas `grupo`, `acuerdo` y `clases` al día.

### Acreditaciones, etapa 2b: comisión anual, constancia, cédulas y consolidado (migración 146, 2026-12-25)
- Decisiones del responsable (2026-12-25): **un solo oficio a los HH. Consejos por carrera, organismo y año** con todos los criterios; **una constancia anual por carrera**; se capturan las 10 cédulas del CACEI (CONAIC y CIEES siguen con archivo hasta tener sus campos); el consolidado es un PDF anual y otro de ciclo.
- Comisión anual (`Acreditaciones\Comisiones`, tabla `acr_comisiones`, `acreditaciones/comision/{id}/{perfil}`): la coordinación la envía a la cartera de Consejos (plantilla `acr_comision`), la Subdirección la aprueba (el oficio va a «Por firmar»: Subdirector y luego Director, y los encargos pasan a `comisionado`), la coordinación solicita la constancia (`acr_cumplimiento`; solo entran los criterios con los dos cortes del año validados) y la Subdirección la emite. Mismo patrón que `Metas\Services\Comisiones`; lo que cada quien puede hacer lo decide `Comisiones::accion`.
- Cédulas (`Acreditaciones\Cedulas`, tabla `acr_cedulas`, `acreditaciones/cedulas/{id}/{perfil}`): los campos salen de `perfiles/*.json` → `formatos[].campos`; una captura por cédula y periodo (JSON de registros), la llena quien tiene el criterio de la cédula o un nivel superior, se cierra y la valida un nivel superior, nunca quien la capturó. «Copiar los registros del periodo anterior» y PDF por cédula.
- Consolidado (`Acreditaciones\Consolidado`, `acreditaciones/consolidado/{id}/{perfil}?anio=AAAA|ciclo`): por criterio, encargados, nota de cada corte, evidencias validadas y cédulas validadas.
- Todo en `AnualController`; se llega desde la página de la carrera.
- Sincronizado el mismo día: manual (`funciones/acreditaciones.md`, tema `acreditaciones.md`), guion `coordinacion/acreditaciones/01` y MCP 1.14.0 (receta `acreditacion`).

### «Mis enlaces» con el marco legal y menú «Carpetas de Teams» (2026-12-25)
- `EnlacesController::PARA_TODOS`: enlaces fijos que ve toda la comunidad arriba de los propios; hoy uno, la legislación universitaria de la Consejería Jurídica (`cj.uaemex.mx/legislación-universitaria.html`). No están en la base ni se editan.
- Se quitó el centro «Archivo y biblioteca» de `Pestanas::CENTROS`; `documentos`, `ingesta` e `ingesta/nueva` quedan fuera del menú (`'-'` en `InterfaceUi::NIVELES`) y `teams` es la entrada «Carpetas de Teams». Las rutas siguen vivas y protegidas por su controlador; «Mi grafo de relaciones» no cambió.

### Franja «Instalar Traza FI» en el inicio (2026-12-26)
- `app/Views/layouts/_pwa.php`: en el inicio (`body.portal-minimal`), desde el celular, con sesión y sin tener la app instalada, sale al pie una franja «Instala Traza FI en tu teléfono». En Android (Chrome/Edge) el botón «Instalar» lanza la instalación del navegador (`beforeinstallprompt`); en iPhone y iPad «Ver cómo» lleva a `/notificaciones/app#instalar`. Al cerrarla no vuelve a salir en ese dispositivo (`localStorage.trazaAvisoInstalar`). La franja «Activa las notificaciones» de la app instalada usa el mismo armado. Con el menú lateral abierto ambas se ocultan, para no tapar sus últimas opciones, y vuelven al cerrarlo (2026-12-27). El manual no se tocó (la ayuda se actualiza solo cuando se pide).

### Voz de los tutoriales: «Escuchar en estudio» (2026-12-27)

`/herramientas/voz-tutoriales`, junto a «Escuchar»: la misma toma sin ruido, ecualizada y a −14 LUFS. La prepara y la sube
`tools/tutoriales/voz_estudio.py` en la computadora del responsable (DeepFilterNet y ffmpeg); tras volver a grabar hay que correrlo otra vez.
Desde el mismo día todos los videos usan esa mejora (`voz_grabada.py` la aplica; a los 16 hechos se les cambió solo el audio).
Se corre cuando el responsable lo pide, sin programarla (`docs/TUTORIALES_VIDEO.md`).

### Mis pagos de exámenes (2026-12-27)

`/herramientas/mis-pagos-examenes` (`Herramientas/PagosProfesor`, migración 148, `docs/PAGOS_EXAMENES.md`): cada profesor ve solo su pago por
periodo, por asignatura, y al hacer clic los alumnos que pagaron. Aparece cuando en «Configuración» de «Pagos de exámenes» se confirma qué ficha
del directorio es cada nombre del reporte. Desde hoy se guarda cifrado el nombre del alumno; en lo ya cargado se completa al volver a subir el
reporte. Ayuda del profesorado: guía y video 40, láminas `pagos_profesor_proceso.html`. Falta la receta del MCP y lo anotado en PENDIENTES.

### Lienzo de oficios en el MCP (2026-12-27)

`Mcp/LienzoOficio`, `Mcp/lienzo/lienzo.html`, MCP 1.16.0 (`docs/MCP.md`, «Lienzo de oficios»): quien redacta oficios de la Subdirección los ve y edita
dentro del chat antes de guardarlos como borrador; muestra el PDF real. Sin migración. El manual no se tocó (se actualiza cuando se pide).

### «Mi perfil» del alumnado: guardar y solicitar un cambio (2026-12-27)

`Perfil/views/index.php` y `PerfilController::tratamiento()`: el botón de guardar solo sale si falta el grado o el género («Guardar grado» si solo falta
el grado, que es opcional); si no cambió nada, el mensaje lo dice en vez de confirmar. «Solicitar un cambio» sale abierto cuando ya hay género. Sin migración.

### Correos a grupos en el MCP (2026-12-28)

`Mcp/GruposCorreo`, `Mcp/LienzoCorreo`, `Mcp/lienzo/correo.html`, MCP 1.17.0 (`docs/MCP.md`, «Correos a grupos»): identifica grupos (profesores de un programa,
Cuerpos Académicos, coordinadores, alumnos según permisos…), da la lista para Outlook y un borrador editable en el chat. No envía. Sin migración. Manual pendiente.
MCP 1.17.1: `trazafi_personas` limita a los alumnos igual que los grupos (`GruposCorreo::alumnosVisibles`).

### Oficios por lote desde un asistente (2026-12-28)

`Oficios/LoteController`, `Services/LoteEntrada`, MCP 1.18.0 (receta `oficio_lote`, `docs/OFICIOS.md`, «Oficios por lote»): de una lista de profesores salen un borrador
por persona, con un texto según su situación, código QR opcional y PDF de ejemplo antes de crear nada. El MCP entrega el PDF de un oficio con `archivo: true`.

### «Ya lo hice» en los oficios por lote (2026-12-28)

`Oficios/Services/Confirmacion`, MCP 1.19.0 (`docs/OFICIOS.md`): cada oficio de un lote tiene un enlace personal sin cuenta, en el correo y en el PDF, donde el profesor avisa que ya
hizo lo que se le pide. La página muestra lo mínimo y recomienda registrarse. Sin migración. Prueba: `php tools/prueba_confirmacion_oficios.php`.

### Los correos de Traza FI no se detienen en vacaciones (2026-12-29)

Se quitó la espera de vacaciones de `AvisoFirma`, `CorreoAviso`, Titulación, Posgrado, Constancias, Consejos y recordatorios de cursos, y se eliminó `App\Core\CorreoRetenido` (la tabla `correos_retenidos` queda sin uso; no había nada guardado). Lo único que espera es lo que pasa del tope diario de `CorreoAviso`. Sustituye lo que dicen las entradas anteriores sobre vacaciones. Lo que el responsable manda por Outlook al profesorado sigue esperando a que él lo pida.

### Correo junto con la notificación y destinatarios de los tickets (2026-12-29)

`PorHacer::avisar()` y `Notificaciones::crear(…, correo: true)` encolan un correo en `avisos_correo` (`App\Core\CorreoAviso`, migración 150). `HostingerMailer` cuenta en `correos_conteo` todo lo que sale; estos avisos se detienen en 800 destinatarios en 24 horas (la cuenta admite 1000), esperan al regreso de vacaciones y salen con las visitas al sitio (`AvisoFirma::liberar`). Sin correo: envíos a más de 30 personas, oficios por lote, DIDEPA, avisos, eventos y citas de reinscripción. En Tickets, las personas elegidas en «Para» o «CC» abren la solicitud, responden, descargan sus archivos, reciben los avisos y la ven en «Dirigidas a mí»; cambiar el estado sigue siendo del área. Prueba: `tools/prueba_por_hacer.php`.

### Regla: notificación a quien le toca hacer algo (2026-12-29)

`App\Core\PorHacer::avisar()` crea la notificación en Traza FI, sin correo. Se agregó donde faltaba: Tickets, Comisiones, Acreditaciones, Documentos y tickets de Teams, Reuniones (invitación, recordatorio, chat, minuta y «ya respondieron todos»), solicitudes para entrar a un grupo, Reinscripciones (a quien revisa), números de cuenta y cuentas de profesores por validar, Concursos (prefiltro), Concesiones y Titulación (documentos por validar o por firmar, accesos de egresados). Prueba: `tools/prueba_por_hacer.php`.

### Notificación a los implicados al cerrarse una firma (2026-12-29)

Solo en Traza FI, sin correo. En Firmas, a quien envió el documento cuando firmaron todos o alguien rechaza (`AvisoFirma::aCreador`); en reinscripciones, al alumno al devolverse, firmarse o no autorizarse. Prueba: `tools/prueba_avisos_firma.php`.

### Oficios por lote: notificación en Traza FI aunque el correo salga por fuera (2026-12-29)

`datos.avisar` (`Oficios/Services/AvisoLote`, MCP 1.20.1): nunca manda correo; la notificación sale cuando el oficio aparece en la bandeja, en su fecha o al firmarse. Lo usa `didepa-2027`.

### Oficios DIDEPA: recibido y elección de cursos (2026-12-29)

El enlace personal de los oficios que proponen cursos (`datos.cursos`) sirve para confirmar de recibido y elegir cursos, sin cuenta, y para agendarlos. Traza FI recuerda
cada curso 3 días antes. Resultado en `/oficios/subdireccion/lote/didepa-2027/cursos`. MCP 1.20.0. `docs/OFICIOS.md`, «Recibido y elección de cursos».

### Correos sin «+» (2026-12-29)

`AccessControl::isUaemexEmail` rechaza `usuario+algo@…uaemex.mx` en el registro, el cambio de correo y Ajustes, y `PadronAlumnos` al corregir un registro:
llega al mismo buzón y permitía varias cuentas por persona. El inicio de sesión no cambia.

### Registro: campo trampa contra altas automáticas (2026-12-29)

El formulario de `/registro` lleva `comentario_adicional`, fuera de la vista de las personas. Si llega con texto, `RegistroController::crear` no crea
la cuenta y lo anota en auditoría (`registro_automatico_detenido`). No quitarlo ni mostrarlo.

### Oficios agrupados por lote (2026-12-28)

`Oficios/Services/Listado` (`docs/OFICIOS.md`, «Lista de oficios»): en «Emitir oficio» y «Firmar en lote» cada lote es un renglón que se abre al pulsarlo, y en
«Por firmar» un lote es un solo pendiente. Se ordena por creación, fecha del oficio o número; ya no hay tope de 300. MCP 1.19.1. Sin migración.

### Número de cuenta por correo verificado (migración 149, 2026-12-29)

`alumnos_correos` (solo índices ciegos) y `PadronAlumnos::asignarPorCorreo`: al verificar su correo, el alumno recibe el número de cuenta que le corresponde y solo revisa sus
datos. En `/registro` el número es opcional. Se carga con `tools/cargar_correos_alumnos.py`. `docs/PADRON_ALUMNOS.md`.

### Registros por fechas (`/registros`, 2026-12-29)

Módulo `Registros`, para la administración y el Subdirector Académico: cuántos alumnos y profesores se registraron entre dos fechas. Sin
migración. El medio por el que llegó cada persona no se guarda, por decisión del responsable. Leer `docs/REGISTROS.md`.

### Pendientes que se quedaban al atender un ticket (2026-12-29)

Un ticket lo atienden su departamento y cada persona elegida en «Para» (`TicketsController::atiendeTicket`): ambos pueden cerrarlo, también con «Comentar y marcar como
atendida». Abrir la página a la que lleva una notificación la da por leída (`Notificaciones::marcarVista`, desde el Router). MCP 1.20.4. Prueba: `tools/prueba_por_hacer.php`.

### Oficio desde el QR del cuaderno (migración 151, 2026-12-29)

Quien tiene una hoja del cuaderno de la Subdirección envía su oficio desde el QR: plantilla, PDF, firma en pantalla y envío; el caso se abre solo. La persona
confirmada ve el estado, las notas y los archivos con fecha, salvo lo reservado. Solo valen hojas registradas con `tools/sa/registrar_folios.py`. MCP 1.21.0
entrega los archivos del caso. Leer `docs/CASOS_DEL_CUADERNO.md`. Prueba: `tools/prueba_casos_qr.py`.

### Número de cuenta obligatorio al registrarse (2026-12-29)

El alumno escribe siempre su número de cuenta: sirve para corroborar sus datos. Si no es el de su correo (`alumnos_correos`) ya no se sustituye: queda pendiente con
motivo `correo_distinto`, se le pide compararlo con su credencial y quien valida ve el número que corresponde. Ver `docs/PADRON_ALUMNOS.md`.
Trampa: lo que el Router escriba en cada GET va dentro de `AccessControl::internal`; si no, las cuentas sin correo verificado reciben 403 hasta en la página para verificarlo.

### Aviso de fecha de reinscripción solo para licenciatura (2026-12-29)

`Citas::esDePosgrado` quita el aviso a quien solo estudia un posgrado: manda el padrón y, si no dice nada, el programa del perfil. Prueba: `php tools/prueba_aviso_posgrado.php`.

### Pagos de exámenes: acceso y autorización (2026-12-29)

Entran solo el Director, los dos Subdirectores (titulares) y Contabilidad; ni su demás personal ni el rol admin. «Mis pagos de exámenes» está oculto al
profesorado hasta que uno de los tres titulares lo autorice en «Configuración» (ajuste `pagos_examenes_profesores`). Sin migración. MCP 1.21.1. Ver `docs/PAGOS_EXAMENES.md`.

### Celular: nada cortado, salido ni encimado (2026-12-30)

Tablas como tarjetas en todo el sitio (`ux-tarjetas`, `ux.js` y sección «Teléfono» de `traza.css`), filtros y campos a todo el ancho, pestañas en varios renglones, avisos apilados con «Ver las N», rejillas con `minmax(min(…,100%),1fr)` y matriz FODA del Plan por cuadrantes. Reglas en `docs/DISENO_VISUAL.md`, «Celular».

### Diseño «Verde profundo» en todo el sitio (2026-12-29)
- Portada con el dato principal y, en los procesos, la ruta real con quién hace cada paso (`App\Core\Portada`, `app/Views/portada.php`,
  parciales `_portada*.php` en cada módulo); `public/assets/css/traza.css`, cuatro tamaños de letra y cuadrícula de 8 px. Leer
  `docs/DISENO_VISUAL.md` antes de cambiar una vista. Las capturas del manual y de los PDF ya muestran este diseño (2026-12-30).
- Reuniones: quien responde por enlace ya ve la fecha confirmada y puede bajar la cita; antes la consulta no traía esos datos.

**La ruta, también antes de iniciar (2026-12-30).** Regla del responsable: la trazabilidad es la esencia del nombre «Traza». `App\Core\RutasProceso` pone la ruta
del proceso (paso y quién) en las páginas donde aún no hay un trámite abierto: iniciarlo, su bandeja y su página principal. Un proceso nuevo se agrega en ese archivo.

**Capturas y videos con el diseño nuevo (2026-12-30).** Se volvieron a tomar todas las capturas de la ayuda y las de los PDF de Titulación y Posgrado, y se grabaron
de nuevo los videos 1, 2, 3, 4, 5 y 7. `tools/manual_sitio/capturas.py` espera la carga y quita el fundido entre pantallas; `lib.py` de los recorridos usa un solo
navegador para todas las personas (uno por persona agotaba la memoria). Los videos restantes esperan la voz de sus párrafos nuevos.

**Dos videos por tutorial (2026-12-30, migración 152).** `ayuda_videos` guarda el horizontal (`url`) y el vertical (`url_vertical`). `/ayuda/video/<token>` lleva al
vertical en celular y al horizontal en computadora; los PDF muestran los dos botones con su ícono (`?f=h`, `?f=v`). MCP 1.21.2. `docs/AYUDA_VIDEOS.md`.

### Registro: el aviso «código enviado» no salía (2026-12-30)
- `CorreoAviso::contar()` escribe en `correos_conteo` después de cada envío; con el correo aún sin verificar, `AccessControl` bloqueaba esa escritura y la persona
  veía «Tu cuenta está en modo lectura», aunque el código sí se mandaba. Ahora corre con `AccessControl::internal`. Toda escritura propia del sistema que
  pueda ocurrir en la sesión de una cuenta sin verificar debe hacer lo mismo.

### Oficios: quién firma, lugar de cada firma y series nuevas (2027-01-01, migración 153)
- Un oficio de la Subdirección lleva una o dos firmas (Subdirección, Dirección, Estudios Avanzados) y puede ser oficio (`ACAD/FI`), comisión (`SA/COM`) o constancia (`SA/CONST`).
  Si firma primero la Dirección, el folio es `FI/DIR`, desde el 100. Ningún número se repite. `Oficios/Services/Firmas`, `docs/OFICIOS.md`.
- El lugar de cada firma queda guardado en el oficio (`/oficios/subdireccion/{id}/lugar-firma`) y «Firmar en lote» admite oficios distintos, cada uno en su lugar. MCP 1.21.4.
- Dictámenes y formatos de Titulación dicen UAEMEX. Pendiente: el párrafo del video de oficios que aún dice «si la firma va en el mismo lugar».
### Oficios: borradores compartidos (2027-01-01, migración 154)
- `/oficios/subdireccion/borradores`: el Subdirector y su asistente editan en la hoja, con guardado automático, versiones, aviso de lo que cambió la otra persona, búsqueda por texto y filtro por acta.
  Un oficio libre admite fecha fija, que decide la leyenda y el año del folio. `docs/OFICIOS.md`, «Borradores». MCP 1.22.0.
### Oficios: firma en lote, lugar de la firma e implicados (2027-01-02, migración 155)
- Firman en lote solo los titulares de la Subdirección Académica, la Dirección y Estudios Avanzados. En lo hecho en Traza el lugar de cada firma viene por diseño; en un PDF subido a `/firmas` lo elige cada firmante.
- Un oficio guarda a quién le llega al quedar la última firma (`Oficios/Services/Implicados`, `ofs_entregas`), con búsqueda de correos por nombre. `docs/OFICIOS.md`, «Implicados». MCP 1.23.0.
- A quien no tiene cuenta se le entrega con un enlace personal sin caducidad (`/oficios/entrega/{token}`, `ofs_enlaces`, migración 156) y lo que falta se completa en `/oficios/subdireccion/entregas`. Estudios Avanzados recibe un solo aviso por tanda. `docs/OFICIOS.md`, «Personas externas». MCP 1.24.0.
- `ModuleManager` guarda en caché también un módulo que falló: si `module.php` nombra un controlador que aún no existe, el módulo sigue aislado hasta que cambie un manifiesto o se borre `storage/cache/modulos.php`.
### Altas y bajas: traslapes de horario (2027-01-02, migración 157)
- El Subdirector fija por carrera el traslape máximo (ninguno, 30 min, 1 h o 1.5 h) y sube los grupos ofertados (Excel) y los horarios inscritos (CSV de SICDE), cifrados. El alumno elige el grupo con sus
  horas y ve la semana que le quedaría; si rebasa el máximo no puede enviar y su captura se conserva. El revisor ve la misma semana según lo que marca. Sin datos cargados no aparece nada.
  La regla vive solo en `Reinscripciones/Services/Traslapes::excede()`. `docs/REINSCRIPCIONES.md`, «Traslapes». Prueba: `tools/prueba_traslapes.php`. MCP 1.25.0.

### Altas y bajas: asignaturas sugeridas (2027-01-02, migración 158)
- Con el historial de SICDE cargado (CSV, sin calificaciones, cifrado), el alumno al capturar y quien revisa ven qué conviene llevar: reprobadas, atrasadas por periodo ideal y las que siguen, solo si la
  seriación lo permite y algún grupo cabe en la semana. Las optativas van aparte. Es una sugerencia: no obliga ni bloquea. Sin historial no aparece nada.
  `reins_planes` guarda por plan si su seriación está completa y cuántas optativas pide; sin ese dato se dice y no se supone. `Reinscripciones/Services/Recomendacion.php`, `docs/REINSCRIPCIONES.md`,
  «Asignaturas sugeridas». Prueba: `tools/prueba_recomendacion.php`. MCP 1.26.0.

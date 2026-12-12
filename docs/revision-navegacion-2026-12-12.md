# Revisión de navegación y captura de datos — Traza FI

Fecha: 12 de diciembre de 2026. Fuente: manifiestos de los 41 módulos (`menu`), `App\Core\InterfaceUi` (grupos, `NIVELES`,
orden), `app/Views/layouts/app.php` y las vistas de las páginas involucradas. No se cambió código: es una propuesta para decidir.
Complementa `docs/revision-interfaz-2026-09-09.md`, cuyas prioridades 1 y 2 ya están en su mayoría atendidas.

**Avance (12 de diciembre de 2026):** fases 1 y 2 hechas. Componente único `App\Core\Pestanas` y once centros con pestañas (Mi perfil,
Avisos y eventos, Oficios, Mi agenda, Firmas de documentos, Constancias, Sesiones y actas, Directorio, Concursos y los dos de constancias
de Titulación). De paso: «Auditorios y salas» pasó a Avisos y agenda, «Cambios de perfil por validar» a Trámites, «¿A dónde acudir?» salió
del menú, y se corrigió que `/directorio/estructura` mostraba una página vacía. Administración quedó con ~57 entradas (antes ~82).
**Fase 3 hecha** el mismo día: grupos Inicio · Administración · Avisos y agenda · Comunidad · Consejos · Documentos · Gestión de mi área ·
Titulación · Trámites (desaparecen Fila, Constancias, Concursos y Recursos; sus direcciones `seccion/…` redirigen) y tres centros más:
Archivo y biblioteca, Personas y permisos y Ajustes. Administración, ~49 entradas con Titulación. Formularios quedó en «Gestión de mi
área» (la usan titulares y profesores con permiso). **Fase 5, en parte:** la tabla 4.1 estaba desactualizada (el sínodo propuesto y el
ratificado ya sugerían profesores); se agregaron sugerencias a asesor y coasesor (gestión del trámite), director, revisores y sinodales
(captura de constancias) y director, codirector, tutor y sínodo (Posgrado). Quedan los asistentes de firma, el comité sin cuenta y el
firmante del archivo de oficios (no son solo profesores: necesitan otro buscador) y la fase 4. **Fase 4 hecha:** Titulación sin combos, con los centros Mi trámite, Me toca atender, Protocolos, Validar trámites y
Configuración (más los dos de constancias y Libros); administración, ~37 entradas en total. **Fase 5 completa** salvo el comité sin cuenta de `estructura.php` (trabajo en curso sin
commit): asistentes de firma y firmante del archivo de oficios con sugerencias de cuentas, palabras clave como elementos, Ajustes → IA
con el enlace del registro y borradores en Constancias y Posgrado (Tickets ya lo tenía). **Ajuste posterior:** Posgrado sale de Titulación a su propio grupo,
«Obtención de grado (posgrado)»; Titulación queda como «Titulación de licenciatura». Detalle técnico en `docs/CONTEXTO_DEL_SITIO.md` (§3 y bitácora) y `docs/GUIA_MODULOS.md` («Pestañas»).

## 1. Diagnóstico

**Tamaño del menú.** Una cuenta de administración ve unas **82 entradas** repartidas en 12 grupos. Un titular o una coordinación,
entre 35 y 50. Un alumno, unas 25. El problema no es el número de grupos sino cuántas entradas sueltas hay dentro y que varias
tareas de un mismo tema viven en grupos distintos.

**Hallazgos principales**

| # | Problema | Evidencia |
|---|---|---|
| 1 | **Oficios en tres lugares.** Los recibidos están en «Avisos y agenda», emitir y el archivo anterior en «Recursos» y los de titulación en «Titulación». | `eventos/oficios`, `oficios/subdireccion`, `oficios`, `titulacion/oficios` |
| 2 | **«Recursos» es un cajón.** Mezcla herramientas personales (Mis enlaces, Mi grafo), documentos (Archivo documental, Biblioteca de PDF, Teams), gestión de oficina (Emitir oficio, Seguimiento de casos, Profesores RR. HH.), permisos (Accesos especiales) y una agenda (Auditorios y salas). | `InterfaceUi::menu()`: `default => 'Recursos'` |
| 3 | **«Fila» agrupa cosas sin relación.** Turnos de atención y Plan de Desarrollo comparten grupo solo porque el Plan vive en `fila/plan`. | `Plan/module.php`, `GRUPOS['Fila']['frase']` |
| 4 | **Páginas hermanas sin enlace entre sí.** Para pasar de una a otra hay que volver al menú. | Concursos Actuales/Pasados/Gestión; Directorio/Estructura académica; Mi trámite/Estado; Protocolos recibidos/en curso/Trazabilidad; Mis pendientes/Seguimiento de casos |
| 5 | **Mi perfil tiene 11 entradas de menú** que son anclas (`perfil#…`) de una sola página larga (12 tarjetas). En el celular se recorre todo para llegar a «Traza FI en mi teléfono». | `Perfil/module.php`, `Perfil/views/index.php` |
| 6 | **Administración de personas dispersa** en cinco pantallas: Cuentas y acceso, Permisos y coordinaciones, Puestos y relevos, Accesos especiales (en Recursos) y Profesores: adscripciones (en Recursos). «Cambios de perfil por validar» cuelga de Mi perfil. | `ajustes/accesos`, `ajustes/usuarios`, `ajustes/puestos`, `concesiones`, `profesores/rrhh`, `perfil/cambios` |
| 7 | **Funciones de firma partidas.** «Firmas de documentos» y «Grupos de destinatarios» son entradas separadas en Trámites; «Constancias» es un grupo aparte con dos entradas; «Verificar PDF» no está en el menú. | `firmas`, `grupos-destinatarios`, `constancias`, `verificar-pdf` |
| 8 | **Titulación: 17 entradas** para administración en 5 combos; varias son pestañas naturales de una misma tarea (revisión de protocolos, validación de trámites, configuración). | `InterfaceUi::NIVELES` |
| 9 | **Tres estilos de pestaña distintos**: `.pestanas` (Firmas, Tickets, Reuniones), `.tit-pestanas` en píldoras (Constancias de Titulación) y `.grupo-chips` usados como pestañas (Oficios recibidos, Emitir oficio). | `app.css:777`, `Titulacion/views/_pestanas.php`, `Oficios/views/recibidos.php` |
| 10 | **Búsqueda duplicada.** «¿A dónde acudir?» (Recursos) abre lo mismo que el buscador del encabezado. | `busqueda` en `Busqueda/module.*` |
| 11 | **Orden alfabético de grupos** pone «Administración» como cuarto grupo para quien la ve, antes que las tareas diarias. Es una regla acordada; se señala solo como posible ajuste. | `InterfaceUi::navegacion()` |
| 12 | **Textos que ya no corresponden.** «Oficios» recibidos dice «de la Subdirección Académica» aunque ya emite cualquier área, y la vista trae su propio `<h1>Avisos y eventos</h1>`. | `Oficios/views/recibidos.php:7-8` |

## 2. Propuesta de estructura (menú)

Regla de diseño: **una entrada de menú por tarea; las variantes de esa tarea son pestañas dentro de la página.** Cada pestaña se
muestra solo si la persona puede abrir su ruta (misma comprobación que protege la ruta, sin leyendas de acceso). Si a alguien solo le
corresponde una pestaña, la barra de pestañas no aparece.

| Grupo | Entrada | Pestañas (cada quien ve solo las suyas) | Hoy |
|---|---|---|---|
| Inicio | Inicio | — | igual |
| Mi perfil | Mi perfil | **Mis datos** · **Académico** (programas, SNII/PRODEP, CA, directorio) · **Avisos y teléfono** · **Seguridad** · **Mis funciones** | 11 anclas + Seguridad + Mis funciones (en Trámites) |
| Notificaciones | Notificaciones | — | igual |
| Avisos y agenda | Avisos y eventos | Avisos y eventos · Mi expediente de formación integral · Evidencias por carrera | 3 entradas |
| | Mi agenda | Calendario · Reuniones | 2 entradas |
| | Auditorios y salas | — | estaba en Recursos |
| Trámites y documentos | Pedir apoyo a un área | Enviadas por mí · Por atender | igual |
| | Turnos de atención | (Fila) | grupo propio |
| | Firmas | Por firmar · Mis solicitudes · Grupos de destinatarios · Mi firma · Verificar un PDF | 2 entradas + botones |
| | Constancias | Mis constancias · Pedir una constancia | grupo propio |
| | **Oficios** | **Recibidos** · **Emitir y dar seguimiento** · Archivo anterior | 3 entradas en 2 grupos |
| Titulación | Mi trámite | Licenciatura · Estado · Posgrado | 3 entradas |
| | Me toca atender | Mis pendientes · Seguimiento de casos · Protocolos por revisar · Mi comité | 4 entradas |
| | Protocolos | Recibidos · En curso y registrados · Trazabilidad conjunta | 3 entradas |
| | Validar trámites | Licenciatura · Posgrado · Expedientes a Servicios Escolares · Accesos de egresados | 4 entradas |
| | Constancias y oficios | (las 5 pestañas actuales en un solo centro) | 2 entradas con pestañas |
| | Libros para donación | — | igual |
| | Configuración | Comités y estructura · Plazos y ajustes · Textos de constancias | 3 entradas |
| Consejos | Presentar un asunto | — | igual |
| | Mis comisiones de Consejos | — | igual |
| | Sesiones y actas | Sesiones · Buscar en las actas | 2 entradas |
| Comunidad | Directorio | Titulares y áreas · Estructura académica | 2 entradas |
| | Concursos | Actuales · Pasados · Gestión | 3 entradas |
| | Comisiones de trabajo · Encuestas · Foro | — | igual |
| Documentos | Documentos de la Facultad | Archivo documental · Biblioteca de PDF y enlaces · Carpetas de Teams · Agregar documentos | 4 entradas |
| | Mis enlaces · Mi grafo de relaciones · recursos dinámicos | — | igual |
| Gestión de mi área *(nuevo; titulares, asistentes y quien tenga la condición)* | Seguimiento de casos | — | en Recursos |
| | Profesores: adscripciones y cuentas | — | en Recursos |
| | Plan de Desarrollo FI | — | en Fila |
| Administración | Personas y permisos | Cuentas y acceso · Permisos y coordinaciones · Puestos y relevos · Accesos especiales · Cambios de perfil por validar | 5 entradas en 3 grupos |
| | Ajustes | General · Inteligencia artificial · Recursos del menú · Estructura académica (editar) | 3 entradas |
| | Registro de acciones | — | igual |
| | Formularios | — | igual (ver nota) |

Resultado esperado para administración: de ~82 a **~38 entradas**; para un titular, de ~45 a ~22; para un alumno, de ~25 a ~14.
Se elimina «¿A dónde acudir?» del menú (la ruta `/busqueda` sigue siendo la página de resultados del buscador del encabezado) y
desaparecen los grupos «Fila», «Constancias» y «Recursos» como cajón.

Notas:
- **Formularios** queda hoy dentro de «Administración» aunque lo usan profesores con permiso; para ellos sería el único elemento del
  grupo. Alternativa: ponerlo en «Comunidad» junto a Encuestas, como entrada separada (no como pestaña), para no mezclar los dos
  modelos de privacidad (`docs/ENCUESTAS_PRIVADAS.md`).
- **Orden:** se conserva el alfabético dentro de cada nivel. Se sugiere, si se acepta, fijar «Administración» al final del menú.
- Las direcciones no cambian: los enlaces guardados, los QR y los correos siguen funcionando. Solo cambian el menú, las migas y las
  barras de pestañas.

## 3. Componente único de pestañas

Crear `app/Views/pestanas.php` (y una sección «Pestañas» en `docs/GUIA_MODULOS.md`) que sustituya a `.tit-pestanas`, a los
`grupo-chips` usados como pestañas y a las variantes de `.pestanas`:

- Se declara un **centro** (`hub`) con sus pestañas: ruta, nombre, ayuda de una línea y la **misma condición** que protege la ruta.
- Oculta las pestañas no permitidas; con una sola visible no pinta la barra.
- `aria-current="page"`, foco visible, desplazamiento horizontal en el celular (sin partir en dos renglones), contador opcional por pestaña.
- `InterfaceUi` marca como activa la entrada del menú del centro cuando se abre cualquiera de sus pestañas (hoy lo hace con combo `'-'`;
  se generalizaría a todos los grupos, no solo a los `directo`).

## 4. Captura de datos

**4.1 Personas capturadas sin `SelectorPersonas`** (incumplen la regla de `AGENTS.md`). Todas admiten correos sin cuenta con `libre`:

| Pantalla | Campos | Archivo |
|---|---|---|
| Sínodo propuesto por el pasante | nombre + grado + género + correo por sinodal (con `datalist`) | `Titulacion/views/_agenda.php` |
| Sínodo ratificado por la coordinación | igual | `Titulacion/views/jurado_coordinador.php` |
| Asesor y coasesor en la gestión del trámite | nombre + grado + correo + género | `Titulacion/views/gestion_tramite.php:162` |
| Revisores al capturar un protocolo | revisor 1-3 + correo opcional | `Titulacion/views/constancias_captura.php:28` |
| Asistentes de firma de Titulación | nombre + correo | `Titulacion/views/firmas.php:68` |
| Comité sin cuenta | nombre + correo | `Titulacion/views/estructura.php:82` |
| Comité, asesores e integrantes en Posgrado | nombre + correo por persona | `Posgrado/views/tramite.php` (≈ líneas 129 y 214) |
| Archivo de oficios anteriores | «Dirigido a» y «Firmante» como texto libre | `Oficios/views/_campos.php` |

El grado y el género se llenarían solos al elegir a una persona del directorio (hoy ya lo intenta el `datalist`), y se pedirían solo
cuando se agrega a alguien que no está.

**4.2 Otros ajustes de captura**
- Mi perfil: con las pestañas, cada formulario queda corto y con su propio botón Guardar; la captura obligatoria (`perfil/completar`)
  no cambia.
- «Palabras clave» de Ingesta: chips en lugar de «separadas por comas» (`Ingesta/views/nueva.php:45`).
- Ajustes → IA: «Número del registro» pide el id que aparece en la URL; sustituirlo por un buscador del registro (`Ajustes/views/inteligencia.php:36`).
- Formularios largos que aún no guardan borrador (`data-draft`): revisar Constancias → Pedir, Tickets → nuevo, Posgrado → datos.

## 5. Fases sugeridas

1. **Componente de pestañas** y su guía (sin cambiar el menú todavía). Bajo riesgo.
2. **Fusiones sin dependencias**: Concursos, Directorio/Estructura, Sesiones/Buscar actas, Mi agenda, Firmas + Grupos + Verificar PDF,
   Constancias en Trámites, Oficios en un solo centro, Mi perfil en pestañas.
3. **Reorganización de grupos**: «Trámites y documentos», «Documentos», «Gestión de mi área», Administración → «Personas y permisos»;
   desaparecen «Fila», «Constancias» y «Recursos» como cajón. Actualizar `InterfaceUi`, migas, `docs/CONTEXTO_DEL_SITIO.md` §3 y el
   manual de captura donde mencione el menú.
4. **Titulación** (hay trabajo sin commit en `Titulacion/*` y `Ajustes/*`: conviene hacerlo después de integrarlo).
5. **`SelectorPersonas`** en las pantallas de la tabla 4.1, empezando por el sínodo (lo usan alumnos y coordinaciones).

Prueba de cada fase: recorrer el menú con cuentas demo de cada rol (admin, titular, operativo, coordinador, profesor, alumno,
bibliotecario, egresado externo) y comprobar que ninguna pestaña o entrada aparece a quien no puede abrirla y que la ruta directa
sigue respondiendo «Página no encontrada».

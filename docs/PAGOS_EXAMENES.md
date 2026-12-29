# Pagos de exámenes extraordinarios

`/herramientas/pagos-examenes` (menú Herramientas → «Pagos de exámenes»). Arma los documentos con los que se paga a cada profesor
los exámenes extraordinarios que aplicó: la relación por carrera que firma al recibir el dinero (formato EXEXTIT001), el
concentrado por profesor y las etiquetas para los sobres.

- **Quién entra** (2026-12-29): el Director, el Subdirector Académico, el titular de la Subdirección Administrativa y el Departamento de
  Contabilidad (titular y asistentes; dependencia de la migración 135). El demás personal de las Subdirecciones y el rol administrador no.
  `PagosExamenes::puedeEntrar()` protege el menú y cada ruta; a los demás no les aparece y la dirección responde «Página no encontrada».
- **Quién decide si el profesorado ve sus pagos:** los tres titulares anteriores, no Contabilidad (`PagosExamenes::puedeAutorizar()`).
- **Código:** `app/Modules/Herramientas/PagosExamenes.php` (lectura, selección por fechas, numeración), `PagosExamenesDocs.php` (Excel y PDF),
  `PagosExamenesController.php`, `views/pagos_examenes.php`, `plantillas/formato_extras.xlsx`, migraciones 133, 134 y 136 (`pex_*`).

## De dónde salen los datos

Del sistema de referencias de Servicios Escolares (Reportes). Traza no puede consultarlo: está en la red de la Universidad y pide la
sesión de la persona. Por eso los pagos se agregan subiendo el archivo `datos.xlsx` que ese reporte descarga.

**Filtros recomendados** (medidos el 23-dic-2026 con 2026B y 2026A):

| Filtros | Tiempo | Resultado |
|---|---|---|
| Organismo «Facultad de Ingeniería» + Periodo, lo demás en «Todos» | ~138 s | Todos los pagos del periodo (2026B: 654; 2026A: 2,162) |
| Lo anterior + Tipo de examen «Extraordinario» | ~185 s | Solo los extraordinarios (2026B: 641) |
| Un periodo sin pagos | ~140 s | Nada |

La espera es casi toda fija y no baja con más filtros; cada cambio de filtro repite la consulta. Se usa **Organismo + Periodo** y
la herramienta separa los tipos por la columna `CONCEPTO`.

## Tres tipos de examen, cada uno con su costo

| Tipo | Concepto en el reporte | Costo por periodo (en «Configuración») | Cuaderno |
|---|---|---|---|
| E · Extraordinario | EXAMEN EXTRAORDINARIO | `costo_unitario` | `ICI` |
| T · Título de suficiencia | EXAMEN A TITULO DE SUFICIENCIA | `costo_titulo` | `ICI-T` |
| S · Título de suficiencia, segundo curso | …(SEGUNDO CURSO) | `costo_segundo` | `ICI-S` |

Cada tipo lleva su propio cuaderno por carrera, con su numeración de renglones y páginas (migración 134: `pex_renglones.tipo` y
los dos costos nuevos en `pex_periodos`). Un pago sin profesor en el reporte no entra hasta que lo tenga (en 2026B los de segundo
curso aún no lo traían el 23-dic-2026). El encabezado impreso es el del formato oficial en los tres casos; el tipo se distingue
por el costo unitario, el nombre del archivo (`_titulo`, `_segundo_curso`) y la clave del cuaderno en etiquetas y concentrado.

Columnas que se leen de `datos.xlsx`: `PERIODO`, `CONCEPTO`, `CLAVE_PLAN`, `PLAN_DE_ESTUDIOS`, `REFERENCIA`, `FECHA_DE_PAGO`
(16/12/26), `MATERIA`, `PROFESOR`.
La carrera sale de la clave del plan (ICI, ICO, IEL, IME, ISES, IIA). Del alumno solo se guarda su nombre (`NOMBRE`), **cifrado** en
`pex_pagos.alumno`, para el desglose que ve el profesor; su número de cuenta y la referencia no se guardan.

## Lo que ve cada profesor: «Mis pagos de exámenes» (2026-12-27)

`/herramientas/mis-pagos-examenes` (menú Herramientas; `PagosProfesor.php`, `views/mis_pagos_examenes.php`, migración 148). Solo lo suyo, por
periodo: total, asignaturas con carrera, tipo, cantidad e importe (los mismos montos de su etiqueta) y, al hacer clic en una, los alumnos que
pagaron y cuándo. No lleva cuaderno, renglón ni página, porque cambian según el intervalo que se haya emitido. Un tipo sin costo dice «Por definir».

- **Oculto hasta que se autorice** (2026-12-29). En «Configuración» → «¿Los profesores ven sus pagos?», cualquiera de los tres titulares lo muestra
  u oculta para todo el profesorado; queda en auditoría. Es el ajuste `pagos_examenes_profesores` (sin él, oculto) y lo leen `PagosProfesor::tiene()`
  (menú, página, buscador y guía 40) y `anuncio()` (invitación de los enlaces de oficios). El manual del profesorado no describe la función: al
  autorizarla se regresa el renglón a `rol-profesor.md` y la ruta a `CON_CARGO['profesor']` de `generar.py`, y se rehace su PDF.
- **De quién es cada nombre.** El reporte solo trae el nombre del profesor y por nombre nunca se vincula solo
  (`docs/VINCULACION_DE_CUENTAS.md`). En «Configuración» → «Lo que ve cada profesor» se confirman las coincidencias exactas con el directorio y se
  elige a mano a los demás (`pex_profesores`). Sin confirmar, el profesor no tiene la opción en el menú y la dirección responde 404.
- La cuenta llega a su ficha por `profesores.usuario_id` (correo verificado); quien aún no tiene cuenta los verá al registrarse.
- **Pagos cargados antes del 27-dic-2026:** no tienen el nombre del alumno. Al volver a subir el reporte del periodo se completa, sin duplicar pagos.

## Periodo o intervalo de fechas (desde el 24-dic-2026; antes eran «cortes»)

Se elige el **periodo** y, si se quiere, un intervalo **desde / hasta** (inclusive, uno o ambos). El intervalo compara la **fecha en que
el alumno pagó** el examen según el reporte, sin importar cuándo se subió el archivo. Los «cortes» se quitaron porque confundían.

- Se puede subir el reporte las veces que haga falta: solo se agregan los pagos que no estaban. De cada pago se guarda en `pex_pagos`
  una huella (`sha256(periodo|referencia)`, 16 caracteres), el tipo, la carrera, el profesor, la materia y la fecha de pago.
- Un pago sin profesor en el reporte no entra; entrará, con su fecha de pago original, cuando lo tenga y se vuelva a subir. Al cargar se
  avisa cuántos pagos nuevos tienen fecha igual o anterior a la última ya cargada: no salieron en un intervalo que ya se hubiera emitido.
- **Cada descarga se numera desde el renglón 1 y la página 1** con lo que abarca. Las etiquetas y el concentrado de un intervalo
  corresponden a los cuadernos de ese mismo intervalo; no se mezclan con los de otro. Dos intervalos que se enciman repiten pagos:
  la página pide empezar cada uno al día siguiente del anterior, pero no lo impide.
- Una materia escrita de dos formas en planes distintos («GEOTECNIA 2» y «GEOTECNIA II») va en un solo renglón.
- `pex_cortes` quedó como registro interno de cada carga («Reportes subidos» en Configuración); solo se puede deshacer la última del
  periodo. `pex_renglones` ya no se usa.

## Documentos

La página tiene dos pasos: «1. Cargar el reporte» y «2. Descargar». En el segundo se elige el periodo y, opcionalmente, el
intervalo, se marcan las carreras, los tipos de examen y los tipos de archivo (`paquete`). **Si resulta un solo archivo, baja tal cual;
si son dos o más, en una carpeta comprimida:**

- **Formato por carrera** en Excel (el formato original con sus fórmulas) y en PDF. **El formato es oficial: se copia tal cual.**
  El PDF reproduce el original como lo imprime Excel (medidas de columnas y renglones, fondos grises, alineaciones, importe con
  formato de contabilidad y la tipografía del original: Carlito, equivalente libre de Calibri). No lleva leyendas ni notas
  agregadas; lo único que se añade es el encabezado en cada hoja y un número de página pequeño y gris, abajo a la derecha.
  Cada hoja lleva 14 renglones; el cierre (subtotal, observaciones y firmas) va tras el último renglón si la hoja tiene 10 o
  menos, y si no, en la hoja siguiente (`PagosExamenes::CIERRE_MAX`). El Excel corta las páginas igual que el PDF.
- **Etiquetas para sobres**: 10 por hoja carta (2 × 5, de 101.6 × 50.8 mm), una por profesor con su total y el desglose con
  cuaderno, renglón, página, materia, cantidad e importe; si un profesor tiene más de 8 líneas ocupa otra etiqueta.
- **Concentrado por profesor** (PDF y Excel) con el mismo desglose.

Las etiquetas y el concentrado siempre incluyen a todos los profesores del periodo o intervalo, aunque se marquen solo algunas carreras.
La fecha y el folio que se imprimen se escriben al descargar (la fecha vacía es la del día).

El botón «Configuración», al final de la página, abre `/herramientas/pagos-examenes/configuracion`: una tarjeta por periodo con sus
tres costos por examen, centro de costo, proyecto y firmantes, y los reportes subidos. **Cada periodo tiene los suyos**
y cambiarlos no mueve a los demás. «Añadir periodo» da de alta el siguiente (2027A…) con los datos del último, aun antes de cargar su
reporte; uno sin reportes se puede quitar. Los importes no se guardan: se calculan con el costo vigente al abrir la página o descargar.

Las carreras y los tres tipos de examen se listan siempre; entre paréntesis va cuántos hay en lo elegido.

## Comprobación

El formato de muestra que entregó la Subdirección Administrativa (Ingeniería Civil, 154 renglones y 522 exámenes) corresponde a
**2026A**: los renglones que arma la herramienta con el reporte de 2026A coinciden uno a uno en profesor, materia y cantidad.

`tools/pagos_examenes/armar_plantilla.py` rehace la plantilla a partir del formato si este cambia.

## Guía y video

Guía 38 del manual y guion `tools/tutoriales/guiones/personal/pagos/01_pagar_los_examenes.yaml`. La guía solo la ve quien puede entrar
a la herramienta: el guion lleva `condicion: …PagosExamenes::puedeEntrar`, que `Manual::guias` comprueba, y no entra en los PDF por rol
(sí en el de la Subdirección Académica). El escenario es ficticio: `tools/tutoriales/preparar_pagos.php` (periodos 2089 y 2090, solo en
la base local); `pex_limpiar` los quita.

**Para el profesorado** (27-dic-2026): guía 40 y guion `tools/tutoriales/guiones/profesor/pagos/01_consultar_tus_pagos_de_examenes.yaml`, con las láminas
`pagos_profesor_proceso.html` y el escenario `pex_profesor`. Explica que la intención es la transparencia en los pagos y que ahí aparecerán también
los de los exámenes profesionales fuera del horario de clase (**aún por programar**, `docs/PENDIENTES_PLATAFORMA.md`). En la ayuda los alumnos
son siempre «XXXX XXXXXXX XXXXXXXX» el profesor, «Profesor Ejemplo NNNN», los importes, «$XX.00», y el periodo, 2027A.

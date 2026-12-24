# Pagos de exámenes extraordinarios

`/herramientas/pagos-examenes` (menú Herramientas → «Pagos de exámenes»). Arma los documentos con los que se paga a cada profesor
los exámenes extraordinarios que aplicó: la relación por carrera que firma al recibir el dinero (formato EXEXTIT001), el
concentrado por profesor y las etiquetas para los sobres.

- **Quién entra:** el Director (la persona, no su personal), la Subdirección Académica, la Subdirección Administrativa y el
  Departamento de Contabilidad (titular o personal del área; dependencia dada de alta en la migración 135) y el administrador;
  `PagosExamenes::puedeEntrar()` protege el menú y cada ruta. A los demás no les aparece y la dirección responde «Página no encontrada».
- **Código:** `app/Modules/Herramientas/PagosExamenes.php` (lectura, cortes, numeración), `PagosExamenesDocs.php` (Excel y PDF),
  `PagosExamenesController.php`, `views/pagos_examenes.php`, `plantillas/formato_extras.xlsx`, migración 133 (`pex_*`).

## De dónde salen los datos

Del sistema de referencias de Control Escolar (Reportes). Traza no puede consultarlo: está en la red de la Universidad y pide la
sesión de la persona. Por eso cada corte se abre subiendo el archivo `datos.xlsx` que ese reporte descarga.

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

Columnas que se leen de `datos.xlsx`: `PERIODO`, `CONCEPTO`, `CLAVE_PLAN`, `PLAN_DE_ESTUDIOS`, `REFERENCIA`, `MATERIA`, `PROFESOR`.
La carrera sale de la clave del plan (ICI, ICO, IEL, IME, ISES, IIA). **De los alumnos no se guarda nada.**

## Cortes: cargar en varias fechas sin repetir

Los extraordinarios se pagan a lo largo de semanas, así que el reporte se baja varias veces. Cada carga abre un **corte** con
los exámenes que no estaban en los cortes anteriores del periodo:

- De cada pago se guarda solo una huella (`sha256(periodo|referencia)`, 16 caracteres) en `pex_pagos`; con ella se reconoce un
  pago ya contado. Subir dos veces el mismo archivo no abre corte.
- Un pago que aún no tiene profesor en el reporte no se cuenta ni se marca: entra en el corte en que ya lo tenga.
- El corte guarda los renglones ya sumados (`pex_renglones`: carrera, profesor, materia, cantidad). Una materia escrita de dos
  formas en planes distintos («GEOTECNIA 2» y «GEOTECNIA II») va en un solo renglón.
- Hay un **cuaderno por carrera y periodo**. Los renglones y las páginas siguen la numeración del corte anterior y cada corte
  empieza en página nueva (14 renglones por página), de modo que las hojas ya firmadas no cambian.
- Solo se puede retirar el último corte del periodo; al retirarlo, sus pagos vuelven a estar disponibles.

## Documentos

La página tiene dos pasos: «1. Cargar el reporte» y «2. Descargar». En el segundo se elige el periodo (y el corte, si hay más de
uno), se marcan las carreras, los tipos de examen y los tipos de archivo (`paquete`). **Si resulta un solo archivo, baja tal cual;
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

Las etiquetas y el concentrado siempre incluyen a todos los profesores del corte, aunque se marquen solo algunas carreras. Las
rutas de un solo documento (`corte/{id}/pdf-ICI`, `cuadernos`, `periodo/{periodo}/concentrado-pdf`…) siguen existiendo, sin botón.

El botón «Configuración», al final de la página, abre `/herramientas/pagos-examenes/configuracion`: una tarjeta por periodo con sus
tres costos por examen, centro de costo, proyecto y firmantes, y la fecha y el folio de cada corte. **Cada periodo tiene los suyos**
y cambiarlos no mueve a los demás. «Añadir periodo» da de alta el siguiente (2027A…) con los datos del último, aun antes de cargar su
reporte; uno sin reportes se puede quitar. Los importes no se guardan: se calculan con el costo vigente al abrir la página o descargar.

Cuando un periodo tiene varios cortes, el selector ofrece primero el **periodo completo** (opción por omisión: junta todos los tipos y
una sola etiqueta por profesor) y después cada corte por separado. Los tres tipos de examen se listan siempre; el que no tiene
exámenes con profesor asignado sale en cero y sin poder marcarse.

## Comprobación

El formato de muestra que entregó la Subdirección Administrativa (Ingeniería Civil, 154 renglones y 522 exámenes) corresponde a
**2026A**: los renglones que arma la herramienta con el reporte de 2026A coinciden uno a uno en profesor, materia y cantidad.

`tools/pagos_examenes/armar_plantilla.py` rehace la plantilla a partir del formato si este cambia;
`tools/pagos_examenes/cargar_corte.php` abre un corte con renglones ya sumados (carga inicial de 2026B, en `database/datos_privados/`).

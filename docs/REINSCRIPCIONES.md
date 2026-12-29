# Movimientos de reinscripción

Versión en línea del formato Excel «Formato movimientos de reinscripción» (módulo `app/Modules/Reinscripciones`, migración 106).

## Flujo

1. El alumno (rol alumno, con número de cuenta **validado**, ver docs/PADRON_ALUMNOS.md) entra a `/reinscripciones`. Su plan sale del
   padrón de SICDE (`alumnos_padron.plan_version`, p. ej. IEL-F19); solo se ofrecen las UA de ese plan (`reins_ua`) y el servidor rechaza cualquier otra clave al guardar.
   Con varios registros vigentes cuenta el de ingreso más reciente, sin caer a otro. Movilidad estudiantil (`PMEICI-F3`…) usa las UA de `ICI-F3`…
   En Inglés y Propedéuticas solo aparecen las UA que además son de su plan; si no hay ninguna (IIA-F24, ISES-F24), esa solicitud no se
   ofrece y la UA se pide en la de la licenciatura.
2. Puede tener hasta tres solicitudes por periodo: la de su licenciatura (altas y bajas, o **baja temporal**), la de **Inglés** y la de
   **Propedéuticas**. Máximo 7 altas y 7 bajas; grupo en texto libre. Captura y envío solo entre las fechas del periodo (`reins_periodos`).
3. Revisa: en la licenciatura, el designado en Configuración o, si no hay, el Coordinador de Docencia vigente del programa
   (`programa_responsables`, cargo coordinador) y en último caso el titular de `programas.depto_id`. Inglés y Propedéuticas: el designado.
   La bandeja está en `/reinscripciones/revision`; aparece en «Pendientes» y en la bandeja única «Por firmar».
   En el formulario cada renglón es un solo cuadro con autocompletado (clave o nombre, sin acentos) sobre un `<select data-ua>` oculto, que
   es lo que se envía; lleva `data-sin-filtro` para que `ux.js` no la convierta en la lista con búsqueda. No deja repetir una UA.
4. El revisor marca procede / no procede por movimiento (o para toda la baja temporal). **Una sola vez** puede devolverla con observaciones
   (`devuelta = 1`); el alumno reedita toda la solicitud y la reenvía (`reenviada`), aunque la captura ya haya cerrado. Después solo cabe la
   decisión final. Al devolverse, firmarse o no autorizarse, el alumno recibe una notificación en Traza FI, sin correo ni observaciones.
5. Decisión final: si algo procede, el revisor firma con garabato (la e.firma aparece deshabilitada mientras no se autorice) y se genera el
   PDF: carta con dos mitades (copia para Servicios Escolares y copia para el alumno), consecutivo por ámbito y periodo
   (`reins_consecutivos`, folio `IEL-2027A-015`), movimientos no procedentes tachados con «NO PROCEDE», garabato en ambas mitades, QR y
   código; toda la hoja se rasteriza con la trama de `Oficios\Services\FirmaAutografa` (requiere Ghostscript). Si nada procede, queda
   «no autorizada» sin formato. PDFs en `storage/reinscripciones/<código>.pdf`.
6. Servicios Escolares recibe el papel y verifica con el QR o en `/reinscripciones/verificar` (pública, con límite de consultas).

## Configuración

`/reinscripciones/configuracion` (Subdirector Académico o admin): periodo y fechas, revisores de Inglés y Propedéuticas, y cambio opcional del
revisor de una licenciatura. El catálogo inicial de UA viene de los formatos 2024 de cada carrera (IIA-F24 tomado de SICDE); para agregar o
corregir UA se edita `reins_ua` (clave por Plan-Versión). Se cotejó por clave con SICDE (migración 109 agrega las que faltaban en ICO-F19 e ISES-F24).

## Fecha y hora de reinscripción (migración 108)

- **Banner** (`app/Views/banner_reinscripcion.php`, `Services\Citas::banner`): en cada página de todo alumno de licenciatura (nunca de posgrado: `Citas::esDePosgrado`), sin poder ocultarlo, hasta que
  cierra el periodo vigente. La fecha y hora exigen **los dos requisitos**: correo verificado y número de cuenta validado; el número se escribe siempre al registrarse y se compara al verificar el correo (docs/PADRON_ALUMNOS.md, «Número de cuenta por correo»); si falta alguno, el banner dice cuál
  y lleva a resolverlo, y la carga de fechas no le notifica. Con ambos muestra el periodo vigente, número, nombre y plan del padrón y la fecha, o «Pendiente»
  mientras no se cargue. Sin número validado muestra el botón «Urgente: valida tu número de cuenta»; si está en revisión, lo dice.
- **Carga**: `/reinscripciones/configuracion`, CSV con `cuenta,fecha,hora` (`Citas::cargarCsv`). Idempotente: un valor por número de cuenta y
  periodo (`reins_citas`); si cambió, se sobreescribe con el más reciente y, si un número se repite en el archivo, vale el último renglón. No borra
  a quien no viene. Notifica (bandeja y push) «Tu fecha y hora de reinscripción» solo a quien tiene fecha nueva o distinta («Cambió tu…»). El archivo no se conserva y solo se guarda el índice ciego.
- **Revisión de datos**: `/reinscripciones/datos`. El alumno marca qué está mal (cuenta, nombre, carrera o plan, otro) y lo explica; una abierta a la
  vez (`reins_revisiones`, textos cifrados). Llega a «Pendientes» y a `/padron/validar`, donde el Subdirector Académico o la administración corrige
  los datos y la marca como atendida; el alumno recibe el aviso y lee la respuesta en la misma página.

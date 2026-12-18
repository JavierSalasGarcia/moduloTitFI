# Movimientos de reinscripción

Versión en línea del formato Excel «Formato movimientos de reinscripción» (módulo `app/Modules/Reinscripciones`, migración 106).

## Flujo

1. El alumno (rol alumno, con número de cuenta **validado**, ver docs/PADRON_ALUMNOS.md) entra a `/reinscripciones`. Su plan sale del
   padrón de SICDE (`alumnos_padron.plan_version`, p. ej. IEL-F19); solo se ofrecen las UA de ese plan (`reins_ua`).
2. Puede tener hasta tres solicitudes por periodo: la de su licenciatura (altas y bajas, o **baja temporal**), la de **Inglés** y la de
   **Propedéuticas**. Máximo 7 altas y 7 bajas; grupo en texto libre. Captura y envío solo entre las fechas del periodo (`reins_periodos`).
3. Revisa: en la licenciatura, el designado en Configuración o, si no hay, el Coordinador de Docencia vigente del programa
   (`programa_responsables`, cargo coordinador) y en último caso el titular de `programas.depto_id`. Inglés y Propedéuticas: el designado.
   La bandeja está en `/reinscripciones/revision`; aparece en «Pendientes» y en la bandeja única «Por firmar».
   En el formulario cada renglón es un solo cuadro con autocompletado (clave o nombre, sin acentos) sobre un `<select data-ua>` oculto, que
   es lo que se envía; lleva `data-sin-filtro` para que `ux.js` no le agregue el campo «Filtrar opciones…». No deja repetir una UA.
4. El revisor marca procede / no procede por movimiento (o para toda la baja temporal). **Una sola vez** puede devolverla con observaciones
   (`devuelta = 1`); el alumno reedita toda la solicitud y la reenvía (`reenviada`), aunque la captura ya haya cerrado. Después solo cabe la
   decisión final.
5. Decisión final: si algo procede, el revisor firma con garabato (la e.firma aparece deshabilitada mientras no se autorice) y se genera el
   PDF: carta con dos mitades (copia para Control Escolar y copia para el alumno), consecutivo por ámbito y periodo
   (`reins_consecutivos`, folio `IEL-2027A-015`), movimientos no procedentes tachados con «NO PROCEDE», garabato en ambas mitades, QR y
   código; toda la hoja se rasteriza con la trama de `Oficios\Services\FirmaAutografa` (requiere Ghostscript). Si nada procede, queda
   «no autorizada» sin formato. PDFs en `storage/reinscripciones/<código>.pdf`.
6. Control Escolar recibe el papel y verifica con el QR o en `/reinscripciones/verificar` (pública, con límite de consultas).

## Configuración

`/reinscripciones/configuracion` (Subdirector Académico o admin): periodo y fechas, revisores de Inglés y Propedéuticas, y cambio opcional del
revisor de una licenciatura. El catálogo inicial de UA viene de los formatos 2024 de cada carrera (IIA-F24 tomado de SICDE); para agregar o
corregir UA se edita `reins_ua` (clave por Plan-Versión).

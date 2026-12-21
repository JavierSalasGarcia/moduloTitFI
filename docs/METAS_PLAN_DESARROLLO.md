# Metas del Plan de Desarrollo (módulo `Metas`, migración 121)

Seguimiento de las 112 metas del Plan de Desarrollo 2026-2030 (Apertura Programática), con su programación trimestral de
2027-T1 a 2030-T3: la administración arranca en enero de 2027 (2026 fue de diagnóstico y planeación). Los valores de
una meta nunca bajan de un año a otro (salvo metas de reducir); las tareas del Departamento de TIC las atiende la
Subdirección Administrativa. Fuente: `docs/plan_desarrollo/desglose_metas.json` (y su resumen `desglose_metas.md`); reglas de holgura,
reparto entre coordinaciones y supuestos están en ese resumen.

## Dónde está

- **Gestión de mi área → Metas del Plan de Desarrollo** (`/metas`): lo que le toca al puesto de la sesión, con filtro por
  semestre (por omisión, el semestre en curso o 2027A si aún no empieza), año o toda la administración, y por área.
- **Gestión de mi área → Funciones de mi área** (`/funciones`): funciones del manual y proyectos del Anexo 1 que atiende el
  área (migración 120). Ya no es pestaña de «Mi perfil».
- `/metas/entrega/{id}`: una entrega programada (meta, actividades, evidencia esperada, envío del .zip, revisión, historial).
- `/metas/programacion/{id}`: cambiar puesto responsable, cantidades y fechas límite de una asignación, con bitácora.

## Puestos, no personas

Las metas se asignan a **puestos** (`Metas\Services\Puestos::PUESTOS`): las seis coordinaciones de docencia, Tutoría,
Evaluación Profesional, Inglés, Propedéuticas, Subdirección Académica, Investigación, Estudios Avanzados, Difusión Cultural,
Extensión y Vinculación, Educación Continua, TIC, Subdirección Administrativa, Planeación, Dirección y los dos titulares de
coordinación general. Ocupa el puesto quien es hoy su titular (Organización / Ajustes → Puestos) o, en docencia, el
coordinador vigente de la carrera; si cambia la persona, el sucesor hereda todo. La sola adscripción no basta.

## Quién ve y quién revisa

- Cada puesto ve lo suyo; quien supervisa (campo `superior`) ve y **revisa** lo de sus puestos: la Subdirección Académica a
  docencia, Tutoría, Evaluación Profesional, Inglés y Propedéuticas; el titular de Investigación y Estudios Avanzados a esas
  dos coordinaciones; el de Difusión Cultural, Extensión y Vinculación a sus tres; la Subdirección Administrativa a TIC; la
  Dirección a las subdirecciones y coordinaciones generales (y puede revisar cualquiera).
- **Tablero de la Subdirección Académica:** avance de las seis coordinaciones de docencia solo en metas cuya área del plan es
  la Subdirección Académica.
- **Planeación, Dirección y Subdirección Administrativa** (y administración) ven todas las metas de todas las áreas.
- **Configuran la programación:** Planeación, Subdirección Académica, Dirección y Subdirección Administrativa.

## Entregas y evidencias

Regla: cada entrega se ejecuta y registra en los dos primeros meses del trimestre (fecha límite = último día del 2.º mes).
Se sube un solo `.zip` de hasta 50 MB (se valida la firma ZIP) a `storage/metas/<id>/`, fuera de `public/`; se descarga solo
con la misma autorización. Estados: pendiente → enviada → aceptada, o con observaciones (se reenvía). Enviar avisa al
superior; revisar avisa al puesto. Todo queda en `pdm_bitacora` y en auditoría.

## Avisos

`Metas\Services\Avisos` (notificación de Traza con push, y correo), sin cron: se revisa una vez al día con las visitas
(manifiesto `pendientes`, a partir de las 7:00) y se envía después de responder. Al iniciar cada trimestre, lo programado;
desde la fecha límite, si sigue pendiente o con observaciones, un aviso por semana; con dos semanas o más de atraso, copia al
superior. `pdm_avisos` evita repetirlos. Nada se envía antes de 2027.

## Metas por confirmar

Las metas con `revisar = 1` (PD03-05, PD12-01, PD18-02, PD20-05) se señalan en pantalla con su nota.

## Recargar el desglose

`tools/cargar_metas_plan.php` (ver su encabezado) reemplaza metas, asignaciones y programación; se niega si ya hay
entregas enviadas o revisadas. Los cambios posteriores se hacen en `/metas/programacion/{id}`.

## Pantalla, tareas y comisiones (migración 122)

- `/metas`: un solo selector «Ver» (trimestre en curso por omisión; trimestre, semestre, año o toda la administración) y,
  si se ve más de un área, «Área». Con un área elegida solo se muestra esa área, desglosada por meta.
- Cada tarjeta es una **tarea**: la actividad con su evidencia. Si varias metas piden la misma actividad con la misma evidencia
  (PD02-03 y PD02-04; PD09-03 y PD09-05), es una sola tarea: la evidencia se sube y se revisa una vez para todas
  (`Metas::claveTarea`, `Metas::hermanas`). Lleva una barra de los trimestres del año en que se repite.
- Tableros con barras de planeado contra completado (completadas, por revisar, con observaciones, por hacer).
- `/metas/tarea/{id}`: lo que implica la tarea en el año (trimestre por trimestre) y su **comisión** de hasta tres
  profesores (`pdm_comisiones`, `pdm_comision_miembros`; SelectorPersonas con `/metas/personas`). La forma quien ocupa el
  puesto, quien lo supervisa, quien configura la programación o administración. Sus nombres salen en todas las tarjetas del año.
- Al formarla, `Metas\Services\Comisiones` envía a la **cartera de los HH. Consejos** la solicitud de asignación (plantilla
  `metas_comision`, profesores mencionados por id); mientras siga en la cartera se actualiza al cambiar integrantes. Cuando
  todas las entregas del año de la tarea quedan aceptadas, envía la de **constancia de cumplimiento** (`metas_cumplimiento`).
  El dictamen y la constancia los emiten los Consejos con su flujo (`docs/CONSEJOS.md`) y los profesores los ven en
  «Menciones en Consejo».

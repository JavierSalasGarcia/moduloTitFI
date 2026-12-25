# Acuerdos de evaluación, asistencia y justificantes

Módulo `app/Modules/Grupos` (clave `grupos`), migración `130_acuerdos_evaluacion.sql`. Pedido por el Subdirector Académico el 2026-12-23.

## Entradas

| Quién | Dónde | Ruta |
|---|---|---|
| Personal | Documentos → Acuerdos de Evaluación | `acuerdos-evaluacion` |
| Personal | Mis clases → Mis grupos (grupo del primer nivel del menú desde el 2026-12-24) | `herramientas/asistencias` |
| Alumno | Mis clases → Mis asistencias (grupo propio del menú del alumnado desde el 2026-12-24); tarjeta del QR en el perfil | `herramientas/mis-asistencias`, `herramientas/mi-qr` |
| Quien firma los oficios de una coordinación, y el Subdirector | Oficios → Justificantes | `oficios-justificantes` |

## Reglas

- **Grupos** (`Services/Grupos`): el profesor lleva los suyos; la Subdirección (`administra()`), todos, y los carga con CSV o Excel (plantilla en `acuerdos-evaluacion/plantilla`: `correo_profesor, periodo, programa, clave, materia, grupo, nivel`). Con un error no se guarda ninguno; los que existen no se duplican.
- **Unirse**: código de 6 caracteres sin letras ambiguas. Solo cuentas de alumno con correo verificado; el profesor acepta.
- **Acuerdo** (`Services/Acuerdos`, `AcuerdoPdf`): primero se elige la forma y solo entonces aparece lo que necesita (el formulario de rubros y notas únicamente en `plataforma`; en `pdf` y `libre`, solo el archivo, y el servidor ignora rubros). Cada cambio es una versión nueva. Los que van a firma son una solicitud paralela de Firmas con `firma_solicitudes.vence_en` (8 días) y un recuadro por persona en `firma_firmantes.area`: el primero es del profesor (`firma_profesor` en `Acuerdos::vigente`) y los demás de los alumnos (`firmantes`). «Descargar con las firmas» entrega la última copia firmada al profesor y a los alumnos. Al vencer, la solicitud pasa a `vencida`. En esas solicitudes solo se conserva la última copia firmada, porque cada firma vuelve a guardar el PDF; la huella de cada una sigue en `firma_autografas`.
- **QR del alumno**: `gru_qr`, 12 caracteres por persona y semestre; no cambia. Es un QR versión 1 nivel Q en modo alfanumérico: `public/assets/js/lector-qr.js` solo lee la versión 1. Prueba: `node tools/prueba_lector_qr.js`.
- **Lector**: usa `BarcodeDetector` si existe y, si no (iPhone), el decodificador propio. La cabecera que permite la cámara solo se envía en `herramientas/asistencia/{id}`.
- **Teams** (`Services/ReporteTeams`): presente con al menos el 50 % del tiempo promedio. Cruza solo por correo, nunca por nombre; vista previa antes de guardar; un reporte no se importa dos veces en un grupo. Prueba: `php tools/prueba_reporte_teams.php`.
- **Asistencia en bloque** (`Services/AsistenciaLote`, para el MCP; receta `asistencia`): modos `todos_excepto`, `solo`, `agregar`, `quitar` y `teams`. `preparar()` no guarda; `aplicar()` guarda en una transacción lo que se mostró y se niega si entre tanto cambiaron los alumnos o la sesión. Un nombre ambiguo se pregunta, nunca se adivina. No se crean dos sesiones del mismo grupo, día y hora. En `teams` los tiempos llevan unidades (un número solo se rechaza).
- **Porcentaje** (`Asistencias::cuentas`): (asistencias + justificadas) / sesiones, truncado a un decimal. Lo justificado se calcula al consultar: si el oficio se cancela, deja de contar.

## Justificantes (`Services/Justificantes`)

Base: «Criterios para la justificación de inasistencias de los alumnos de Estudios Profesionales y de Estudios Avanzados», avalados por el H. Consejo Académico (16-dic-2026) y aprobados por el H. Consejo de Gobierno (17-dic-2026). Si cambian, se ajustan `CASOS`, `DIAS`, `MAX_DIAS` y `Plantillas::justificanteAcuerdo`.

- Tres casos: evento de la UAEMéx, evento académico externo (aprobar es dar el visto bueno) y salud.
- Se solicita hasta 7 días naturales después; ausencias menores a dos semanas; la coordinación responde en 7 días; una sola corrección, en 7 días. Lo vencido sin respuesta aparece también al Subdirector; nada se aprueba solo.
- Resuelve quien firma los oficios del área (`Areas::firma`): la coordinación del programa del alumno, Estudios Avanzados en posgrado, o el Subdirector para cualquiera. Si la coordinación aún no tiene titular registrado en Traza (al 2026-12-23, Sistemas Energéticos Sustentables), la solicitud llega a la Subdirección.
- Aprobar justifica de inmediato en todos los grupos, avisa a los profesores en la plataforma (sin correo) y deja el oficio en firma. El oficio no menciona el diagnóstico ni lleva anexos.
- Los documentos y las explicaciones se guardan cifrados. Los ven el alumno y quien resuelve; los profesores no.
- Las cuentas de profesor llegan a `oficios/subdireccion` solo si su área emite oficios; el archivo anterior (`/oficios`) les responde «Página no encontrada».

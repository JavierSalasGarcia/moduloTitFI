# Plan horario de los profesores

Módulo `app/Modules/PlanHorario` (ruta `/plan-horario`, menú **Documentos → Plan Horario**). Pedido por el Subdirector
Académico el 2026-12-21 para el periodo **2027A** (`Horario::PERIODO`).

- **Quién lo ve:** los profesores cuya **Plaza** (perfil; columna `profesores.categoria` de su ficha del directorio) es
  PTC, TA, MT o IxM (`Horario::disponible`). Con plaza Asignatura o vacía no les aparece y la ruta responde como página
  inexistente. Las plazas: Profesor de Tiempo Completo (PTC), Técnico Académico (TA), Medio tiempo (MT), Investigadores por
  México (IxM) y Asignatura (Asig) (`Profesores::CATEGORIAS`, `SIGLAS_PLAZA`).
- **Captura:** rejilla de lunes a sábado, de 7:00 a 21:00 continuo, por medias horas. Se elige una actividad (DOC, GAC, TUT, GA,
  FDP, OA, las del formato de la Secretaría de Docencia; la paleta queda fija al desplazar y dice cuál está activa) y se toca o
  arrastra sobre las franjas; el trazo sigue el dedo o el ratón (también en diagonal o de lado, sin saltarse medias horas).
  Tocar una franja con la misma actividad la quita. «Deshacer el último trazo», «Borrar todo», totales por actividad, por día y
  total en vivo (arriba, junto al título). Cada día se marca por separado (sin copiar días). No se exige un número de horas.
  Campos: Edificio, No. cubículo, nota y quién firma como jefe del área académica (una de las Coordinaciones de Docencia de
  licenciatura o la Coordinación de Estudios Avanzados; la persona sale de Organización con `Autoridades`).
- **PDF:** `Services/FormatoPdf.php`, una hoja carta horizontal en DM Sans, con tonos de gris por actividad. Lleva semestre y
  plaza, horas por actividad, nota breve y un **espacio en blanco de 94 × 60 mm para el sello** de aprobación de los HH. Consejos
  (el sello mide unos 5 × 5 cm con la fecha al centro). Firmas: profesor, jefe del área académica elegido y Subdirección
  Académica (siempre la segunda firma). Se firma en papel; **no se envía a las coordinaciones** ni pasa por `/firmas`.
- **Periodo:** el profesor cambia y vuelve a imprimir su plan hasta que la Subdirección **cierra el periodo**
  (`plan_horario_periodos`); cerrado, solo puede descargarlo. Se puede reabrir.
- **Concentrado:** `/plan-horario/ptc` (menú «Plan horario de los profesores») para el Subdirector Académico, su asistente y
  Administración (`Horario::veTodos`): plaza, horas por actividad, total, firmante, cubículo, última modificación y PDF de cada
  profesor; cerrar o reabrir el periodo; **Descargar Excel** con todo, incluidos quienes no lo han capturado.
- **Datos:** migración 119 (tablas `plan_horario` y `plan_horario_periodos`; agrega `ixm` a `profesores.categoria`). Las
  celdas son JSON `{"día-franja": "DOC"}`. Para abrir otro periodo basta cambiar `Horario::PERIODO`.

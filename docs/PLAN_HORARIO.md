# Plan horario de los PTC

Módulo `app/Modules/PlanHorario` (ruta `/plan-horario`, menú **Documentos → Plan Horario**). Pedido por el Subdirector
Académico el 2026-12-21 para el periodo **2027A** (`Horario::PERIODO`).

- **Quién lo ve:** solo los profesores de tiempo completo, es decir, cuentas cuya ficha del directorio tiene
  `profesores.categoria = 'ptc'` (`Horario::esPtc`). A los demás no les aparece y la ruta responde como página inexistente.
- **Captura:** rejilla de lunes a sábado, de 7:00 a 21:00, por medias horas. Se elige una actividad (DOC, GAC, TUT, GA, FDP, OA,
  las del formato de la Secretaría de Docencia) y se toca o arrastra sobre las franjas; tocar una franja con la misma actividad la
  quita. Totales por actividad y por día en vivo, «Copiar el lunes de martes a viernes» y «Borrar todo». Campos: Edificio,
  No. cubículo, nota y quién firma como jefe del área académica (una de las Coordinaciones de Docencia de licenciatura o la
  Coordinación de Estudios Avanzados; la persona sale de Organización con `Autoridades`).
- **PDF:** `Services/FormatoPdf.php`, una hoja carta horizontal en DM Sans, con tonos de gris por actividad para imprimir en blanco
  y negro. Firmas: profesor, jefe del área académica elegido y Subdirección Académica (siempre la segunda firma). Se firma en
  papel; **no se envía a las coordinaciones** ni pasa por `/firmas`.
- **Concentrado:** `/plan-horario/ptc` (menú «Plan horario de los PTC») para el Subdirector Académico, su asistente y
  Administración (`Horario::veTodos`): cada PTC con sus horas por actividad, total, firmante, cubículo y su PDF.
- **Datos:** tabla `plan_horario` (migración 119), una fila por cuenta y periodo; las celdas son JSON `{"día-franja": "DOC"}`.
  Para abrir otro periodo basta cambiar `Horario::PERIODO`.

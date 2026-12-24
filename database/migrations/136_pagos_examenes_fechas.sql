-- Pagos de exámenes por intervalo de fechas (docs/PAGOS_EXAMENES.md): cada pago guarda su tipo, carrera, profesor, materia y
-- la fecha de pago del reporte. Ningún dato del alumno. pex_renglones (sumas por carga) deja de usarse. Repetible.
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pex_pagos ADD COLUMN tipo CHAR(1) CHARACTER SET ascii NOT NULL DEFAULT 'E', ADD COLUMN carrera VARCHAR(8) NOT NULL DEFAULT 'OTR', ADD COLUMN profesor VARCHAR(160) NOT NULL DEFAULT '', ADD COLUMN materia VARCHAR(200) NOT NULL DEFAULT '', ADD COLUMN fecha_pago DATE NULL COMMENT 'Fecha de pago del reporte', ADD KEY ix_pex_pago_fecha (periodo, fecha_pago)", 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pex_pagos' AND COLUMN_NAME = 'fecha_pago');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- «Mis pagos de exámenes» (docs/PAGOS_EXAMENES.md): el profesor ve lo suyo por periodo y qué alumnos pagaron. De cada pago se
-- guarda el nombre del alumno, cifrado. pex_profesores dice de qué ficha del directorio es cada nombre del reporte; una persona
-- autorizada lo confirma y sin esa confirmación el profesor no ve nada. Repetible.
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pex_pagos ADD COLUMN alumno VARCHAR(600) CHARACTER SET ascii NULL COMMENT 'Nombre del alumno, cifrado (pex_pagos.alumno)', ADD KEY ix_pex_pago_profesor (profesor)", 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pex_pagos' AND COLUMN_NAME = 'alumno');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS pex_profesores (
  nombre VARCHAR(160) NOT NULL PRIMARY KEY COMMENT 'Como viene en el reporte',
  profesor_id INT UNSIGNED NOT NULL,
  confirmado_por INT UNSIGNED NULL,
  confirmado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_pex_profesor (profesor_id),
  CONSTRAINT fk_pex_profesor_ficha FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

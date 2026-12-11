-- Puestos y relevos (docs/PUESTOS.md): quién ocupa cada puesto de una dependencia, con fechas.
-- 1) El puesto de asistente de la dependencia se registra igual que el de titular.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE departamento_responsables MODIFY COLUMN cargo enum(''titular'',''jefe'',''coordinador'',''encargado'',''secretario'',''asistente'') NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departamento_responsables' AND COLUMN_NAME = 'cargo' AND COLUMN_TYPE NOT LIKE '%asistente%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- 2) Correo del puesto (por ejemplo, el de una coordinación): sirve de contacto y no para iniciar sesión.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE departamentos ADD COLUMN correo_puesto VARCHAR(120) NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departamentos' AND COLUMN_NAME = 'correo_puesto');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

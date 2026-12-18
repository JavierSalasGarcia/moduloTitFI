-- Número de cuenta del alumno: se puede cambiar una sola vez (la administración, al actuar como el alumno, sin límite).
-- cambios cuenta los cambios hechos por el propio alumno sobre un número ya registrado (validado o en revisión); corregir un
-- número rechazado no cuenta. cuenta_anterior guarda, cifrado, el número que tenía antes del último cambio. Repetible.
SET NAMES utf8mb4;

SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'alumno_cuentas' AND column_name = 'cambios'),
  'ALTER TABLE alumno_cuentas ADD COLUMN cambios TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER motivo', 'SELECT 1'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'alumno_cuentas' AND column_name = 'cuenta_anterior'),
  'ALTER TABLE alumno_cuentas ADD COLUMN cuenta_anterior TEXT NULL COMMENT ''Número anterior al último cambio, cifrado'' AFTER cambios', 'SELECT 1'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

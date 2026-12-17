-- Planes de estudio anteriores (menú Documentos → Planes de estudio): un plan con nombre no vigente se muestra aparte,
-- con un selector de plan, para no revolver sus programas con los del plan vigente. Repetible.
SET NAMES utf8mb4;

-- Columna nombre: nombre del plan anterior (Plan F2 (2004)…); NULL en el vigente.
SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'plan_estudios' AND column_name = 'nombre'),
  'ALTER TABLE plan_estudios ADD COLUMN nombre VARCHAR(80) NULL AFTER anio', 'SELECT 1'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

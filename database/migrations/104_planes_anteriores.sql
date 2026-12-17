-- Planes de estudio anteriores (menú Documentos → Planes de estudio): un plan con nombre no vigente se muestra aparte,
-- con un selector de plan, para no revolver sus programas con los del plan vigente. Repetible.
SET NAMES utf8mb4;

SET @hay := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'plan_estudios' AND column_name = 'nombre');
SET @sql := IF(@hay = 0, 'ALTER TABLE plan_estudios ADD COLUMN nombre VARCHAR(80) NULL COMMENT ''Nombre del plan anterior (Plan F2…); NULL en el vigente'' AFTER anio', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

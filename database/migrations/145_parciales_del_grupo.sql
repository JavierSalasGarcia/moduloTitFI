-- Mis clases: cada grupo decide cuántos exámenes parciales aplica (dos por omisión) y en qué semana va cada uno; por eso el tipo de
-- examen deja de ser una lista cerrada de dos. docs/MIS_CLASES.md. Repetible.
SET NAMES utf8mb4;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_grupos ADD COLUMN parciales TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT ''número de exámenes parciales del grupo''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_grupos' AND COLUMN_NAME = 'parciales');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
ALTER TABLE cls_examenes MODIFY tipo VARCHAR(12) NOT NULL COMMENT 'parcial1, parcial2, …';
ALTER TABLE cls_calificaciones MODIFY tipo VARCHAR(12) NOT NULL COMMENT 'parcial1, parcial2, …';

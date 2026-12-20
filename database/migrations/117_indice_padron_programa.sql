-- Índice para filtrar el padrón de alumnos por programa del SICDE (planes de estudio y reinscripciones). Solo estructura. Repetible.
SET NAMES utf8mb4;

SET @existe := (SELECT COUNT(*) FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'alumnos_padron' AND index_name = 'idx_padron_programa_sicde');
SET @sql := IF(@existe = 0, 'ALTER TABLE alumnos_padron ADD INDEX idx_padron_programa_sicde (programa_sicde)', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- Oficios por área (docs/OFICIOS.md): cada oficio lleva la plantilla con que se redactó y los datos de esa plantilla (p. ej. el justificante
-- de faltas: periodo, motivo y lista de alumnos). La columna `serie` (ya existente) identifica al área que emite y su numeración.
-- Solo estructura. Repetible.
SET NAMES utf8mb4;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN plantilla VARCHAR(30) CHARACTER SET ascii NOT NULL DEFAULT ''libre'' AFTER serie', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'plantilla');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN datos MEDIUMTEXT NULL AFTER plantilla', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'datos');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

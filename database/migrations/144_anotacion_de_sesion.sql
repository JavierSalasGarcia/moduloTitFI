-- Mis clases: la anotación del profesor se escribe al pasar lista, junto al tema visto, y ya no en la planeación didáctica.
-- docs/MIS_CLASES.md. Repetible.
SET NAMES utf8mb4;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_sesiones ADD COLUMN nota VARCHAR(300) NOT NULL DEFAULT '''' COMMENT ''anotación del profesor sobre la sesión (faltó tiempo, sobró, etc.)''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_sesiones' AND COLUMN_NAME = 'nota');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

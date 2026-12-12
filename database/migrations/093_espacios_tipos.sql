-- Auditorios y salas (docs/ESPACIOS.md): cada ocupación lleva su tipo (fija con cuánta anticipación puede apartarse), el programa de
-- estudios en los exámenes profesionales y, si la hay, la publicación de «Avisos y eventos» a la que corresponde.
-- Solo estructura (más la marca de los exámenes ya apartados por Titulación). Repetible.
SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE esp_reservas ADD COLUMN tipo VARCHAR(20) CHARACTER SET ascii NULL AFTER fecha', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'esp_reservas' AND COLUMN_NAME = 'tipo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE esp_reservas ADD COLUMN programa_id SMALLINT UNSIGNED NULL AFTER tipo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'esp_reservas' AND COLUMN_NAME = 'programa_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE esp_reservas ADD COLUMN evento_id INT UNSIGNED NULL AFTER programa_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'esp_reservas' AND COLUMN_NAME = 'evento_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

UPDATE esp_reservas SET tipo = 'examen' WHERE tipo IS NULL AND origen = 'titulacion';

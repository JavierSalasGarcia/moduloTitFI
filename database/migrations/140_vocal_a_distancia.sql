-- Examen de grado con un vocal a distancia (Art. 67 Bis del Reglamento de los Estudios Avanzados): además de «todo en línea», la
-- autorización por trámite puede ser para un solo vocal. docs/EXAMENES_PERIODO_Y_MODALIDAD.md. Repetible.
SET NAMES utf8mb4;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE exa_en_linea ADD COLUMN vocal_correo VARCHAR(190) NULL COMMENT ''si tiene valor, solo este vocal participa a distancia'' AFTER motivo, ADD COLUMN vocal_nombre VARCHAR(160) NULL AFTER vocal_correo, ADD COLUMN plataforma VARCHAR(80) NULL AFTER vocal_nombre, ADD COLUMN solicitado_el DATE NULL AFTER plataforma', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exa_en_linea' AND COLUMN_NAME = 'vocal_correo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

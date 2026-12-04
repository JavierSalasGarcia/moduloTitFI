-- Datos de perfil obligatorios: el alumnado declara su semestre más avanzado (aviso_preferencias.semestre) o que ya
-- concluyó sus estudios. Con eso se habilita Titulación de licenciatura desde 7.º semestre.
-- Repetible: solo agrega la columna si falta.

SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE aviso_preferencias ADD COLUMN concluyo_estudios TINYINT(1) NOT NULL DEFAULT 0 AFTER periodo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aviso_preferencias' AND COLUMN_NAME = 'concluyo_estudios');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

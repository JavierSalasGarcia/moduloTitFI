-- Redacciones preparadas del acuerdo del Consejo Académico: antes de la sesión se escribe, caso por caso, cómo quedaría el acuerdo si se avala,
-- si se avala con condición o si no se avala. En la sesión, al elegir la decisión, el cuadro del acuerdo se llena con esa redacción y se
-- edita en pleno; lo que se guarda en la sesión (acuerdo_academico) es la respuesta definitiva y no toca estas redacciones.
-- Repetible.
SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE consejos_asuntos ADD COLUMN redac_avala TEXT NULL", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'redac_avala');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE consejos_asuntos ADD COLUMN redac_no_avala TEXT NULL", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'redac_no_avala');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE consejos_asuntos ADD COLUMN redac_condiciona TEXT NULL", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'redac_condiciona');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

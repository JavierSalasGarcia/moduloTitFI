-- Posgrado: regla de operación de los planes curriculares sobre el sínodo. En MCI, DCI, DCTBC y MIAA solo puede ser
-- propietario el director o el codirector, no ambos; en MICS y MMT pueden estar los dos. Repetible: la regla se carga solo al crear la columna, para no pisar lo que la Coordinación cambie después en Configuración.
SET NAMES utf8mb4;

SET @regla_nueva = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_programa_sinodo' AND COLUMN_NAME = 'solo_uno_director');
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_programa_sinodo ADD COLUMN solo_uno_director TINYINT(1) NOT NULL DEFAULT 0 AFTER definitivo_tutor', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_programa_sinodo' AND COLUMN_NAME = 'solo_uno_director');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT IGNORE INTO pos_programa_sinodo (programa_id)
SELECT id FROM programas WHERE nivel = 'posgrado' AND siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA', 'MICS', 'MMT');

UPDATE pos_programa_sinodo s JOIN programas p ON p.id = s.programa_id
   SET s.solo_uno_director = IF(p.siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA'), 1, 0)
 WHERE @regla_nueva = 1 AND p.nivel = 'posgrado' AND p.siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA', 'MICS', 'MMT');

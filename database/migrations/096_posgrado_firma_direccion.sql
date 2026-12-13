-- Posgrado (docs/TITULACION.md): cuando la persona que firma por la Coordinación de Estudios Avanzados forma parte del
-- sínodo o de la dirección de tesis, su oficio de invitación y sus constancias los firma la Dirección de la Facultad
-- (rol «direccion_fi»), como en los machotes de la Coordinación. Repetible: solo cambia la columna si aún no lo tiene.
SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE pos_firmas MODIFY COLUMN rol ENUM(''director'',''sinodal'',''coordinacion'',''egresado'',''direccion_fi'') NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_firmas' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%direccion_fi%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

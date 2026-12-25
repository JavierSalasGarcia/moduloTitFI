-- Mis clases: aviso al alumno cuando baja del mínimo de asistencia (se avisa una vez por descenso) y relación de asistencia del grupo
-- enviada a firma del profesor. docs/MIS_CLASES.md, «Alerta temprana» y «Relación de asistencia». Repetible.
SET NAMES utf8mb4;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_alumnos ADD COLUMN aviso_asistencia TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = ya se le avisó que está abajo del mínimo de asistencia''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_alumnos' AND COLUMN_NAME = 'aviso_asistencia');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_grupos ADD COLUMN relacion_solicitud_id INT UNSIGNED NULL COMMENT ''última relación de asistencia enviada a firma (firma_solicitudes.id)''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_grupos' AND COLUMN_NAME = 'relacion_solicitud_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

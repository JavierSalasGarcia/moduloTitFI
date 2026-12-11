-- Oficios de la Subdirección: destinatarios por correo (aunque la persona aún no tenga cuenta) y grupos de alumnos por semestre y programa.
--  · ofs_oficio_destinos admite tipo «correo» (ref = índice ciego del correo, nunca el correo en claro) y refs más largas.
--  · ofs_destinatarios guarda el correo cifrado y su índice ciego (persona sin cuenta, anotada por correo).
-- Un oficio dirigido a un correo sin cuenta le aparece cuando se registra y verifica ese correo (docs/VINCULACION_DE_CUENTAS.md).
-- Solo estructura. Repetible.
SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficio_destinos MODIFY tipo ENUM(''usuario'',''profesor'',''grupo'',''correo'') NOT NULL, MODIFY ref VARCHAR(80) NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficio_destinos' AND COLUMN_NAME = 'tipo' AND COLUMN_TYPE LIKE '%correo%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_destinatarios ADD COLUMN correo_cifrado TEXT NULL AFTER profesor_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'correo_cifrado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_destinatarios ADD COLUMN correo_huella VARCHAR(80) NULL AFTER correo_cifrado, ADD KEY idx_ofs_dest_huella (correo_huella)', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'correo_huella');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

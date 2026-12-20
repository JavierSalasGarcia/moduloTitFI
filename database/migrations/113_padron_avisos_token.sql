-- Acuse de recibido de los correos de «Validar registros» (docs/PADRON_ALUMNOS.md): la dirección lleva un código aleatorio en lugar del
-- número consecutivo; aquí solo se guarda su huella. Solo estructura. Repetible.
SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE padron_avisos ADD COLUMN token_hash CHAR(64) CHARACTER SET ascii NULL, ADD UNIQUE KEY uq_padron_aviso_token (token_hash)', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'padron_avisos' AND COLUMN_NAME = 'token_hash');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

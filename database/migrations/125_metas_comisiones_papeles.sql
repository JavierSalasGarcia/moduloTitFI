-- Comisiones de las metas sin máximo de integrantes: un Responsable y colaboradores. El profesor se postula con un papel;
-- el coordinador decide el papel final y cierra la comisión cuando a su juicio hay suficientes aceptados.
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pdm_propuestas ADD COLUMN papel ENUM('responsable','colaborador') NOT NULL DEFAULT 'colaborador' AFTER usuario_id", 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdm_propuestas' AND COLUMN_NAME = 'papel');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pdm_comision_miembros ADD COLUMN papel ENUM('responsable','colaborador') NOT NULL DEFAULT 'colaborador' AFTER usuario_id", 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdm_comision_miembros' AND COLUMN_NAME = 'papel');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

ALTER TABLE pdm_comisiones MODIFY estado ENUM('abierta','cerrada','enviada','aprobada','cumplida','constancia') NOT NULL DEFAULT 'abierta';
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pdm_comisiones ADD COLUMN cerrada_en DATETIME NULL AFTER estado", 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdm_comisiones' AND COLUMN_NAME = 'cerrada_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Grupo de destinatarios de la comisión (Responsable y colaboradores) para convocar a sus reuniones.
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pdm_comisiones ADD COLUMN grupo_id INT UNSIGNED NULL AFTER cerrada_en", 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdm_comisiones' AND COLUMN_NAME = 'grupo_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

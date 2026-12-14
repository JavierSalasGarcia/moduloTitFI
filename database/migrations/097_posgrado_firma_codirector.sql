-- El voto aprobatorio lo firman, además del director, el codirector y el tutor cuando los hay (Art. 64, fracción III del REA).
-- Repetible: solo cambia la columna si todavía no admite esos roles.

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE pos_firmas MODIFY COLUMN rol ENUM(''director'',''sinodal'',''coordinacion'',''egresado'',''direccion_fi'',''codirector'',''tutor'') NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_firmas' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%codirector%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

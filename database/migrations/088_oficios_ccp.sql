-- Oficios de la Subdirección: campo opcional «c.c.p.» (con copia para), una persona por línea. Solo estructura. Repetible.
SET NAMES utf8mb4;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN ccp TEXT NULL AFTER cuerpo_html', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'ccp');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

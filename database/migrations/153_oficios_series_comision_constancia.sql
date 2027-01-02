-- Comisiones (SA/COM) y constancias (SA/CONST) de la Subdirección con numeración propia: el mismo número puede existir en ACAD/FI, SA/COM y
-- SA/CONST del mismo año. La unicidad pasa del número suelto al folio completo, que ya incluye la serie y el año.
-- Solo estructura. Repetible.

SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD UNIQUE KEY uq_ofs_folio (serie, numero_texto)', 'DO 0')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND INDEX_NAME = 'uq_ofs_folio');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE ofs_oficios DROP INDEX uq_ofs_numero, ADD KEY idx_ofs_numero (serie, anio, numero)', 'DO 0')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND INDEX_NAME = 'uq_ofs_numero');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

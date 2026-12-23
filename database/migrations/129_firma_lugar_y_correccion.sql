-- Lugar de la firma autógrafa: recuadro que elige cada firmante en «Firmas de documentos» (por documento) y recuadro de un oficio cuya
-- firma se corrigió. JSON en puntos PDF: página desde 0; x, y desde la esquina superior izquierda; w, h. NULL = lugar de siempre.
-- Solo estructura. Repetible.

SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_autografas ADD COLUMN area VARCHAR(160) DEFAULT NULL AFTER posicion', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_autografas' AND COLUMN_NAME = 'area');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN firma_caja VARCHAR(160) DEFAULT NULL AFTER tipo_firma', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'firma_caja');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

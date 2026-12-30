-- Segundo enlace por tutorial: el video vertical, para celular (migración repetible).
-- «url» queda como el horizontal (computadora). La dirección /ayuda/video/<token> elige según el dispositivo.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ayuda_videos ADD COLUMN url_vertical TEXT NULL AFTER url', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ayuda_videos' AND COLUMN_NAME = 'url_vertical');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

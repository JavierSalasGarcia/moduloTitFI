-- Avisos por correo de «te toca firmar» (docs/FIRMAS_UNICA.md, «Aviso por correo»): registro de lo enviado y de lo retenido por vacaciones.
-- Solo guarda la cuenta, el título y la ruta; ningún contenido del documento. Repetible.
CREATE TABLE IF NOT EXISTS avisos_firma (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  origen VARCHAR(20) CHARACTER SET ascii NOT NULL,
  titulo VARCHAR(200) NOT NULL,
  pide VARCHAR(160) NOT NULL DEFAULT '',
  ruta VARCHAR(200) NOT NULL,
  estado ENUM('retenido','enviando','enviado','fallido','omitido') NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviado_en DATETIME NULL,
  KEY ix_aviso_firma_persona (usuario_id, origen, estado),
  KEY ix_aviso_firma_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una misma firma puede ir en varios lugares del PDF: `area` guarda un recuadro {p,x,y,w,h} o una lista de ellos.
SET @s = (SELECT IF(COUNT(*) = 1, 'ALTER TABLE firma_autografas MODIFY COLUMN area TEXT DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_autografas' AND COLUMN_NAME = 'area' AND DATA_TYPE = 'varchar');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

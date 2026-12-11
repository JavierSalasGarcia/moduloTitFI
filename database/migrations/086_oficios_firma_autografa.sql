-- Oficios de la Subdirección: firma autógrafa digitalizada (garabato capturado en el celular + sello, quemados en el PDF) como alternativa
-- a la e.firma del SAT (docs/FIRMA_AUTOGRAFA.md). Solo estructura. Repetible.
SET NAMES utf8mb4;

-- Cómo se firmó cada oficio.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN tipo_firma ENUM(''efirma'',''autografa'') NOT NULL DEFAULT ''efirma'' AFTER pdf_firmado', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'tipo_firma');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Garabatos que llegan del celular y esperan a que el titular los confirme en la computadora. Duran minutos: se cifran en reposo,
-- se borran al usarse o al vencer, y el enlace del celular se guarda solo como huella SHA-256.
CREATE TABLE IF NOT EXISTS ofs_trazos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  trazo MEDIUMTEXT NULL,                       -- PNG en base64, cifrado (App\Core\Cifrado); NULL mientras el celular no lo envía
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vence_en DATETIME NOT NULL,
  recibido_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ofs_trazo_token (token_hash),
  KEY idx_ofs_trazo_oficio (oficio_id, usuario_id),
  CONSTRAINT fk_ofs_trazo_oficio FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

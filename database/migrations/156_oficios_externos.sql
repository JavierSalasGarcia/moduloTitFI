-- Entrega de oficios a personas externas: enlace personal de descarga sin cuenta, entrega por otro medio y aviso agrupado a la Coordinación.
-- Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ofs_enlaces (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  version CHAR(16) NOT NULL,                    -- inicio de la huella del PDF firmado: con otra versión el enlace deja de entregarlo
  clave VARCHAR(80) NOT NULL,                   -- la misma de ofs_entregas
  nombre VARCHAR(160) NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii NOT NULL,  -- el token solo viaja en el correo
  creado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  anulado_en DATETIME NULL,
  descargas INT UNSIGNED NOT NULL DEFAULT 0,
  primera_descarga DATETIME NULL,
  ultima_descarga DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ofs_enlace (token_hash),
  KEY idx_ofs_enlace (oficio_id, version, clave),
  CONSTRAINT fk_ofs_enlace FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_entregas MODIFY estado ENUM(''pendiente'',''enviando'',''enviado'',''fallo'',''sin_correo'',''otro_medio'') NOT NULL DEFAULT ''pendiente''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_entregas' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE LIKE '%otro_medio%');
PREPARE x FROM @s; EXECUTE x; DEALLOCATE PREPARE x;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_entregas ADD COLUMN aviso_area_en DATETIME NULL AFTER intentos', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_entregas' AND COLUMN_NAME = 'aviso_area_en');
PREPARE x FROM @s; EXECUTE x; DEALLOCATE PREPARE x;

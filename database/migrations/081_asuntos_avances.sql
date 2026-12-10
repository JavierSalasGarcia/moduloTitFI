-- Expedientes de asuntos: avances de seguimiento (texto cifrado por la aplicación) y adjuntos ligados a cada avance.
CREATE TABLE IF NOT EXISTS asunto_expediente_avances (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  texto MEDIUMTEXT NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_asunto_avance_expediente (expediente_id, fecha),
  CONSTRAINT fk_asunto_avance_expediente FOREIGN KEY (expediente_id) REFERENCES asunto_expedientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_asunto_avance_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_archivos' AND column_name = 'avance_id'),
  'ALTER TABLE asunto_expediente_archivos ADD COLUMN avance_id BIGINT UNSIGNED NULL AFTER expediente_id', 'SELECT 1'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Próxima fecha de seguimiento: quién la programó y para qué fecha ya se le avisó.
SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expedientes' AND column_name = 'proximo_seguimiento'),
  'ALTER TABLE asunto_expedientes ADD COLUMN proximo_seguimiento DATE NULL, ADD COLUMN proximo_por INT UNSIGNED NULL, ADD COLUMN proximo_avisado DATE NULL', 'SELECT 1'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

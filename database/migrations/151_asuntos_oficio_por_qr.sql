-- Casos del cuaderno con QR (docs/CASOS_DEL_CUADERNO.md): la persona del caso envía su oficio desde el QR de la hoja y ve el seguimiento.
-- Solo estructura; las huellas de los folios impresos se cargan con tools/sa/registrar_folios.py. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS asunto_expediente_personas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  expediente_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  estado ENUM('por_confirmar','confirmada','descartada') NOT NULL DEFAULT 'por_confirmar',
  resuelto_por INT UNSIGNED NULL,
  resuelto_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_asunto_persona (expediente_id, usuario_id),
  KEY ix_asunto_persona_usuario (usuario_id),
  CONSTRAINT fk_asunto_persona_expediente FOREIGN KEY (expediente_id) REFERENCES asunto_expedientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_asunto_persona_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asunto_folios_impresos (
  oficina VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 del folio; el folio no se guarda',
  registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (oficina, huella)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- reservada = 1: solo la ve quien gestiona el caso.
SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_avances' AND column_name = 'reservada'),
  'ALTER TABLE asunto_expediente_avances ADD COLUMN reservada TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_archivos' AND column_name = 'reservada'),
  'ALTER TABLE asunto_expediente_archivos ADD COLUMN reservada TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

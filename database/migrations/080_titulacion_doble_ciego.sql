-- Revisión de protocolos en doble ciego: copia anónima para los revisores, sorteo equitativo con propuesta,
-- recordatorios automáticos, anexos de los revisores y protocolo registrado con portada. Repetible.

SET NAMES utf8mb4;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'anonimo_ruta') = 0,
    'ALTER TABLE tit_revisiones ADD COLUMN anonimo_ruta VARCHAR(500) NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'propuesta_miembros') = 0,
    'ALTER TABLE tit_revisiones ADD COLUMN propuesta_miembros TEXT NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'propuesta_en') = 0,
    'ALTER TABLE tit_revisiones ADD COLUMN propuesta_en DATETIME NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'registrado_ruta') = 0,
    'ALTER TABLE tit_revisiones ADD COLUMN registrado_ruta VARCHAR(500) NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'registrado_hash') = 0,
    'ALTER TABLE tit_revisiones ADD COLUMN registrado_hash CHAR(64) NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'registrado_en') = 0,
    'ALTER TABLE tit_revisiones ADD COLUMN registrado_en DATETIME NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'registrado_token') = 0,
    'ALTER TABLE tit_revisiones ADD COLUMN registrado_token CHAR(64) NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revision_asignaciones' AND COLUMN_NAME = 'aviso_auto_en') = 0,
    'ALTER TABLE tit_revision_asignaciones ADD COLUMN aviso_auto_en DATETIME NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;


-- Archivos que un revisor anexa a su revisión (se integran al mensaje que recibe el pasante).
CREATE TABLE IF NOT EXISTS tit_revision_adjuntos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  asignacion_id BIGINT UNSIGNED NOT NULL,
  nombre VARCHAR(255) NOT NULL,
  ruta VARCHAR(500) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tit_adj_asig (asignacion_id),
  CONSTRAINT fk_tit_adj_asig FOREIGN KEY (asignacion_id) REFERENCES tit_revision_asignaciones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

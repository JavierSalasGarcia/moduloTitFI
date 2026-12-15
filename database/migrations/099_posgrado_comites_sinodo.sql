-- Posgrado: qué integrantes del comité (asesor, coasesor y tutor) pueden estar en el sínodo del previo y del definitivo por
-- programa, y datos que la Coordinación agrega a los comités tutorales de pos_comites (migración 053): el protocolo registrado
-- ante la Secretaría de Ciencias y la cuenta de cada integrante. Repetible. Solo estructura.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pos_programa_sinodo (
  programa_id smallint unsigned NOT NULL,
  previo_director tinyint(1) NOT NULL DEFAULT 1,
  previo_codirector tinyint(1) NOT NULL DEFAULT 1,
  previo_tutor tinyint(1) NOT NULL DEFAULT 1,
  definitivo_director tinyint(1) NOT NULL DEFAULT 1,
  definitivo_codirector tinyint(1) NOT NULL DEFAULT 1,
  definitivo_tutor tinyint(1) NOT NULL DEFAULT 1,
  previo_max tinyint unsigned DEFAULT NULL,
  definitivo_max tinyint unsigned DEFAULT NULL,
  actualizado_por int unsigned DEFAULT NULL,
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (programa_id),
  CONSTRAINT fk_pos_prog_sinodo_programa FOREIGN KEY (programa_id) REFERENCES programas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_comites ADD COLUMN protocolo_ruta VARCHAR(255) NULL, ADD COLUMN protocolo_huella CHAR(64) NULL, ADD COLUMN protocolo_por INT UNSIGNED NULL, ADD COLUMN protocolo_en DATETIME NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_comites' AND COLUMN_NAME = 'protocolo_ruta');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_comite_miembros ADD COLUMN usuario_id INT UNSIGNED NULL AFTER profesor_id, ADD KEY idx_pos_comite_miembro_usuario (usuario_id), ADD CONSTRAINT fk_pos_comite_miembro_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_comite_miembros' AND COLUMN_NAME = 'usuario_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

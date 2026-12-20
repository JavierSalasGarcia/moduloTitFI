-- Recordatorios para completar datos del perfil que usan los formatos de Titulación y Posgrado (vigencia de la firma
-- electrónica UAEMéx, grado, género…). Cada envío queda registrado: el personal ve cuándo fue el último y el correo
-- siguiente le recuerda a la persona en qué fechas ya se le pidió. Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS perfil_recordatorios (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(120) NOT NULL,
  dato VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  enviado_por INT UNSIGNED NULL,
  modulo VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_perfil_rec_email (email, dato, enviado_en),
  CONSTRAINT fk_perfil_rec_usuario FOREIGN KEY (enviado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

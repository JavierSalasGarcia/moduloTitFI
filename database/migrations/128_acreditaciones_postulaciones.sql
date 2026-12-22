-- Acreditaciones: postulaciones a las comisiones de cada criterio (por el QR del catálogo) y cierre de la postulación.
-- Repetible.
CREATE TABLE IF NOT EXISTS acr_postulaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programa_id SMALLINT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  criterio VARCHAR(12) NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  papel ENUM('responsable','colaborador') NOT NULL DEFAULT 'colaborador',
  aspecto VARCHAR(20) NOT NULL DEFAULT '',
  estado ENUM('propuesta','aceptada','rechazada') NOT NULL DEFAULT 'propuesta',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_acr_postulacion (programa_id, perfil, criterio, anio, usuario_id),
  KEY idx_acr_postulacion_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS acr_cierres (
  programa_id SMALLINT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  criterio VARCHAR(12) NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  cerrada_por INT UNSIGNED NOT NULL,
  cerrada_en DATETIME NOT NULL,
  PRIMARY KEY (programa_id, perfil, criterio, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

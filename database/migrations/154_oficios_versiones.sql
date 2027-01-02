-- Borradores compartidos de oficios: versiones del contenido (quién cambió qué) y lo último que vio cada persona. Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ofs_versiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  contenido MEDIUMTEXT NOT NULL,                -- JSON cifrado: asunto, destinatario, cuerpo, copias, quién firma y fecha
  creado_en DATETIME NOT NULL,
  actualizado_en DATETIME NOT NULL,             -- los guardados seguidos de una misma persona forman una sola versión
  PRIMARY KEY (id),
  KEY idx_ofs_ver (oficio_id, id),
  CONSTRAINT fk_ofs_ver FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS ofs_vistas (
  oficio_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL DEFAULT 0,   -- última versión que vio; 0 = la original
  visto_en DATETIME NOT NULL,
  presente_en DATETIME NULL,                    -- lo tiene abierto en la pantalla de borradores
  PRIMARY KEY (oficio_id, usuario_id),
  CONSTRAINT fk_ofs_vista FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

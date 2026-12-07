-- Otros recursos: enlaces personales con descripción (documentos compartidos, sitios web). Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS enlaces_recursos (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int(10) unsigned NOT NULL,
  categoria varchar(80) NOT NULL DEFAULT '',
  titulo varchar(160) NOT NULL,
  url varchar(1000) NOT NULL,
  descripcion text DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_usuario (usuario_id, categoria),
  CONSTRAINT enlaces_recursos_ibfk_1 FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

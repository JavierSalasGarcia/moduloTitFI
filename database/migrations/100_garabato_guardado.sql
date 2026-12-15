-- Garabato guardado de quienes firman muchos documentos (coordinadores de carrera, Subdirector Académico, Director,
-- coordinación de posgrado): se dibuja una vez y se reutiliza. El trazo se guarda cifrado (App\Core\Cifrado), nunca en claro.
-- Repetible. Solo estructura.
CREATE TABLE IF NOT EXISTS usuario_garabatos (
  usuario_id int unsigned NOT NULL,
  png mediumtext NOT NULL,
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_usuario_garabato_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

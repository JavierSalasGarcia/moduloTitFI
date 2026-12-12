-- Firma autógrafa (garabato) sobre cualquier PDF del módulo Firmas, con registro verificable por huella SHA-256.
-- firma_autografas: una fila por firma estampada. sha256_despues es la huella del PDF tal como salió de la plataforma,
-- y con ella la página pública de verificación comprueba que un archivo no se haya modificado.
-- firma_trazos: relevo celular a computadora del garabato (enlace de un solo uso, trazo cifrado que se borra al usarse o al vencer).

CREATE TABLE IF NOT EXISTS firma_autografas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo CHAR(16) NOT NULL,
  solicitud_id INT UNSIGNED NOT NULL,
  documento_id INT UNSIGNED NOT NULL,
  firmante_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  nombre_firmante VARCHAR(160) NOT NULL,
  orden INT UNSIGNED NOT NULL DEFAULT 1,
  sha256_antes CHAR(64) NOT NULL,
  sha256_despues CHAR(64) NOT NULL,
  pagina VARCHAR(10) NOT NULL DEFAULT 'ultima',
  posicion VARCHAR(20) NOT NULL DEFAULT 'abajo_derecha',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_autografa_codigo (codigo),
  KEY idx_firma_autografa_sha (sha256_despues),
  KEY idx_firma_autografa_doc (documento_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS firma_trazos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  trazo MEDIUMTEXT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vence_en DATETIME NOT NULL,
  recibido_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_trazo_token (token_hash),
  KEY idx_firma_trazo_sol (solicitud_id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT IGNORE INTO ajustes (clave, valor, descripcion) VALUES
  ('firma_electronica_autorizada', '0', 'Firma electrónica (e.firma del SAT en Oficios y PAdES en Firmas): 1 la habilita, 0 la muestra deshabilitada. Mientras no esté autorizada solo se firma con garabato.');

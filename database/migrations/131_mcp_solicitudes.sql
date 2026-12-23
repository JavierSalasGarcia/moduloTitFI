-- Solicitudes de llave MCP (docs/MCP.md, «Llaves»): la persona la pide en Herramientas, la administración o la Subdirección Académica la aprueba y ella
-- misma genera su llave. La última solicitud de cada persona dice si puede tener llave. Solo estructura. Repetible.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS mcp_solicitudes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  motivo VARCHAR(400) NOT NULL DEFAULT '',
  estado ENUM('pendiente','aprobada','negada','retirada') NOT NULL DEFAULT 'pendiente',
  nota VARCHAR(400) DEFAULT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_por INT UNSIGNED DEFAULT NULL,
  resuelto_en DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_mcp_solicitud_usuario (usuario_id, id),
  KEY idx_mcp_solicitud_estado (estado),
  CONSTRAINT fk_mcp_solicitud_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_mcp_solicitud_resuelve FOREIGN KEY (resuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

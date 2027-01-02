-- Entrega de un oficio firmado a cada persona implicada: a quién le llegó, a quién no y qué falta reintentar. Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ofs_entregas (
  oficio_id INT UNSIGNED NOT NULL,
  version CHAR(16) NOT NULL,                    -- inicio de la huella del PDF firmado, para que una sustitución se entregue de nuevo
  clave VARCHAR(80) NOT NULL,                   -- índice ciego del correo o, sin correo, huella del nombre
  nombre VARCHAR(160) NOT NULL,
  estado ENUM('pendiente','enviando','enviado','fallo','sin_correo') NOT NULL DEFAULT 'pendiente',
  avisado TINYINT(1) NOT NULL DEFAULT 0,        -- ya se dejó la notificación en Traza FI
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  actualizado_en DATETIME NOT NULL,
  PRIMARY KEY (oficio_id, version, clave),
  CONSTRAINT fk_ofs_entrega FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

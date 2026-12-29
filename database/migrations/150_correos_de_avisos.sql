-- Correo que acompaña a una notificación de Traza FI cuando a alguien le toca hacer algo (App\Core\CorreoAviso, docs/GUIA_MODULOS.md):
-- cola con espera en vacaciones y al llegar al tope diario, y conteo por hora de lo que sale de la cuenta de correo. Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS avisos_correo (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  notificacion_id BIGINT UNSIGNED NOT NULL,
  estado ENUM('pendiente','enviando','enviado','omitido','fallido') NOT NULL DEFAULT 'pendiente',
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_en DATETIME NULL,
  UNIQUE KEY uq_aviso_correo (notificacion_id),
  KEY ix_aviso_correo_estado (estado, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS correos_conteo (
  hora DATETIME NOT NULL PRIMARY KEY COMMENT 'Inicio de la hora',
  enviados INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Destinatarios de los correos que aceptó el proveedor'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

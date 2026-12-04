-- Los datos de perfil del alumnado y profesorado se capturan una sola vez; cualquier cambio posterior es una solicitud que
-- valida la Administración o la Subdirección Académica. `datos` y `motivo` se guardan cifrados (App\Core\Cifrado).
-- Repetible.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS perfil_cambios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  datos TEXT NOT NULL,
  motivo TEXT NOT NULL,
  estado ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  creado_en DATETIME NOT NULL,
  resuelto_por INT UNSIGNED NULL,
  resuelto_en DATETIME NULL,
  nota VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_perfil_cambios_estado (estado, creado_en),
  KEY idx_perfil_cambios_usuario (usuario_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

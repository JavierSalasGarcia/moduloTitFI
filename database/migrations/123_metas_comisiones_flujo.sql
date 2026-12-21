-- Flujo de las comisiones de las metas (docs/METAS_PLAN_DESARROLLO.md): autopropuestas por QR, invitaciones que cada
-- profesor acepta o rechaza, envío a los HH. Consejos (solicitud que firma quien ocupa el puesto), aprobación del
-- Subdirector Académico que bloquea la comisión, y oficios de comisión y de constancia con dos firmas (Firmas).

CREATE TABLE IF NOT EXISTS pdm_propuestas (
  tarea CHAR(40) NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  avisado_en DATETIME NULL,                      -- aviso de que no quedó, con el enlace a los catálogos
  PRIMARY KEY (tarea, usuario_id),
  KEY idx_pdm_prop_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pdm_comisiones
    ADD COLUMN estado ENUM('abierta','enviada','aprobada','cumplida','constancia') NOT NULL DEFAULT 'abierta' AFTER actividad,
    ADD COLUMN entrega_id INT UNSIGNED NULL AFTER tarea,
    ADD COLUMN enviada_en DATETIME NULL, ADD COLUMN aprobada_por INT UNSIGNED NULL, ADD COLUMN aprobada_en DATETIME NULL,
    ADD COLUMN firma_comision_id INT UNSIGNED NULL, ADD COLUMN firma_constancia_id INT UNSIGNED NULL", 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdm_comisiones' AND COLUMN_NAME = 'estado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pdm_comision_miembros
    ADD COLUMN estado ENUM('invitado','aceptado','rechazado') NOT NULL DEFAULT 'invitado',
    ADD COLUMN invitado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD COLUMN respondido_en DATETIME NULL", 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdm_comision_miembros' AND COLUMN_NAME = 'estado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

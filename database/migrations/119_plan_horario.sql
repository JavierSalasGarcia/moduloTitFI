-- Plan horario de los profesores de tiempo completo (PTC): distribución de actividades académicas por medias horas,
-- de lunes a sábado, para imprimirse en PDF y firmarse en papel (docs/PLAN_HORARIO.md). Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS plan_horario (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  periodo VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  edificio VARCHAR(60) NOT NULL DEFAULT '',
  cubiculo VARCHAR(20) NOT NULL DEFAULT '',
  firmante VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  celdas TEXT NOT NULL,
  nota VARCHAR(500) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plan_horario (usuario_id, periodo),
  CONSTRAINT fk_plan_horario_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

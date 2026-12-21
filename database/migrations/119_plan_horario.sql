-- Plan horario de los profesores (PTC, TA, MT e IxM): distribución de actividades académicas por medias horas, de lunes a
-- sábado, para imprimirse en PDF y firmarse en papel (docs/PLAN_HORARIO.md). Agrega la plaza «Investigadores por México»
-- a `profesores.categoria` (en pantalla, «Plaza») y el cierre de periodo de la Subdirección. Solo estructura. Repetible.
SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE profesores MODIFY COLUMN categoria ENUM(''ptc'',''medio_tiempo'',''asignatura'',''tecnico_academico'',''ixm'') NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'profesores' AND COLUMN_NAME = 'categoria'
           AND COLUMN_TYPE NOT LIKE '%ixm%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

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

CREATE TABLE IF NOT EXISTS plan_horario_periodos (
  periodo VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  cerrado TINYINT(1) NOT NULL DEFAULT 0,
  cambiado_por INT UNSIGNED NULL,
  cambiado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (periodo),
  CONSTRAINT fk_plan_horario_periodo_usuario FOREIGN KEY (cambiado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

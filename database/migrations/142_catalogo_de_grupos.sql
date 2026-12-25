-- Mis clases: catálogo de grupos del semestre. El profesor elige su grupo de aquí; ya no lo escribe. Lo carga la Subdirección
-- Académica. Los grupos que ya existían entran al catálogo para que nada quede fuera. docs/MIS_CLASES.md. Repetible.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS cls_grupos_catalogo (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  periodo VARCHAR(10) NOT NULL,
  programa VARCHAR(12) NOT NULL,
  clave VARCHAR(20) NOT NULL DEFAULT '',
  materia VARCHAR(160) NOT NULL,
  grupo VARCHAR(20) NOT NULL,
  creado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cls_grupo_catalogo (periodo, programa, materia, grupo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO cls_grupos_catalogo (periodo, programa, clave, materia, grupo)
  SELECT periodo, programa, MAX(clave), materia, grupo FROM gru_grupos WHERE activo = 1 GROUP BY periodo, programa, materia, grupo;

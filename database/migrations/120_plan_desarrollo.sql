-- Plan de Desarrollo (Anexo 1, «Pilares y proyectos para la transformación universitaria») y la asignación de sus
-- proyectos a las áreas de la Facultad, que cada área ve en «Funciones de mi área». Solo estructura; el contenido lo carga
-- tools/cargar_plan_desarrollo.php. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pd_proyectos (
  id TINYINT UNSIGNED NOT NULL,
  pilar TINYINT UNSIGNED NOT NULL,
  pilar_nombre VARCHAR(160) NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pd_apartados (
  id SMALLINT UNSIGNED NOT NULL,
  proyecto_id TINYINT UNSIGNED NOT NULL,
  orden TINYINT UNSIGNED NOT NULL,
  nombre VARCHAR(200) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  KEY ix_pd_apartados_proyecto (proyecto_id, orden),
  CONSTRAINT fk_pd_apartados_proyecto FOREIGN KEY (proyecto_id) REFERENCES pd_proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pd_lineas (
  id SMALLINT UNSIGNED NOT NULL,
  apartado_id SMALLINT UNSIGNED NOT NULL,
  orden TINYINT UNSIGNED NOT NULL,
  texto VARCHAR(300) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_pd_lineas_apartado (apartado_id, orden),
  CONSTRAINT fk_pd_lineas_apartado FOREIGN KEY (apartado_id) REFERENCES pd_apartados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una fila asigna un proyecto completo (apartado_id NULL) o solo uno de sus apartados a un área completa
-- (departamento_id NULL) o a un departamento.
CREATE TABLE IF NOT EXISTS pd_asignaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyecto_id TINYINT UNSIGNED NOT NULL,
  apartado_id SMALLINT UNSIGNED NULL,
  area_id INT UNSIGNED NULL,
  departamento_id INT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY ix_pd_asig_area (area_id),
  KEY ix_pd_asig_depto (departamento_id),
  CONSTRAINT fk_pd_asig_proyecto FOREIGN KEY (proyecto_id) REFERENCES pd_proyectos(id) ON DELETE CASCADE,
  CONSTRAINT fk_pd_asig_apartado FOREIGN KEY (apartado_id) REFERENCES pd_apartados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sustento de cada asignación: números de las funciones del Manual de Organización (departamento.función) que la respaldan;
-- vacío cuando el manual no da a esa área una función clara para el proyecto (hueco).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pd_asignaciones ADD COLUMN sustento VARCHAR(255) NOT NULL DEFAULT '''' AFTER departamento_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pd_asignaciones' AND COLUMN_NAME = 'sustento');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

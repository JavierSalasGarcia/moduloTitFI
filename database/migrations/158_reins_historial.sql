-- Asignaturas sugeridas en altas y bajas (docs/REINSCRIPCIONES.md, «Asignaturas sugeridas»): situación de cada asignatura según SICDE,
-- sin calificaciones, y lo que pide cada plan. Solo estructura: el historial se carga en Configuración. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS reins_historial (
  cuenta_indice CHAR(64) NOT NULL COMMENT 'Índice ciego del número de cuenta normalizado',
  materias TEXT NOT NULL COMMENT 'Por plan: aprobada, reprobada, inscrita o pendiente. Cifrado y sin calificaciones',
  fecha_dato DATE NOT NULL COMMENT 'Día en que se extrajo de SICDE',
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (cuenta_indice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Sin renglón, la seriación del plan no está confirmada y no se dice cuántas optativas faltan.
CREATE TABLE IF NOT EXISTS reins_planes (
  plan_version VARCHAR(20) NOT NULL,
  seriacion_completa TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = reins_ua.seriacion se cotejó con el mapa curricular',
  optativas TINYINT UNSIGNED NULL COMMENT 'Optativas que pide el plan, NULL = sin confirmar',
  PRIMARY KEY (plan_version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- La de Civil 2019 ya estaba en el catálogo y coincide completa con su mapa curricular.
INSERT IGNORE INTO reins_planes (plan_version, seriacion_completa) VALUES ('ICI-F19', 1);

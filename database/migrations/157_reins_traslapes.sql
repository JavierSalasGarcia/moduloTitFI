-- Traslapes en altas y bajas (docs/REINSCRIPCIONES.md, «Traslapes»): máximo permitido por carrera y periodo, grupos ofertados con
-- su horario y horario inscrito de cada alumno. Solo estructura: los datos se cargan en Configuración. Repetible.
SET NAMES utf8mb4;

-- Sin renglón, la carrera no permite traslapes.
CREATE TABLE IF NOT EXISTS reins_traslapes (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  siglas VARCHAR(12) NOT NULL,
  maximo SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Minutos permitidos en cada cruce: 0, 30, 60 o 90',
  cambiado_por INT UNSIGNED NULL,
  cambiado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (periodo_id, siglas),
  CONSTRAINT fk_reins_traslape_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id),
  CONSTRAINT fk_reins_traslape_usuario FOREIGN KEY (cambiado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reins_grupos (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  clave VARCHAR(12) NOT NULL,
  grupo VARCHAR(12) NOT NULL,
  dia TINYINT UNSIGNED NOT NULL COMMENT '1 = lunes … 6 = sábado, 0 = grupo sin horario en el archivo',
  inicio SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Minutos desde las 00:00',
  fin SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  nombre VARCHAR(160) NOT NULL DEFAULT '',
  PRIMARY KEY (periodo_id, clave, grupo, dia, inicio),
  CONSTRAINT fk_reins_grupo_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reins_horarios (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  cuenta_indice CHAR(64) NOT NULL COMMENT 'Índice ciego del número de cuenta normalizado',
  clases TEXT NOT NULL COMMENT 'Horario inscrito según SICDE, cifrado',
  fecha_dato DATE NOT NULL COMMENT 'Día en que se extrajo de SICDE',
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (periodo_id, cuenta_indice),
  CONSTRAINT fk_reins_horario_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Última carga de cada archivo, sin su contenido.
CREATE TABLE IF NOT EXISTS reins_cargas (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  tipo ENUM('grupos','horarios') NOT NULL,
  fecha_dato DATE NOT NULL,
  registros INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Grupos o alumnos del último archivo',
  cargado_por INT UNSIGNED NULL,
  cargado_en DATETIME NOT NULL,
  PRIMARY KEY (periodo_id, tipo),
  CONSTRAINT fk_reins_carga_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id),
  CONSTRAINT fk_reins_carga_usuario FOREIGN KEY (cargado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

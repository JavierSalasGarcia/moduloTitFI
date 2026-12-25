-- «Pagos de exámenes» (docs/PAGOS_EXAMENES.md): exámenes extraordinarios pagados, por periodo y por corte, ya sumados por
-- carrera, profesor y materia. Sale del reporte de referencias de Servicios Escolares; aquí no se guarda ningún dato de alumnos:
-- de cada pago solo queda una huella de su referencia, para que un corte posterior no lo vuelva a contar. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pex_periodos (
  periodo VARCHAR(8) NOT NULL PRIMARY KEY COMMENT '2026B, 2027A…',
  costo_unitario DECIMAL(8,2) NOT NULL DEFAULT 69.50 COMMENT 'Lo que recibe el profesor por examen',
  centro_costo VARCHAR(30) NOT NULL DEFAULT '',
  proyecto VARCHAR(30) NOT NULL DEFAULT '',
  elaboro VARCHAR(160) NOT NULL DEFAULT '',
  autorizo VARCHAR(160) NOT NULL DEFAULT '',
  cotejo VARCHAR(160) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Un corte es una carga del reporte: trae solo los pagos que no estaban en los cortes anteriores del periodo.
CREATE TABLE IF NOT EXISTS pex_cortes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  periodo VARCHAR(8) NOT NULL,
  numero SMALLINT UNSIGNED NOT NULL,
  fecha DATE NULL COMMENT 'Fecha del formato. NULL: la del día en que se descarga',
  folio VARCHAR(40) NOT NULL DEFAULT '',
  examenes INT UNSIGNED NOT NULL DEFAULT 0,
  repetidos INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Pagos del archivo que ya estaban en un corte anterior',
  otros_conceptos INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Pagos del archivo que no eran extraordinarios',
  sin_profesor INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Extraordinarios sin profesor en el reporte, quedan para un corte posterior',
  cargado_por INT UNSIGNED NULL,
  cargado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pex_corte (periodo, numero),
  CONSTRAINT fk_pex_corte_periodo FOREIGN KEY (periodo) REFERENCES pex_periodos (periodo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS pex_renglones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  corte_id INT UNSIGNED NOT NULL,
  carrera VARCHAR(8) NOT NULL COMMENT 'ICI, ICO, IEL, IME, ISES, IIA u OTR',
  profesor VARCHAR(160) NOT NULL,
  materia VARCHAR(200) NOT NULL,
  cantidad SMALLINT UNSIGNED NOT NULL,
  KEY ix_pex_renglon (corte_id, carrera, profesor),
  CONSTRAINT fk_pex_renglon_corte FOREIGN KEY (corte_id) REFERENCES pex_cortes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Huella de cada pago ya incluido en un corte (16 caracteres del SHA-256 de «periodo|referencia»). No identifica al alumno.
CREATE TABLE IF NOT EXISTS pex_pagos (
  periodo VARCHAR(8) NOT NULL,
  huella CHAR(16) CHARACTER SET ascii NOT NULL,
  corte_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (periodo, huella),
  KEY ix_pex_pago_corte (corte_id),
  CONSTRAINT fk_pex_pago_corte FOREIGN KEY (corte_id) REFERENCES pex_cortes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

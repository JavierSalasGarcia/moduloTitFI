-- Planes de estudio de las licenciaturas (menú Documentos → Planes de estudio): plan curricular, asignaturas por periodo y los
-- documentos de cada una (programa de estudios, guía de evaluación, guía pedagógica, guion instruccional…).
-- Los PDF viven en storage/planes/ y el contenido se carga con tools/planes/cargar.py (docs/PLANES_DE_ESTUDIO.md). Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS plan_estudios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programa_id SMALLINT UNSIGNED NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL COMMENT 'Año de aprobación del plan',
  creditos SMALLINT UNSIGNED NULL,
  vigente TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_plan (programa_id, anio),
  CONSTRAINT fk_plan_programa FOREIGN KEY (programa_id) REFERENCES programas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS plan_asignaturas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  periodo TINYINT UNSIGNED NOT NULL,
  optativa TINYINT(1) NOT NULL DEFAULT 0,
  linea VARCHAR(80) NULL COMMENT 'Línea de acentuación de las optativas',
  orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_asignatura (plan_id, nombre),
  CONSTRAINT fk_asignatura_plan FOREIGN KEY (plan_id) REFERENCES plan_estudios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS plan_documentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  asignatura_id INT UNSIGNED NULL COMMENT 'NULL: documento del plan completo',
  tipo VARCHAR(30) NOT NULL COMMENT 'Clave de App\\Modules\\Planes\\Planes::TIPOS',
  titulo VARCHAR(200) NOT NULL,
  archivo VARCHAR(255) NOT NULL COMMENT 'Ruta dentro de storage/',
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  paginas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_archivo (archivo),
  KEY ix_asignatura (asignatura_id, tipo),
  CONSTRAINT fk_documento_plan FOREIGN KEY (plan_id) REFERENCES plan_estudios (id) ON DELETE CASCADE,
  CONSTRAINT fk_documento_asignatura FOREIGN KEY (asignatura_id) REFERENCES plan_asignaturas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

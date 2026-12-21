-- Seguimiento de las metas del Plan de Desarrollo 2026-2030 (docs/METAS_PLAN_DESARROLLO.md): metas, su asignación a puestos
-- (no a personas: si cambia quien ocupa el puesto, lo hereda), la programación trimestral con sus evidencias y revisión, la
-- bitácora de cambios a la programación y el registro de avisos enviados. Solo estructura; el contenido lo carga
-- tools/cargar_metas_plan.php. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pdm_metas (
  id VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  proyecto TINYINT UNSIGNED NOT NULL,
  eje VARCHAR(200) NOT NULL,
  objetivo VARCHAR(255) NOT NULL,
  numero TINYINT UNSIGNED NOT NULL,
  texto TEXT NOT NULL,
  medicion VARCHAR(60) NOT NULL DEFAULT '',
  area_plan VARCHAR(120) NOT NULL DEFAULT '',
  tipo VARCHAR(20) NOT NULL DEFAULT 'cantidad',
  valores TEXT NOT NULL,
  holgura TEXT NOT NULL,
  revisar TINYINT(1) NOT NULL DEFAULT 0,
  nota TEXT NOT NULL,
  PRIMARY KEY (id),
  KEY ix_pdm_metas_proyecto (proyecto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pdm_asignaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  meta_id VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  puesto VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  rol VARCHAR(12) NOT NULL DEFAULT 'principal',
  cantidad_total DECIMAL(12,2) NULL,
  meta_asignada TEXT NOT NULL,
  actividades TEXT NOT NULL,
  PRIMARY KEY (id),
  KEY ix_pdm_asig_meta (meta_id),
  KEY ix_pdm_asig_puesto (puesto),
  CONSTRAINT fk_pdm_asig_meta FOREIGN KEY (meta_id) REFERENCES pdm_metas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una entrega programada: lo que el puesto ejecuta o reporta en un trimestre, con su evidencia (.zip) y su revisión.
CREATE TABLE IF NOT EXISTS pdm_programacion (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asignacion_id INT UNSIGNED NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  trimestre TINYINT UNSIGNED NOT NULL,
  cantidad DECIMAL(12,2) NULL,
  unidad VARCHAR(60) NOT NULL DEFAULT '',
  registro VARCHAR(20) NOT NULL DEFAULT 'ejecución',
  fecha_limite DATE NOT NULL,
  semestre VARCHAR(6) NOT NULL DEFAULT '',
  estado ENUM('pendiente','enviada','aceptada','observaciones') NOT NULL DEFAULT 'pendiente',
  logrado DECIMAL(12,2) NULL,
  nota_envio VARCHAR(1000) NOT NULL DEFAULT '',
  evidencia_archivo VARCHAR(255) NULL,
  evidencia_nombre VARCHAR(255) NULL,
  evidencia_tamano INT UNSIGNED NULL,
  enviada_por INT UNSIGNED NULL,
  enviada_en DATETIME NULL,
  revisada_por INT UNSIGNED NULL,
  revisada_en DATETIME NULL,
  observaciones VARCHAR(2000) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  KEY ix_pdm_prog_asig (asignacion_id),
  KEY ix_pdm_prog_periodo (anio, trimestre),
  KEY ix_pdm_prog_estado (estado, fecha_limite),
  CONSTRAINT fk_pdm_prog_asig FOREIGN KEY (asignacion_id) REFERENCES pdm_asignaciones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora de cambios a la programación (cantidad, fecha límite, puesto responsable) y de envíos y revisiones.
CREATE TABLE IF NOT EXISTS pdm_bitacora (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asignacion_id INT UNSIGNED NULL,
  programacion_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  accion VARCHAR(40) NOT NULL,
  detalle VARCHAR(1000) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_pdm_bit_asig (asignacion_id),
  KEY ix_pdm_bit_prog (programacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos ya enviados (uno por persona, tipo y día), para no repetirlos.
CREATE TABLE IF NOT EXISTS pdm_avisos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clave VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  email VARCHAR(190) NOT NULL,
  enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pdm_avisos (clave, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

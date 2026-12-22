-- Acreditaciones, etapa 2: encargados por criterio, evidencias y cortes semestrales.
-- Repetible. El perfil es la clave del archivo de app/Modules/Acreditaciones/perfiles y el criterio su numeración oficial.
CREATE TABLE IF NOT EXISTS acr_encargos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programa_id SMALLINT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  criterio VARCHAR(12) NOT NULL,
  aspecto VARCHAR(20) NOT NULL DEFAULT '',
  usuario_id INT UNSIGNED NOT NULL,
  papel ENUM('responsable','colaborador') NOT NULL DEFAULT 'colaborador',
  anio SMALLINT UNSIGNED NOT NULL,
  estado ENUM('propuesto','comisionado') NOT NULL DEFAULT 'propuesto',
  asignado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_acr_encargo (programa_id, perfil, criterio, aspecto, usuario_id, anio),
  KEY idx_acr_encargo_usuario (usuario_id, anio),
  KEY idx_acr_encargo_criterio (programa_id, perfil, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS acr_evidencias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programa_id SMALLINT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  criterio VARCHAR(12) NOT NULL,
  aspecto VARCHAR(20) NOT NULL DEFAULT '',
  periodo CHAR(5) NOT NULL,
  titulo VARCHAR(160) NOT NULL,
  archivo VARCHAR(120) NOT NULL,
  nombre_original VARCHAR(200) NOT NULL,
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  subida_por INT UNSIGNED NOT NULL,
  papel VARCHAR(14) NOT NULL DEFAULT 'colaborador',
  subida_en DATETIME NOT NULL,
  extemporanea TINYINT(1) NOT NULL DEFAULT 0,
  estado ENUM('subida','validada','observada') NOT NULL DEFAULT 'subida',
  revisada_por INT UNSIGNED NULL,
  revisada_en DATETIME NULL,
  observacion VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  KEY idx_acr_evidencia_criterio (programa_id, perfil, criterio, periodo),
  KEY idx_acr_evidencia_estado (estado, programa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS acr_cortes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programa_id SMALLINT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  criterio VARCHAR(12) NOT NULL,
  periodo CHAR(5) NOT NULL,
  nota TEXT NOT NULL,
  estado ENUM('cerrado','validado','observado') NOT NULL DEFAULT 'cerrado',
  cerrado_por INT UNSIGNED NOT NULL,
  cerrado_papel VARCHAR(14) NOT NULL DEFAULT 'responsable',
  cerrado_en DATETIME NOT NULL,
  extemporaneo TINYINT(1) NOT NULL DEFAULT 0,
  revisado_por INT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  observacion VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_acr_corte (programa_id, perfil, criterio, periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

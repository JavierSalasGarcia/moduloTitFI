-- Acreditaciones, etapa 2b: la comisión anual de la carrera ante los HH. Consejos (un oficio por carrera, organismo y año, y su
-- constancia de cumplimiento) y las cédulas del organismo capturadas como registros por periodo. Repetible.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS acr_comisiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programa_id INT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  estado ENUM('enviada','aprobada','cumplida','constancia') NOT NULL DEFAULT 'enviada',
  solicitud_asignacion_id INT UNSIGNED NULL,
  firma_comision_id INT UNSIGNED NULL,
  solicitud_cumplimiento_id INT UNSIGNED NULL,
  firma_constancia_id INT UNSIGNED NULL,
  enviada_por INT UNSIGNED NOT NULL,
  enviada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aprobada_por INT UNSIGNED NULL,
  aprobada_en DATETIME NULL,
  UNIQUE KEY uq_acr_comision (programa_id, perfil, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
CREATE TABLE IF NOT EXISTS acr_cedulas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programa_id INT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  cedula VARCHAR(20) NOT NULL,
  periodo CHAR(5) NOT NULL,
  datos MEDIUMTEXT NOT NULL COMMENT 'JSON: lista de registros, cada uno con un valor por campo de la cédula',
  estado ENUM('borrador','cerrada','validada','observada') NOT NULL DEFAULT 'borrador',
  capturada_por INT UNSIGNED NOT NULL,
  capturada_papel VARCHAR(20) NOT NULL DEFAULT '',
  cerrada_en DATETIME NULL,
  revisada_por INT UNSIGNED NULL,
  revisada_en DATETIME NULL,
  observacion VARCHAR(500) NOT NULL DEFAULT '',
  actualizada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_acr_cedula (programa_id, perfil, cedula, periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

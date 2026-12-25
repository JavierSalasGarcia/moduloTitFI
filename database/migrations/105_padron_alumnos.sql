-- Padrón de alumnos de la Facultad (exportado de SICDE, Servicios Escolares) y número de cuenta de cada alumno con cuenta en
-- Traza FI. Con él se comprueba que quien se registra como alumno es de la Facultad (número de cuenta y nombre), se llenan
-- su carrera y su plan, y se ofrecen las unidades de aprendizaje de su plan en los movimientos de reinscripción.
-- Número de cuenta y nombre se guardan cifrados (App\Core\Cifrado), con índice ciego para buscarlos por igualdad.
-- Solo estructura: el padrón se carga desde la pantalla de carga o con tools/padron/cargar.php. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS alumnos_padron (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cuenta_indice CHAR(64) NOT NULL COMMENT 'Índice ciego del número de cuenta normalizado',
  cuenta TEXT NOT NULL COMMENT 'Número de cuenta, cifrado',
  nombre TEXT NOT NULL COMMENT 'Apellidos y nombre como en SICDE, cifrado',
  nombre_huella CHAR(64) NOT NULL COMMENT 'Índice ciego del nombre sin mayúsculas, acentos ni orden',
  plan_version VARCHAR(20) NOT NULL COMMENT 'Plan-Versión de SICDE, p. ej. IEL-F19',
  programa_sicde VARCHAR(12) NOT NULL,
  plan VARCHAR(8) NOT NULL DEFAULT '',
  programa_id SMALLINT UNSIGNED NULL,
  periodo_inicio VARCHAR(8) NOT NULL DEFAULT '',
  periodo_termino VARCHAR(8) NOT NULL DEFAULT '',
  periodo_baja VARCHAR(8) NOT NULL DEFAULT '',
  fecha_baja DATE NULL,
  carga_id INT UNSIGNED NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_padron_cuenta_plan (cuenta_indice, plan_version),
  KEY ix_padron_huella (nombre_huella),
  KEY ix_padron_programa (programa_id),
  CONSTRAINT fk_padron_programa FOREIGN KEY (programa_id) REFERENCES programas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Bitácora de cargas: cuántos registros traía el archivo, cuántos eran nuevos y quién lo subió (sin el contenido).
CREATE TABLE IF NOT EXISTS alumnos_padron_cargas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  archivo_sha256 CHAR(64) NOT NULL,
  registros INT UNSIGNED NOT NULL DEFAULT 0,
  nuevos INT UNSIGNED NOT NULL DEFAULT 0,
  actualizados INT UNSIGNED NOT NULL DEFAULT 0,
  cargado_por INT UNSIGNED NULL,
  cargado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_padron_carga_usuario FOREIGN KEY (cargado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Número de cuenta declarado por cada alumno con cuenta en Traza FI. «validada»: coincidió con el padrón (número y nombre)
-- o lo aprobó la Subdirección Académica; «pendiente»: espera esa revisión; «rechazada»: no se aceptó.
CREATE TABLE IF NOT EXISTS alumno_cuentas (
  usuario_id INT UNSIGNED NOT NULL PRIMARY KEY,
  cuenta TEXT NOT NULL COMMENT 'Número de cuenta, cifrado',
  cuenta_indice CHAR(64) NOT NULL,
  estado ENUM('validada','pendiente','rechazada') NOT NULL DEFAULT 'pendiente',
  origen ENUM('padron','revision') NOT NULL DEFAULT 'padron',
  padron_id INT UNSIGNED NULL,
  motivo VARCHAR(300) NOT NULL DEFAULT '' COMMENT 'Por qué no coincidió con el padrón o por qué se rechazó',
  revisado_por INT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_alumno_cuenta_indice (cuenta_indice),
  KEY ix_alumno_cuenta_estado (estado),
  CONSTRAINT fk_alumno_cuenta_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_alumno_cuenta_padron FOREIGN KEY (padron_id) REFERENCES alumnos_padron (id) ON DELETE SET NULL,
  CONSTRAINT fk_alumno_cuenta_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

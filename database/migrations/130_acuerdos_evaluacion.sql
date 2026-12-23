-- Acuerdos de evaluación (docs/ACUERDOS_DE_EVALUACION.md): grupos de clase, alumnos que se unen con código, acuerdo con sus rubros, sesiones y
-- asistencias, QR del alumno por semestre y justificantes. Solo estructura. Repetible.
-- En Firmas: plazo de la solicitud (vence_en, estado «vencida») y recuadro sugerido de cada firmante (area, JSON en puntos PDF).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS gru_grupos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profesor_id INT UNSIGNED NOT NULL,
  periodo CHAR(6) NOT NULL COMMENT 'Semestre del calendario escolar, p. ej. 2027-A',
  programa VARCHAR(12) NOT NULL COMMENT 'Siglas del programa',
  nivel ENUM('licenciatura','posgrado') NOT NULL DEFAULT 'licenciatura',
  clave VARCHAR(20) NOT NULL DEFAULT '',
  materia VARCHAR(160) NOT NULL,
  grupo VARCHAR(20) NOT NULL,
  codigo CHAR(6) CHARACTER SET ascii NOT NULL,
  abierto TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Recibe solicitudes con el código',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_codigo (codigo),
  UNIQUE KEY uq_gru_grupo (profesor_id, periodo, programa, materia, grupo),
  KEY idx_gru_periodo (periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_alumnos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grupo_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  estado ENUM('pendiente','aceptado','rechazado') NOT NULL DEFAULT 'pendiente',
  solicitado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_alumno (grupo_id, usuario_id),
  KEY idx_gru_alumno_usuario (usuario_id, estado),
  CONSTRAINT fk_gru_alumno_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_acuerdos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grupo_id INT UNSIGNED NOT NULL,
  version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  modo ENUM('libre','plataforma','pdf') NOT NULL COMMENT 'libre: archivo sin firma; plataforma: con rubros, a firma; pdf: archivo propio, a firma',
  notas TEXT NULL,
  archivo VARCHAR(255) NULL,
  nombre_archivo VARCHAR(200) NULL,
  solicitud_id INT UNSIGNED NULL COMMENT 'firma_solicitudes.id',
  recuadros SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Lugares de las hojas de firmas',
  vigente TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_acuerdo (grupo_id, version),
  KEY idx_gru_acuerdo_solicitud (solicitud_id),
  CONSTRAINT fk_gru_acuerdo_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_rubros (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  acuerdo_id INT UNSIGNED NOT NULL,
  orden TINYINT UNSIGNED NOT NULL,
  rubro VARCHAR(120) NOT NULL,
  descripcion VARCHAR(600) NOT NULL DEFAULT '',
  valor DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_gru_rubro (acuerdo_id, orden),
  CONSTRAINT fk_gru_rubro_acuerdo FOREIGN KEY (acuerdo_id) REFERENCES gru_acuerdos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_sesiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grupo_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  hora TIME NOT NULL,
  modalidad ENUM('presencial','teams') NOT NULL DEFAULT 'presencial',
  tema VARCHAR(160) NOT NULL DEFAULT '',
  huella CHAR(64) CHARACTER SET ascii NULL COMMENT 'SHA-256 del reporte de Teams, para no importarlo dos veces',
  creado_por INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_sesion_huella (grupo_id, huella),
  KEY idx_gru_sesion (grupo_id, fecha),
  CONSTRAINT fk_gru_sesion_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_asistencias (
  sesion_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  metodo ENUM('qr','manual','teams') NOT NULL,
  minutos SMALLINT UNSIGNED NULL,
  registrado_por INT UNSIGNED NOT NULL,
  registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (sesion_id, usuario_id),
  KEY idx_gru_asistencia_usuario (usuario_id),
  CONSTRAINT fk_gru_asistencia_sesion FOREIGN KEY (sesion_id) REFERENCES gru_sesiones (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_qr (
  usuario_id INT UNSIGNED NOT NULL,
  periodo CHAR(6) NOT NULL,
  codigo CHAR(12) CHARACTER SET ascii NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, periodo),
  UNIQUE KEY uq_gru_qr (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_justificantes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  alumno_id INT UNSIGNED NOT NULL,
  serie VARCHAR(40) NOT NULL COMMENT 'Área que resuelve (App\\Modules\\Oficios\\Services\\Areas)',
  origen ENUM('solicitud','emitido') NOT NULL DEFAULT 'solicitud',
  caso ENUM('institucional','externo','salud') NOT NULL,
  evento VARCHAR(200) NOT NULL DEFAULT '' COMMENT 'Nombre del evento o institución de salud',
  inicio DATE NOT NULL,
  fin DATE NOT NULL,
  descripcion TEXT NULL COMMENT 'Cifrado',
  estado ENUM('solicitado','por_subsanar','aprobado','negado') NOT NULL DEFAULT 'solicitado',
  negativa TEXT NULL COMMENT 'Cifrado: explicación de la primera negativa',
  negativa_final TEXT NULL COMMENT 'Cifrado: explicación de la negativa definitiva',
  negado_en DATETIME NULL,
  subsanacion TEXT NULL COMMENT 'Cifrado: lo que aclaró el alumno',
  subsanado_en DATETIME NULL,
  responder_antes DATE NULL,
  resuelto_por INT UNSIGNED NULL,
  resuelto_en DATETIME NULL,
  oficio_id INT UNSIGNED NULL COMMENT 'ofs_oficios.id',
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_gru_jus_alumno (alumno_id, estado, inicio, fin),
  KEY idx_gru_jus_serie (serie, estado),
  KEY idx_gru_jus_oficio (oficio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_justificante_archivos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  justificante_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  ruta VARCHAR(255) NOT NULL COMMENT 'Archivo cifrado en storage/',
  tipo VARCHAR(40) NOT NULL,
  bytes INT UNSIGNED NOT NULL,
  etapa ENUM('solicitud','subsanacion') NOT NULL DEFAULT 'solicitud',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_gru_jus_archivo (justificante_id),
  CONSTRAINT fk_gru_jus_archivo FOREIGN KEY (justificante_id) REFERENCES gru_justificantes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_justificante_avisos (
  justificante_id INT UNSIGNED NOT NULL,
  grupo_id INT UNSIGNED NOT NULL,
  enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (justificante_id, grupo_id),
  CONSTRAINT fk_gru_jus_aviso FOREIGN KEY (justificante_id) REFERENCES gru_justificantes (id) ON DELETE CASCADE,
  CONSTRAINT fk_gru_jus_aviso_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_solicitudes ADD COLUMN vence_en DATETIME DEFAULT NULL AFTER paso_actual', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_solicitudes' AND COLUMN_NAME = 'vence_en');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE firma_solicitudes MODIFY COLUMN estado ENUM(''en_ruta'',''completada'',''rechazada'',''cancelada'',''vencida'') NOT NULL DEFAULT ''en_ruta''', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_solicitudes' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE NOT LIKE '%vencida%');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_firmantes ADD COLUMN area VARCHAR(160) DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_firmantes' AND COLUMN_NAME = 'area');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

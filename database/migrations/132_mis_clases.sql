-- «Mis clases» (docs/MIS_CLASES.md): horario del grupo, temas del programa de estudios, planeación didáctica por semanas
-- (la de la Facultad y la de cada profesor), exámenes con fecha y hora, tema visto en cada sesión, calificaciones de parciales
-- que registra el alumno, evidencias del curso y disponibilidad para el próximo semestre. Repetible.
SET NAMES utf8mb4;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_grupos ADD COLUMN asignatura_id INT UNSIGNED NULL AFTER materia', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_grupos' AND COLUMN_NAME = 'asignatura_id');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE gru_sesiones ADD COLUMN actividad ENUM('clase','examen','revision','sin_clase') NULL COMMENT 'NULL: el profesor no ha confirmado qué se hizo' AFTER tema", 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_sesiones' AND COLUMN_NAME = 'actividad');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;

-- Temas del programa de estudios de cada asignatura (plan_asignaturas). Se cargan con tools/clases/cargar_catalogo.php.
CREATE TABLE IF NOT EXISTS cls_temas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  asignatura_id INT UNSIGNED NOT NULL,
  unidad TINYINT UNSIGNED NOT NULL,
  unidad_titulo VARCHAR(220) NOT NULL DEFAULT '',
  clave VARCHAR(10) NOT NULL COMMENT 'unidad.tema, p. ej. 2.3',
  titulo VARCHAR(220) NOT NULL,
  orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_cls_tema (asignatura_id, clave),
  CONSTRAINT fk_cls_tema_asignatura FOREIGN KEY (asignatura_id) REFERENCES plan_asignaturas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Planeación patrón de una asignatura: profesor_id = 0 es la de la Facultad; cada profesor guarda la suya sin tocar las demás.
-- Las semanas son «semanas de tema»: las de parcial las pone el calendario escolar al trasladarla a un semestre.
CREATE TABLE IF NOT EXISTS cls_planeaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  asignatura_id INT UNSIGNED NOT NULL,
  profesor_id INT UNSIGNED NOT NULL DEFAULT 0,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cls_planeacion (asignatura_id, profesor_id),
  CONSTRAINT fk_cls_planeacion_asignatura FOREIGN KEY (asignatura_id) REFERENCES plan_asignaturas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS cls_planeacion_temas (
  planeacion_id INT UNSIGNED NOT NULL,
  tema_id INT UNSIGNED NOT NULL,
  semana TINYINT UNSIGNED NOT NULL COMMENT 'Semana en que empieza',
  hasta TINYINT UNSIGNED NOT NULL COMMENT 'Semana en que termina',
  nota VARCHAR(300) NOT NULL DEFAULT '' COMMENT 'Observación del profesor para la próxima reestructuración',
  PRIMARY KEY (planeacion_id, tema_id),
  CONSTRAINT fk_cls_pt_planeacion FOREIGN KEY (planeacion_id) REFERENCES cls_planeaciones (id) ON DELETE CASCADE,
  CONSTRAINT fk_cls_pt_tema FOREIGN KEY (tema_id) REFERENCES cls_temas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Horario de clase del grupo: lo captura el profesor o la Subdirección Académica.
CREATE TABLE IF NOT EXISTS cls_horarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  grupo_id INT UNSIGNED NOT NULL,
  dia TINYINT UNSIGNED NOT NULL COMMENT '1 = lunes … 6 = sábado',
  inicio TIME NOT NULL,
  fin TIME NOT NULL,
  salon VARCHAR(40) NOT NULL DEFAULT '',
  UNIQUE KEY uq_cls_horario (grupo_id, dia, inicio),
  CONSTRAINT fk_cls_horario_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Parciales del grupo: los fija el profesor en una clase dentro del periodo oficial del calendario escolar.
CREATE TABLE IF NOT EXISTS cls_examenes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  grupo_id INT UNSIGNED NOT NULL,
  tipo ENUM('parcial1','parcial2') NOT NULL,
  fecha DATE NOT NULL,
  hora TIME NOT NULL,
  salon VARCHAR(60) NOT NULL DEFAULT '',
  actualizado_por INT UNSIGNED NOT NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cls_examen (grupo_id, tipo),
  KEY idx_cls_examen_fecha (fecha),
  CONSTRAINT fk_cls_examen_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Temas que el profesor confirma haber visto en cada sesión (planeado contra ejecutado).
CREATE TABLE IF NOT EXISTS cls_sesion_temas (
  sesion_id INT UNSIGNED NOT NULL,
  tema_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (sesion_id, tema_id),
  CONSTRAINT fk_cls_st_sesion FOREIGN KEY (sesion_id) REFERENCES gru_sesiones (id) ON DELETE CASCADE,
  CONSTRAINT fk_cls_st_tema FOREIGN KEY (tema_id) REFERENCES cls_temas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Calificación de cada parcial que registra el propio alumno para que tutoría actúe durante el semestre. Cifrada en reposo.
CREATE TABLE IF NOT EXISTS cls_calificaciones (
  grupo_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  tipo ENUM('parcial1','parcial2') NOT NULL,
  calificacion VARCHAR(255) NOT NULL COMMENT 'App\\Core\\Cifrado, contexto cls_calificaciones.calificacion',
  registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (grupo_id, usuario_id, tipo),
  KEY idx_cls_calif_usuario (usuario_id),
  CONSTRAINT fk_cls_calif_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Ordinario, extraordinario y título de suficiencia: misma fecha y hora para todos los grupos de la asignatura; los carga la Subdirección Académica.
CREATE TABLE IF NOT EXISTS cls_examenes_asignatura (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  periodo CHAR(6) NOT NULL,
  asignatura_id INT UNSIGNED NOT NULL,
  tipo ENUM('ordinario','extraordinario','titulo') NOT NULL,
  fecha DATE NOT NULL,
  hora TIME NOT NULL,
  salon VARCHAR(60) NOT NULL DEFAULT '',
  actualizado_por INT UNSIGNED NOT NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cls_examen_asig (periodo, asignatura_id, tipo),
  KEY idx_cls_examen_asig_fecha (fecha),
  CONSTRAINT fk_cls_examen_asignatura FOREIGN KEY (asignatura_id) REFERENCES plan_asignaturas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Evidencias del curso (el «folder bolsa» en digital): una carpeta ZIP o un enlace de lectura, y el aviso de lo que va en papel.
CREATE TABLE IF NOT EXISTS cls_evidencias (
  grupo_id INT UNSIGNED NOT NULL PRIMARY KEY,
  archivo VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'ZIP dentro de storage/',
  nombre VARCHAR(200) NOT NULL DEFAULT '',
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) CHARACTER SET ascii NOT NULL DEFAULT '',
  enlace VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Carpeta en la nube con lectura para quien tenga el enlace',
  en_papel TINYINT(1) NOT NULL DEFAULT 0,
  descripcion_papel VARCHAR(500) NOT NULL DEFAULT '',
  actualizado_por INT UNSIGNED NOT NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_cls_evidencia_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Disponibilidad del profesor para el próximo semestre: asignaturas que puede impartir y bloques de dos horas.
CREATE TABLE IF NOT EXISTS cls_disponibilidad (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  periodo CHAR(6) NOT NULL,
  profesor_id INT UNSIGNED NOT NULL,
  bloques VARCHAR(600) NOT NULL DEFAULT '' COMMENT 'Lista día-hora, p. ej. 1-07,1-09,3-17',
  observaciones VARCHAR(500) NOT NULL DEFAULT '',
  enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cls_disponibilidad (periodo, profesor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS cls_disponibilidad_asignaturas (
  disponibilidad_id INT UNSIGNED NOT NULL,
  asignatura_id INT UNSIGNED NOT NULL,
  definitividad TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (disponibilidad_id, asignatura_id),
  CONSTRAINT fk_cls_da_disponibilidad FOREIGN KEY (disponibilidad_id) REFERENCES cls_disponibilidad (id) ON DELETE CASCADE,
  CONSTRAINT fk_cls_da_asignatura FOREIGN KEY (asignatura_id) REFERENCES plan_asignaturas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

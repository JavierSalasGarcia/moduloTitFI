-- Fecha y hora de reinscripción de cada alumno (se carga con un archivo CSV: cuenta, fecha, hora) y solicitudes de revisión de datos
-- que el alumno manda a la Subdirección Académica desde el banner. Ver docs/REINSCRIPCIONES.md. Repetible; solo estructura.
-- El número de cuenta no se guarda aquí: solo su índice ciego (App\Core\PadronAlumnos::indice). Los textos libres van cifrados.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS reins_citas (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  cuenta_indice CHAR(64) NOT NULL COMMENT 'Índice ciego del número de cuenta normalizado',
  fecha_hora DATETIME NOT NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (periodo_id, cuenta_indice),
  CONSTRAINT fk_reins_cita_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- La columna abierta vale 1 mientras no se atiende y NULL después: la llave única permite una sola abierta por alumno.
CREATE TABLE IF NOT EXISTS reins_revisiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  datos SET('cuenta','nombre','carrera','otro') NOT NULL COMMENT 'Qué datos dice el alumno que están mal',
  mensaje TEXT NOT NULL COMMENT 'Explicación del alumno, cifrada',
  respuesta TEXT NULL COMMENT 'Respuesta de la Subdirección Académica, cifrada',
  abierta TINYINT(1) NULL DEFAULT 1,
  atendida_por INT UNSIGNED NULL,
  atendida_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reins_revision_abierta (usuario_id, abierta),
  CONSTRAINT fk_reins_revision_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_reins_revision_atendio FOREIGN KEY (atendida_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

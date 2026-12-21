-- Comisiones de hasta tres profesores que atienden en un año una tarea de las metas del Plan de Desarrollo
-- (docs/METAS_PLAN_DESARROLLO.md). La tarea anual es la misma actividad, con la misma evidencia, del mismo puesto en el
-- mismo año (puede cubrir varias metas y varios trimestres). Su asignación y su constancia de cumplimiento las emiten los
-- HH. Consejos Académico y de Gobierno: la plataforma manda cada solicitud a la cartera de Consejos.

CREATE TABLE IF NOT EXISTS pdm_comisiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  puesto VARCHAR(10) NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  tarea CHAR(40) NOT NULL,                       -- sha1 de la clave anual de la tarea (Metas::claveAnual)
  metas VARCHAR(200) NOT NULL,                   -- «PD02-03 · PD02-04»
  actividad VARCHAR(1000) NOT NULL,
  creada_por INT UNSIGNED NULL,
  solicitud_asignacion_id INT UNSIGNED NULL,     -- consejos_solicitudes
  solicitud_cumplimiento_id INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pdm_comision (tarea),
  KEY idx_pdm_comision_puesto (puesto, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS pdm_comision_miembros (
  comision_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (comision_id, usuario_id),
  KEY idx_pdm_miembro_usuario (usuario_id),
  CONSTRAINT fk_pdm_miembro_comision FOREIGN KEY (comision_id) REFERENCES pdm_comisiones (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

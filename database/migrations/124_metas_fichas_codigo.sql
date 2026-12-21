-- Código aleatorio de 4 caracteres de cada ficha del catálogo de comisiones (docs/METAS_PLAN_DESARROLLO.md): el QR lleva a
-- /metas/c/CODIGO para que no se pueda recorrer el consecutivo de las tareas.
CREATE TABLE IF NOT EXISTS pdm_fichas (
  codigo CHAR(4) NOT NULL,
  tarea CHAR(40) NOT NULL,                       -- sha1 de la clave anual (igual que pdm_comisiones.tarea)
  entrega_id INT UNSIGNED NOT NULL,              -- primera entrega de la tarea en el año
  puesto VARCHAR(10) NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (codigo),
  UNIQUE KEY uq_pdm_ficha_tarea (tarea)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

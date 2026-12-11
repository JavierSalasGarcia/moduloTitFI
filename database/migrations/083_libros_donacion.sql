-- Donación de libros a la Biblioteca como requisito de titulación y grado (docs/DONACION_LIBROS.md).
-- Una lista por programa (cada licenciatura y cada posgrado). `requeridos` son los ejemplares que se piden donar.
CREATE TABLE IF NOT EXISTS lib_titulos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programa_id SMALLINT UNSIGNED NOT NULL,
  titulo VARCHAR(500) NOT NULL,
  autor VARCHAR(300) NOT NULL DEFAULT '',
  editorial VARCHAR(150) NOT NULL DEFAULT '',
  isbn VARCHAR(60) NOT NULL DEFAULT '',
  edicion VARCHAR(30) NOT NULL DEFAULT '',
  anio SMALLINT UNSIGNED NULL,
  clasificacion VARCHAR(300) NOT NULL DEFAULT '',
  unidades VARCHAR(1000) NOT NULL DEFAULT '',          -- unidades de aprendizaje que lo piden
  tipo ENUM('basica','complementaria') NULL,
  precio DECIMAL(10,2) NULL,                           -- referencia del formato de revisión, no es una cotización
  importacion TINYINT(1) NOT NULL DEFAULT 0,
  existencia INT UNSIGNED NOT NULL DEFAULT 0,          -- ejemplares sin contar las donaciones registradas aquí
  requeridos INT UNSIGNED NOT NULL DEFAULT 2,
  huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,   -- evita repetir el mismo libro en un programa
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NULL,                        -- NULL: carga inicial de los formatos
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lib_titulo (programa_id, huella),
  KEY idx_lib_lista (programa_id, activo, existencia),
  CONSTRAINT fk_lib_programa FOREIGN KEY (programa_id) REFERENCES programas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lib_donaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  titulo_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,                    -- quien donó
  fecha DATE NOT NULL,
  registrado_por INT UNSIGNED NOT NULL,
  registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  anulado_en DATETIME NULL,
  anulado_por INT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY idx_lib_don_titulo (titulo_id, anulado_en),
  KEY idx_lib_don_usuario (usuario_id, anulado_en),
  CONSTRAINT fk_lib_don_titulo FOREIGN KEY (titulo_id) REFERENCES lib_titulos (id),
  CONSTRAINT fk_lib_don_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rol «Bibliotecario» para el personal de la Biblioteca.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE usuarios MODIFY COLUMN rol enum(''admin'',''titular'',''operativo'',''profesor'',''alumno'',''coordinador'',''bibliotecario'') NOT NULL DEFAULT ''operativo''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%bibliotecario%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE usuario_roles MODIFY COLUMN rol enum(''admin'',''titular'',''operativo'',''profesor'',''alumno'',''coordinador'',''bibliotecario'') NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_roles' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%bibliotecario%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

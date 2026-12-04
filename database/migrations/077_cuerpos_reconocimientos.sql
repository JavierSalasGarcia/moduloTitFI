-- Datos oficiales de los Cuerpos Académicos (clave, grado, LGAC, vigencia, integrantes y líder) y reconocimientos SNII y
-- perfil deseable PRODEP del profesorado. Los nombres de integrantes y los reconocimientos se guardan cifrados
-- (App\Core\Cifrado). Solo estructura: los padrones se cargan desde database/datos_privados/. Repetible.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ca_datos (
  grupo_id INT UNSIGNED NOT NULL,
  clave VARCHAR(30) NOT NULL DEFAULT '',
  grado ENUM('en_formacion','en_consolidacion','consolidado') NULL,
  lgac VARCHAR(500) NOT NULL DEFAULT '',
  vigencia_inicio DATE NULL,
  vigencia_fin DATE NULL,
  antiguedad SMALLINT UNSIGNED NULL,
  PRIMARY KEY (grupo_id),
  CONSTRAINT fk_ca_datos_grupo FOREIGN KEY (grupo_id) REFERENCES firma_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Integrante según el padrón, tenga o no cuenta. Con cuenta, la membresía vigente es la de firma_grupo_miembros
-- (`sincronizado` = ya se le dio de alta una vez; si después sale, no se le vuelve a agregar).
CREATE TABLE IF NOT EXISTS ca_integrantes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grupo_id INT UNSIGNED NOT NULL,
  profesor_id INT UNSIGNED NULL,
  nombre TEXT NOT NULL,
  lider TINYINT(1) NOT NULL DEFAULT 0,
  participacion VARCHAR(20) NOT NULL DEFAULT '',
  sincronizado TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ca_integrante (grupo_id, profesor_id),
  KEY idx_ca_integrante_profesor (profesor_id),
  CONSTRAINT fk_ca_integrante_grupo FOREIGN KEY (grupo_id) REFERENCES firma_grupos (id) ON DELETE CASCADE,
  CONSTRAINT fk_ca_integrante_profesor FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Una fila por persona y reconocimiento: por ficha del directorio o, sin ficha, por cuenta.
CREATE TABLE IF NOT EXISTS profesor_reconocimientos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profesor_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  tipo ENUM('snii','prodep') NOT NULL,
  datos TEXT NOT NULL,
  actualizado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reconocimiento_profesor (profesor_id, tipo),
  UNIQUE KEY uq_reconocimiento_usuario (usuario_id, tipo),
  CONSTRAINT fk_reconocimiento_profesor FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE CASCADE,
  CONSTRAINT fk_reconocimiento_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

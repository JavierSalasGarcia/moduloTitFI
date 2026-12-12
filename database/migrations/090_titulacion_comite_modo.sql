-- Titulación: cómo se eligen los revisores de protocolos de cada licenciatura.
--   'manual'     el responsable del comité (p. ej. el coordinador de la carrera) elige a los profesores con el buscador de personas.
--   'automatico' la plataforma sortea una propuesta equitativa entre el grupo fijo de integrantes del comité.
-- Sin fila (o sin integrantes fijos) rige el modo manual. Es repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tit_comision_modo (
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  modo ENUM('manual','automatico') NOT NULL DEFAULT 'manual',
  actualizado_por INT UNSIGNED NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (carrera)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- «Invitado»: profesor elegido a mano para revisar un protocolo. No forma parte del grupo fijo: no entra al sorteo ni a la lista de Estructura.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_comision_miembros ADD COLUMN invitado TINYINT(1) NOT NULL DEFAULT 0 AFTER activo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_comision_miembros' AND COLUMN_NAME = 'invitado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Relación entre el correo institucional de cada alumno y su número de cuenta, para registrarlo solo al verificar el correo
-- (docs/PADRON_ALUMNOS.md, «Número de cuenta por correo»). Solo índices ciegos: ni el correo ni el número se guardan aquí en claro;
-- el número se lee del padrón, que ya está cifrado. Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS alumnos_correos (
  correo_indice CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY COMMENT 'Índice ciego del buzón (uaemex.mx y alumno.uaemex.mx son el mismo)',
  cuenta_indice CHAR(64) CHARACTER SET ascii NOT NULL COMMENT 'El mismo índice de alumnos_padron.cuenta_indice',
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_alumno_correo_cuenta (cuenta_indice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

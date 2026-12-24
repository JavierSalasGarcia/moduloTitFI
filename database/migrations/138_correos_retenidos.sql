-- Correos de Titulación, Posgrado, Constancias y Consejos que esperan al regreso de vacaciones (docs/FIRMAS_UNICA.md). El mensaje lleva nombres y
-- enlaces personales: se guarda cifrado (App\Core\Cifrado) y se borra al enviarlo u omitirlo. Repetible.
CREATE TABLE IF NOT EXISTS correos_retenidos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  modulo VARCHAR(20) CHARACTER SET ascii NOT NULL,
  clave CHAR(64) CHARACTER SET ascii NOT NULL COMMENT 'SHA-256 de destinatario, asunto y enlace: del mismo aviso repetido solo sale el último',
  contenido MEDIUMTEXT NULL,
  estado ENUM('retenido','enviando','enviado','fallido','omitido') NOT NULL DEFAULT 'retenido',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_en DATETIME NULL,
  KEY ix_correo_retenido (estado, id),
  KEY ix_correo_retenido_clave (clave, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tit_correos MODIFY COLUMN estado ENUM('enviado','fallido','no_configurado','retenido') NOT NULL;

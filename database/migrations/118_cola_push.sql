-- Cola de notificaciones push: cada envío masivo se guarda aquí y se manda en segundo plano, por lotes, con reintentos.
-- Con más suscriptores que el ajuste push_umbral_escalonar (500) se escalona por la inicial del apellido.
-- Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS push_cola (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lote VARCHAR(40) CHARACTER SET ascii NOT NULL,
  suscripcion_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  titulo VARCHAR(160) NOT NULL,
  cuerpo VARCHAR(400) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL,
  grupo VARCHAR(2) NULL,
  enviar_desde DATETIME NOT NULL,
  estado ENUM('pendiente','enviando','enviado','fallido','descartado') NOT NULL DEFAULT 'pendiente',
  toma CHAR(16) CHARACTER SET ascii NULL,
  tomado_en DATETIME NULL,
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_codigo SMALLINT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviado_en DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_push_cola_turno (estado, enviar_desde),
  KEY idx_push_cola_lote (lote),
  KEY idx_push_cola_toma (toma)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ajustes (clave, valor, descripcion) VALUES
  ('push_umbral_escalonar', '500', 'Con más personas suscritas que este número, un envío masivo de notificaciones push se escalona por la inicial del apellido.'),
  ('push_minutos_entre_grupos', '5', 'Minutos entre un grupo de iniciales y el siguiente cuando el envío se escalona.');

-- ============================================================================================================
-- Traza FI · Actualización acumulativa de la base de datos (generada: 2027-01-02 08:31)
--
-- Lleva la base desde cualquier versión anterior hasta la actual. Es repetible: se puede importar las veces que
-- haga falta (phpMyAdmin → Importar, o mysql < actualizar.sql); solo crea o cambia lo que falta y no borra datos.
-- Requiere una base ya instalada con schema.sql. No editar a mano: se genera con database/construir_actualizar.php
-- a partir de las migraciones (119 fuentes, en orden).
-- ============================================================================================================

SET NAMES utf8mb4;

-- ------------------------------------------------------------------------------------------------------------
-- schema_reuniones.sql
-- ------------------------------------------------------------------------------------------------------------
-- REUNIONES-002 · Migración del módulo Reuniones
-- Ejecutar después de schema.sql y seed_departamentos.sql.
-- Esta migración no crea controladores, vistas ni tareas programadas.

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE usuarios MODIFY COLUMN rol enum(''admin'',''titular'',''operativo'',''profesor'',''alumno'',''coordinador'') NOT NULL DEFAULT ''operativo''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%coordinador%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS reuniones_posgrados (
  id smallint unsigned NOT NULL AUTO_INCREMENT,
  codigo varchar(10) NOT NULL,
  nombre varchar(180) NOT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reuniones_posgrado_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_coordinadores (
  id int unsigned NOT NULL AUTO_INCREMENT,
  posgrado_id smallint unsigned NOT NULL,
  usuario_id int unsigned NOT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  asignado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_reuniones_coordinador_activo (posgrado_id, usuario_id, activo),
  KEY idx_reuniones_coordinador_usuario (usuario_id),
  CONSTRAINT fk_reuniones_coord_posgrado FOREIGN KEY (posgrado_id) REFERENCES reuniones_posgrados (id),
  CONSTRAINT fk_reuniones_coord_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones (
  id int unsigned NOT NULL AUTO_INCREMENT,
  asunto varchar(180) NOT NULL,
  descripcion text DEFAULT NULL,
  creador_id int unsigned NOT NULL,
  organizador_id int unsigned NOT NULL,
  posgrado_id smallint unsigned DEFAULT NULL,
  estado enum('precargada','borrador','convocada','en_respuesta','fecha_confirmada','finalizada','cancelada') NOT NULL DEFAULT 'borrador',
  rango_inicio date NOT NULL,
  rango_fin date NOT NULL,
  hora_default_inicio time NOT NULL DEFAULT '08:00:00',
  hora_default_fin time NOT NULL DEFAULT '20:00:00',
  fecha_confirmada date DEFAULT NULL,
  hora_confirmada_inicio time DEFAULT NULL,
  hora_confirmada_fin time DEFAULT NULL,
  finalizada_en datetime DEFAULT NULL,
  retener_hasta date DEFAULT NULL,
  zip_archivo varchar(255) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_reuniones_estado_fecha (estado, rango_inicio, rango_fin),
  KEY idx_reuniones_organizador (organizador_id, estado),
  KEY idx_reuniones_posgrado (posgrado_id),
  FULLTEXT KEY ft_reuniones_busqueda (asunto, descripcion),
  CONSTRAINT fk_reuniones_creador FOREIGN KEY (creador_id) REFERENCES usuarios (id),
  CONSTRAINT fk_reuniones_organizador FOREIGN KEY (organizador_id) REFERENCES usuarios (id),
  CONSTRAINT fk_reuniones_posgrado FOREIGN KEY (posgrado_id) REFERENCES reuniones_posgrados (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_participantes (
  id int unsigned NOT NULL AUTO_INCREMENT,
  reunion_id int unsigned NOT NULL,
  usuario_id int unsigned DEFAULT NULL,
  correo varchar(180) NOT NULL,
  nombre varchar(120) DEFAULT NULL,
  tipo enum('organizador','invitado','coordinador','externo') NOT NULL DEFAULT 'invitado',
  token_hash char(64) DEFAULT NULL,
  token_expira_en datetime DEFAULT NULL,
  estado_invitacion enum('pendiente','enviada','aceptada','rechazada','revocada') NOT NULL DEFAULT 'pendiente',
  respondio_en datetime DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_reuniones_participante_correo (reunion_id, correo),
  UNIQUE KEY uq_reuniones_participante_token (token_hash),
  KEY idx_reuniones_participante_usuario (usuario_id),
  CONSTRAINT fk_reuniones_participante_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_participante_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_horarios (
  id int unsigned NOT NULL AUTO_INCREMENT,
  reunion_id int unsigned NOT NULL,
  inicio datetime NOT NULL,
  fin datetime NOT NULL,
  creado_por int unsigned NOT NULL,
  activa tinyint(1) NOT NULL DEFAULT 1,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_reuniones_horario (reunion_id, inicio, fin),
  KEY idx_reuniones_horario_reunion (reunion_id, inicio),
  CONSTRAINT fk_reuniones_horario_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_horario_usuario FOREIGN KEY (creado_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_disponibilidades (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  horario_id int unsigned NOT NULL,
  participante_id int unsigned NOT NULL,
  estado enum('disponible','no_disponible','sin_respuesta') NOT NULL DEFAULT 'sin_respuesta',
  version int unsigned NOT NULL DEFAULT 1,
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_reuniones_disponibilidad (horario_id, participante_id),
  KEY idx_reuniones_disponibilidad_estado (horario_id, estado),
  CONSTRAINT fk_reuniones_disp_horario FOREIGN KEY (horario_id) REFERENCES reuniones_horarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_disp_participante FOREIGN KEY (participante_id) REFERENCES reuniones_participantes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_mensajes (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  reunion_id int unsigned NOT NULL,
  participante_id int unsigned NOT NULL,
  contenido text NOT NULL,
  tipo enum('normal','urgente') NOT NULL DEFAULT 'normal',
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_reuniones_mensaje_reunion (reunion_id, creado_en),
  FULLTEXT KEY ft_reuniones_mensaje_contenido (contenido),
  CONSTRAINT fk_reuniones_mensaje_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_mensaje_participante FOREIGN KEY (participante_id) REFERENCES reuniones_participantes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_notificaciones (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  reunion_id int unsigned NOT NULL,
  mensaje_id bigint unsigned DEFAULT NULL,
  destinatario varchar(180) NOT NULL,
  tipo_mensaje enum('normal','urgente') NOT NULL,
  evento enum('invitacion','disponibilidad','confirmacion','chat','finalizacion') NOT NULL,
  estado_entrega enum('pendiente','enviado','fallido') NOT NULL DEFAULT 'pendiente',
  intentos smallint unsigned NOT NULL DEFAULT 0,
  ultimo_error text DEFAULT NULL,
  enviado_en datetime DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_reuniones_notificacion_pendiente (estado_entrega, creado_en),
  KEY idx_reuniones_notificacion_reunion (reunion_id),
  CONSTRAINT fk_reuniones_notif_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_notif_mensaje FOREIGN KEY (mensaje_id) REFERENCES reuniones_mensajes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_archivos (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  reunion_id int unsigned NOT NULL,
  subido_por int unsigned DEFAULT NULL,
  nombre_original varchar(255) NOT NULL,
  ruta_storage varchar(255) NOT NULL,
  extension varchar(10) NOT NULL,
  mime varchar(120) NOT NULL,
  tamano_bytes int unsigned NOT NULL,
  tipo enum('inicial','complementario','respaldo_chat') NOT NULL DEFAULT 'complementario',
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_reuniones_archivo_reunion (reunion_id, creado_en),
  CONSTRAINT fk_reuniones_archivo_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_archivo_usuario FOREIGN KEY (subido_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_categorias (
  id int unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int unsigned NOT NULL,
  nombre varchar(80) NOT NULL,
  color char(7) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_reuniones_categoria_usuario_nombre (usuario_id, nombre),
  CONSTRAINT fk_reuniones_categoria_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_categoria_relacion (
  reunion_id int unsigned NOT NULL,
  categoria_id int unsigned NOT NULL,
  PRIMARY KEY (reunion_id, categoria_id),
  CONSTRAINT fk_reuniones_categoria_rel_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_categoria_rel_categoria FOREIGN KEY (categoria_id) REFERENCES reuniones_categorias (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_auditoria (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  reunion_id int unsigned NOT NULL,
  usuario_id int unsigned DEFAULT NULL,
  accion varchar(80) NOT NULL,
  datos_json json DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_reuniones_auditoria_reunion (reunion_id, creado_en),
  CONSTRAINT fk_reuniones_auditoria_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_auditoria_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reuniones_respaldo (
  reunion_id int unsigned NOT NULL,
  ruta_zip varchar(255) NOT NULL,
  hash_sha256 char(64) NOT NULL,
  generado_en datetime NOT NULL,
  generado_por int unsigned DEFAULT NULL,
  descargas int unsigned NOT NULL DEFAULT 0,
  ultimo_acceso_en datetime DEFAULT NULL,
  PRIMARY KEY (reunion_id),
  CONSTRAINT fk_reuniones_respaldo_reunion FOREIGN KEY (reunion_id) REFERENCES reuniones (id) ON DELETE CASCADE,
  CONSTRAINT fk_reuniones_respaldo_usuario FOREIGN KEY (generado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- seed_reuniones.sql
-- ------------------------------------------------------------------------------------------------------------
-- REUNIONES-002 · Catálogo inicial de posgrados.
-- No asigna coordinadores a usuarios reales.

INSERT INTO reuniones_posgrados (codigo, nombre)
VALUES
  ('MCI', CONVERT(0x4D6165737472C3AD6120656E204369656E63696173206465206C6120496E67656E696572C3AD61 USING utf8mb4)),
  ('DCI', CONVERT(0x446F63746F7261646F20656E204369656E63696173206465206C6120496E67656E696572C3AD61 USING utf8mb4)),
  ('MIAA', CONVERT(0x4D6165737472C3AD6120656E20496E74656C6967656E636961204172746966696369616C2041706C6963616461 USING utf8mb4)),
  ('MMT', CONVERT(0x4D6165737472C3AD6120656E204D6F76696C696461642079205472616E73706F727465 USING utf8mb4)),
  ('MCS', CONVERT(0x4D6165737472C3AD6120656E20436164656E612064652053756D696E697374726F USING utf8mb4))
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activo = 1;

-- ------------------------------------------------------------------------------------------------------------
-- schema_documentos.sql
-- ------------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS archivo_documentos (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, subido_por INT UNSIGNED NOT NULL,
          departamento_id SMALLINT UNSIGNED NOT NULL, coordinacion_id SMALLINT UNSIGNED NULL, programa_id SMALLINT UNSIGNED NULL,
          titulo VARCHAR(200) NOT NULL, tipo_documento VARCHAR(100) NOT NULL DEFAULT '', folio VARCHAR(100) NOT NULL DEFAULT '',
          fecha_documento DATE NULL, emisor VARCHAR(200) NOT NULL DEFAULT '', destinatario VARCHAR(200) NOT NULL DEFAULT '',
          palabras_clave TEXT NOT NULL, resumen TEXT NOT NULL, nivel ENUM('restringida','confidencial') NOT NULL DEFAULT 'restringida',
          estado ENUM('borrador','indizado') NOT NULL DEFAULT 'borrador', version INT UNSIGNED NOT NULL DEFAULT 1,
          creado_en DATETIME NOT NULL, actualizado_en DATETIME NOT NULL, indizado_en DATETIME NULL,
          INDEX (subido_por,estado,creado_en), INDEX (departamento_id,creado_en), INDEX (coordinacion_id), INDEX(programa_id), INDEX(fecha_documento), INDEX(folio),
          FULLTEXT KEY busqueda (titulo,tipo_documento,folio,emisor,destinatario,palabras_clave,resumen)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS archivo_accesos (
          documento_id BIGINT UNSIGNED NOT NULL, usuario_id INT UNSIGNED NOT NULL, permiso ENUM('leer','responder') NOT NULL DEFAULT 'leer',
          otorgado_por INT UNSIGNED NOT NULL, creado_en DATETIME NOT NULL, PRIMARY KEY(documento_id,usuario_id), INDEX(usuario_id),
          FOREIGN KEY(documento_id) REFERENCES archivo_documentos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS archivo_acciones (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, documento_id BIGINT UNSIGNED NOT NULL, usuario_id INT UNSIGNED NOT NULL,
          tipo VARCHAR(40) NOT NULL, descripcion TEXT NOT NULL, responsable_id INT UNSIGNED NULL, vence_en DATE NULL,
          estado ENUM('registrada','pendiente','completada') NOT NULL DEFAULT 'registrada', creado_en DATETIME NOT NULL, completado_en DATETIME NULL,
          INDEX(documento_id,creado_en), INDEX(responsable_id,estado), FOREIGN KEY(documento_id) REFERENCES archivo_documentos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS archivo_adjuntos (
          id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, documento_id BIGINT UNSIGNED NOT NULL, usuario_id INT UNSIGNED NOT NULL,
          clave VARCHAR(40) NOT NULL UNIQUE, nombre_original VARCHAR(200) NOT NULL, mime VARCHAR(80) NOT NULL, bytes INT UNSIGNED NOT NULL,
          sha256 CHAR(64) NOT NULL, tipo ENUM('original','respuesta','anexo') NOT NULL, creado_en DATETIME NOT NULL,
          INDEX(documento_id,tipo), INDEX(sha256), FOREIGN KEY(documento_id) REFERENCES archivo_documentos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS archivo_extracciones (
          documento_id BIGINT UNSIGNED PRIMARY KEY, version_documento INT UNSIGNED NOT NULL, estado ENUM('procesando','lista','error') NOT NULL,
          resultado MEDIUMTEXT NULL, solicitado_por INT UNSIGNED NOT NULL, creado_en DATETIME NOT NULL, actualizado_en DATETIME NOT NULL,
          FOREIGN KEY(documento_id) REFERENCES archivo_documentos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- schema_portal_consultas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Portada conversacional y proveedor opcional NVIDIA NIM.
-- Idempotente: puede ejecutarse más de una vez.
INSERT INTO ajustes (clave, valor, descripcion) VALUES
('ia_nvidia_api_key', '', 'API key de NVIDIA NIM (opcional; vacío = motor local)'),
('ia_nvidia_modelo', 'meta/llama-3.1-8b-instruct', 'Modelo de chat de NVIDIA NIM'),
('ia_nvidia_url', 'https://integrate.api.nvidia.com/v1/chat/completions', 'Endpoint compatible con OpenAI de NVIDIA NIM')
ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion);

-- ------------------------------------------------------------------------------------------------------------
-- migrations/006_reuniones_minutas.sql
-- ------------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reuniones_minutas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 reunion_id INT UNSIGNED NULL,
 autor_id INT UNSIGNED NOT NULL,
 subido_por_email VARCHAR(160) NOT NULL DEFAULT '',
 asunto VARCHAR(200) NOT NULL,
 fecha DATETIME NOT NULL,
 calidad VARCHAR(30) NOT NULL DEFAULT 'profesor',
 convocante VARCHAR(200) NOT NULL DEFAULT '',
 resumen MEDIUMTEXT NULL,
 archivo VARCHAR(255) NOT NULL DEFAULT '',
 nombre_archivo VARCHAR(160) NOT NULL DEFAULT '',
 fila_registro_id BIGINT UNSIGNED NULL,
 creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY fila_registro (fila_registro_id),
 KEY reunion (reunion_id), KEY autor_fecha (autor_id,fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS reuniones_minuta_presentes (
 minuta_id BIGINT UNSIGNED NOT NULL,
 email VARCHAR(160) NOT NULL,
 enviado DATETIME NULL,
 PRIMARY KEY (minuta_id,email), KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS reuniones_historial_enlaces (
 autor_id INT UNSIGNED NOT NULL,
 email VARCHAR(160) NOT NULL,
 token_hash CHAR(64) NOT NULL,
 creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (token_hash), KEY autor_email (autor_id,email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/008_generalizar_asuntos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Compatibilidad si la migración 007 anterior (tablas sa_*) ya fue aplicada.
SET @sql = IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sa_expedientes')
  AND NOT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'asunto_expedientes'),
  'RENAME TABLE sa_expedientes TO asunto_expedientes', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sa_expediente_accesos')
  AND NOT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_accesos'),
  'RENAME TABLE sa_expediente_accesos TO asunto_expediente_accesos', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sa_expediente_archivos')
  AND NOT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_archivos'),
  'RENAME TABLE sa_expediente_archivos TO asunto_expediente_archivos', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sa_expediente_eventos')
  AND NOT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_eventos'),
  'RENAME TABLE sa_expediente_eventos TO asunto_expediente_eventos', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'asunto_expedientes')
  AND NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expedientes' AND column_name = 'oficina'),
  "ALTER TABLE asunto_expedientes ADD COLUMN oficina VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'SA' AFTER id",
  'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/007_asuntos.sql
-- ------------------------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS asunto_expedientes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficina VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  folio VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  asunto VARCHAR(500) NOT NULL DEFAULT '',
  personas_caso TEXT NOT NULL,
  fecha DATE NOT NULL,
  estado ENUM('abierto','en_seguimiento','en_espera','atendido','cerrado') NOT NULL DEFAULT 'abierto',
  creado_por INT UNSIGNED NOT NULL,
  actualizado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_asunto_folio (oficina, folio),
  KEY idx_asunto_estado_fecha (oficina, estado, fecha),
  CONSTRAINT fk_asunto_expediente_creador FOREIGN KEY (creado_por) REFERENCES usuarios(id),
  CONSTRAINT fk_asunto_expediente_actualizador FOREIGN KEY (actualizado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asunto_expediente_accesos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(120) NOT NULL,
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_asunto_acceso (expediente_id, email),
  KEY idx_asunto_acceso_email (email),
  CONSTRAINT fk_asunto_acceso_expediente FOREIGN KEY (expediente_id) REFERENCES asunto_expedientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_asunto_acceso_creador FOREIGN KEY (creado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asunto_expediente_archivos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id BIGINT UNSIGNED NOT NULL,
  subido_por INT UNSIGNED NOT NULL,
  nombre_original VARCHAR(255) NOT NULL,
  ruta VARCHAR(500) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_asunto_archivo_expediente (expediente_id),
  CONSTRAINT fk_asunto_archivo_expediente FOREIGN KEY (expediente_id) REFERENCES asunto_expedientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_asunto_archivo_usuario FOREIGN KEY (subido_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asunto_expediente_eventos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  detalle VARCHAR(500) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_asunto_evento_expediente (expediente_id, creado_en),
  CONSTRAINT fk_asunto_evento_expediente FOREIGN KEY (expediente_id) REFERENCES asunto_expedientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_asunto_evento_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/009_firma_pades_pki.sql
-- ------------------------------------------------------------------------------------------------------------
-- Certificados individuales y firma remota PDF Advanced Electronic Signatures
-- (PAdES), estándar de firma digital incorporada al documento PDF.

CREATE TABLE IF NOT EXISTS firma_certificados (
  id int(10) unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int(10) unsigned NOT NULL,
  serie varchar(64) NOT NULL,
  sujeto varchar(500) NOT NULL,
  huella_sha256 char(64) NOT NULL,
  pfx_path varchar(500) NOT NULL COMMENT 'Ruta absoluta fuera de public; nunca se entrega al usuario',
  secreto_envuelto text NOT NULL COMMENT 'Contraseña del PKCS#12 cifrada por el servicio criptográfico',
  valido_desde datetime NOT NULL,
  valido_hasta datetime NOT NULL,
  estado enum('activo','revocado','expirado') NOT NULL DEFAULT 'activo',
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  revocado_en timestamp NULL DEFAULT NULL,
  motivo_revocacion varchar(255) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_cert_serie (serie),
  KEY idx_firma_cert_usuario_estado (usuario_id, estado),
  CONSTRAINT firma_certificados_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS firma_operaciones (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  solicitud_id int(10) unsigned NOT NULL,
  firmante_id int(10) unsigned NOT NULL,
  documento_id int(10) unsigned NOT NULL,
  certificado_id int(10) unsigned NOT NULL,
  campo_pdf varchar(100) NOT NULL,
  segundo_factor enum('totp','webauthn') NOT NULL,
  desafio_sha256 char(64) NOT NULL,
  entrada_sha256 char(64) NOT NULL,
  salida_sha256 char(64) NOT NULL,
  resultado enum('firmado','fallido') NOT NULL DEFAULT 'firmado',
  detalle varchar(500) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_operacion_doc_firmante (documento_id, firmante_id),
  KEY idx_firma_operacion_solicitud (solicitud_id),
  KEY idx_firma_operacion_certificado (certificado_id),
  CONSTRAINT firma_operaciones_solicitud_fk FOREIGN KEY (solicitud_id) REFERENCES firma_solicitudes (id) ON DELETE CASCADE,
  CONSTRAINT firma_operaciones_firmante_fk FOREIGN KEY (firmante_id) REFERENCES firma_firmantes (id) ON DELETE CASCADE,
  CONSTRAINT firma_operaciones_documento_fk FOREIGN KEY (documento_id) REFERENCES firma_documentos (id) ON DELETE CASCADE,
  CONSTRAINT firma_operaciones_certificado_fk FOREIGN KEY (certificado_id) REFERENCES firma_certificados (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS firma_segundo_factor_usos (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int(10) unsigned NOT NULL,
  codigo_hash char(64) NOT NULL,
  usado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_2fa_usuario_codigo (usuario_id, codigo_hash),
  KEY idx_firma_2fa_fecha (usado_en),
  CONSTRAINT firma_2fa_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/014_seguridad_otp.sql
-- ------------------------------------------------------------------------------------------------------------
-- Los códigos temporales dejan de almacenarse en texto claro.
-- Los códigos existentes expiran en diez minutos y se invalidan al desplegar.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE usuarios_codigos_otp MODIFY COLUMN codigo VARCHAR(255) NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios_codigos_otp' AND COLUMN_NAME = 'codigo' AND (DATA_TYPE <> 'varchar' OR CHARACTER_MAXIMUM_LENGTH < 255));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/015_estructura_organizacional.sql
-- ------------------------------------------------------------------------------------------------------------
-- Catálogo organizacional compartido para responsables, NAB y CAP.
-- No elimina ni modifica las tablas heredadas de Reuniones.

CREATE TABLE IF NOT EXISTS departamento_responsables (
  id int unsigned NOT NULL AUTO_INCREMENT,
  departamento_id smallint unsigned NOT NULL,
  usuario_id int unsigned NOT NULL,
  cargo enum('titular','jefe','coordinador','encargado','secretario') NOT NULL,
  fecha_inicio date NOT NULL,
  fecha_fin date DEFAULT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  observaciones varchar(255) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_departamento_responsable_periodo (departamento_id, usuario_id, cargo, fecha_inicio),
  KEY idx_departamento_responsable_vigente (departamento_id, cargo, activo, fecha_fin),
  KEY idx_departamento_responsable_usuario (usuario_id, activo),
  CONSTRAINT fk_departamento_responsable_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos (id),
  CONSTRAINT fk_departamento_responsable_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS programa_responsables (
  id int unsigned NOT NULL AUTO_INCREMENT,
  programa_id smallint unsigned NOT NULL,
  usuario_id int unsigned NOT NULL,
  cargo enum('coordinador','responsable','secretario_academico') NOT NULL DEFAULT 'coordinador',
  fecha_inicio date NOT NULL,
  fecha_fin date DEFAULT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  observaciones varchar(255) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_programa_responsable_periodo (programa_id, usuario_id, cargo, fecha_inicio),
  KEY idx_programa_responsable_vigente (programa_id, cargo, activo, fecha_fin),
  KEY idx_programa_responsable_usuario (usuario_id, activo),
  CONSTRAINT fk_programa_responsable_programa FOREIGN KEY (programa_id) REFERENCES programas (id),
  CONSTRAINT fk_programa_responsable_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS programa_organos (
  id int unsigned NOT NULL AUTO_INCREMENT,
  programa_id smallint unsigned NOT NULL,
  tipo enum('NAB','CAP') NOT NULL,
  nombre varchar(180) NOT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_programa_organo_tipo (programa_id, tipo),
  KEY idx_programa_organo_activo (tipo, activo),
  CONSTRAINT fk_programa_organo_programa FOREIGN KEY (programa_id) REFERENCES programas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS programa_organo_miembros (
  id int unsigned NOT NULL AUTO_INCREMENT,
  organo_id int unsigned NOT NULL,
  usuario_id int unsigned NOT NULL,
  cargo enum('presidente','coordinador','secretario','vocal','miembro') NOT NULL DEFAULT 'miembro',
  fecha_inicio date NOT NULL,
  fecha_fin date DEFAULT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  observaciones varchar(255) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_organo_miembro_periodo (organo_id, usuario_id, cargo, fecha_inicio),
  KEY idx_organo_miembro_vigente (organo_id, activo, fecha_fin),
  KEY idx_organo_miembro_usuario (usuario_id, activo),
  CONSTRAINT fk_organo_miembro_organo FOREIGN KEY (organo_id) REFERENCES programa_organos (id) ON DELETE CASCADE,
  CONSTRAINT fk_organo_miembro_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/016_profesores_por_programa.sql
-- ------------------------------------------------------------------------------------------------------------
-- Adscripción académica de profesores a uno o varios programas educativos.
-- Es independiente de usuarios.programa_id, que representa el programa principal
-- de estudiantes y no admite relaciones múltiples.

CREATE TABLE IF NOT EXISTS programa_profesores (
  id int unsigned NOT NULL AUTO_INCREMENT,
  programa_id smallint unsigned NOT NULL,
  usuario_id int unsigned NOT NULL,
  tipo_vinculo enum('docente','responsable_academico','colaborador') NOT NULL DEFAULT 'docente',
  fecha_inicio date NOT NULL,
  fecha_fin date DEFAULT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  observaciones varchar(255) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_programa_profesor_periodo (programa_id, usuario_id, fecha_inicio),
  KEY idx_programa_profesor_vigente (programa_id, activo, fecha_fin),
  KEY idx_programa_profesor_usuario (usuario_id, activo),
  CONSTRAINT fk_programa_profesor_programa FOREIGN KEY (programa_id) REFERENCES programas (id),
  CONSTRAINT fk_programa_profesor_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/017_titulacion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Titulación (licenciatura), Auditorios/Salas, Notificaciones, enlaces de descarga, Concursos y Formularios: migración única de todo lo posterior a 016.
-- Es repetible: puede ejecutarse completa las veces que haga falta, aunque una parte ya esté aplicada
-- (tablas con IF NOT EXISTS, columnas e índices solo si faltan, ajustes con INSERT IGNORE).
-- Se aplica a mano en pruebas y producción; copiar las carpetas de los módulos no ejecuta SQL.

-- El archivo está en UTF-8: así se lee bien aunque el cliente (consola mysql, phpMyAdmin) use otro juego de caracteres.

-- ================================================================ Trámites
CREATE TABLE IF NOT EXISTS tit_tramites (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  folio VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  nivel ENUM('licenciatura','posgrado') NOT NULL DEFAULT 'licenciatura',
  alumno_id INT UNSIGNED NULL,
  tipo ENUM('sin_trabajo','con_trabajo') NOT NULL,
  modalidad VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  variante VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL,
  estado ENUM('abierto','concluido','cancelado') NOT NULL DEFAULT 'abierto',
  etapa_actual VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'datos',
  titulo VARCHAR(500) NULL,
  datos MEDIUMTEXT NOT NULL,
  resultado VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL,
  responsable_id INT UNSIGNED NULL,
  historico TINYINT(1) NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_folio (folio),
  KEY idx_tit_alumno (alumno_id, estado),
  KEY idx_tit_bandeja (estado, etapa_actual),
  KEY idx_tit_modalidad (modalidad),
  CONSTRAINT fk_tit_alumno FOREIGN KEY (alumno_id) REFERENCES usuarios(id),
  CONSTRAINT fk_tit_responsable FOREIGN KEY (responsable_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_documentos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  etapa VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  clave VARCHAR(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  origen ENUM('alumno','personal') NOT NULL DEFAULT 'alumno',
  estado ENUM('en_revision','aprobado','rechazado','no_aplica','reemplazado') NOT NULL DEFAULT 'en_revision',
  ruta VARCHAR(500) NULL,
  nombre_original VARCHAR(255) NULL,
  subido_por INT UNSIGNED NOT NULL,
  comentario VARCHAR(1000) NULL,
  revisado_por INT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  cotejo_tipo ENUM('sello','pades') NULL,
  cotejo_por INT UNSIGNED NULL,
  cotejo_en DATETIME NULL,
  cotejo_hash CHAR(64) NULL,
  cotejo_ruta VARCHAR(500) NULL,
  subdir_en DATETIME NULL,
  subdir_capacidad ENUM('personal','delegada','automatica') NULL,
  subdir_ruta VARCHAR(500) NULL,
  pendiente_firmas TINYINT(1) NOT NULL DEFAULT 0,
  cajas TEXT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tit_doc_tramite (tramite_id, etapa, clave, estado),
  KEY idx_tit_doc_revision (estado, creado_en),
  CONSTRAINT fk_tit_doc_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_doc_subio FOREIGN KEY (subido_por) REFERENCES usuarios(id),
  CONSTRAINT fk_tit_doc_reviso FOREIGN KEY (revisado_por) REFERENCES usuarios(id),
  CONSTRAINT fk_tit_doc_cotejo FOREIGN KEY (cotejo_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_hitos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  etapa VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  datos TEXT NOT NULL,
  completado_por INT UNSIGNED NOT NULL,
  completado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_hito (tramite_id, etapa),
  CONSTRAINT fk_tit_hito_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_hito_usuario FOREIGN KEY (completado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_eventos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  detalle VARCHAR(500) NOT NULL,
  visible_alumno TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tit_evento_tramite (tramite_id, creado_en),
  CONSTRAINT fk_tit_evento_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_evento_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bandeja única de notificaciones de la plataforma (por correo de la persona); el correo electrónico solo la alerta.
CREATE TABLE IF NOT EXISTS notificaciones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(120) NOT NULL,
  titulo VARCHAR(200) NOT NULL,
  cuerpo TEXT NOT NULL,
  enlace VARCHAR(500) NULL,
  origen VARCHAR(40) NOT NULL DEFAULT 'plataforma',
  tramite_id BIGINT UNSIGNED NULL,
  leida_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notif_email (email, leida_en),
  KEY idx_notif_tramite (tramite_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verificación pública (QR) de los documentos que genera la plataforma: código del QR, documento del expediente
-- (o revisión/dictamen del comité, o formato descargado por el pasante) y el contenido impreso que se muestra.
CREATE TABLE IF NOT EXISTS tit_verificaciones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  tramite_id BIGINT UNSIGNED NOT NULL,
  documento_id BIGINT UNSIGNED NULL,
  revision_id BIGINT UNSIGNED NULL,
  revision_asignacion_id BIGINT UNSIGNED NULL,
  clave VARCHAR(60) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ruta VARCHAR(500) NULL,
  contenido MEDIUMTEXT NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_verif_codigo (codigo),
  KEY idx_tit_verif_ruta (ruta(191)),
  KEY idx_tit_verif_doc (documento_id),
  KEY idx_tit_verif_clave (tramite_id, clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Numeración de oficios: consecutivo anual por serie (subdireccion = ACAD/FI/###/AAAA; jefatura = Evaluación
-- Profesional y Grado) y bitácora de cada número con su destinatario y asunto (sustituye los controles en Excel).
CREATE TABLE IF NOT EXISTS tit_oficio_series (
  serie VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  ultimo INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (serie, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La numeración en la plataforma empieza en el 100 del año en que se instala (los anteriores se dieron en Excel).
INSERT IGNORE INTO tit_oficio_series (serie, anio, ultimo) VALUES ('subdireccion', YEAR(CURDATE()), 99), ('jefatura', YEAR(CURDATE()), 99);

CREATE TABLE IF NOT EXISTS tit_oficios (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  serie VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  numero INT UNSIGNED NOT NULL,
  texto VARCHAR(60) NOT NULL,
  tramite_id BIGINT UNSIGNED NOT NULL,
  asunto VARCHAR(250) NOT NULL,
  dirigido_a VARCHAR(250) NOT NULL DEFAULT '',
  verificacion CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL,
  generado_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_oficio_numero (serie, anio, numero),
  KEY idx_tit_oficio_tramite (tramite_id),
  KEY idx_tit_oficio_verif (verificacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Números de acta de evaluación profesional y de aplazamiento (por licenciatura; no se repiten).
CREATE TABLE IF NOT EXISTS tit_actas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  tipo ENUM('evaluacion','aplazamiento') NOT NULL,
  numero INT UNSIGNED NOT NULL,
  fecha DATE NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_acta_tramite (tramite_id, tipo),
  UNIQUE KEY uq_tit_acta_numero (carrera, tipo, numero)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Textos editables de las constancias (si un tipo no tiene fila, se usa el texto de fábrica del código).
CREATE TABLE IF NOT EXISTS tit_constancia_textos (
  tipo VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  asunto VARCHAR(80) NOT NULL DEFAULT '',
  intro TEXT NOT NULL,
  cuerpo TEXT NOT NULL,
  cierre TEXT NOT NULL,
  tabla TINYINT(1) NOT NULL DEFAULT 0,
  actualizado_por INT UNSIGNED NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial del libro de actas (carga única al final de este archivo; se completa en la plataforma) para constancias anteriores.
CREATE TABLE IF NOT EXISTS tit_historico (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  hoja VARCHAR(60) NOT NULL,
  fila INT UNSIGNED NOT NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  acta INT UNSIGNED NULL,
  alumno VARCHAR(160) NOT NULL DEFAULT '',
  cuenta VARCHAR(12) NOT NULL DEFAULT '',
  modalidad VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL,
  modalidad_origen VARCHAR(60) NOT NULL DEFAULT '',
  vez VARCHAR(10) NOT NULL DEFAULT '',
  testimonio VARCHAR(20) NOT NULL DEFAULT '',
  fecha_aut_egel DATE NULL,
  fecha_examen DATE NULL,
  fecha_afinidad DATE NULL,
  titulo VARCHAR(500) NOT NULL DEFAULT '',
  director VARCHAR(160) NOT NULL DEFAULT '',
  director_email VARCHAR(120) NOT NULL DEFAULT '',
  codirector VARCHAR(160) NOT NULL DEFAULT '',
  codirector_email VARCHAR(120) NOT NULL DEFAULT '',
  presidente VARCHAR(160) NOT NULL DEFAULT '',
  presidente_email VARCHAR(120) NOT NULL DEFAULT '',
  secretario VARCHAR(160) NOT NULL DEFAULT '',
  secretario_email VARCHAR(120) NOT NULL DEFAULT '',
  vocal VARCHAR(160) NOT NULL DEFAULT '',
  vocal_email VARCHAR(120) NOT NULL DEFAULT '',
  correos VARCHAR(500) NOT NULL DEFAULT '',
  tramite_id BIGINT UNSIGNED NULL,
  generado_en DATETIME NULL,
  actualizado_por INT UNSIGNED NULL,
  actualizado_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_hist_fila (hoja, fila),
  KEY idx_tit_hist_acta (carrera, acta),
  KEY idx_tit_hist_tramite (tramite_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enlaces de descarga: un token aleatorio por archivo (acción y parámetros) en lugar de números consecutivos.
CREATE TABLE IF NOT EXISTS tit_archivo_tokens (
  token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  accion VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  params VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (token),
  UNIQUE KEY uq_tit_archivo_accion (accion, params)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enlaces de descarga de toda la plataforma (Core\Descargas): token aleatorio => ruta de descarga original.
CREATE TABLE IF NOT EXISTS descarga_tokens (
  token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (token),
  UNIQUE KEY uq_descarga_ruta (ruta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Los mensajes al pasante y las plantillas/coordenadas de formatos ya no existen: todo llega a «notificaciones»
-- y la plataforma genera los formatos por código.
DROP TABLE IF EXISTS tit_mensajes;
DROP TABLE IF EXISTS tit_formatos_cfg;

-- ================================================================ Configuración de formatos y documentos
-- modalidad '*' vale para todas las opciones; NULL en una columna hereda del catálogo.
CREATE TABLE IF NOT EXISTS tit_docs_cfg (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  modalidad VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  clave VARCHAR(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  activo TINYINT(1) NULL,
  fisico TINYINT(1) NULL,
  cotejo TINYINT(1) NULL,
  firma_cotejo ENUM('sello','pades') NULL,
  nombre VARCHAR(250) NULL,
  nota VARCHAR(500) NULL,
  actualizado_por INT UNSIGNED NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_docs_cfg (modalidad, clave),
  CONSTRAINT fk_tit_dcfg_usuario FOREIGN KEY (actualizado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_docs_extra (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  modalidad VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '*',
  etapa VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  clave VARCHAR(60) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  nombre VARCHAR(250) NOT NULL,
  nota VARCHAR(500) NULL,
  condicion VARCHAR(300) NULL,
  formato VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL,
  solo_fisico TINYINT(1) NOT NULL DEFAULT 0,
  creado_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_docs_extra (modalidad, etapa, clave),
  CONSTRAINT fk_tit_dex_usuario FOREIGN KEY (creado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_config_bitacora (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  accion VARCHAR(60) NOT NULL,
  detalle VARCHAR(500) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tit_cfgbit (creado_en),
  CONSTRAINT fk_tit_cfgbit_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ================================================================ Revisión de protocolos
-- Integrantes de cada comité de revisión (la carrera es la clave de Catalogo::carreras()); el «encargado» es el responsable.
CREATE TABLE IF NOT EXISTS tit_comision_miembros (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  email VARCHAR(120) NOT NULL,
  rol ENUM('encargado','miembro') NOT NULL DEFAULT 'miembro',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_miembro (carrera, email),
  KEY idx_tit_miembro_email (email),
  CONSTRAINT fk_tit_miembro_usuario FOREIGN KEY (creado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada versión del protocolo que firma el asesor abre una vuelta de revisión (1ª, 2ª…).
CREATE TABLE IF NOT EXISTS tit_revisiones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  numero SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  documento_id BIGINT UNSIGNED NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  estado ENUM('recibida','en_comision','en_evaluacion','por_dictaminar','dictaminada','cancelada') NOT NULL DEFAULT 'recibida',
  fecha_recepcion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviada_por INT UNSIGNED NULL,
  enviada_en DATETIME NULL,
  evaluacion_en DATETIME NULL,
  dictamen ENUM('aprobado','no_aprobado') NULL,
  requiere_coord TINYINT(1) NULL,
  observaciones TEXT NULL,
  mensaje TEXT NULL,
  obs_oficio TEXT NULL,
  dictaminado_por INT UNSIGNED NULL,
  dictaminado_en DATETIME NULL,
  firma_tipo ENUM('sello','pades') NULL,
  dictamen_ruta VARCHAR(500) NULL,
  dictamen_hash CHAR(64) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_rev_ronda (tramite_id, numero),
  KEY idx_tit_rev_estado (carrera, estado),
  CONSTRAINT fk_tit_rev_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_rev_doc FOREIGN KEY (documento_id) REFERENCES tit_documentos(id) ON DELETE SET NULL,
  CONSTRAINT fk_tit_rev_envia FOREIGN KEY (enviada_por) REFERENCES usuarios(id),
  CONSTRAINT fk_tit_rev_dictamina FOREIGN KEY (dictaminado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Revisor asignado a una vuelta. El token del enlace del correo se guarda solo como huella.
CREATE TABLE IF NOT EXISTS tit_revision_asignaciones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  revision_id BIGINT UNSIGNED NOT NULL,
  miembro_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  token_vence DATE NOT NULL,
  estado ENUM('pendiente','borrador','firmada','cancelada') NOT NULL DEFAULT 'pendiente',
  fecha_limite DATE NOT NULL,
  asignada_por INT UNSIGNED NULL,
  asignada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  propuesta ENUM('aprobado','no_aprobado') NULL,
  requiere_coord TINYINT(1) NULL,
  forma TEXT NULL,
  fondo TEXT NULL,
  firmada_en DATETIME NULL,
  firma_tipo ENUM('sello','pades') NULL,
  firmante_id INT UNSIGNED NULL,
  pdf_ruta VARCHAR(500) NULL,
  pdf_hash CHAR(64) NULL,
  recordatorios SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_recordatorio DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_asig_token (token_hash),
  UNIQUE KEY uq_tit_asig_miembro (revision_id, miembro_id),
  CONSTRAINT fk_tit_asig_rev FOREIGN KEY (revision_id) REFERENCES tit_revisiones(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_asig_miembro FOREIGN KEY (miembro_id) REFERENCES tit_comision_miembros(id),
  CONSTRAINT fk_tit_asig_asigna FOREIGN KEY (asignada_por) REFERENCES usuarios(id),
  CONSTRAINT fk_tit_asig_firma FOREIGN KEY (firmante_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plantilla del mensaje de cada vuelta, editable por cada responsable de comité (por correo).
CREATE TABLE IF NOT EXISTS tit_plantillas_mensaje (
  email VARCHAR(120) NOT NULL,
  asunto VARCHAR(200) NOT NULL,
  cuerpo TEXT NOT NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Constancias para profesores (revisor de protocolo, revisor de trabajo escrito, asesor, cumplimiento y nombramiento
-- como director). Se generan solas cuando se cumple lo que avalan; las firma la Subdirección o la Jefatura (emisor).
CREATE TABLE IF NOT EXISTS tit_constancias (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(120) NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  tipo VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'revisor_protocolo',
  emisor ENUM('subdirector','jefe_titulacion') NOT NULL DEFAULT 'subdirector',
  vueltas VARCHAR(40) NOT NULL DEFAULT '',
  rol VARCHAR(120) NOT NULL DEFAULT '',
  huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  detalle TEXT NULL,
  documento_id BIGINT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_constancia_rol (tramite_id, tipo, rol),
  KEY idx_tit_constancia_email (email),
  CONSTRAINT fk_tit_const_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_const_doc FOREIGN KEY (documento_id) REFERENCES tit_documentos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora de correos enviados (sin cuerpo: los mensajes contienen enlaces personales).
CREATE TABLE IF NOT EXISTS tit_correos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  destinatario VARCHAR(120) NOT NULL,
  asunto VARCHAR(200) NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  tramite_id BIGINT UNSIGNED NULL,
  estado ENUM('enviado','fallido','no_configurado') NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tit_correos (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ================================================================ Firmas (Subdirección, Dirección y Jefatura de Titulación)
CREATE TABLE IF NOT EXISTS tit_firmas_subdireccion (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  tipo ENUM('documento','dictamen') NOT NULL DEFAULT 'documento',
  documento_id BIGINT UNSIGNED NULL,
  revision_id BIGINT UNSIGNED NULL,
  formato VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  rol_firma ENUM('subdirector','director','jefe_titulacion') NOT NULL DEFAULT 'subdirector',
  descripcion VARCHAR(250) NOT NULL,
  caja VARCHAR(120) NULL,
  estado ENUM('pendiente','firmado','cancelado') NOT NULL DEFAULT 'pendiente',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  programado_para DATETIME NULL,
  firmado_en DATETIME NULL,
  capacidad ENUM('personal','delegada','automatica') NULL,
  firmante_id INT UNSIGNED NULL,
  piloto_id INT UNSIGNED NULL,
  ruta_firmado VARCHAR(500) NULL,
  hash_firmado CHAR(64) NULL,
  PRIMARY KEY (id),
  KEY idx_tit_fs_estado (estado, programado_para),
  KEY idx_tit_fs_tramite (tramite_id),
  CONSTRAINT fk_tit_fs_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_fs_doc FOREIGN KEY (documento_id) REFERENCES tit_documentos(id) ON DELETE SET NULL,
  CONSTRAINT fk_tit_fs_rev FOREIGN KEY (revision_id) REFERENCES tit_revisiones(id) ON DELETE SET NULL,
  CONSTRAINT fk_tit_fs_firmante FOREIGN KEY (firmante_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_asistentes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(120) NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_asistente (email),
  CONSTRAINT fk_tit_asist_usuario FOREIGN KEY (creado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_piloto (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  inicio DATETIME NOT NULL,
  fin DATETIME NOT NULL,
  retraso_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  formatos TEXT NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  apagado_en DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_tit_piloto (activo, inicio, fin),
  CONSTRAINT fk_tit_piloto_usuario FOREIGN KEY (creado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Firma de asesores y coasesores por enlace de correo.
CREATE TABLE IF NOT EXISTS tit_firmas_externas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  documento_id BIGINT UNSIGNED NOT NULL,
  rol VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  grado VARCHAR(30) NULL,
  genero ENUM('masculino','femenino') NULL,
  email VARCHAR(120) NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  vence DATE NOT NULL,
  caja VARCHAR(160) NULL,
  estado ENUM('pendiente','firmada','cancelada') NOT NULL DEFAULT 'pendiente',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  firmada_en DATETIME NULL,
  firmante_id INT UNSIGNED NULL,
  hash_firmado CHAR(64) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_fext_token (token_hash),
  KEY idx_tit_fext_doc (documento_id, estado),
  CONSTRAINT fk_tit_fext_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_fext_doc FOREIGN KEY (documento_id) REFERENCES tit_documentos(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_fext_usuario FOREIGN KEY (firmante_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ================================================================ Auditorios y salas (módulo independiente)
CREATE TABLE IF NOT EXISTS esp_espacios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  ubicacion VARCHAR(160) NULL,
  capacidad SMALLINT UNSIGNED NULL,
  descripcion VARCHAR(500) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  orden SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_esp_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Horario en que puede usarse cada espacio: uno o más intervalos por día de la semana (1 = lunes … 7 = domingo).
CREATE TABLE IF NOT EXISTS esp_horarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  espacio_id INT UNSIGNED NOT NULL,
  dia TINYINT UNSIGNED NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fin TIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_esp_horario (espacio_id, dia, hora_inicio),
  CONSTRAINT fk_esp_hor_espacio FOREIGN KEY (espacio_id) REFERENCES esp_espacios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Administradores del módulo: los nombra el administrador general de la plataforma.
CREATE TABLE IF NOT EXISTS esp_administradores (
  usuario_id INT UNSIGNED NOT NULL,
  creado_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_esp_adm_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_esp_adm_creador FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Personas autorizadas a registrar la ocupación de cada espacio (las asigna el administrador del módulo).
CREATE TABLE IF NOT EXISTS esp_autorizados (
  espacio_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  creado_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (espacio_id, usuario_id),
  KEY idx_esp_aut_usuario (usuario_id),
  CONSTRAINT fk_esp_aut_espacio FOREIGN KEY (espacio_id) REFERENCES esp_espacios(id) ON DELETE CASCADE,
  CONSTRAINT fk_esp_aut_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_esp_aut_creador FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ocupación registrada. El responsable es quien solicitó el evento (p. ej. el profesor que lo organiza);
-- registrado_por es la persona autorizada que lo capturó en la plataforma.
CREATE TABLE IF NOT EXISTS esp_reservas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  espacio_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fin TIME NOT NULL,
  descripcion VARCHAR(500) NOT NULL,
  responsable VARCHAR(160) NOT NULL,
  responsable_email VARCHAR(120) NULL,
  registrado_por INT UNSIGNED NOT NULL,
  origen ENUM('manual','titulacion') NOT NULL DEFAULT 'manual',
  tramite_id BIGINT UNSIGNED NULL,
  examen ENUM('previo','definitivo') NULL,
  estado ENUM('activa','cancelada') NOT NULL DEFAULT 'activa',
  cancelada_por INT UNSIGNED NULL,
  cancelada_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_esp_res_dia (espacio_id, fecha, estado),
  KEY idx_esp_res_tramite (tramite_id, examen, estado),
  CONSTRAINT fk_esp_res_espacio FOREIGN KEY (espacio_id) REFERENCES esp_espacios(id),
  CONSTRAINT fk_esp_res_registro FOREIGN KEY (registrado_por) REFERENCES usuarios(id),
  CONSTRAINT fk_esp_res_cancela FOREIGN KEY (cancelada_por) REFERENCES usuarios(id),
  CONSTRAINT fk_esp_res_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO esp_espacios (nombre, ubicacion, orden) VALUES
('Auditorio 120-A', 'Edificio A', 10),
('Sala Multimedia', NULL, 20),
('Sala de usos múltiples', NULL, 30),
('Sala de la Dirección', NULL, 50),
('Sala 1 Edificio G', 'Edificio G', 60),
('Sala 2 Edificio G', 'Edificio G', 70),
('Sala 3 Edificio G', 'Edificio G', 75),
('Sala de profesores', NULL, 80);

-- Horario inicial: lunes a viernes de 8:00 a 20:00 (el administrador del módulo lo ajusta).
INSERT IGNORE INTO esp_horarios (espacio_id, dia, hora_inicio, hora_fin)
SELECT e.id, d.dia, '08:00:00', '20:00:00'
FROM esp_espacios e
JOIN (SELECT 1 AS dia UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5) d
WHERE NOT EXISTS (SELECT 1 FROM esp_horarios h WHERE h.espacio_id = e.id);

-- ================================================================ Exámenes: solicitud al Coordinador y sinodales
-- Los coordinadores, el Director, el Subdirector y la Jefatura de Titulación se toman de Organización.
DROP TABLE IF EXISTS tit_coordinadores;

CREATE TABLE IF NOT EXISTS tit_asignaciones_jurado (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  tipo ENUM('previo','definitivo','protesta') NOT NULL,
  etapa VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  fecha DATE NOT NULL,
  hora CHAR(5) NOT NULL,
  lugar VARCHAR(200) NOT NULL,
  reserva_id BIGINT UNSIGNED NULL,
  propuesta TEXT NULL,
  coord_nombre VARCHAR(160) NOT NULL,
  coord_genero ENUM('masculino','femenino') NULL,
  coord_email VARCHAR(120) NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  vence DATE NOT NULL,
  estado ENUM('solicitada','firmada','cancelada') NOT NULL DEFAULT 'solicitada',
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  firmada_en DATETIME NULL,
  firmante_id INT UNSIGNED NULL,
  documento_id BIGINT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_asig_token (token_hash),
  KEY idx_tit_asig_tramite (tramite_id, estado),
  CONSTRAINT fk_tit_asig_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_asig_creador FOREIGN KEY (creado_por) REFERENCES usuarios(id),
  CONSTRAINT fk_tit_asig_firmante FOREIGN KEY (firmante_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_sinodales (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  asignacion_id BIGINT UNSIGNED NOT NULL,
  tramite_id BIGINT UNSIGNED NOT NULL,
  calidad ENUM('propietario','suplente') NOT NULL,
  funcion ENUM('presidente','secretario','vocal') NULL,
  orden TINYINT UNSIGNED NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  grado VARCHAR(30) NULL,
  genero ENUM('masculino','femenino') NULL,
  email VARCHAR(120) NOT NULL,
  oficio_doc_id BIGINT UNSIGNED NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  vence DATE NULL,
  estado ENUM('esperando_firma','pendiente','acuse','cancelado') NOT NULL DEFAULT 'esperando_firma',
  enviado_en DATETIME NULL,
  acuse_en DATETIME NULL,
  firmante_id INT UNSIGNED NULL,
  ruta_acuse VARCHAR(500) NULL,
  hash_acuse CHAR(64) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tit_sin_token (token_hash),
  KEY idx_tit_sin_asig (asignacion_id),
  KEY idx_tit_sin_email (email, estado),
  CONSTRAINT fk_tit_sin_asig FOREIGN KEY (asignacion_id) REFERENCES tit_asignaciones_jurado(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_sin_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_tit_sin_firmante FOREIGN KEY (firmante_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ================================================================ Columnas que faltan en instalaciones de prueba anteriores
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_documentos ADD COLUMN cotejo_tipo ENUM(''sello'',''pades'') NULL AFTER revisado_en, ADD COLUMN cotejo_por INT UNSIGNED NULL AFTER cotejo_tipo, ADD COLUMN cotejo_en DATETIME NULL AFTER cotejo_por, ADD COLUMN cotejo_hash CHAR(64) NULL AFTER cotejo_en, ADD COLUMN cotejo_ruta VARCHAR(500) NULL AFTER cotejo_hash, ADD CONSTRAINT fk_tit_doc_cotejo FOREIGN KEY (cotejo_por) REFERENCES usuarios(id)', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'cotejo_tipo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_documentos ADD COLUMN subdir_en DATETIME NULL AFTER cotejo_ruta', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'subdir_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_documentos ADD COLUMN subdir_capacidad ENUM(''personal'',''delegada'',''automatica'') NULL AFTER subdir_en', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'subdir_capacidad');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_documentos ADD COLUMN subdir_ruta VARCHAR(500) NULL AFTER subdir_capacidad', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'subdir_ruta');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_documentos ADD COLUMN pendiente_firmas TINYINT(1) NOT NULL DEFAULT 0 AFTER subdir_ruta', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'pendiente_firmas');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_revisiones ADD COLUMN mensaje TEXT NULL AFTER observaciones', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'mensaje');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_revisiones ADD COLUMN obs_oficio TEXT NULL AFTER mensaje', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_revisiones' AND COLUMN_NAME = 'obs_oficio');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_firmas_subdireccion ADD COLUMN caja VARCHAR(120) NULL AFTER descripcion', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_firmas_subdireccion' AND COLUMN_NAME = 'caja');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_firmas_subdireccion ADD COLUMN rol_firma ENUM(''subdirector'',''director'',''jefe_titulacion'') NOT NULL DEFAULT ''subdirector'' AFTER formato', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_firmas_subdireccion' AND COLUMN_NAME = 'rol_firma');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
UPDATE tit_firmas_subdireccion SET rol_firma = 'director' WHERE formato = 'oficio_estructura' AND rol_firma = 'subdirector';

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_sinodales ADD COLUMN grado VARCHAR(30) NULL AFTER nombre, ADD COLUMN genero ENUM(''masculino'',''femenino'') NULL AFTER grado', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_sinodales' AND COLUMN_NAME = 'genero');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_firmas_externas ADD COLUMN grado VARCHAR(30) NULL AFTER nombre, ADD COLUMN genero ENUM(''masculino'',''femenino'') NULL AFTER grado', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_firmas_externas' AND COLUMN_NAME = 'genero');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_asignaciones_jurado ADD COLUMN coord_genero ENUM(''masculino'',''femenino'') NULL AFTER coord_nombre', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_asignaciones_jurado' AND COLUMN_NAME = 'coord_genero');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_asignaciones_jurado ADD COLUMN reserva_id BIGINT UNSIGNED NULL AFTER lugar, ADD COLUMN propuesta TEXT NULL AFTER reserva_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_asignaciones_jurado' AND COLUMN_NAME = 'propuesta');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_documentos ADD COLUMN cajas TEXT NULL AFTER pendiente_firmas', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'cajas');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Trámites históricos (importados del libro de actas, sin cuenta de alumno en la plataforma) para sus constancias.
SET @s = (SELECT IF(COUNT(*) = 1, 'ALTER TABLE tit_tramites MODIFY alumno_id INT UNSIGNED NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_tramites' AND COLUMN_NAME = 'alumno_id' AND IS_NULLABLE = 'NO');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_tramites ADD COLUMN historico TINYINT(1) NOT NULL DEFAULT 0 AFTER responsable_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_tramites' AND COLUMN_NAME = 'historico');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Función de cada sinodal propietario en el jurado.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_sinodales ADD COLUMN funcion ENUM(''presidente'',''secretario'',''vocal'') NULL AFTER calidad', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_sinodales' AND COLUMN_NAME = 'funcion');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
UPDATE tit_sinodales SET funcion = IF(orden = 1, 'presidente', IF(orden = 2, 'secretario', 'vocal')) WHERE funcion IS NULL AND calidad = 'propietario';

-- Firmantes por enlace: además de asesor y coasesor, los revisores (voto aprobatorio).
SET @s = (SELECT IF(COUNT(*) = 1, 'ALTER TABLE tit_firmas_externas MODIFY rol VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_firmas_externas' AND COLUMN_NAME = 'rol' AND DATA_TYPE = 'enum');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_constancias ADD COLUMN tipo VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT ''revisor_protocolo'' AFTER nombre, ADD COLUMN emisor ENUM(''subdirector'',''jefe_titulacion'') NOT NULL DEFAULT ''subdirector'' AFTER tipo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_constancias' AND COLUMN_NAME = 'tipo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Cada constancia es de un rol en el trámite (director, codirector, presidente… o el correo del revisor); con su
-- huella se detecta si una corrección cambió su contenido y hay que regenerarla sobre el mismo archivo.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_constancias ADD COLUMN rol VARCHAR(120) NOT NULL DEFAULT '''' AFTER tipo, ADD COLUMN huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER vueltas, ADD COLUMN detalle TEXT NULL AFTER huella', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_constancias' AND COLUMN_NAME = 'rol');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
UPDATE tit_constancias SET rol = email WHERE rol = '';

-- Primero el índice nuevo (lo usa la llave foránea del trámite) y después se retiran los anteriores.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_constancias ADD UNIQUE KEY uq_tit_constancia_rol (tramite_id, tipo, rol)', 'DO 0')
          FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_constancias' AND INDEX_NAME = 'uq_tit_constancia_rol');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE tit_constancias DROP INDEX uq_tit_constancia_tipo', 'DO 0')
          FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_constancias' AND INDEX_NAME = 'uq_tit_constancia_tipo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE tit_constancias DROP INDEX uq_tit_constancia', 'DO 0')
          FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_constancias' AND INDEX_NAME = 'uq_tit_constancia');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

UPDATE tit_firmas_subdireccion SET formato = 'constancia' WHERE formato = 'constancia_revision';

-- ================================================================ Grado y género (comunes a toda la plataforma)
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN grado VARCHAR(30) NULL AFTER nombre', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'grado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN genero ENUM(''masculino'',''femenino'') NULL AFTER grado', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'genero');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ================================================================ Ajustes
INSERT IGNORE INTO ajustes (clave, valor, descripcion) VALUES
('titulacion_dias_revision', '7', 'Titulación: días hábiles que tiene cada revisor de protocolo; a partir del siguiente el semáforo pasa a rojo.'),
('titulacion_revisores_protocolo', '3', 'Titulación: número de revisores al que el responsable del comité envía cada protocolo.'),
('titulacion_firma_revisores', 'sello', 'Titulación: firma de las revisiones de protocolo (sello o pades).'),
('titulacion_dias_inhabiles', '', 'Titulación: fechas no laborables (AAAA-MM-DD, una por línea) que no cuentan como días hábiles.'),
('titulacion_token_gracia', '14', 'Titulación: días extra tras la fecha límite en que sigue vigente el enlace del correo.'),
('titulacion_max_mb', '5', 'Titulación: tamaño máximo en MB de cada PDF que sube el pasante.'),
('titulacion_vigencia_protocolo', '2', 'Titulación: años de vigencia del protocolo aprobado; vencidos, el examen previo pide el oficio de prórroga.'),
('titulacion_prorroga_anios', '1', 'Titulación: años que concede el oficio de aprobación de prórroga del tema.'),
('titulacion_examen_dias_min', '10', 'Titulación: días hábiles mínimos entre la solicitud y la fecha del examen que elige el pasante.'),
('titulacion_examen_hora_inicio', '09:00', 'Titulación: primera hora en que puede iniciar un examen.'),
('titulacion_examen_hora_fin', '15:00', 'Titulación: hora a la que debe haber terminado un examen.'),
('titulacion_examen_duracion', '120', 'Titulación: minutos que se aparta el auditorio o sala para cada examen.'),
('titulacion_sinodales_propietarios', '3', 'Titulación: sinodales propietarios que propone el pasante.'),
('titulacion_sinodales_suplentes', '2', 'Titulación: sinodales suplentes que propone el pasante.'),
('titulacion_oficio_formato_subdireccion', 'ACAD/FI/{n}/{AAAA}', 'Titulación: número de los oficios que firma la Subdirección o la Dirección ({n} consecutivo, {AAAA} año).'),
('titulacion_oficio_formato_jefatura', 'FI/DEPyG/{n}/{AAAA}', 'Titulación: número de los oficios que firma la Jefatura de Evaluación Profesional y Grado ({n} consecutivo, {AAAA} año).');

INSERT IGNORE INTO ajustes (clave, valor, descripcion)
SELECT 'titulacion_examen_espacio', CAST(id AS CHAR), 'Titulación: auditorio o sala (módulo Auditorios/Salas) donde se realizan los exámenes.'
FROM esp_espacios WHERE nombre = 'Auditorio 120-A';

-- Leyenda oficial del año (común a toda la plataforma).
INSERT IGNORE INTO ajustes (clave, valor, descripcion) VALUES
('institucion_lema_anual', COALESCE((SELECT valor FROM (SELECT valor FROM ajustes WHERE clave = 'titulacion_lema') t), ''), 'Lema oficial del año que se imprime bajo «Patria, Ciencia y Trabajo» en los oficios (se antepone el año). Vacío para omitirlo.');

-- Claves que ya no se usan: las autoridades salen de Organización y el semáforo solo es verde o rojo.
DELETE FROM ajustes WHERE clave IN ('titulacion_director', 'titulacion_director_email', 'titulacion_subdirector', 'titulacion_subdirector_email', 'titulacion_lema',
  'institucion_director_nombre', 'institucion_director_email', 'institucion_subdirector_nombre', 'institucion_subdirector_email', 'titulacion_dias_aviso');
UPDATE ajustes SET descripcion = 'Titulación: días hábiles que tiene cada revisor de protocolo; a partir del siguiente el semáforo pasa a rojo.' WHERE clave = 'titulacion_dias_revision';

-- ================================================================ Concursos (actividades temporales, tablas propias con_*)
CREATE TABLE IF NOT EXISTS con_concursos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  titulo VARCHAR(200) NOT NULL,
  resumen VARCHAR(400) NOT NULL DEFAULT '',
  tematica VARCHAR(200) NOT NULL DEFAULT '',
  bases MEDIUMTEXT NOT NULL,
  estado ENUM('borrador','publicado','cancelado') NOT NULL DEFAULT 'borrador',
  publicacion DATETIME NOT NULL,
  recepcion_fin DATETIME NOT NULL,
  votacion_inicio DATETIME NOT NULL,
  votacion_fin DATETIME NOT NULL,
  premiacion DATETIME NOT NULL,
  premio_1 DECIMAL(10,2) NULL,
  premio_2 DECIMAL(10,2) NULL,
  premio_3 DECIMAL(10,2) NULL,
  max_por_persona TINYINT UNSIGNED NOT NULL DEFAULT 1,
  max_caracteres SMALLINT UNSIGNED NOT NULL DEFAULT 1500,
  creado_por INT UNSIGNED NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_con_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Obras enviadas. «numero» identifica la obra de forma anónima durante el prefiltro y la votación.
CREATE TABLE IF NOT EXISTS con_participaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  concurso_id INT UNSIGNED NOT NULL,
  numero SMALLINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  titulo VARCHAR(120) NOT NULL,
  texto TEXT NOT NULL,
  estado ENUM('enviada','aprobada','rechazada','retirada') NOT NULL DEFAULT 'enviada',
  motivo VARCHAR(600) NULL,
  revisado_por INT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  desempate SMALLINT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_con_numero (concurso_id, numero),
  KEY idx_con_part_usuario (concurso_id, usuario_id),
  CONSTRAINT fk_con_part_concurso FOREIGN KEY (concurso_id) REFERENCES con_concursos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Voto anónimo: con_votantes guarda QUIÉN ya votó (sin la opción ni la hora); con_votos guarda el voto con su recibo,
-- sin usuario, sin hora y sin número consecutivo, para que no se pueda cruzar el orden de una tabla con el de la otra.
CREATE TABLE IF NOT EXISTS con_votantes (
  concurso_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (concurso_id, usuario_id),
  CONSTRAINT fk_con_votante_concurso FOREIGN KEY (concurso_id) REFERENCES con_concursos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS con_votos (
  recibo CHAR(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  concurso_id INT UNSIGNED NOT NULL,
  participacion_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (recibo),
  KEY idx_con_voto_part (concurso_id, participacion_id),
  CONSTRAINT fk_con_voto_concurso FOREIGN KEY (concurso_id) REFERENCES con_concursos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Concurso de calaveritas 2026 (queda en borrador: revisar bases y montos, y publicarlo desde Concursos → Gestión).
INSERT IGNORE INTO con_concursos (slug, titulo, resumen, tematica, estado, publicacion, recepcion_fin, votacion_inicio, votacion_fin, premiacion, premio_1, premio_2, premio_3, max_por_persona, max_caracteres, bases) VALUES
('calaveritas-2026', 'Concurso de Calaveritas Literarias 2026',
 'Escribe una calaverita sobre la comunidad de Ingeniería y sus profes. Sin ofender, pero con la picardía de siempre.',
 'La comunidad de Ingeniería y sus profes', 'borrador',
 '2026-10-26 00:00:00', '2026-10-27 23:59:59', '2026-10-28 00:00:00', '2026-10-29 23:59:59', '2026-10-30 16:00:00', 1500.00, 1000.00, 750.00, 2, 1500,
'## Presentación
La Facultad de Ingeniería invita a toda su comunidad a celebrar el Día de Muertos con una de las tradiciones literarias más mexicanas: la calaverita. Las calaveritas son versos breves, con rima y humor, en los que la Muerte (la Catrina, la Flaca, la Huesuda) viene por alguien y se lo lleva al panteón. Nacieron en la prensa del siglo XIX, se popularizaron con los grabados de José Guadalupe Posada y cada 2 de noviembre nos sirven para reírnos de la vida, de la muerte y de nosotros mismos.

## Tema
{tematica}: las clases, los exámenes, los laboratorios, las entregas de proyecto, las desveladas, la cafetería, el estacionamiento… y, por supuesto, las y los profes de Ingeniería.

## Quiénes pueden participar
Estudiantes, profesores y personal de la Facultad con cuenta en Traza FI. Cada persona puede enviar hasta {max_por_persona} calaveritas.

## Requisitos
- Original e inédita, escrita en español.
- De 4 a 10 estrofas; se recomiendan versos octosílabos con rima consonante (por ejemplo ABBA o ABAB). Máximo {max_caracteres} caracteres.
- La Muerte debe aparecer y llevarse a alguien o algo; se vale la picardía y la sátira de la tradición.
- Sin ofender: no se aceptan insultos, groserías, burlas sobre la apariencia, la salud o la vida privada, discriminación de ningún tipo ni acusaciones. Se puede mencionar a profesores o personajes de la comunidad, siempre con respeto y buen humor.
- Se escribe directamente en Traza FI (título y versos), en el apartado Concursos.

## Recepción
Desde la publicación de esta convocatoria y hasta el {recepcion_fin}. Mientras tu calaverita no haya sido revisada puedes corregirla o retirarla.

## Fase 1: prefiltro
Cada calaverita pasa, conforme se recibe, por una revisión de prefiltro que verifica que cumpla estas bases. Las que no las cumplan no pasan a la votación y su autor recibe el aviso en Traza FI, con la posibilidad de enviar otra mientras siga abierta la recepción.

## Fase 2: votación libre
Del {votacion_inicio} al {votacion_fin} las calaveritas aprobadas se publican sin el nombre de su autor y toda la comunidad registrada en Traza FI puede votar. Cada persona tiene un voto y no puede votar por una calaverita propia.

El voto es anónimo: la plataforma registra que ya votaste, pero no por cuál calaverita. Al votar recibes un recibo de voto con el que puedes comprobar, en la página de verificación, que tu voto se contó por la calaverita que elegiste; nadie puede ligar ese recibo con tu identidad.

## Premiación
Ganan los tres primeros lugares por número de votos. Los resultados, con el nombre de quienes ganaron, se publican en Traza FI el {premiacion}, fecha de la premiación.
- Primer lugar: {premio_1}
- Segundo lugar: {premio_2}
- Tercer lugar: {premio_3}

En caso de empate, el comité organizador decide el orden. Cualquier situación no prevista en estas bases la resuelve el comité organizador.

## Datos personales
Solo se publican los nombres de los tres primeros lugares. El resto de las calaveritas se identifica por su número.');

-- Premios del concurso de calaveritas: 1,000 + 500, 750 + 250 y 500 + 250 MXN (solo si aún no se capturaron otros).
UPDATE con_concursos SET premio_1 = 1500.00, premio_2 = 1000.00, premio_3 = 750.00
WHERE slug = 'calaveritas-2026' AND premio_1 IS NULL AND premio_2 IS NULL AND premio_3 IS NULL;
-- Premiación el viernes 30 de octubre a las 16:00 (solo si sigue la hora original de las 12:00).
UPDATE con_concursos SET premiacion = '2026-10-30 16:00:00' WHERE slug = 'calaveritas-2026' AND premiacion = '2026-10-30 12:00:00';

-- ================================================================ Formularios (registros temporales, tablas propias frm_*)
CREATE TABLE IF NOT EXISTS frm_formularios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  titulo VARCHAR(200) NOT NULL,
  descripcion MEDIUMTEXT NOT NULL,
  campos MEDIUMTEXT NOT NULL,
  agrupar_por VARCHAR(40) NOT NULL DEFAULT '',
  estado ENUM('borrador','abierto','cerrado') NOT NULL DEFAULT 'borrador',
  cierra_en DATETIME NULL,
  responsables TEXT NULL,
  acceso VARCHAR(200) NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_frm_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Autoridades con acceso de consulta y corrección (subdirector, coordinadores_docencia), tomadas de Organización;
-- NULL = aún no configurado (vacío = ninguna).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE frm_formularios ADD COLUMN acceso VARCHAR(200) NULL AFTER responsables', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'frm_formularios' AND COLUMN_NAME = 'acceso');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS frm_respuestas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  formulario_id INT UNSIGNED NOT NULL,
  email VARCHAR(160) NOT NULL,
  datos MEDIUMTEXT NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_por INT UNSIGNED NULL,
  actualizado_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_frm_email (formulario_id, email),
  CONSTRAINT fk_frm_resp_formulario FOREIGN KEY (formulario_id) REFERENCES frm_formularios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de profesores para la clasificación de programas de licenciatura (El Universal), según el formato en Word.
INSERT IGNORE INTO frm_formularios (slug, titulo, agrupar_por, estado, descripcion, campos) VALUES
('clasificacion-el-universal-2026', 'Clasificación de programas de licenciatura · Registro de profesores', 'programa', 'abierto',
'La Facultad de Ingeniería participa en la clasificación de programas de licenciatura del periódico El Universal. Si cumples los requisitos, registra tus datos para formar parte de la lista de profesores del programa en el que impartes clase; la selección de los académicos que serán contactados se hace de manera aleatoria.

Es importante que conozcas el programa de licenciatura en el que te registras: te llamarán del número 55 5709 1313 (Periódico El Universal), tenlo presente.

Escribe tus datos en MAYÚSCULAS. Regístrate en un solo programa: aquel en el que eres especialista.',
'[{"k":"programa","label":"Programa de licenciatura en el que te registras","tipo":"select","req":true,"opciones":{"civil":"LICENCIATURA EN INGENIERÍA CIVIL","electronica":"LICENCIATURA EN INGENIERÍA EN ELECTRÓNICA","computacion":"LICENCIATURA EN INGENIERÍA EN COMPUTACIÓN","mecanica":"LICENCIATURA EN INGENIERÍA MECÁNICA"}},
{"k":"institucion","label":"Nombre de la institución","tipo":"texto","req":true,"max":160,"mayusculas":true,"defecto":"UNIVERSIDAD AUTÓNOMA DEL ESTADO DE MÉXICO"},
{"k":"campus","label":"Nombre del campus, escuela o facultad","tipo":"texto","req":true,"max":160,"mayusculas":true,"defecto":"FACULTAD DE INGENIERÍA"},
{"k":"grado","label":"Grado académico","tipo":"select","req":true,"opciones":{"DOCTORADO":"DOCTORADO","MAESTRÍA":"MAESTRÍA","LICENCIATURA":"LICENCIATURA"}},
{"k":"paterno","label":"Apellido paterno","tipo":"texto","req":true,"max":80,"mayusculas":true},
{"k":"materno","label":"Apellido materno","tipo":"texto","req":false,"max":80,"mayusculas":true},
{"k":"nombres","label":"Nombres","tipo":"texto","req":true,"max":120,"mayusculas":true},
{"k":"telefono","label":"Teléfono (incluye clave lada y extensión)","tipo":"texto","req":true,"max":60,"mayusculas":true},
{"k":"email","label":"Correo electrónico","tipo":"email","req":true,"max":160},
{"k":"horario","label":"Horario en que se te puede contactar","tipo":"texto","req":true,"max":120,"mayusculas":true},
{"k":"req_a","label":"Soy profesor titular de al menos una materia en el periodo que inicia en otoño de 2026 y continúa vigente por lo menos hasta marzo de 2027.","tipo":"confirmar","req":true},
{"k":"req_b","label":"Tengo mínimo cinco años de antigüedad en la institución.","tipo":"confirmar","req":true},
{"k":"req_c","label":"La materia que imparto es obligatoria (no es curso, optativa ni de tronco común).","tipo":"confirmar","req":true},
{"k":"req_d","label":"Imparto al menos una materia en el programa en el que me registro y conozco el programa.","tipo":"confirmar","req":true},
{"k":"req_e","label":"No imparto la materia de idiomas.","tipo":"confirmar","req":true},
{"k":"req_f","label":"Me registro en un solo programa: aquel en el que soy especialista.","tipo":"confirmar","req":true}]');
-- El registro de El Universal lo consultan la Subdirección Académica y los Coordinadores de Docencia.
UPDATE frm_formularios SET acceso = 'subdirector,coordinadores_docencia' WHERE slug = 'clasificacion-el-universal-2026' AND acceso IS NULL;

-- ================================================================ Historial del libro de actas
-- Carga única de los registros del CONTROL DE LIBROS DE LICENCIATURAS (hoja y fila de origen). INSERT IGNORE: al
-- volver a ejecutar la migración no se duplican ni se pisan los datos que el personal ya completó en el visor.
-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): aquí se cargaban datos personales (historial de titulación con nombres y números de cuenta).
-- El repositorio conserva solo la estructura. La carga original está, fuera del control de versiones, en
-- database/datos_privados/migraciones/017_titulacion.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.

-- ------------------------------------------------------------------------------------------------------------
-- migrations/018_anonimato_encuestas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Desvincula de cuentas las entradas históricas de auditoría del flujo de voto.
-- Conserva qué operación ocurrió y su resultado, pero elimina actor y usuario.
-- Las tablas funcionales mantienen únicamente:
--   encuesta_participantes: que una cuenta ya participó en una encuesta;
--   encuesta_votos: recibo y opción, sin usuario ni FK hacia usuarios.

UPDATE auditoria_acciones
SET actor_id = NULL,
    actor_email = '',
    usuario_id = NULL,
    usuario_email = ''
WHERE accion = 'encuestas::votar'
   OR accion = 'BD: INSERT INTO encuesta_participantes'
   OR accion = 'BD: INSERT INTO encuesta_votos';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/019_oficios_enviados.sql
-- ------------------------------------------------------------------------------------------------------------
-- Archivo de oficios, memorándums y circulares que cada coordinación o
-- departamento envía a otras dependencias, profesores o alumnos.
-- Cada registro conserva el PDF firmado en storage/oficios/<departamento>/.

CREATE TABLE IF NOT EXISTS oficios_enviados (
  id int unsigned NOT NULL AUTO_INCREMENT,
  departamento_id smallint unsigned NOT NULL,
  tipo enum('memorandum','oficio','circular','otro') NOT NULL DEFAULT 'memorandum',
  folio varchar(60) NOT NULL,
  fecha date NOT NULL,
  asunto varchar(250) NOT NULL,
  destinatarios varchar(500) NOT NULL,
  firmante varchar(160) NOT NULL DEFAULT '',
  notas text DEFAULT NULL,
  archivo varchar(255) NOT NULL,
  archivo_nombre varchar(200) NOT NULL,
  sha256 char(64) NOT NULL,
  creado_por int unsigned NOT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_oficio_folio (departamento_id, folio),
  KEY idx_oficio_fecha (departamento_id, fecha),
  CONSTRAINT fk_oficio_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos (id),
  CONSTRAINT fk_oficio_usuario FOREIGN KEY (creado_por) REFERENCES usuarios (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/020_cambio_titulares_subdireccion_investigacion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Cambio de titulares y cuentas institucionales (carga de datos de cuentas).
-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): este archivo cargaba datos personales.
-- El repositorio solo conserva la estructura de las tablas. La carga original está, fuera del control de versiones,
-- en database/datos_privados/migraciones/020_cambio_titulares_subdireccion_investigacion.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.
DO 0;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/021_cuentas_subdireccion_y_admin.sql
-- ------------------------------------------------------------------------------------------------------------
-- Cuentas institucionales de la Subdirección Académica y administración (carga de datos de cuentas).
-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): este archivo cargaba datos personales.
-- El repositorio solo conserva la estructura de las tablas. La carga original está, fuera del control de versiones,
-- en database/datos_privados/migraciones/021_cuentas_subdireccion_y_admin.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.
DO 0;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/022_genero_no_binario.sql
-- ------------------------------------------------------------------------------------------------------------
-- Género «No binario» en el registro y el perfil. Repetible: MODIFY deja el mismo resultado si ya está aplicado.
-- Las personas con este valor reciben el saludo neutro («Hola …»), igual que quien no indica género.
ALTER TABLE usuarios MODIFY COLUMN genero ENUM('masculino','femenino','no_binario') NULL;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/023_justificantes_faltas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Oficios para justificar faltas de alumnos (Coordinadores de Docencia y Subdirección Académica). Repetible.

CREATE TABLE IF NOT EXISTS jus_oficios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  firmante VARCHAR(40) CHARACTER SET ascii NOT NULL,
  numero VARCHAR(80) NOT NULL DEFAULT '',
  fecha DATE NOT NULL,
  asunto VARCHAR(200) NOT NULL,
  destinatario VARCHAR(200) NOT NULL DEFAULT '',
  saludo VARCHAR(200) NOT NULL DEFAULT '',
  cuerpo TEXT NOT NULL,
  periodo VARCHAR(250) NOT NULL DEFAULT '',
  motivo VARCHAR(250) NOT NULL DEFAULT '',
  alumnos TEXT NOT NULL,
  firmante_nombre VARCHAR(200) NOT NULL,
  firmante_cargo VARCHAR(250) NOT NULL,
  archivo VARCHAR(255) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_jus_usuario (usuario_id, creado_en),
  KEY idx_jus_firmante (firmante, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jus_adjuntos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_jus_adj (oficio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/024_roles_multiples.sql
-- ------------------------------------------------------------------------------------------------------------
-- Roles múltiples por persona, cargos Titular/Asistente y avisos dirigidos a varios programas.
-- Repetible: solo crea o cambia lo que falta y no borra datos.

-- Cargo principal de la cuenta dentro de su departamento o coordinación (Titular de… / Asistente de…).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN cargo ENUM(''titular'',''asistente'') NULL DEFAULT NULL AFTER rol', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'cargo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Roles adicionales: la persona conserva su rol principal en usuarios.rol y suma los que aquí se registren.
-- Ejemplo: profesor en IC e ISC (dos filas con programa) y, además, titular de una coordinación de docencia.
CREATE TABLE IF NOT EXISTS usuario_roles (
  id int unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int unsigned NOT NULL,
  rol enum('admin','titular','operativo','profesor','alumno','coordinador') NOT NULL,
  departamento_id smallint unsigned NOT NULL DEFAULT 0,
  programa_id smallint unsigned NOT NULL DEFAULT 0,
  cargo enum('titular','asistente') DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuario_rol (usuario_id, rol, departamento_id, programa_id),
  KEY idx_usuario_roles_rol (rol, departamento_id, programa_id),
  CONSTRAINT fk_usuario_roles_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Avisos: a quién se dirigen (alumnos, profesores o todos) y a cuántos programas a la vez.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE comunicados ADD COLUMN destinatarios ENUM(''todos'',''alumno'',''profesor'') NOT NULL DEFAULT ''todos'' AFTER alcance', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comunicados' AND COLUMN_NAME = 'destinatarios');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS comunicado_programas (
  comunicado_id int unsigned NOT NULL,
  programa_id smallint unsigned NOT NULL,
  PRIMARY KEY (comunicado_id, programa_id),
  KEY idx_comunicado_programa (programa_id),
  CONSTRAINT fk_comunicado_programa_com FOREIGN KEY (comunicado_id) REFERENCES comunicados (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Los avisos ya publicados para un programa pasan a la nueva tabla.
INSERT IGNORE INTO comunicado_programas (comunicado_id, programa_id)
SELECT id, programa_id FROM comunicados WHERE alcance = 'programa' AND programa_id IS NOT NULL;

-- Concursos: calaveritas favoritas de cada persona (de ellas elige a su preferida al votar). No son el voto.
CREATE TABLE IF NOT EXISTS con_favoritos (
  concurso_id int unsigned NOT NULL,
  usuario_id int unsigned NOT NULL,
  numero int unsigned NOT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (concurso_id, usuario_id, numero),
  CONSTRAINT fk_con_favorito_concurso FOREIGN KEY (concurso_id) REFERENCES con_concursos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cargos: los antiguos departamentos «Titular de la …» se unifican con su dependencia y el cargo pasa a la cuenta.
-- Subdirección Académica, Subdirección Administrativa y Coordinación de Planeación (por clave, no por id).
UPDATE usuarios u
  JOIN departamentos o ON o.id = u.departamento_id
  JOIN departamentos n ON n.clave = REPLACE(o.clave, 'titular_de_la_', '')
   SET u.cargo = 'titular', u.departamento_id = n.id
 WHERE u.rol = 'titular'
   AND o.clave IN ('titular_de_la_subdireccion_academica', 'titular_de_la_subdireccion_administrativa', 'titular_de_la_coordinacion_de_planeacion');
UPDATE usuarios SET cargo = 'titular' WHERE cargo IS NULL AND rol = 'titular' AND departamento_id IS NOT NULL;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/025_historico_sistema_anterior.sql
-- ------------------------------------------------------------------------------------------------------------
-- Historial del libro de actas del sistema de Titulación anterior (carga de datos; la tabla tit_historico se crea en 017).
-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): este archivo cargaba datos personales.
-- El repositorio solo conserva la estructura de las tablas. La carga original está, fuera del control de versiones,
-- en database/datos_privados/migraciones/025_historico_sistema_anterior.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.
DO 0;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/026_directorio_profesores.sql
-- ------------------------------------------------------------------------------------------------------------
-- Directorio de profesores (sin cuenta en la plataforma), importado del Excel de profesores por carrera del periodo 2026B:
-- 371 profesores distintos en 563 adscripciones a licenciaturas, propedéutico, inglés y posgrados.
-- Generado por tools/importar_profesores_xlsx.py. Repetible y sin sobrescribir: un profesor se identifica por su RFC sin homoclave y
-- aparece una sola vez aunque imparta en varios programas; al volver a ejecutarla no se pisan los nombres que el profesor corrigió.
--
--  profesores            una fila por persona (nombre con mayúscula inicial, género para «Profesor»/«Profesora», cuenta enlazada).
--  profesor_correos      correos institucionales de la persona (un correo no puede ser de dos personas).
--  profesor_unidades     catálogo de lo que se imparte: licenciaturas (con su programa), propedéutico, inglés, maestría y doctorado.
--  profesor_adscripciones  qué imparte cada profesor, por periodo (llave primaria compuesta: sin repetidos).
-- Cuando el profesor se registra con uno de sus correos y lo verifica, su cuenta se enlaza a este registro (usuario_id) en lugar de
-- crear otra persona; sus programas pasan a programa_profesores y su género y nombre se toman de aquí.

CREATE TABLE IF NOT EXISTS profesores (
  id int unsigned NOT NULL AUTO_INCREMENT,
  rfc10 char(10) NOT NULL,
  rfc varchar(13) NOT NULL,
  nombre varchar(80) NOT NULL,
  apellido1 varchar(60) NOT NULL,
  apellido2 varchar(60) DEFAULT NULL,
  grado varchar(30) DEFAULT NULL,
  genero enum('masculino','femenino') DEFAULT NULL,
  usuario_id int unsigned DEFAULT NULL,
  observaciones varchar(500) DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_profesor_rfc (rfc10),
  UNIQUE KEY uq_profesor_usuario (usuario_id),
  CONSTRAINT fk_profesor_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS profesor_correos (
  id int unsigned NOT NULL AUTO_INCREMENT,
  profesor_id int unsigned NOT NULL,
  email varchar(120) NOT NULL,
  principal tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_profesor_correo (email),
  KEY idx_profesor_correo (profesor_id),
  CONSTRAINT fk_profesor_correo FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS profesor_unidades (
  id smallint unsigned NOT NULL AUTO_INCREMENT,
  clave varchar(12) NOT NULL,
  nombre varchar(80) NOT NULL,
  nivel enum('licenciatura','posgrado','otro') NOT NULL,
  programa_id smallint unsigned DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_profesor_unidad (clave),
  CONSTRAINT fk_profesor_unidad_programa FOREIGN KEY (programa_id) REFERENCES programas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS profesor_adscripciones (
  profesor_id int unsigned NOT NULL,
  unidad_id smallint unsigned NOT NULL,
  periodo char(5) NOT NULL,
  fecha_inicio date NOT NULL,
  PRIMARY KEY (profesor_id, unidad_id, periodo),
  KEY idx_profesor_adscripcion_unidad (unidad_id),
  CONSTRAINT fk_profesor_adscripcion_profesor FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE CASCADE,
  CONSTRAINT fk_profesor_adscripcion_unidad FOREIGN KEY (unidad_id) REFERENCES profesor_unidades (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT IGNORE INTO profesor_unidades (clave, nombre, nivel, programa_id) VALUES
  ('ICI', 'Ingeniería Civil', 'licenciatura', NULL),
  ('IME', 'Ingeniería Mecánica', 'licenciatura', (SELECT id FROM programas WHERE siglas = 'IME')),
  ('ICO', 'Ingeniería en Computación', 'licenciatura', (SELECT id FROM programas WHERE siglas = 'ICO')),
  ('IEL', 'Ingeniería en Electrónica', 'licenciatura', (SELECT id FROM programas WHERE siglas = 'IEL')),
  ('ISES', 'Ingeniería en Sistemas Energéticos Sustentables', 'licenciatura', (SELECT id FROM programas WHERE siglas = 'ISES')),
  ('IIA', 'Ingeniería en Inteligencia Artificial', 'licenciatura', (SELECT id FROM programas WHERE siglas = 'IIA')),
  ('PROPE', 'Propedéutico', 'otro', NULL),
  ('INGLES', 'Inglés', 'otro', NULL),
  ('MAESTRIA', 'Maestría', 'posgrado', NULL),
  ('DOCTORADO', 'Doctorado', 'posgrado', NULL);

-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): este archivo cargaba datos personales.
-- El repositorio solo conserva la estructura de las tablas. La carga original está, fuera del control de versiones,
-- en database/datos_privados/migraciones/026_directorio_profesores.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.

-- ------------------------------------------------------------------------------------------------------------
-- migrations/027_identidad_estable.sql
-- ------------------------------------------------------------------------------------------------------------
-- Identidad estable de las personas ante el cambio de dominio del correo institucional (@profesor.uaemex.mx y @alumno.uaemex.mx
-- pasan a @uaemex.mx). Repetible: solo crea o cambia lo que falta y no borra datos.
--
--  · La persona es la cuenta (usuarios.id) o, si aún no tiene, el profesor del directorio (profesores.id, que se identifica por su RFC,
--    un dato interno que nunca se muestra ni se pide al profesor). El correo es un atributo que puede cambiar.
--  · usuario_correos: todos los correos que la cuenta ha tenido y verificó (el vigente es usuarios.email). Se acepta cualquiera para
--    iniciar sesión, pero los códigos siempre se envían al vigente.
--  · cambio_correo: solicitud de cambio de correo con código enviado al correo nuevo.
--  · tit_constancias.usuario_id / profesor_id: la constancia pertenece a la persona, no a un correo; así no se pierde si el correo cambia.
--  · rrhh_administradores: personal de Recursos Humanos que sube el RFC (y el número de empleado) para desambiguar y enlaza cuentas.

CREATE TABLE IF NOT EXISTS usuario_correos (
  id int unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int unsigned NOT NULL,
  email varchar(120) NOT NULL,
  principal tinyint(1) NOT NULL DEFAULT 0,
  origen enum('cuenta','cambio','recursos_humanos') NOT NULL DEFAULT 'cuenta',
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuario_correo (email),
  KEY idx_usuario_correo_usuario (usuario_id),
  CONSTRAINT fk_usuario_correo_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT IGNORE INTO usuario_correos (usuario_id, email, principal, origen) SELECT id, email, 1, 'cuenta' FROM usuarios;

CREATE TABLE IF NOT EXISTS cambio_correo (
  usuario_id int unsigned NOT NULL,
  email_nuevo varchar(120) NOT NULL,
  codigo_hash varchar(255) NOT NULL,
  expira_en datetime NOT NULL,
  intentos tinyint unsigned NOT NULL DEFAULT 0,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_cambio_correo_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS rrhh_administradores (
  usuario_id int unsigned NOT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_rrhh_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Número de empleado: desambiguador opcional que sube Recursos Humanos (único cuando se conoce).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE profesores ADD COLUMN num_empleado varchar(12) NULL DEFAULT NULL AFTER rfc, ADD UNIQUE KEY uq_profesor_empleado (num_empleado)', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'profesores' AND COLUMN_NAME = 'num_empleado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Constancias por persona.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_constancias ADD COLUMN usuario_id int unsigned NULL DEFAULT NULL AFTER email, ADD COLUMN profesor_id int unsigned NULL DEFAULT NULL AFTER usuario_id, ADD KEY idx_tit_constancia_usuario (usuario_id), ADD KEY idx_tit_constancia_profesor (profesor_id)', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_constancias' AND COLUMN_NAME = 'usuario_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Relleno desde el correo con que se emitieron (la cuenta, y el profesor del directorio por cualquiera de sus correos).
UPDATE tit_constancias c JOIN usuario_correos uc ON uc.email COLLATE utf8mb4_unicode_ci = c.email
SET c.usuario_id = uc.usuario_id WHERE c.usuario_id IS NULL;
UPDATE tit_constancias c JOIN profesor_correos pc ON pc.email COLLATE utf8mb4_unicode_ci = c.email
SET c.profesor_id = pc.profesor_id WHERE c.profesor_id IS NULL;
UPDATE tit_constancias c JOIN profesores p ON p.usuario_id = c.usuario_id
SET c.profesor_id = p.id WHERE c.profesor_id IS NULL AND c.usuario_id IS NOT NULL;
UPDATE tit_constancias c JOIN profesores p ON p.id = c.profesor_id
SET c.usuario_id = p.usuario_id WHERE c.usuario_id IS NULL AND p.usuario_id IS NOT NULL;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/028_historial_titulos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Historial de constancias: de dónde salió el título del trabajo y, si cambió, cuál fue el del protocolo. Repetible.
--  titulo_origen: '' (capturado a mano o del libro), 'manual', 'sistema_anterior', 'revision' (título del trabajo escrito en la solicitud
--  de revisión de la plataforma, el definitivo) o 'protocolo' (solo se encontró el del protocolo: puede diferir del definitivo).
--  titulo_protocolo: título que tenía el protocolo cuando es distinto del definitivo (informativo).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_historico ADD COLUMN titulo_origen VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '''' AFTER titulo, ADD COLUMN titulo_protocolo VARCHAR(500) NOT NULL DEFAULT '''' AFTER titulo_origen', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_historico' AND COLUMN_NAME = 'titulo_origen');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Los títulos que trajo la importación del sistema de Titulación anterior (migración 025).
UPDATE tit_historico SET titulo_origen = 'sistema_anterior' WHERE hoja = 'SISTEMA ANTERIOR' AND titulo <> '' AND titulo_origen = '';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/029_formulario_galardonados.sql
-- ------------------------------------------------------------------------------------------------------------
-- Formularios con evidencias (archivo .zip o enlace), varios registros por correo y Excel con el formato de quien
-- lo solicita. Primer uso: Memorándum DEP/06/2026 (alumnado, personas egresadas y profesorado galardonados en 2026).
-- Repetible: solo crea o cambia lo que falta y no borra datos.

-- 1 = una misma persona (correo) puede enviar varios registros, por ejemplo uno por reconocimiento.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE frm_formularios ADD COLUMN varios_por_correo TINYINT(1) NOT NULL DEFAULT 0 AFTER agrupar_por', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'frm_formularios' AND COLUMN_NAME = 'varios_por_correo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Formato del Excel (JSON): hojas filtradas por un campo, secciones por otro y columnas con las etiquetas del anexo.
-- NULL = el Excel genérico (una hoja por grupo con todas las columnas).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE frm_formularios ADD COLUMN excel MEDIUMTEXT NULL AFTER varios_por_correo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'frm_formularios' AND COLUMN_NAME = 'excel');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Cuenta de Traza FI con la que se envió el registro (NULL = sin sesión).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE frm_respuestas ADD COLUMN usuario_id INT UNSIGNED NULL AFTER datos', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'frm_respuestas' AND COLUMN_NAME = 'usuario_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- El correo deja de ser único por formulario: la regla de un registro por correo la aplica la aplicación cuando
-- varios_por_correo = 0. Se crea primero el índice simple para que la llave foránea siga teniendo uno.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE frm_respuestas ADD KEY idx_frm_email (formulario_id, email)', 'DO 0')
          FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'frm_respuestas' AND INDEX_NAME = 'idx_frm_email');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE frm_respuestas DROP INDEX uq_frm_email', 'DO 0')
          FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'frm_respuestas' AND INDEX_NAME = 'uq_frm_email');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Memorándum DEP/06/2026: galardonados 2026 para el Segundo Informe de Actividades de la Rectora. Cada persona
-- registra su propio reconocimiento (uno por envío); lo consulta la Subdirección Académica; abierto hasta el 31-dic.
-- Al volver a importar se actualizan el texto, los campos y el formato del Excel; el estado, el cierre y el acceso
-- se conservan como los haya dejado la administración.
INSERT INTO frm_formularios (slug, titulo, agrupar_por, varios_por_correo, estado, cierra_en, acceso, descripcion, campos, excel) VALUES
('galardonados-2026', '¿Ganaste un premio en 2026?', 'tipo_persona', 1, 'abierto', '2026-12-31 23:59:59', 'subdirector',
'Si eres alumna, alumno, egresada/o o profesor/a de la FI y en 2026 ganaste un premio, lugar o distinción internacional, nacional o estatal otorgado por una institución externa a la UAEMEX, regístralo para que la Facultad lo dé a conocer en sus redes sociales y lo cuente entre los logros que reporta a la Universidad.

Haz un registro por cada premio. Ten a la mano tu constancia o diploma (y una foto con tu reconocimiento, si la tienes) en un .zip o en una carpeta de Drive. Fecha límite: 12 de noviembre; si recibes un premio después, regístralo hasta el 31 de diciembre.',
'[{"k":"tipo_persona","label":"Eres","tipo":"select","req":true,"opciones":{"alumno":"Alumno/a","egresado":"Egresado/a","profesor":"Profesor/a"}},
{"k":"nombre","label":"Nombre completo","tipo":"texto","req":true,"max":160,"mayusculas":true,"de_cuenta":"nombre","ayuda":"Nombre(s) Apellido paterno Apellido materno"},
{"k":"email","label":"Correo electrónico","tipo":"email","req":true,"max":160,"de_cuenta":"email"},
{"k":"espacio","label":"Espacio académico","tipo":"fijo","valor":"FACULTAD DE INGENIERÍA"},
{"k":"programa","label":"Programa educativo","tipo":"programa","req":true,"varios_si":{"tipo_persona":"profesor"},"ayuda_varios":"marca todos en los que impartes clase"},
{"k":"caracter","label":"Alcance del premio","tipo":"select","req":true,"opciones":{"internacional":"Internacional","nacional":"Nacional","estatal":"Estatal"}},
{"k":"evento","label":"Nombre oficial del evento o reconocimiento","tipo":"texto","req":true,"max":250},
{"k":"organizador","label":"Quién lo otorga (externo a la UAEMEX)","tipo":"texto","req":true,"max":250},
{"k":"resultado","label":"Lugar o premio obtenido","tipo":"texto","req":true,"max":250},
{"k":"fecha","label":"Fecha","tipo":"fecha","req":true,"min":"2026-01-01","max_fecha":"2026-12-31"},
{"k":"notas","label":"Notas (opcional)","tipo":"texto","req":false,"max":500},
{"k":"evidencia","label":"Constancia o diploma (y foto, si la tienes)","tipo":"evidencia","req":true,"max_mb":25},
{"k":"conf_a","label":"Lo otorgó una institución externa a la UAEMEX en 2026.","tipo":"confirmar","req":true},
{"k":"redes","label":"Autorizo que la Facultad publique mi nombre, mi premio y mi foto en sus redes sociales.","tipo":"confirmar","req":false,"mostrar":true}]',
'[{"hoja":"Alumnado y egresados","titulo":"Alumnado y personas egresadas de licenciatura ganadores en certámenes del conocimiento 2026","filtro":{"tipo_persona":["alumno","egresado"]},
  "secciones":{"campo":"caracter","titulos":{"internacional":"Certámenes internacionales","nacional":"Certámenes nacionales","estatal":"Certámenes estatales"}},
  "columnas":[["Nombre[s] de alumnos / egresados (nombre[s], apellido paterno y apellido materno)","nombre"],["Precisar si es alumno/a o egresado/a","tipo_persona"],["Espacio académico","espacio"],["Nombre oficial del Evento","evento"],["Organizadores (externos a la UAEMex)","organizador"],["Lugar o premio obtenido","resultado"],["Programa educativo","programa"],["Fecha","fecha"],["Correo electrónico","email"],["Evidencia","evidencia"],["Notas","notas"],["Autoriza publicar en redes","redes"]]},
 {"hoja":"Profesorado","titulo":"Personal académico galardonada o galardonado 2026","filtro":{"tipo_persona":["profesor"]},
  "secciones":{"campo":"caracter","titulos":{"internacional":"Galardones internacionales","nacional":"Galardones nacionales","estatal":"Galardones estatales"}},
  "columnas":[["Nombre[s] de profesores (nombre[s], apellido paterno y apellido materno)","nombre"],["Espacio académico","espacio"],["Programa(s) educativo(s) en que imparte docencia","programa"],["Concepto (premio, reconocimiento o distinción que obtuvo)",["evento","resultado"]],["Institución que lo otorga (externa a la UAEMex)","organizador"],["Fecha","fecha"],["Correo electrónico","email"],["Evidencia","evidencia"],["Notas","notas"],["Autoriza publicar en redes","redes"]]}]')
ON DUPLICATE KEY UPDATE titulo = VALUES(titulo), agrupar_por = VALUES(agrupar_por), varios_por_correo = VALUES(varios_por_correo),
  descripcion = VALUES(descripcion), campos = VALUES(campos), excel = VALUES(excel);

-- ------------------------------------------------------------------------------------------------------------
-- migrations/030_avisos_clasificados_y_asistencias.sql
-- ------------------------------------------------------------------------------------------------------------
-- Avisos y eventos clasificables (Difusión Cultural): público, carreras, semestres, tema, modalidad y enlaces; preferencias
-- de cada persona en su perfil; bitácora de evidencias por evento y asistencias de alumnos (QR, palabra clave o
-- constancia) con puntos y folio verificable, para el expediente de formación integral y los organismos acreditadores.
-- Repetible: solo crea o cambia lo que falta y no borra datos.

-- Formato «convocatoria» (avisos con fecha límite que no son un evento con hora, como la de galardonados).
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE eventos MODIFY COLUMN categoria ENUM(''reunion'',''conferencia'',''taller'',''curso'',''academico'',''cultural'',''deportivo'',''convocatoria'',''otro'') NOT NULL DEFAULT ''otro''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'categoria' AND COLUMN_TYPE NOT LIKE '%convocatoria%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Atributos de clasificación (ver docs/avisos_clasificacion_ia.md). publico: lista separada por comas de alumno, egresado
-- y profesor (vacío = toda la comunidad). Semestres vacíos = todos. puntos y horas cuentan solo con asistencia validada.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN tema VARCHAR(30) NOT NULL DEFAULT ''otro'' AFTER categoria', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'tema');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN publico VARCHAR(60) NOT NULL DEFAULT '''' AFTER tema', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'publico');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN semestre_min TINYINT UNSIGNED NULL AFTER publico', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'semestre_min');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN semestre_max TINYINT UNSIGNED NULL AFTER semestre_min', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'semestre_max');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN modalidad ENUM(''presencial'',''en_linea'',''hibrida'') NULL AFTER lugar', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'modalidad');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN organizador VARCHAR(200) NULL AFTER modalidad', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'organizador');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN enlace_evento VARCHAR(500) NULL AFTER organizador', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'enlace_evento');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN requiere_registro TINYINT(1) NOT NULL DEFAULT 0 AFTER enlace_evento', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'requiere_registro');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN fecha_limite DATETIME NULL AFTER requiere_registro', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'fecha_limite');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN post_url VARCHAR(500) NULL AFTER fecha_limite', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'post_url');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN post_imagen VARCHAR(255) NULL AFTER post_url', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'post_imagen');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN grabacion_url VARCHAR(500) NULL AFTER post_imagen', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'grabacion_url');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN formacion_integral TINYINT(1) NOT NULL DEFAULT 0 AFTER grabacion_url', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'formacion_integral');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN horas DECIMAL(4,1) NULL AFTER formacion_integral', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'horas');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN puntos SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER horas', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'puntos');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN clave_asistencia VARCHAR(30) NULL AFTER puntos', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'clave_asistencia');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN qr_token CHAR(32) NULL AFTER clave_asistencia', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'qr_token');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN actualizado_en DATETIME NULL AFTER creado_en', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'actualizado_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Carreras a las que va dirigido el aviso (sin filas = todas).
CREATE TABLE IF NOT EXISTS evento_programas (
  evento_id INT UNSIGNED NOT NULL,
  programa_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (evento_id, programa_id),
  KEY idx_evento_programas_programa (programa_id),
  CONSTRAINT fk_evento_programas_evento FOREIGN KEY (evento_id) REFERENCES eventos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Preferencias de avisos de cada persona: semestre que declara (y el periodo en que lo confirmó) y temas que le interesan.
CREATE TABLE IF NOT EXISTS aviso_preferencias (
  usuario_id INT UNSIGNED NOT NULL,
  semestre TINYINT UNSIGNED NULL,
  periodo CHAR(5) NULL,
  temas VARCHAR(400) NOT NULL DEFAULT '',
  notificar TINYINT(1) NOT NULL DEFAULT 1,
  actualizado_en DATETIME NULL,
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_aviso_preferencias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Bitácora de evidencias del evento (fotos, listas de asistencia, grabación…), general o de una carrera.
CREATE TABLE IF NOT EXISTS evento_evidencias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  evento_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'otro',
  archivo VARCHAR(255) NULL,
  nombre VARCHAR(200) NULL,
  url VARCHAR(500) NULL,
  descripcion VARCHAR(300) NULL,
  programa_id SMALLINT UNSIGNED NULL,
  autor_id INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_evento_evidencias_evento (evento_id),
  CONSTRAINT fk_evento_evidencias_evento FOREIGN KEY (evento_id) REFERENCES eventos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Asistencia de cada persona a un evento. QR o palabra clave: validada al instante; constancia o capturas: pendiente
-- hasta que la revisa Difusión Cultural. La carrera y el semestre se guardan como estaban al registrar.
CREATE TABLE IF NOT EXISTS evento_asistencias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  evento_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  programa_id SMALLINT UNSIGNED NULL,
  semestre TINYINT UNSIGNED NULL,
  metodo ENUM('qr','clave','constancia') NOT NULL,
  archivos TEXT NULL,
  estado ENUM('validada','pendiente','rechazada') NOT NULL DEFAULT 'pendiente',
  motivo VARCHAR(300) NULL,
  puntos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  folio CHAR(11) NOT NULL,
  revisado_por INT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_evento_asistencia (evento_id, usuario_id),
  UNIQUE KEY uq_evento_asistencia_folio (folio),
  KEY idx_evento_asistencias_usuario (usuario_id),
  KEY idx_evento_asistencias_programa (programa_id, estado),
  CONSTRAINT fk_evento_asistencias_evento FOREIGN KEY (evento_id) REFERENCES eventos (id) ON DELETE CASCADE,
  CONSTRAINT fk_evento_asistencias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Avisos iniciales, publicados por la Coordinación de Difusión Cultural a nombre de la primera cuenta de administración.
-- Se insertan una sola vez (si ya existe un evento con el mismo título, no se repite).
INSERT INTO eventos (titulo, descripcion, categoria, tema, publico, semestre_min, semestre_max, depto_id, autor_id, inicio, fin, lugar, modalidad,
                     organizador, enlace_evento, requiere_registro, fecha_limite, formacion_integral, horas, puntos, clave_asistencia, qr_token)
SELECT v.titulo, v.descripcion, v.categoria, v.tema, v.publico, v.smin, v.smax, d.id, u.id, v.inicio, v.fin, v.lugar, v.modalidad,
       v.organizador, v.enlace, v.registro, v.limite, v.formacion, v.horas, v.puntos,
       IF(v.formacion = 1, UPPER(SUBSTRING(MD5(CONCAT(UUID(), RAND())), 1, 6)), NULL), LOWER(SUBSTRING(MD5(CONCAT(UUID(), RAND())), 1, 32))
  FROM (
    SELECT '¿Ganaste un premio en 2026? Regístralo' AS titulo,
           'Si eres alumna, alumno, egresada/o o profesor/a de la FI y en 2026 ganaste un premio o distinción internacional, nacional o estatal otorgado por una institución externa a la UAEMEX, regístralo en el formulario. Publicaremos tu logro en las redes de la Facultad. Fecha límite: 12 de noviembre (si lo recibes después, regístralo hasta el 31 de diciembre).' AS descripcion,
           'convocatoria' AS categoria, 'reconocimientos' AS tema, 'alumno,egresado,profesor' AS publico, NULL AS smin, NULL AS smax,
           '2026-10-28 09:00:00' AS inicio, '2026-12-31 23:59:00' AS fin, NULL AS lugar, 'en_linea' AS modalidad,
           'Facultad de Ingeniería · Memorándum DEP/06/2026' AS organizador, 'https://fingenieria.mx/f/galardonados-2026' AS enlace, 1 AS registro,
           '2026-11-12 23:59:00' AS limite, 0 AS formacion, NULL AS horas, 0 AS puntos
    UNION ALL SELECT 'Conferencia: Habilidades blandas en el proceso de formación',
           'Ciclo de conferencias de noviembre «Habilidades para tu vida profesional». Imparte Livia Berenice Templos Peralta (Bimestral A.C.). Conéctate con el enlace y registra tu asistencia en Traza FI con la palabra clave que se dará en la sesión.',
           'conferencia', 'desarrollo_profesional', 'alumno', NULL, NULL, '2026-11-03 13:00:00', '2026-11-03 14:30:00', NULL, 'en_linea',
           'Bimestral A.C. · ciclo UAEMEX', 'https://acortar.link/xGYejl', 0, NULL, 1, 1.5, 10
    UNION ALL SELECT 'Conferencia: Liderazgo',
           'Ciclo de conferencias de noviembre «Habilidades para tu vida profesional». Imparte Andrea Elizabeth García Villafaña (LABSA). Conéctate con el enlace y registra tu asistencia en Traza FI con la palabra clave que se dará en la sesión.',
           'conferencia', 'desarrollo_profesional', 'alumno', NULL, NULL, '2026-11-10 13:00:00', '2026-11-10 14:30:00', NULL, 'en_linea',
           'LABSA · ciclo UAEMEX', 'https://acortar.link/4OyxPY', 0, NULL, 1, 1.5, 10
    UNION ALL SELECT 'Conferencia: No todo es lana: encuentra lo que quieres',
           'Ciclo de conferencias de noviembre «Habilidades para tu vida profesional». Imparte Angélica Sánchez Martínez (OCC). Conéctate con el enlace y registra tu asistencia en Traza FI con la palabra clave que se dará en la sesión.',
           'conferencia', 'desarrollo_profesional', 'alumno', NULL, NULL, '2026-11-12 13:00:00', '2026-11-12 14:30:00', NULL, 'en_linea',
           'OCC · ciclo UAEMEX', 'https://acortar.link/5jck98', 0, NULL, 1, 1.5, 10
    UNION ALL SELECT 'Conferencia: Campaña de Trainees 2027 Avante Textil',
           'Ciclo de conferencias de noviembre «Habilidades para tu vida profesional». Daniel de Jesús Segura Cruz (Avante Textil) presenta su programa de trainees 2027, pensado para quienes están por terminar la carrera. Conéctate con el enlace y registra tu asistencia en Traza FI con la palabra clave que se dará en la sesión.',
           'conferencia', 'desarrollo_profesional', 'alumno,egresado', 7, 10, '2026-11-17 13:00:00', '2026-11-17 14:30:00', NULL, 'en_linea',
           'Avante Textil · ciclo UAEMEX', 'https://acortar.link/ytsWn6', 0, NULL, 1, 1.5, 10
  ) v
  JOIN departamentos d ON d.clave = 'coordinacion_de_difusion_cultural'
  JOIN (SELECT MIN(id) AS id FROM usuarios WHERE rol = 'admin' AND activo = 1) u ON u.id IS NOT NULL
 WHERE NOT EXISTS (SELECT 1 FROM eventos e WHERE e.titulo = v.titulo);

-- ------------------------------------------------------------------------------------------------------------
-- migrations/031_recordatorios_y_activacion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Recordatorios en la bandeja de Traza FI de los eventos agregados al calendario (un día y una hora antes, y la víspera
-- de la fecha límite) y activación de cuentas existentes desde el registro (sin duplicar a la persona).
-- Repetible: solo crea lo que falta y no borra datos.

-- Un recordatorio por persona, evento y momento: así no se repite aunque la persona entre varias veces.
CREATE TABLE IF NOT EXISTS evento_recordatorios (
  evento_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  momento ENUM('dia','hora','limite') NOT NULL,
  enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (evento_id, usuario_id, momento),
  KEY idx_evento_recordatorios_usuario (usuario_id),
  CONSTRAINT fk_evento_recordatorios_evento FOREIGN KEY (evento_id) REFERENCES eventos (id) ON DELETE CASCADE,
  CONSTRAINT fk_evento_recordatorios_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Quien se registra con un correo que ya tiene cuenta (alta de Titulación o de la administración) la activa con un
-- código enviado a ese correo, en vez de crear otra. Aquí espera la contraseña elegida hasta que confirma el código.
CREATE TABLE IF NOT EXISTS cuenta_activaciones (
  usuario_id INT UNSIGNED NOT NULL,
  codigo_hash VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  grado VARCHAR(30) NULL,
  genero VARCHAR(20) NULL,
  expira_en DATETIME NOT NULL,
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  enviado_en DATETIME NOT NULL,
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_cuenta_activaciones_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Respuestas de formularios enviadas sin sesión con el correo de una cuenta existente: quedan ligadas a esa cuenta.
UPDATE frm_respuestas r JOIN usuarios u ON u.email COLLATE utf8mb4_unicode_ci = r.email SET r.usuario_id = u.id WHERE r.usuario_id IS NULL;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/032_calaveritas_convocatoria.sql
-- ------------------------------------------------------------------------------------------------------------
-- Concurso de calaveritas 2026: enlace de la convocatoria oficial y lugar de la premiación en las bases.
-- Repetible: cada cambio se aplica una sola vez y respeta lo que la administración haya editado.

UPDATE con_concursos
   SET bases = CONCAT('## Convocatoria\nConsulta la convocatoria oficial: https://www.facebook.com/share/p/1A1xwSwwnC/\n\n', bases)
 WHERE slug = 'calaveritas-2026' AND bases NOT LIKE '%1A1xwSwwnC%';

UPDATE con_concursos
   SET bases = REPLACE(bases, 'fecha de la premiación.', 'fecha de la premiación.\n\nLa premiación será el viernes 30 de octubre a las 4:00 pm en la Biblioteca de la FI.')
 WHERE slug = 'calaveritas-2026' AND bases LIKE '%fecha de la premiación.%' AND bases NOT LIKE '%en la Biblioteca de la FI%';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/033_evento_publicacion_evidencia.sql
-- ------------------------------------------------------------------------------------------------------------
-- Eventos: enlace de la publicación en Facebook que muestra la evidencia (se agrega después del evento) y alta del
-- sorteo público del Rizoma para la Igualdad. Repetible: solo crea lo que falta y no borra datos.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE eventos ADD COLUMN evidencia_post_url VARCHAR(500) NULL AFTER grabacion_url', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'eventos' AND COLUMN_NAME = 'evidencia_post_url');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO eventos (titulo, descripcion, categoria, tema, publico, depto_id, autor_id, inicio, lugar, modalidad, organizador, post_url,
                     requiere_registro, formacion_integral, horas, puntos)
SELECT 'Sorteo público para integrar el Rizoma para la Igualdad',
       'Te invitamos a presenciar el sorteo público para seleccionar a las personas que integrarán el Rizoma para la Igualdad de la Facultad de Ingeniería. Este grupo contribuirá a promover una comunidad universitaria libre de violencia, mediante la orientación y el acompañamiento a quienes lo necesiten. Tu presencia contribuye a la transparencia del proceso.',
       'otro', 'comunidad', 'alumno,egresado,profesor', d.id, u.id, '2026-10-30 12:00:00', 'Auditorio "Ing. José Yurrieta Valdés"', 'presencial',
       'Administración F.I. 2026-2030', 'https://www.facebook.com/share/p/19r1KdHMYi/', 0, 0, NULL, 0
  FROM departamentos d
  JOIN (SELECT MIN(id) AS id FROM usuarios WHERE rol = 'admin' AND activo = 1) u ON u.id IS NOT NULL
 WHERE d.clave = 'coordinacion_de_difusion_cultural'
   AND NOT EXISTS (SELECT 1 FROM eventos e WHERE e.titulo = 'Sorteo público para integrar el Rizoma para la Igualdad');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/034_programa_ingenieria_civil.sql
-- ------------------------------------------------------------------------------------------------------------
-- Ingeniería Civil como programa educativo del catálogo (formularios, eventos, avisos, alumnos y archivo documental).
INSERT INTO programas (siglas, nombre, nivel, depto_id)
SELECT 'ICI', 'Ingeniería Civil', 'licenciatura', d.id
FROM departamentos d
WHERE d.clave = 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_civil'
  AND NOT EXISTS (SELECT 1 FROM programas WHERE siglas = 'ICI');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/035_encuesta_privada_viajes_2027.sql
-- ------------------------------------------------------------------------------------------------------------
-- Encuesta privada SF/1500/2026: programación estimada de viajes a competencias internacionales en 2027.
-- La contestan profesores mediante un enlace no listado, aunque no tengan cuenta. Los registros los consultan
-- administración, Dirección y Subdirección Académica. Repetible y sin borrar respuestas.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE frm_formularios ADD COLUMN requiere_rol VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER acceso', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'frm_formularios' AND COLUMN_NAME = 'requiere_rol');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO frm_formularios
  (slug, titulo, agrupar_por, varios_por_correo, estado, cierra_en, acceso, requiere_rol, descripcion, campos)
VALUES
('programacion-viajes-internacionales-2027-sf1500-q7m4k9x2',
 'Programación estimada de viajes a competencias internacionales · 2027',
 'pais', 1, 'abierto', '2026-11-06 13:00:00', 'director,subdirector', NULL,
 'En atención al oficio SF/1500/2026 de la Secretaría de Finanzas, registra los viajes contemplados para que alumnas y alumnos participen en competencias internacionales durante 2027.

Haz un envío por cada viaje o competencia. Las fechas, la duración y las cantidades pueden ser estimadas. Si contemplas varios viajes, al terminar usa nuevamente el mismo enlace. Fecha límite: 6 de noviembre de 2026.

La información sólo podrá ser consultada por la administración de TRAZAFI, la Dirección y la Subdirección Académica. No necesitas una cuenta para responder; te recomendamos registrarte o iniciar sesión para que TRAZAFI complete automáticamente tu nombre y correo.',
'[{"k":"conf_profesor","label":"Declaro que soy profesor(a) y que la información corresponde a viajes académicos contemplados por la Facultad.","tipo":"confirmar","req":true},
{"k":"nombre","label":"Profesor(a) responsable","tipo":"texto","req":true,"max":160,"de_cuenta":"nombre"},
{"k":"email","label":"Correo institucional","tipo":"email","req":true,"max":160,"de_cuenta":"email"},
{"k":"competencia","label":"Nombre de la competencia internacional","tipo":"texto","req":true,"max":250,"ayuda":"Nombre oficial o provisional"},
{"k":"ciudad","label":"Ciudad de destino","tipo":"texto","req":true,"max":140},
{"k":"pais","label":"País de destino","tipo":"texto","req":true,"max":140,"mayusculas":true},
{"k":"fecha_salida","label":"Fecha estimada de salida","tipo":"fecha","req":true,"min":"2027-01-01","max_fecha":"2027-12-31"},
{"k":"fecha_regreso","label":"Fecha estimada de regreso","tipo":"fecha","req":true,"min":"2027-01-01","max_fecha":"2027-12-31","no_antes_de":"fecha_salida","no_antes_label":"Fecha estimada de salida"},
{"k":"duracion_dias","label":"Duración estimada del viaje (días)","tipo":"numero","req":true,"min":1,"max_num":366},
{"k":"alumnos","label":"Número aproximado de alumnos participantes","tipo":"numero","req":true,"min":1,"max_num":10000},
{"k":"profesores","label":"Número aproximado de profesores participantes","tipo":"numero","req":true,"min":0,"max_num":1000},
{"k":"edad_min","label":"Edad mínima estimada de participantes","tipo":"numero","req":true,"min":1,"max_num":100},
{"k":"edad_max","label":"Edad máxima estimada de participantes","tipo":"numero","req":true,"min":1,"max_num":100,"no_antes_de":"edad_min","no_antes_label":"Edad mínima estimada"},
{"k":"vehiculos_cantidad","label":"Cantidad de vehículos institucionales requeridos","tipo":"numero","req":true,"min":0,"max_num":100},
{"k":"vehiculos_tipo","label":"Tipo de vehículos institucionales requeridos","tipo":"textarea","req":true,"max":800,"ayuda":"Ej. 1 autobús de 40 plazas y 1 camioneta"},
{"k":"observaciones","label":"Observaciones o supuestos de la estimación (opcional)","tipo":"textarea","req":false,"max":1500}]')
ON DUPLICATE KEY UPDATE
  titulo = VALUES(titulo), agrupar_por = VALUES(agrupar_por), varios_por_correo = VALUES(varios_por_correo),
  descripcion = VALUES(descripcion), campos = VALUES(campos), requiere_rol = VALUES(requiere_rol);

-- Se conserva el estado. Este cambio sí fija el cierre solicitado y desactiva el requisito de cuenta.
UPDATE frm_formularios
SET cierra_en = '2026-11-06 13:00:00', requiere_rol = NULL
WHERE slug = 'programacion-viajes-internacionales-2027-sf1500-q7m4k9x2';

UPDATE frm_formularios
SET acceso = 'director,subdirector'
WHERE slug = 'programacion-viajes-internacionales-2027-sf1500-q7m4k9x2' AND (acceso IS NULL OR acceso = '');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/036_fecha_aprobacion_protocolo.sql
-- ------------------------------------------------------------------------------------------------------------
-- Historial de constancias: fecha de aprobación del protocolo (último dictamen favorable de la Comisión de Evaluación), tomada del
-- sistema de Titulación anterior (respaldo del 24-03-2021: tablas timaecep y timaedef). Permite filtrar y ordenar el historial por esa
-- fecha y elegir fechas de examen a partir de ella. Repetible: nunca pisa una fecha ya capturada.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_historico ADD COLUMN fecha_protocolo DATE NULL AFTER fecha_examen', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_historico' AND COLUMN_NAME = 'fecha_protocolo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

DROP TEMPORARY TABLE IF EXISTS tmp_fecha_protocolo;
CREATE TEMPORARY TABLE tmp_fecha_protocolo (
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  cuenta VARCHAR(12) NOT NULL,
  fecha_examen DATE NOT NULL,
  fecha_protocolo DATE NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): aquí se cargaban datos personales (números de cuenta y fechas de examen).
-- El repositorio conserva solo la estructura. La carga original está, fuera del control de versiones, en
-- database/datos_privados/migraciones/036_fecha_aprobacion_protocolo.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.

-- 1) misma licenciatura, cuenta y fecha de examen
UPDATE tit_historico h JOIN tmp_fecha_protocolo t ON t.carrera = h.carrera AND t.cuenta = h.cuenta AND t.fecha_examen = h.fecha_examen
   SET h.fecha_protocolo = t.fecha_protocolo WHERE h.fecha_protocolo IS NULL;
-- 2) si la fecha del libro difiere: misma licenciatura y cuenta, cuando son únicas en ambos lados
UPDATE tit_historico h
  JOIN (SELECT carrera, cuenta, MIN(fecha_protocolo) fecha_protocolo FROM tmp_fecha_protocolo GROUP BY carrera, cuenta HAVING COUNT(*) = 1) t ON t.carrera = h.carrera AND t.cuenta = h.cuenta
  JOIN (SELECT carrera, cuenta FROM tit_historico WHERE cuenta <> '' GROUP BY carrera, cuenta HAVING COUNT(*) = 1) u ON u.carrera = h.carrera AND u.cuenta = h.cuenta
   SET h.fecha_protocolo = t.fecha_protocolo WHERE h.fecha_protocolo IS NULL;
DROP TEMPORARY TABLE IF EXISTS tmp_fecha_protocolo;
-- 3) una aprobación posterior al examen es imposible: cruce dudoso, se descarta
UPDATE tit_historico SET fecha_protocolo = NULL WHERE fecha_protocolo > fecha_examen;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/037_historico_protocolos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Captura de protocolos revisados fuera del sistema (en papel): cada registro guarda al alumno, el título, la fecha de aprobación y los
-- revisores del protocolo; al generar sus constancias se crea un trámite histórico (concluido, sin cuenta de alumno) y se usa la misma
-- cola de firmas, búsqueda y QR. Repetible.
CREATE TABLE IF NOT EXISTS tit_historico_protocolos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  alumno VARCHAR(160) NOT NULL DEFAULT '',
  cuenta VARCHAR(12) NOT NULL DEFAULT '',
  titulo VARCHAR(500) NOT NULL DEFAULT '',
  director VARCHAR(160) NOT NULL DEFAULT '',
  fecha_inicio DATE NULL,
  fecha_aprobacion DATE NULL,
  revisor1 VARCHAR(160) NOT NULL DEFAULT '', revisor1_email VARCHAR(120) NOT NULL DEFAULT '',
  revisor2 VARCHAR(160) NOT NULL DEFAULT '', revisor2_email VARCHAR(120) NOT NULL DEFAULT '',
  revisor3 VARCHAR(160) NOT NULL DEFAULT '', revisor3_email VARCHAR(120) NOT NULL DEFAULT '',
  tramite_id BIGINT UNSIGNED NULL,
  generado_en DATETIME NULL,
  creado_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tit_histprot_carrera (carrera, fecha_aprobacion),
  KEY idx_tit_histprot_tramite (tramite_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/038_protocolos_historicos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Protocolos aprobados del sistema de Titulación anterior (respaldo del 24-03-2021) con todos sus revisores, para generar en lote
-- las constancias de «revisor del protocolo» desde Constancias → Captura de registros externos. Un registro por alumno (si el tema
-- fue de dos, ambos) con los revisores que dictaminaron en cualquier vuelta (hasta 3 en columnas; el resto en revisores_mas).
-- Solo carga los registros: no genera constancias. Repetible: no duplica (misma licenciatura, cuenta y fecha de aprobación).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_historico_protocolos ADD COLUMN revisores_mas TEXT NULL AFTER revisor3_email', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_historico_protocolos' AND COLUMN_NAME = 'revisores_mas');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): este archivo cargaba datos personales.
-- El repositorio solo conserva la estructura de las tablas. La carga original está, fuera del control de versiones,
-- en database/datos_privados/migraciones/038_protocolos_historicos.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.

-- ------------------------------------------------------------------------------------------------------------
-- migrations/039_expediente_previo.sql
-- ------------------------------------------------------------------------------------------------------------
-- Expediente de titulación en tres etapas: revisión del protocolo, examen previo y examen definitivo.
--  · tit_historico.fecha_previo / acta_previo: el examen previo del trabajo escrito (editable en el historial).
--  · tit_historico_protocolos.fecha_previo / acta_previo / historico_id: el protocolo se liga al registro de su examen (uno a uno).
-- Se cargan los exámenes previos del sistema anterior (respaldo del 24-03-2021) y se ligan los protocolos con su examen cuando coinciden
-- licenciatura, cuenta y fecha de examen; el resto se liga desde la pantalla «Registrar o completar». Repetible.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_historico ADD COLUMN fecha_previo DATE NULL AFTER fecha_protocolo, ADD COLUMN acta_previo INT UNSIGNED NULL AFTER fecha_previo', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_historico' AND COLUMN_NAME = 'fecha_previo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_historico_protocolos ADD COLUMN fecha_previo DATE NULL AFTER fecha_aprobacion, ADD COLUMN acta_previo INT UNSIGNED NULL AFTER fecha_previo, ADD COLUMN historico_id BIGINT UNSIGNED NULL AFTER acta_previo, ADD UNIQUE KEY uq_histprot_historico (historico_id)', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_historico_protocolos' AND COLUMN_NAME = 'fecha_previo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

DROP TEMPORARY TABLE IF EXISTS tmp_exp_ant;
CREATE TEMPORARY TABLE tmp_exp_ant (carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, cuenta VARCHAR(12) NOT NULL, fecha_aprobacion DATE NULL, fecha_examen DATE NULL, fecha_previo DATE NOT NULL, acta_previo INT UNSIGNED NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- DATOS RETIRADOS DEL REPOSITORIO (2026-11-10): aquí se cargaban datos personales (números de cuenta y fechas de examen).
-- El repositorio conserva solo la estructura. La carga original está, fuera del control de versiones, en
-- database/datos_privados/migraciones/039_expediente_previo.sql (ver docs/DATOS_SENSIBLES.md). Producción ya la tiene aplicada.

-- Examen previo en los exámenes del historial (misma licenciatura, cuenta y fecha de examen).
UPDATE tit_historico h JOIN tmp_exp_ant t ON t.carrera = h.carrera AND t.cuenta = h.cuenta AND t.fecha_examen = h.fecha_examen
   SET h.fecha_previo = t.fecha_previo, h.acta_previo = t.acta_previo WHERE h.fecha_previo IS NULL;
-- Examen previo en los protocolos (misma licenciatura, cuenta y fecha de aprobación).
UPDATE tit_historico_protocolos p JOIN tmp_exp_ant t ON t.carrera = p.carrera AND t.cuenta = p.cuenta AND t.fecha_aprobacion = p.fecha_aprobacion
   SET p.fecha_previo = t.fecha_previo, p.acta_previo = t.acta_previo WHERE p.fecha_previo IS NULL;
-- Liga protocolo y examen cuando son inequívocos: misma licenciatura y cuenta, y el examen del sistema anterior coincide en fecha.
UPDATE IGNORE tit_historico_protocolos p
  JOIN tmp_exp_ant t ON t.carrera = p.carrera AND t.cuenta = p.cuenta AND t.fecha_aprobacion = p.fecha_aprobacion AND t.fecha_examen IS NOT NULL
  JOIN tit_historico h ON h.carrera = t.carrera AND h.cuenta = t.cuenta AND h.fecha_examen = t.fecha_examen
   SET p.historico_id = h.id WHERE p.historico_id IS NULL;
DROP TEMPORARY TABLE IF EXISTS tmp_exp_ant;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/040_titulacion_recientes.sql
-- ------------------------------------------------------------------------------------------------------------
-- Registros del departamento de Titulación que se llevaban en Excel (2015-2026): solicitudes sin trabajo escrito, protocolos
-- recibidos, control de oficios, «artículo 5», actas de aplazamiento y las actas más recientes del libro. Repetible: cada
-- tabla tiene una huella única y se usa INSERT IGNORE; en tit_historico solo se agregan actas que no existen y se llenan vacíos.
CREATE TABLE IF NOT EXISTS tit_solicitudes_historicas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  huella CHAR(40) CHARACTER SET ascii NOT NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NULL,
  siglas VARCHAR(20) NOT NULL DEFAULT '',
  alumno VARCHAR(160) NOT NULL,
  cuenta VARCHAR(12) NOT NULL DEFAULT '',
  tipo VARCHAR(20) NOT NULL DEFAULT '',
  tipo_origen VARCHAR(40) NOT NULL DEFAULT '',
  fecha_solicitud DATE NULL,
  fecha_programada DATE NULL,
  vez VARCHAR(10) NOT NULL DEFAULT '',
  nivel VARCHAR(12) NOT NULL DEFAULT '',
  correo VARCHAR(120) NOT NULL DEFAULT '',
  telefono VARCHAR(20) NOT NULL DEFAULT '',
  lote VARCHAR(80) NOT NULL DEFAULT '',
  observaciones VARCHAR(200) NOT NULL DEFAULT '',
  fecha_revisar TINYINT(1) NOT NULL DEFAULT 0,
  origen VARCHAR(80) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_tit_solh_huella (huella), KEY idx_tit_solh_cuenta (cuenta), KEY idx_tit_solh_fecha (fecha_solicitud)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_protocolos_recibidos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  huella CHAR(40) CHARACTER SET ascii NOT NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NULL,
  alumno VARCHAR(160) NOT NULL,
  cuenta VARCHAR(12) NOT NULL DEFAULT '',
  modalidad VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL,
  modalidad_origen VARCHAR(60) NOT NULL DEFAULT '',
  fecha_entrega DATE NULL,
  correo VARCHAR(120) NOT NULL DEFAULT '',
  telefono VARCHAR(20) NOT NULL DEFAULT '',
  incorporada VARCHAR(30) NOT NULL DEFAULT '',
  fecha_revisar TINYINT(1) NOT NULL DEFAULT 0,
  origen VARCHAR(80) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_tit_protr_huella (huella), KEY idx_tit_protr_cuenta (cuenta), KEY idx_tit_protr_fecha (fecha_entrega)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_oficios_control (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  serie CHAR(4) CHARACTER SET ascii NOT NULL,
  numero INT UNSIGNED NOT NULL,
  fecha DATE NULL,
  dirigido VARCHAR(200) NOT NULL DEFAULT '',
  asunto VARCHAR(200) NOT NULL DEFAULT '',
  tipo VARCHAR(30) NOT NULL DEFAULT 'otro',
  persona VARCHAR(160) NOT NULL DEFAULT '',
  tomado_por VARCHAR(40) NOT NULL DEFAULT '',
  fecha_revisar TINYINT(1) NOT NULL DEFAULT 0,
  origen VARCHAR(80) NOT NULL DEFAULT '',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_tit_ofc_num (serie, numero), KEY idx_tit_ofc_fecha (fecha), KEY idx_tit_ofc_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_articulo5 (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  huella CHAR(40) CHARACTER SET ascii NOT NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NULL,
  alumno VARCHAR(160) NOT NULL,
  cuenta VARCHAR(12) NOT NULL DEFAULT '',
  plan VARCHAR(20) NOT NULL DEFAULT '',
  fecha_evaluacion DATE NULL,
  fecha_articulo5 DATE NULL,
  oficio VARCHAR(40) NOT NULL DEFAULT '',
  fecha_revisar TINYINT(1) NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_tit_art5_huella (huella), KEY idx_tit_art5_cuenta (cuenta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tit_actas_aplazamiento (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  consecutivo INT UNSIGNED NOT NULL,
  carrera VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NULL,
  alumno VARCHAR(160) NOT NULL,
  cuenta VARCHAR(12) NOT NULL DEFAULT '',
  fecha DATE NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_tit_aplaz_cons (consecutivo), KEY idx_tit_aplaz_cuenta (cuenta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/041_acceso_egresados.sql
-- ------------------------------------------------------------------------------------------------------------
-- Acceso de egresados sin correo institucional (docs/ACCESO_EGRESADOS.md).
-- Repetible: solo crea o cambia lo que falta y no borra datos.

-- Marca de la cuenta de egresado: rol «alumno» con alcance limitado al módulo de Titulación, correo personal validado
-- por el personal y vigencia de 24 meses sin actividad.
SET @s = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE usuarios ADD COLUMN egresado_externo TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN egresado_vence DATE NULL DEFAULT NULL, ADD COLUMN egresado_cuenta VARCHAR(12) NULL DEFAULT NULL, ADD COLUMN egresado_carrera VARCHAR(20) NULL DEFAULT NULL, ADD COLUMN egresado_validado_por INT UNSIGNED NULL DEFAULT NULL, ADD COLUMN egresado_validado_en DATETIME NULL DEFAULT NULL',
  'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'egresado_externo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Solicitudes de acceso: no son cuentas; nada se activa sin la aprobación del personal de Titulación.
CREATE TABLE IF NOT EXISTS egresado_solicitudes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash CHAR(64) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  genero ENUM('masculino','femenino','no_binario') NOT NULL,
  carrera VARCHAR(20) NOT NULL,
  cuenta VARCHAR(12) NOT NULL,
  email VARCHAR(120) NOT NULL,
  telefono VARCHAR(20) DEFAULT NULL,
  estado ENUM('sin_verificar','requiere_docs','pendiente','aprobada','activa','rechazada') NOT NULL DEFAULT 'sin_verificar',
  prevalidacion ENUM('coincide','media','ninguna') DEFAULT NULL,
  prevalidacion_detalle VARCHAR(500) DEFAULT NULL,
  codigo_hash VARCHAR(255) DEFAULT NULL,
  codigo_expira DATETIME DEFAULT NULL,
  codigo_intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  codigo_enviado DATETIME DEFAULT NULL,
  verificado_en DATETIME DEFAULT NULL,
  motivo VARCHAR(500) DEFAULT NULL,
  resuelto_por INT UNSIGNED DEFAULT NULL,
  resuelto_en DATETIME DEFAULT NULL,
  usuario_id INT UNSIGNED DEFAULT NULL,
  clave_expira DATETIME DEFAULT NULL,
  ip_hash CHAR(64) DEFAULT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_egresado_token (token_hash),
  KEY idx_egresado_estado (estado, creado_en),
  KEY idx_egresado_cuenta (cuenta),
  KEY idx_egresado_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Documentos de identidad: viven en storage/ privado y se borran al resolver; queda el sello (huella y fechas).
CREATE TABLE IF NOT EXISTS egresado_documentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_id INT UNSIGNED NOT NULL,
  tipo ENUM('identificacion','comprobante') NOT NULL,
  ruta VARCHAR(255) DEFAULT NULL,
  nombre_original VARCHAR(160) NOT NULL,
  mime VARCHAR(60) NOT NULL,
  tamano INT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  subido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  borrado_en DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_egresado_doc_sol (solicitud_id),
  CONSTRAINT fk_egresado_doc_sol FOREIGN KEY (solicitud_id) REFERENCES egresado_solicitudes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/042_cifrado_totp.sql
-- ------------------------------------------------------------------------------------------------------------
-- Cifrado de secretos TOTP en reposo (docs/CIFRADO_DE_DATOS.md).
-- El valor cifrado («enc:v1:…») mide unos 90 caracteres; la columna original admitía 32. Repetible: solo ensancha si
-- falta y no toca los datos. El cifrado de los secretos existentes se hace con tools/cifrar_totp.php, no desde SQL,
-- porque la llave nunca debe estar en la base de datos.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE usuarios MODIFY COLUMN totp_secret VARCHAR(255) NULL DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'totp_secret'
  AND (DATA_TYPE <> 'varchar' OR CHARACTER_MAXIMUM_LENGTH < 255));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/043_acceso_concesiones.sql
-- ------------------------------------------------------------------------------------------------------------
-- Concesiones de acceso por persona (docs/CONCESIONES_DE_ACCESO.md).
-- Cada módulo se abre por rol; los casos especiales (alguien que, por su función, debe usar algo que su rol no incluye)
-- se asignan a una persona concreta, con vigencia obligatoria: la concesión caduca sola al terminar la función.
-- Repetible: solo crea la tabla si falta. No toca usuarios ni usuario_roles.
CREATE TABLE IF NOT EXISTS acceso_concesiones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL COMMENT 'Persona que recibe el acceso',
  funcion VARCHAR(80) NOT NULL COMMENT 'Clave de la función o tipo de recurso, p. ej. documentos, titulacion.panel',
  recurso_id BIGINT UNSIGNED NULL COMMENT 'NULL = toda la función; con valor = ese recurso',
  departamento_id SMALLINT UNSIGNED NULL COMMENT 'Dependencia dueña del recurso; define quién puede conceder',
  permiso VARCHAR(30) NOT NULL DEFAULT 'usar',
  motivo VARCHAR(255) NOT NULL DEFAULT '',
  otorgado_por INT UNSIGNED NOT NULL,
  vigente_desde DATE NOT NULL,
  vigente_hasta DATE NOT NULL COMMENT 'Obligatoria: el acceso termina con la función',
  revocado_en DATETIME NULL,
  revocado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_concesion_busqueda (usuario_id, funcion, recurso_id, vigente_hasta),
  KEY idx_concesion_depto (departamento_id, vigente_hasta),
  CONSTRAINT fk_concesion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_concesion_otorgante FOREIGN KEY (otorgado_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/044_ingesta_documental.sql
-- ------------------------------------------------------------------------------------------------------------
-- Ingesta documental (docs/INGESTA_DOCUMENTAL.md): PDFs sueltos, carpetas de PDFs y enlaces a archivos de Teams/SharePoint,
-- indizados para consultar sus metadatos y abrir su enlace. Repetible: solo crea lo que falta. No toca el archivo documental.
CREATE TABLE IF NOT EXISTS ing_carpetas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(200) NOT NULL,
  descripcion TEXT NOT NULL,
  origen ENUM('pdf','teams') NOT NULL,
  enlace VARCHAR(1000) NULL COMMENT 'Enlace de la carpeta en Teams/SharePoint (origen teams)',
  alcance ENUM('propio','departamento','personal','comunidad') NOT NULL DEFAULT 'departamento',
  departamento_id SMALLINT UNSIGNED NULL,
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL,
  actualizado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_ing_carpeta_alcance (alcance, departamento_id),
  KEY idx_ing_carpeta_autor (creado_por)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ing_documentos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  carpeta_id INT UNSIGNED NULL COMMENT 'NULL = documento ingresado de forma particular',
  origen ENUM('pdf','teams') NOT NULL,
  titulo VARCHAR(250) NOT NULL,
  tipo_documento VARCHAR(100) NOT NULL DEFAULT '',
  autor VARCHAR(200) NOT NULL DEFAULT '',
  fecha_documento DATE NULL,
  palabras_clave TEXT NOT NULL,
  resumen TEXT NOT NULL,
  ruta_relativa VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Ubicación dentro de la carpeta de origen',
  enlace VARCHAR(1000) NULL COMMENT 'URL del archivo en Teams/SharePoint (origen teams)',
  clave VARCHAR(40) NULL COMMENT 'Archivo en el almacenamiento privado (origen pdf)',
  nombre_original VARCHAR(250) NOT NULL DEFAULT '',
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  paginas SMALLINT UNSIGNED NULL,
  sha256 CHAR(64) NULL,
  texto MEDIUMTEXT NULL COMMENT 'Texto extraído del PDF para la búsqueda; nunca se muestra completo',
  -- Copia del alcance de la carpeta (o propio del documento particular): un solo predicado de acceso para toda consulta.
  alcance ENUM('propio','departamento','personal','comunidad') NOT NULL DEFAULT 'departamento',
  departamento_id SMALLINT UNSIGNED NULL,
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL,
  actualizado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ing_clave (clave),
  KEY idx_ing_doc_carpeta (carpeta_id, ruta_relativa(100)),
  KEY idx_ing_doc_alcance (alcance, departamento_id),
  KEY idx_ing_doc_autor (creado_por, creado_en),
  KEY idx_ing_doc_sha (sha256),
  FULLTEXT KEY ft_ing_documentos (titulo, tipo_documento, autor, palabras_clave, resumen, nombre_original, ruta_relativa, texto),
  CONSTRAINT fk_ing_doc_carpeta FOREIGN KEY (carpeta_id) REFERENCES ing_carpetas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/045_titulacion_expediente_final.sql
-- ------------------------------------------------------------------------------------------------------------
-- Verificación final del expediente de titulación y envío a Servicios Escolares (Administración Central).
-- Es repetible: puede ejecutarse completa las veces que haga falta.

-- Un registro por trámite: lista de verificación (formato de integración de expediente) y su estado.
CREATE TABLE IF NOT EXISTS tit_expediente_final (
  tramite_id BIGINT UNSIGNED NOT NULL,
  estado ENUM('en_integracion','verificado','enviado') NOT NULL DEFAULT 'en_integracion',
  marcas MEDIUMTEXT NOT NULL,
  observaciones VARCHAR(1000) NULL,
  verificado_por INT UNSIGNED NULL,
  verificado_en DATETIME NULL,
  enviado_por INT UNSIGNED NULL,
  enviado_en DATETIME NULL,
  lote_id BIGINT UNSIGNED NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (tramite_id),
  KEY idx_tit_expfinal_estado (estado),
  CONSTRAINT fk_tit_expfinal_tramite FOREIGN KEY (tramite_id) REFERENCES tit_tramites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada exportación del expediente (individual o en lote) que se envía a Servicios Escolares.
CREATE TABLE IF NOT EXISTS tit_expediente_lotes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  folios VARCHAR(1000) NOT NULL DEFAULT '',
  huella CHAR(64) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/046_profesor_datos_editables.sql
-- ------------------------------------------------------------------------------------------------------------
-- Datos del profesor que él mismo puede completar o corregir en «Mi perfil»: categoría de contratación.
-- (grado, género y número de empleado ya existen.) Es repetible: puede ejecutarse completa las veces que haga falta.

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE profesores ADD COLUMN categoria ENUM('ptc','medio_tiempo','asignatura','tecnico_academico') NULL DEFAULT NULL AFTER grado", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'profesores' AND COLUMN_NAME = 'categoria');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/047_registro_profesor_posgrado.sql
-- ------------------------------------------------------------------------------------------------------------
-- Registro: la persona declara que es profesor del directorio y, si además estudia un posgrado de la Facultad, cuál.
-- Catálogo de siglas: profesor_unidades.clave se relaciona con programas.id (licenciaturas y posgrados); en las bases de datos y en
-- los reportes se usan las siglas, no los nombres completos. Es repetible: puede ejecutarse completa las veces que haga falta.

-- Maestría en Ingeniería de la Cadena de Suministro (MICS), que faltaba en el catálogo de programas.
INSERT INTO programas (siglas, nombre, nivel, depto_id)
SELECT 'MICS', 'Maestría en Ingeniería de la Cadena de Suministro', 'posgrado', (SELECT depto_id FROM programas WHERE siglas = 'MCI' LIMIT 1)
WHERE NOT EXISTS (SELECT 1 FROM programas WHERE siglas = 'MICS') AND EXISTS (SELECT 1 FROM programas WHERE siglas = 'MCI');

-- Ingeniería Civil ya es programa del catálogo: se relaciona su unidad.
UPDATE profesor_unidades u JOIN programas p ON p.siglas = u.clave SET u.programa_id = p.id WHERE u.programa_id IS NULL AND u.clave = 'ICI';

-- Un posgrado concreto por unidad (las adscripciones históricas siguen en MAESTRIA y DOCTORADO, que no distinguen el programa).
INSERT IGNORE INTO profesor_unidades (clave, nombre, nivel, programa_id)
SELECT p.siglas, p.nombre, 'posgrado', p.id FROM programas p WHERE p.nivel = 'posgrado';

-- Declaración hecha al registrarse. No enlaza la cuenta (eso solo ocurre con un correo verificado o por Recursos Humanos): deja
-- constancia de que la persona dice ser ese profesor y, si estudia un posgrado, en cuál. La asociación como estudiante vive en
-- usuarios.programa_id y la de profesor en profesores.usuario_id + programa_profesores, así que se conservan ambas.
CREATE TABLE IF NOT EXISTS profesor_declaraciones (
  usuario_id int unsigned NOT NULL,
  profesor_id int unsigned NOT NULL,
  posgrado_programa_id smallint unsigned DEFAULT NULL,
  estado enum('pendiente','enlazada','descartada') NOT NULL DEFAULT 'pendiente',
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (usuario_id),
  KEY idx_declaracion_profesor (profesor_id),
  CONSTRAINT fk_declaracion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_declaracion_profesor FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE CASCADE,
  CONSTRAINT fk_declaracion_posgrado FOREIGN KEY (posgrado_programa_id) REFERENCES programas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/048_posgrado_evaluacion_grado.sql
-- ------------------------------------------------------------------------------------------------------------
-- Módulo Posgrado: trámite de evaluación de grado (maestría, doctorado y especialidad) de la Coordinación de Estudios
-- Avanzados de la Facultad de Ingeniería. Solo estructura: ningún dato de personas.
-- Es repetible: puede ejecutarse completa las veces que haga falta.
-- Los datos personales del trámite (columna «datos» de pos_tramites y de pos_hitos) se guardan cifrados con
-- App\Core\Cifrado cuando hay llave configurada (docs/CIFRADO_DE_DATOS.md); por eso son MEDIUMTEXT y no JSON.

-- Un trámite por egresado y evaluación de grado.
CREATE TABLE IF NOT EXISTS pos_tramites (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  folio VARCHAR(20) NULL,
  alumno_id INT UNSIGNED NOT NULL,
  nivel ENUM('maestria','doctorado','especialidad') NOT NULL DEFAULT 'maestria',
  modalidad VARCHAR(30) NOT NULL DEFAULT '',
  titulo VARCHAR(500) NULL,
  momento TINYINT UNSIGNED NOT NULL DEFAULT 1,
  estado ENUM('abierto','concluido','cancelado') NOT NULL DEFAULT 'abierto',
  resultado VARCHAR(30) NULL,
  datos MEDIUMTEXT NOT NULL,
  responsable_id INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_tramites_folio (folio),
  KEY idx_pos_tramites_alumno (alumno_id, estado),
  KEY idx_pos_tramites_bandeja (estado, momento, actualizado_en),
  CONSTRAINT fk_pos_tramites_alumno FOREIGN KEY (alumno_id) REFERENCES usuarios(id),
  CONSTRAINT fk_pos_tramites_responsable FOREIGN KEY (responsable_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Documentos del expediente, versionados: una versión nueva deja la anterior como «reemplazado».
-- tipo pdf: lo sube el egresado y el personal lo valida o lo devuelve; tipo fisico: el personal lo marca como recibido.
CREATE TABLE IF NOT EXISTS pos_documentos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  clave VARCHAR(60) NOT NULL,
  tipo ENUM('pdf','fisico') NOT NULL DEFAULT 'pdf',
  estado ENUM('subido','validado','devuelto','recibido','reemplazado') NOT NULL DEFAULT 'subido',
  ruta VARCHAR(255) NULL,
  nombre_original VARCHAR(255) NULL,
  huella CHAR(64) NULL,
  comentario VARCHAR(1000) NULL,
  subido_por INT UNSIGNED NOT NULL,
  revisado_por INT UNSIGNED NULL,
  revisado_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pos_documentos_tramite (tramite_id, clave, estado),
  KEY idx_pos_documentos_estado (estado),
  CONSTRAINT fk_pos_documentos_tramite FOREIGN KEY (tramite_id) REFERENCES pos_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_documentos_subido FOREIGN KEY (subido_por) REFERENCES usuarios(id),
  CONSTRAINT fk_pos_documentos_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hitos que registra el personal (cotejo, alta de externos, programación, resultado, expediente integrado).
CREATE TABLE IF NOT EXISTS pos_hitos (
  tramite_id BIGINT UNSIGNED NOT NULL,
  clave VARCHAR(40) NOT NULL,
  datos MEDIUMTEXT NOT NULL,
  completado_por INT UNSIGNED NOT NULL,
  completado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tramite_id, clave),
  CONSTRAINT fk_pos_hitos_tramite FOREIGN KEY (tramite_id) REFERENCES pos_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_hitos_usuario FOREIGN KEY (completado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora del trámite; visible_alumno indica si el egresado la ve.
CREATE TABLE IF NOT EXISTS pos_eventos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(30) NOT NULL,
  detalle VARCHAR(500) NOT NULL,
  visible_alumno TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pos_eventos_tramite (tramite_id, id),
  CONSTRAINT fk_pos_eventos_tramite FOREIGN KEY (tramite_id) REFERENCES pos_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_eventos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Oficios y constancias que emite la plataforma (guardados en storage/posgrado/<id>/), con su huella SHA-256.
CREATE TABLE IF NOT EXISTS pos_generados (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  clave VARCHAR(60) NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  huella CHAR(64) NOT NULL,
  generado_por INT UNSIGNED NOT NULL,
  generado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pos_generados_tramite (tramite_id, clave, id),
  CONSTRAINT fk_pos_generados_tramite FOREIGN KEY (tramite_id) REFERENCES pos_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_generados_usuario FOREIGN KEY (generado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/049_posgrado_firmas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Módulo Posgrado: firmas en línea de los documentos del trámite de evaluación de grado (como en la titulación de
-- licenciatura). Cada firmante (director de tesis, integrantes del sínodo, Coordinación de Estudios Avanzados y el
-- propio egresado) firma sobre el PDF que la plataforma generó una sola vez y guardó en pos_generados; cada firma
-- estampa un sello visible en la caja de ese firmante y deja registro de correo, fecha y hora, IP, agente de usuario y
-- huella SHA-256 del documento firmado. Director y sinodales firman desde un enlace personal, sin cuenta: de ese
-- enlace solo se guarda la huella SHA-256 del token.
-- Además, la vigencia de la firma electrónica institucional de la UAEMéx (la del SICDE, consultable en
-- https://fise.uaemex.mx/) que cada persona declara en «Mi perfil» o al firmar el visto bueno del sínodo.
-- Solo estructura: ningún dato de personas. Es repetible: puede ejecutarse completa las veces que haga falta.

CREATE TABLE IF NOT EXISTS pos_firmas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tramite_id BIGINT UNSIGNED NOT NULL,
  -- Clave del documento firmable: voto, datos_interesado, solicitud, visto_bueno, cotejo, no_adeudo, invitaciones,
  -- acuse, notificacion, constancias_revisores, constancias_direccion, integracion.
  documento VARCHAR(40) NOT NULL,
  -- PDF que se firma (pos_generados); cada firma reemplaza su ruta y su huella por las del archivo ya sellado.
  generado_id BIGINT UNSIGNED NOT NULL,
  rol ENUM('director','sinodal','coordinacion','egresado') NOT NULL,
  -- Posición del integrante del sínodo (0 a 4 propietarios, 5 y 6 suplentes); NULL en los demás roles.
  orden TINYINT UNSIGNED NULL,
  nombre VARCHAR(160) NOT NULL,
  -- Correo al que se envió el enlace; NULL para la Coordinación y el egresado, que firman con su sesión.
  email VARCHAR(190) NULL,
  token_hash CHAR(64) NULL,
  vence DATETIME NULL,
  -- Dónde va el sello: {"sellos":[{"p":0,"x":108.0,"y":200.5}], "marcas":[…], "paginas":{…}} (mm; p = página desde 0).
  caja JSON NOT NULL,
  -- Visto bueno del sínodo: {"concluida":"si","entregada":"si","periodo":"no","vigencia":"2027-06-30"}.
  respuestas JSON NULL,
  estado ENUM('pendiente','firmada','cancelada') NOT NULL DEFAULT 'pendiente',
  enviada_en DATETIME NULL,
  firmada_en DATETIME NULL,
  -- Cuenta con la que se firmó: la sesión con ese mismo correo, la Coordinación o el egresado; NULL si fue por enlace.
  firmante_id INT UNSIGNED NULL,
  ip VARCHAR(45) NULL,
  agente VARCHAR(255) NULL,
  hash_firmado CHAR(64) NULL,
  cancelada_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_firmas_token (token_hash),
  KEY idx_pos_firmas_tramite (tramite_id, documento, estado),
  KEY idx_pos_firmas_correo (email, estado),
  KEY idx_pos_firmas_rol (rol, estado),
  KEY idx_pos_firmas_generado (generado_id),
  CONSTRAINT fk_pos_firmas_tramite FOREIGN KEY (tramite_id) REFERENCES pos_tramites(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_firmas_generado FOREIGN KEY (generado_id) REFERENCES pos_generados(id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_firmas_firmante FOREIGN KEY (firmante_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- pos_generados.vigente: 0 cuando el documento se regeneró (cambiaron los datos), se devolvió o se reprogramó.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_generados ADD COLUMN vigente TINYINT(1) NOT NULL DEFAULT 1 AFTER huella', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_generados' AND COLUMN_NAME = 'vigente');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- pos_generados.huella_datos: SHA-256 de los datos del trámite que alimentan el documento; si cambian antes de que
-- firmen todos, el documento se regenera; si ya firmaron todos, esos datos quedan bloqueados para el egresado.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_generados ADD COLUMN huella_datos CHAR(64) NULL AFTER vigente', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_generados' AND COLUMN_NAME = 'huella_datos');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_generados ADD KEY idx_pos_generados_vigente (tramite_id, vigente, clave)', 'DO 0')
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_generados' AND INDEX_NAME = 'idx_pos_generados_vigente');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- usuarios.fise_vigencia: fecha hasta la que es válida la firma electrónica UAEMéx de la persona (la del SICDE, con la
-- que los sinodales firman el acta). La declara la persona en «Mi perfil» o al firmar un visto bueno de posgrado.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN fise_vigencia DATE NULL', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'fise_vigencia');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- usuarios.fise_avisada: vigencia para la que ya se dejó el aviso «tu firma vence en un mes»; evita duplicarlo.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN fise_avisada DATE NULL AFTER fise_vigencia', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'fise_avisada');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/050_abandono_modalidades.sql
-- ------------------------------------------------------------------------------------------------------------
-- Titulación de licenciatura y evaluación de grado de posgrado: el pasante (o el egresado) puede dejar un trámite que
-- inició por error. Si nadie más intervino en él se borra; si hubo intervención de otras personas pasa al estado nuevo
-- «abandonado» (en pausa): no se borra nada y puede retomarse exactamente donde se quedó.
-- 'abandonado' es distinto de 'cancelado' (que conservan los trámites cancelados con la versión anterior).
-- Solo estructura: ningún dato de personas. Es repetible: puede ejecutarse completa las veces que haga falta.

-- tit_tramites.estado: se añade 'abandonado'.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE tit_tramites MODIFY COLUMN estado ENUM(''abierto'',''concluido'',''cancelado'',''abandonado'') NOT NULL DEFAULT ''abierto''', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_tramites' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE NOT LIKE '%abandonado%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- tit_tramites.abandonado_en: cuándo lo dejó el pasante la última vez (NULL si está activo o nunca se dejó).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_tramites ADD COLUMN abandonado_en DATETIME NULL AFTER estado', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_tramites' AND COLUMN_NAME = 'abandonado_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- tit_tramites.abandonos: cuántas veces se ha dejado en pausa (para el personal; no se muestra como conteo al pasante).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_tramites ADD COLUMN abandonos INT UNSIGNED NOT NULL DEFAULT 0 AFTER abandonado_en', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_tramites' AND COLUMN_NAME = 'abandonos');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- pos_tramites.estado: se añade 'abandonado'.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE pos_tramites MODIFY COLUMN estado ENUM(''abierto'',''concluido'',''cancelado'',''abandonado'') NOT NULL DEFAULT ''abierto''', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_tramites' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE NOT LIKE '%abandonado%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_tramites ADD COLUMN abandonado_en DATETIME NULL AFTER estado', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_tramites' AND COLUMN_NAME = 'abandonado_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_tramites ADD COLUMN abandonos INT UNSIGNED NOT NULL DEFAULT 0 AFTER abandonado_en', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_tramites' AND COLUMN_NAME = 'abandonos');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/051_constancias.sql
-- ------------------------------------------------------------------------------------------------------------
-- Módulo Constancias: constancias que se solicitan desde la plataforma y firma un titular o coordinador del directorio.
-- Una persona del personal (titular, coordinador, operativo o administración) captura a quién va dirigida, el cuerpo
-- (texto o un archivo de Word con tablas) y quién firma; la constancia se genera en hoja membretada con folio
-- consecutivo anual del departamento del firmante y QR de verificación, el firmante la firma con su sesión (sello
-- «CONFORMIDAD · registro interno» mientras los Consejos no aprueben la firma electrónica) y queda archivada en ese
-- departamento. El índice «Constancias emitidas» reúne además, sin copiarlas, las de Titulación y Posgrado.
-- Tablas con prefijo cst_ (con_ ya es de Concursos). Datos personales cifrados en la aplicación con App\Core\Cifrado (cuerpo, destinatario, persona, observaciones).
-- Solo estructura: ningún dato de personas. Es repetible: puede ejecutarse completa las veces que haga falta.

-- Consecutivo anual de folios por departamento firmante (se bloquea con SELECT … FOR UPDATE al apartar un número).
CREATE TABLE IF NOT EXISTS cst_folios (
  departamento_id SMALLINT UNSIGNED NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  ultimo INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (departamento_id, anio),
  CONSTRAINT fk_cst_folios_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada constancia solicitada. Estados: borrador (vista previa) → en_firma → firmada; en_firma → devuelta (con
-- observación; el solicitante corrige y la reenvía) → en_firma; borrador o devuelta → cancelada.
CREATE TABLE IF NOT EXISTS cst_solicitudes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  estado ENUM('borrador','en_firma','devuelta','firmada','cancelada') NOT NULL DEFAULT 'borrador',
  solicitante_id INT UNSIGNED NOT NULL,
  -- Firmante elegido del directorio de titulares y coordinadores; nombre y cargo en claro para listar.
  firmante_id INT UNSIGNED NOT NULL,
  firmante_nombre VARCHAR(160) NOT NULL,
  firmante_cargo VARCHAR(255) NOT NULL,
  -- Departamento que emite y archiva la constancia (el del nombramiento del firmante).
  departamento_id SMALLINT UNSIGNED NOT NULL,
  asunto VARCHAR(160) NOT NULL DEFAULT 'CONSTANCIA',
  -- Cifrados (Cifrado::cifrar, contexto «cst_solicitudes.<columna>#<id>»).
  dirigido_a TEXT NULL,
  cuerpo MEDIUMTEXT NULL,
  persona_nombre TEXT NULL,
  persona_email TEXT NULL,
  -- Índice ciego del correo de la persona (para «las que recibí» y la vinculación de cuentas sin descifrar la tabla).
  persona_huella CHAR(66) NULL,
  -- Persona a quien se extiende, si tiene cuenta o ficha de profesor (Identidad::resolver / vincularDatos).
  persona_usuario_id INT UNSIGNED NULL,
  persona_profesor_id INT UNSIGNED NULL,
  origen ENUM('texto','docx') NOT NULL DEFAULT 'texto',
  -- Folio <SIGLAS>/CONST/<n>/<AAAA>: se aparta al enviar a firma por primera vez.
  folio VARCHAR(60) NULL,
  folio_anio SMALLINT UNSIGNED NULL,
  folio_numero INT UNSIGNED NULL,
  -- Departamento al que pertenece el folio (si al corregir se elige un firmante de otro departamento, se aparta otro).
  folio_departamento_id SMALLINT UNSIGNED NULL,
  -- Código aleatorio del QR (constancias/verificar/{codigo}).
  codigo CHAR(20) NOT NULL,
  -- PDF sin firma (vista previa / en firma) y PDF firmado, relativos a storage/.
  ruta VARCHAR(255) NULL,
  huella CHAR(64) NULL,
  caja JSON NULL,
  ruta_firmado VARCHAR(255) NULL,
  huella_firmado CHAR(64) NULL,
  observacion TEXT NULL,
  enviada_en DATETIME NULL,
  devuelta_en DATETIME NULL,
  firmada_en DATETIME NULL,
  firmada_ip VARCHAR(45) NULL,
  firmada_agente VARCHAR(255) NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cst_solicitudes_codigo (codigo),
  UNIQUE KEY uq_cst_solicitudes_folio (folio),
  KEY idx_cst_solicitudes_solicitante (solicitante_id, estado),
  KEY idx_cst_solicitudes_firmante (firmante_id, estado),
  KEY idx_cst_solicitudes_departamento (departamento_id, estado, firmada_en),
  KEY idx_cst_solicitudes_persona (persona_usuario_id),
  KEY idx_cst_solicitudes_huella (persona_huella),
  CONSTRAINT fk_cst_solicitudes_solicitante FOREIGN KEY (solicitante_id) REFERENCES usuarios(id),
  CONSTRAINT fk_cst_solicitudes_firmante FOREIGN KEY (firmante_id) REFERENCES usuarios(id),
  CONSTRAINT fk_cst_solicitudes_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos(id),
  CONSTRAINT fk_cst_solicitudes_persona FOREIGN KEY (persona_usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial de cada constancia (solicitud, envío, devolución con observación, reenvío, firma, cancelación).
CREATE TABLE IF NOT EXISTS cst_historial (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  accion ENUM('creada','editada','enviada','devuelta','reenviada','firmada','cancelada') NOT NULL,
  -- Observación de la devolución, cifrada (contexto «cst_historial.nota#<solicitud_id>»).
  nota TEXT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cst_historial_solicitud (solicitud_id, id),
  CONSTRAINT fk_cst_historial_solicitud FOREIGN KEY (solicitud_id) REFERENCES cst_solicitudes(id) ON DELETE CASCADE,
  CONSTRAINT fk_cst_historial_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/052_constancias_plantillas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Módulo Constancias: plantillas para «Solicitar una constancia».
-- Quien puede editar los textos de constancias (Titulación → Constancias → Textos: administración, Subdirector Académico y
-- Jefatura de Evaluación Profesional y Grado) crea plantillas con nombre, asunto, destinatario y cuerpo con marcadores
-- {clave}. Al solicitar una constancia, el personal elige una plantilla, llena los campos que piden sus marcadores y el
-- cuerpo, el asunto y el destinatario se arman con ellos; después sigue el flujo de siempre (vista previa, folio, firma).
-- Los marcadores {fecha_letras}, {firmante}, {cargo_firmante} y {suscribe} no se piden: los llena el sistema al generar el PDF.
-- Solo estructura y dos plantillas genéricas de ejemplo (sin datos de personas). Es repetible: puede ejecutarse completa
-- las veces que haga falta.

CREATE TABLE IF NOT EXISTS cst_plantillas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  descripcion VARCHAR(255) NOT NULL DEFAULT '',
  asunto VARCHAR(160) NOT NULL DEFAULT 'CONSTANCIA',
  dirigido_a VARCHAR(600) NOT NULL DEFAULT 'A QUIEN CORRESPONDA',
  -- Cuerpo con el formato de la solicitud (párrafos, **negritas**, tablas con |) y marcadores {clave}.
  cuerpo TEXT NOT NULL,
  -- Definición de cada marcador que se pide: [{clave, etiqueta, tipo (texto|fecha|numero|texto_largo|tabla), obligatorio, ayuda, columnas[]}].
  campos JSON NULL,
  activa TINYINT(1) NOT NULL DEFAULT 1,
  creada_por INT UNSIGNED NULL,
  actualizada_por INT UNSIGNED NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cst_plantillas_nombre (nombre),
  KEY idx_cst_plantillas_activa (activa, nombre),
  CONSTRAINT fk_cst_plantillas_creada FOREIGN KEY (creada_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT fk_cst_plantillas_actualizada FOREIGN KEY (actualizada_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora de cambios de cada plantilla, con la versión que quedó guardada (sin datos de personas).
CREATE TABLE IF NOT EXISTS cst_plantillas_historial (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  plantilla_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  accion ENUM('creada','editada','duplicada','desactivada','activada') NOT NULL,
  version JSON NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cst_plantillas_historial (plantilla_id, id),
  CONSTRAINT fk_cst_plantillas_historial_plantilla FOREIGN KEY (plantilla_id) REFERENCES cst_plantillas(id) ON DELETE CASCADE,
  CONSTRAINT fk_cst_plantillas_historial_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- cst_solicitudes.plantilla_id: plantilla con la que se armó la constancia (NULL = en blanco o Word).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cst_solicitudes ADD COLUMN plantilla_id INT UNSIGNED NULL AFTER origen', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cst_solicitudes' AND COLUMN_NAME = 'plantilla_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cst_solicitudes ADD KEY idx_cst_solicitudes_plantilla (plantilla_id)', 'DO 0')
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cst_solicitudes' AND INDEX_NAME = 'idx_cst_solicitudes_plantilla');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cst_solicitudes ADD CONSTRAINT fk_cst_solicitudes_plantilla FOREIGN KEY (plantilla_id) REFERENCES cst_plantillas(id) ON DELETE SET NULL', 'DO 0')
            FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cst_solicitudes' AND CONSTRAINT_NAME = 'fk_cst_solicitudes_plantilla');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Plantillas de ejemplo (genéricas; solo se agregan si no existe una con el mismo nombre).
INSERT INTO cst_plantillas (nombre, descripcion, asunto, dirigido_a, cuerpo, campos)
SELECT 'Impartición de curso', 'Para quien impartió uno o varios cursos, con la tabla de cursos, periodos y horas.', 'CONSTANCIA', 'A QUIEN CORRESPONDA',
       '{suscribe}, {firmante}, {cargo_firmante} de la Facultad de Ingeniería de la Universidad Autónoma del Estado de México, hace constar que **{nombre_persona}** impartió los cursos que a continuación se relacionan, dirigidos a {dirigido_a_quienes}:\n\n{cursos}\n\nPara los fines que a la persona interesada convengan, se extiende la presente CONSTANCIA en la Ciudad de Toluca de Lerdo, Estado de México, {fecha_letras}.',
       '[{"clave":"nombre_persona","etiqueta":"Nombre de quien impartió los cursos","tipo":"texto","obligatorio":true,"ayuda":"Con grado, como debe aparecer en la constancia.","columnas":[]},{"clave":"dirigido_a_quienes","etiqueta":"A quiénes se dirigieron","tipo":"texto","obligatorio":true,"ayuda":"Por ejemplo: profesores de la Facultad.","columnas":[]},{"clave":"cursos","etiqueta":"Cursos impartidos","tipo":"tabla","obligatorio":true,"ayuda":"Un renglón por curso.","columnas":["Curso","Periodo","Horas"]}]'
WHERE NOT EXISTS (SELECT 1 FROM cst_plantillas WHERE nombre = 'Impartición de curso');

INSERT INTO cst_plantillas (nombre, descripcion, asunto, dirigido_a, cuerpo, campos)
SELECT 'Participación en evento académico', 'Para ponentes, moderadores o integrantes de comités de un evento académico.', 'CONSTANCIA', 'A QUIEN CORRESPONDA',
       '{suscribe}, {firmante}, {cargo_firmante} de la Facultad de Ingeniería de la Universidad Autónoma del Estado de México, hace constar que **{nombre_persona}** participó como {participacion} en el evento «{evento}», celebrado el {fecha_evento} en la Facultad de Ingeniería.\n\n{detalle}\n\nPara los fines que a la persona interesada convengan, se extiende la presente CONSTANCIA en la Ciudad de Toluca de Lerdo, Estado de México, {fecha_letras}.',
       '[{"clave":"nombre_persona","etiqueta":"Nombre de la persona","tipo":"texto","obligatorio":true,"ayuda":"Con grado, como debe aparecer en la constancia.","columnas":[]},{"clave":"participacion","etiqueta":"Participó como","tipo":"texto","obligatorio":true,"ayuda":"Por ejemplo: ponente, moderadora, integrante del comité organizador.","columnas":[]},{"clave":"evento","etiqueta":"Nombre del evento","tipo":"texto","obligatorio":true,"ayuda":"","columnas":[]},{"clave":"fecha_evento","etiqueta":"Fecha del evento","tipo":"fecha","obligatorio":true,"ayuda":"","columnas":[]},{"clave":"detalle","etiqueta":"Detalle adicional","tipo":"texto_largo","obligatorio":false,"ayuda":"Opcional: título de la ponencia, horas acreditadas, etc.","columnas":[]}]'
WHERE NOT EXISTS (SELECT 1 FROM cst_plantillas WHERE nombre = 'Participación en evento académico');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/053_posgrado_academico.sql
-- ------------------------------------------------------------------------------------------------------------
-- Catálogos académicos de posgrado: asignaturas, profesores que imparten cada asignatura por periodo
-- y comités tutorales de los estudiantes (director, codirector y tutores).
-- Solo estructura: los datos de personas se cargan con tools/importar_posgrado_academico.php (fuera de git).
-- Repetible.

CREATE TABLE IF NOT EXISTS asignaturas (
  id int unsigned NOT NULL AUTO_INCREMENT,
  clave varchar(12) NOT NULL,
  nombre varchar(160) NOT NULL,
  programa_id smallint unsigned DEFAULT NULL,
  horas_teoricas tinyint unsigned NOT NULL DEFAULT 0,
  horas_practicas tinyint unsigned NOT NULL DEFAULT 0,
  activa tinyint(1) NOT NULL DEFAULT 1,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_asignatura_clave (clave),
  KEY idx_asignatura_programa (programa_id),
  CONSTRAINT fk_asignatura_programa FOREIGN KEY (programa_id) REFERENCES programas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Quién imparte qué asignatura en cada periodo (p. ej. 2026B).
CREATE TABLE IF NOT EXISTS profesor_asignaturas (
  profesor_id int unsigned NOT NULL,
  asignatura_id int unsigned NOT NULL,
  periodo char(5) NOT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (profesor_id, asignatura_id, periodo),
  KEY idx_profesor_asignatura_asig (asignatura_id, periodo),
  CONSTRAINT fk_profesor_asignatura_profesor FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE CASCADE,
  CONSTRAINT fk_profesor_asignatura_asignatura FOREIGN KEY (asignatura_id) REFERENCES asignaturas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Comité tutoral de un estudiante de posgrado. El estudiante puede no tener cuenta todavía: su nombre y su número de
-- cuenta se guardan cifrados con App\Core\Cifrado (contexto pos_comites.<columna>), con índice ciego para no duplicar ni
-- buscar por igualdad ('i:' HMAC con la llave; 'h:' SHA-256 si el entorno no tiene llave). La cuenta se liga después solo
-- por correo verificado (docs/VINCULACION_DE_CUENTAS.md).
CREATE TABLE IF NOT EXISTS pos_comites (
  id int unsigned NOT NULL AUTO_INCREMENT,
  programa_id smallint unsigned NOT NULL,
  alumno_nombre varchar(400) NOT NULL,
  alumno_huella varchar(70) NOT NULL,
  numero_cuenta varchar(200) DEFAULT NULL,
  cuenta_huella varchar(70) DEFAULT NULL,
  genero enum('masculino','femenino') DEFAULT NULL,
  alumno_usuario_id int unsigned DEFAULT NULL,
  titulo varchar(600) DEFAULT NULL,
  periodo char(5) DEFAULT NULL,
  observaciones varchar(500) DEFAULT NULL,
  activo tinyint(1) NOT NULL DEFAULT 1,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_comite_alumno (programa_id, alumno_huella),
  KEY idx_pos_comite_cuenta (cuenta_huella),
  KEY idx_pos_comite_usuario (alumno_usuario_id),
  CONSTRAINT fk_pos_comite_programa FOREIGN KEY (programa_id) REFERENCES programas (id),
  CONSTRAINT fk_pos_comite_usuario FOREIGN KEY (alumno_usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Integrantes del comité. profesor_id se llena cuando el nombre coincide de forma única con una ficha del directorio;
-- si no (externos, nombres ambiguos), queda el nombre tal como se capturó.
CREATE TABLE IF NOT EXISTS pos_comite_miembros (
  id int unsigned NOT NULL AUTO_INCREMENT,
  comite_id int unsigned NOT NULL,
  rol enum('director','codirector','tutor') NOT NULL,
  orden tinyint unsigned NOT NULL DEFAULT 1,
  nombre varchar(160) NOT NULL,
  profesor_id int unsigned DEFAULT NULL,
  externo tinyint(1) NOT NULL DEFAULT 0,
  nota varchar(200) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_comite_miembro (comite_id, rol, orden),
  KEY idx_pos_comite_miembro_profesor (profesor_id),
  CONSTRAINT fk_pos_comite_miembro_comite FOREIGN KEY (comite_id) REFERENCES pos_comites (id) ON DELETE CASCADE,
  CONSTRAINT fk_pos_comite_miembro_profesor FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/061_consejos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos (HH. Consejos Académico y de Gobierno): reuniones, asuntos con su acuerdo de cada Consejo, profesores
-- mencionados (alimentan «Comisiones»), oficios de dictamen y archivos escaneados. Solo estructura; repetible.
-- Ver docs/CONSEJOS.md.

CREATE TABLE IF NOT EXISTS consejos_reuniones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  etiqueta VARCHAR(80) NOT NULL,                       -- p. ej. «Noviembre 2026»
  tipo_sesion ENUM('ordinaria','extraordinaria') NOT NULL DEFAULT 'ordinaria',
  presidente VARCHAR(160) NOT NULL DEFAULT '',
  secretario VARCHAR(160) NOT NULL DEFAULT '',
  consejeros_academico TEXT NULL,                      -- uno por línea, con su título
  consejeros_gobierno TEXT NULL,
  actas_anteriores_academico TEXT NULL,                -- una por línea: «ordinaria del día 9 de octubre de 2026 a las 09:00 horas en segunda convocatoria»
  actas_anteriores_gobierno TEXT NULL,
  academico_fecha DATE NULL,
  academico_hora TIME NULL,
  academico_lugar VARCHAR(160) NOT NULL DEFAULT '',
  academico_convocatoria ENUM('primera','segunda','unica') NOT NULL DEFAULT 'segunda',
  academico_fin DATETIME NULL,                         -- terminación de la sesión del Consejo Académico
  gobierno_fecha DATE NULL,
  gobierno_hora TIME NULL,
  gobierno_lugar VARCHAR(160) NOT NULL DEFAULT '',
  gobierno_convocatoria ENUM('primera','segunda','unica') NOT NULL DEFAULT 'segunda',
  gobierno_fin DATETIME NULL,
  estado ENUM('preparacion','academico','gobierno','cerrada') NOT NULL DEFAULT 'preparacion',
  creado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS consejos_asuntos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reunion_id INT UNSIGNED NOT NULL,
  grupo ENUM('profesor','alumno','general') NOT NULL,   -- P#, A#, AG#
  numero SMALLINT UNSIGNED NOT NULL,
  solicitud_html MEDIUMTEXT NOT NULL,                   -- HTML limpio (texto, listas y tablas pegadas desde Word)
  antecedentes_html MEDIUMTEXT NULL,
  texto_busqueda MEDIUMTEXT NULL,                       -- solicitud + antecedentes en texto plano, para el buscador
  aval_academico ENUM('pendiente','avala','no_avala') NOT NULL DEFAULT 'pendiente',
  acuerdo_academico TEXT NULL,
  aprob_gobierno ENUM('pendiente','aprueba','no_aprueba') NOT NULL DEFAULT 'pendiente',
  acuerdo_gobierno TEXT NULL,
  nota_gobierno TEXT NULL,
  version_acuerdo INT UNSIGNED NOT NULL DEFAULT 1,      -- sube con cada cambio de acuerdo: un oficio con versión menor está desactualizado
  creado_por INT UNSIGNED NULL,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_consejos_asunto (reunion_id, grupo, numero),
  CONSTRAINT fk_consejos_asunto_reunion FOREIGN KEY (reunion_id) REFERENCES consejos_reuniones (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Profesores con cuenta a quienes se menciona en el asunto: lo elige la persona que captura (nunca por coincidencia de nombre).
CREATE TABLE IF NOT EXISTS consejos_asunto_profesores (
  asunto_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (asunto_id, usuario_id),
  KEY idx_consejos_prof_usuario (usuario_id),
  CONSTRAINT fk_consejos_prof_asunto FOREIGN KEY (asunto_id) REFERENCES consejos_asuntos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS consejos_oficios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asunto_id INT UNSIGNED NOT NULL,
  destinatario VARCHAR(600) NOT NULL DEFAULT '',        -- líneas separadas por salto de línea
  cargo VARCHAR(600) NOT NULL DEFAULT '',
  numero VARCHAR(40) NULL,
  fecha DATE NULL,
  cuerpo TEXT NULL,
  acuerdo TEXT NULL,
  version_acuerdo INT UNSIGNED NOT NULL DEFAULT 1,
  revisar TINYINT(1) NOT NULL DEFAULT 0,                -- el sistema no estuvo seguro: se resalta en amarillo
  estado ENUM('borrador','revisado','emitido') NOT NULL DEFAULT 'borrador',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_consejos_oficio_numero (numero),
  KEY idx_consejos_oficio_asunto (asunto_id),
  CONSTRAINT fk_consejos_oficio_asunto FOREIGN KEY (asunto_id) REFERENCES consejos_asuntos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Escaneados firmados y sellados (actas y dictámenes); viven en storage/consejos/, nunca en el repositorio.
CREATE TABLE IF NOT EXISTS consejos_archivos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reunion_id INT UNSIGNED NOT NULL,
  asunto_id INT UNSIGNED NULL,
  oficio_id INT UNSIGNED NULL,
  tipo ENUM('acta_academico','acta_gobierno','dictamen') NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  subido_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_consejos_archivo_reunion (reunion_id, tipo),
  KEY idx_consejos_archivo_asunto (asunto_id),
  CONSTRAINT fk_consejos_archivo_reunion FOREIGN KEY (reunion_id) REFERENCES consejos_reuniones (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT IGNORE INTO ajustes (clave, valor, descripcion) VALUES
  ('consejos_oficio_prefijo', 'ACAD/FI/', 'Prefijo del número de los oficios de dictamen de los Consejos'),
  ('consejos_oficio_digitos', '4', 'Dígitos del consecutivo de los oficios de dictamen'),
  ('consejos_oficio_ultimo', '0', 'Último consecutivo de oficio de dictamen asignado');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/062_consejos_observaciones_avisos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos: observación de la Subdirección por caso (sale como comentario de Word en el acta) y registro del aviso por correo
-- de cada oficio. Repetible: solo agrega lo que falta.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_asuntos ADD COLUMN observacion TEXT NULL AFTER nota_gobierno', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'observacion');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_asuntos ADD COLUMN observacion_autor VARCHAR(120) NULL AFTER observacion', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'observacion_autor');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_oficios ADD COLUMN avisado_en DATETIME NULL AFTER estado', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_oficios' AND COLUMN_NAME = 'avisado_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/063_consejos_enlaces.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos: enlaces con token para ver y descargar un dictamen escaneado. El correo de «Notificar dictamen» lleva el token; en la base
-- solo se guarda su huella (SHA-256). El enlace sirve únicamente a la cuenta que tenga ese correo (verificado) y vence.
-- Repetible: solo crea lo que falta.

CREATE TABLE IF NOT EXISTS consejos_enlaces (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  email VARCHAR(160) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira_en DATETIME NOT NULL,
  creado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_acceso DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_consejos_enlace_token (token_hash),
  KEY idx_consejos_enlace_oficio (oficio_id, email),
  CONSTRAINT fk_consejos_enlace_oficio FOREIGN KEY (oficio_id) REFERENCES consejos_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/064_consejos_origen_caso.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos: los casos de una reunión son los mismos para el Consejo Académico y para el de Gobierno. «origen» dice ante qué Consejo se
-- presentó por primera vez: los casos creados cuando el Académico ya terminó (p. ej. asuntos generales nuevos) nacen en el de Gobierno y no
-- salen en el acta ni en la sesión del Académico. Repetible: solo agrega lo que falta.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_asuntos ADD COLUMN origen ENUM(''academico'',''gobierno'') NOT NULL DEFAULT ''academico'' AFTER numero', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'origen');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Casos que ya traen acuerdo del Consejo de Gobierno pero nunca tuvieron decisión ni acuerdo del Académico: se presentaron en el de Gobierno.
UPDATE consejos_asuntos SET origen = 'gobierno'
 WHERE origen = 'academico' AND aval_academico = 'pendiente' AND COALESCE(acuerdo_academico, '') = '' AND COALESCE(acuerdo_gobierno, '') <> '';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/065_consejos_aval_condiciona.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos: tercer desenlace del Consejo Académico («con condición / se turna / se devuelve»), según las actas de 2026.
ALTER TABLE consejos_asuntos
  MODIFY aval_academico ENUM('pendiente','avala','no_avala','condiciona') NOT NULL DEFAULT 'pendiente';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/066_consejos_solicitudes.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos: solicitudes que redactan los profesores y coordinadores. Por acuerdo del H. Consejo de Gobierno (caso AG28 de la
-- reunión de noviembre de 2026) toda solicitud lleva el Vo. Bo. o de enterado de la Coordinación de Docencia o de la de Estudios
-- Avanzados; con él, la solicitud pasa a la siguiente reunión. Repetible: solo agrega lo que falta.

CREATE TABLE IF NOT EXISTS consejos_solicitudes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  folio VARCHAR(24) NOT NULL DEFAULT '',
  solicitante_id INT UNSIGNED NOT NULL,
  grupo ENUM('profesor','alumno','general') NOT NULL,
  plantilla VARCHAR(40) NULL,
  solicitud_html MEDIUMTEXT NOT NULL,
  antecedentes_html MEDIUMTEXT NULL,
  profesores VARCHAR(500) NULL,                 -- ids de profesores mencionados, separados por coma
  coordinador_id INT UNSIGNED NOT NULL,         -- quien da el Vo. Bo. o el enterado
  coordinacion VARCHAR(200) NOT NULL,           -- «Coordinación de Docencia · …» / «Coordinación de Estudios Avanzados · …»
  estado ENUM('borrador','enviada','visto_bueno','devuelta','incorporada','cancelada') NOT NULL DEFAULT 'borrador',
  vobo_tipo ENUM('vobo','enterado') NULL,
  vobo_por INT UNSIGNED NULL,
  vobo_en DATETIME NULL,
  comentario VARCHAR(1000) NULL,                -- motivo de la devolución
  enviado_en DATETIME NULL,
  modo_solicitante VARCHAR(12) NULL,            -- modo de firma que regía al enviar: autografa | interna
  modo_vobo VARCHAR(12) NULL,
  oficio_ruta VARCHAR(255) NULL,                -- PDF membretado vigente (con los sellos internos, si los hay)
  escaneado_ruta VARCHAR(255) NULL,             -- oficio impreso con Vo. Bo. y firma autógrafa, escaneado
  escaneado_en DATETIME NULL,
  escaneado_por INT UNSIGNED NULL,
  reunion_id INT UNSIGNED NULL,
  asunto_id INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cons_sol_solicitante (solicitante_id, estado),
  KEY idx_cons_sol_coordinador (coordinador_id, estado),
  KEY idx_cons_sol_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_asuntos ADD COLUMN solicitud_id INT UNSIGNED NULL AFTER origen', 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'solicitud_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/067_consejos_solicitud_observaciones.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos: historial de observaciones de la coordinación y respuestas de quien solicita (varias rondas) antes de que la solicitud
-- pase a la cartera del Consejo. Repetible.

CREATE TABLE IF NOT EXISTS consejos_solicitud_obs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_id INT UNSIGNED NOT NULL,
  ronda SMALLINT UNSIGNED NOT NULL,
  tipo ENUM('observacion','respuesta') NOT NULL,
  autor_id INT UNSIGNED NOT NULL,
  texto VARCHAR(1000) NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cons_obs_solicitud (solicitud_id, id),
  CONSTRAINT fk_cons_obs_solicitud FOREIGN KEY (solicitud_id) REFERENCES consejos_solicitudes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/068_consejos_adjuntos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Consejos: documentos adjuntos con una breve descripción. De una solicitud (anexos que sube quien solicita) o de un caso (el oficio
-- original escaneado de lo que llegó sin pasar por la plataforma, y sus anexos). Al incorporar una solicitud, sus adjuntos pasan al caso.
-- Repetible.

CREATE TABLE IF NOT EXISTS consejos_adjuntos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_id INT UNSIGNED NULL,
  asunto_id INT UNSIGNED NULL,
  tipo ENUM('oficio','anexo') NOT NULL DEFAULT 'anexo',   -- oficio = el oficio original escaneado, anexo = documento que lo acompaña
  descripcion VARCHAR(200) NOT NULL,                       -- de qué es el archivo: «Constancias de recursos humanos», «Anexo 1…»
  nombre VARCHAR(160) NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  extension VARCHAR(8) NOT NULL,
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  subido_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cons_adj_solicitud (solicitud_id),
  KEY idx_cons_adj_asunto (asunto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/069_constancias_adjuntos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Constancias: evidencia opcional que quien solicita adjunta a su constancia (y que el firmante puede pedir antes de firmar).
-- Los archivos viven en storage/constancias/adjuntos/ (nunca en public/) y se sirven con permiso. Repetible.

CREATE TABLE IF NOT EXISTS cst_adjuntos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_id BIGINT UNSIGNED NOT NULL,
  descripcion VARCHAR(200) NOT NULL DEFAULT '',
  nombre VARCHAR(160) NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  extension VARCHAR(8) NOT NULL,
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  subido_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cst_adj_solicitud (solicitud_id),
  CONSTRAINT fk_cst_adj_solicitud FOREIGN KEY (solicitud_id) REFERENCES cst_solicitudes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/070_oficios_subdireccion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Oficios de la Subdirección Académica: redacción por la asistente, número del contador único (ACAD/FI/{n}/{AAAA}, tres dígitos,
-- reinicio anual), PDF en hoja membretada con QR y firma del titular con su e.firma del SAT (en el navegador; la llave nunca se guarda).
-- Repetible.

-- Destinatarios que se reutilizan de un oficio a otro.
CREATE TABLE IF NOT EXISTS ofs_destinatarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(160) NOT NULL,
  cargo VARCHAR(255) NOT NULL DEFAULT '',
  dependencia VARCHAR(255) NOT NULL DEFAULT '',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ofs_dest (nombre, cargo, dependencia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Cada oficio. El número se reserva al enviarlo a firma (borrador = sin número). Estados: borrador → en_firma → firmado; cancelado.
CREATE TABLE IF NOT EXISTS ofs_oficios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  estado ENUM('borrador','en_firma','firmado','cancelado') NOT NULL DEFAULT 'borrador',
  serie VARCHAR(20) NOT NULL DEFAULT 'subdireccion',
  anio SMALLINT UNSIGNED NULL,
  numero INT UNSIGNED NULL,
  numero_texto VARCHAR(40) NULL,
  asunto VARCHAR(250) NOT NULL,
  destinatarios TEXT NOT NULL,                  -- JSON: [{nombre, cargo, dependencia}]
  cuerpo_html MEDIUMTEXT NOT NULL,              -- HTML limpio del lienzo (párrafos, negritas, cursivas y tablas)
  fecha DATE NULL,
  codigo VARCHAR(32) NULL,                      -- código del QR de verificación
  creado_por INT UNSIGNED NOT NULL,
  enviado_en DATETIME NULL,
  observacion VARCHAR(500) NULL,                -- lo que pide el titular al devolverlo
  firmado_por INT UNSIGNED NULL,
  firmado_en DATETIME NULL,
  pdf_preparado VARCHAR(255) NULL,              -- PDF con el espacio de la firma, esperando la firma del navegador
  pdf_firmado VARCHAR(255) NULL,
  sha256 CHAR(64) NULL,                         -- huella del PDF firmado
  cert_serie VARCHAR(60) NULL,                  -- número de serie del certificado (nunca el RFC)
  cert_nombre VARCHAR(190) NULL,
  cert_emisor VARCHAR(255) NULL,
  cert_vigencia VARCHAR(80) NULL,
  cadena_estado VARCHAR(255) NULL,              -- «verificada contra los certificados del SAT cargados» / «no verificada…»
  motivo_cancelacion VARCHAR(255) NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ofs_numero (serie, anio, numero),
  UNIQUE KEY uq_ofs_codigo (codigo),
  KEY idx_ofs_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS ofs_historial (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  accion VARCHAR(30) NOT NULL,
  usuario_id INT UNSIGNED NULL,
  nota VARCHAR(500) NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ofs_hist (oficio_id),
  CONSTRAINT fk_ofs_hist FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Certificados públicos de la cadena del SAT (raíz e intermedios) que carga la administración: sirven para verificar la cadena de las
-- firmas y se ofrecen para descargar en el kit de confianza. No son secretos.
CREATE TABLE IF NOT EXISTS ofs_confianza (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(190) NOT NULL,
  pem MEDIUMTEXT NOT NULL,
  huella CHAR(64) NOT NULL,
  subido_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ofs_conf (huella)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Contador único de la Subdirección: el último oficio de 2026 fue el 446 (el siguiente es el 447).
INSERT INTO tit_oficio_series (serie, anio, ultimo) VALUES ('subdireccion', 2026, 446)
  ON DUPLICATE KEY UPDATE ultimo = GREATEST(ultimo, 446);

-- ------------------------------------------------------------------------------------------------------------
-- migrations/071_oficios_destinos_profesores.sql
-- ------------------------------------------------------------------------------------------------------------
-- Oficios de la Subdirección dirigidos a profesores: cada oficio firmado queda en «Avisos y eventos → Oficios» de sus destinatarios.
--  · ofs_destinatarios: además de personas hay GRUPOS (todos los profesores, tiempo completo, medio tiempo, asignatura, técnicos
--    académicos y profesores de cada programa). Una persona puede quedar enlazada a su registro del directorio de profesores (profesor_id)
--    o a su cuenta (usuario_id); el directorio se enlaza solo con la cuenta cuando el profesor se registra, así que el oficio le aparece
--    aunque se haya registrado después de que se firmó.
--  · ofs_oficio_destinos: a quién le corresponde ver cada oficio firmado (se llena al firmar).
-- Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE ofs_destinatarios ADD COLUMN tipo ENUM('persona','grupo') NOT NULL DEFAULT 'persona' AFTER dependencia", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'tipo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE ofs_destinatarios ADD COLUMN grupo VARCHAR(40) NULL AFTER tipo", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'grupo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE ofs_destinatarios ADD COLUMN usuario_id INT UNSIGNED NULL AFTER grupo", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'usuario_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE ofs_destinatarios ADD COLUMN profesor_id INT UNSIGNED NULL AFTER usuario_id", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'profesor_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS ofs_oficio_destinos (
  oficio_id INT UNSIGNED NOT NULL,
  tipo ENUM('usuario','profesor','grupo') NOT NULL,
  ref VARCHAR(40) NOT NULL,          -- id de usuario, id del directorio de profesores o clave del grupo
  PRIMARY KEY (oficio_id, tipo, ref),
  KEY idx_ofs_destino (tipo, ref),
  CONSTRAINT fk_ofs_destino FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Grupos que se pueden elegir como destinatarios de una circular.
INSERT IGNORE INTO ofs_destinatarios (nombre, cargo, dependencia, tipo, grupo) VALUES
  ('Profesoras y Profesores de la Facultad de Ingeniería', '', 'Universidad Autónoma del Estado de México', 'grupo', 'profesores'),
  ('Profesoras y Profesores de Tiempo Completo', '', 'Facultad de Ingeniería', 'grupo', 'ptc'),
  ('Profesoras y Profesores de Medio Tiempo', '', 'Facultad de Ingeniería', 'grupo', 'medio_tiempo'),
  ('Profesoras y Profesores de Asignatura', '', 'Facultad de Ingeniería', 'grupo', 'asignatura'),
  ('Técnicas y Técnicos Académicos', '', 'Facultad de Ingeniería', 'grupo', 'tecnico_academico');

-- Profesores de cada programa educativo.
INSERT IGNORE INTO ofs_destinatarios (nombre, cargo, dependencia, tipo, grupo)
SELECT CONCAT('Profesoras y Profesores de ', p.nombre), '', 'Facultad de Ingeniería', 'grupo', CONCAT('programa:', p.id) FROM programas p;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/072_oficios_api_tokens.sql
-- ------------------------------------------------------------------------------------------------------------
-- Tokens para subir oficios al archivo de «Oficios enviados» desde una sesión de VS Code (POST /api/oficios).
-- Solo se guarda la huella SHA-256 del token; el token en claro se muestra una única vez al crearlo.
CREATE TABLE IF NOT EXISTS oficios_api_tokens (
  id int unsigned NOT NULL AUTO_INCREMENT,
  usuario_id int unsigned NOT NULL,
  nombre varchar(80) NOT NULL,
  token_hash char(64) NOT NULL,
  creado_en timestamp NOT NULL DEFAULT current_timestamp(),
  vence_en date NOT NULL,
  ultimo_uso timestamp NULL DEFAULT NULL,
  revocado_en timestamp NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_oficios_token (token_hash),
  KEY idx_oficios_token_usuario (usuario_id),
  CONSTRAINT fk_oficios_token_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/073_ofs_adjuntos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Anexos de los oficios de la Subdirección Académica: viajan con el oficio y se ven en su ficha; NO se unen al PDF que se firma.
-- Los archivos viven en storage/oficios_sub/adjuntos/ (nunca en public/). Repetible.
CREATE TABLE IF NOT EXISTS ofs_adjuntos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  sha256 CHAR(64) NOT NULL,
  bytes INT UNSIGNED NOT NULL,
  subido_por INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ofs_adj_oficio (oficio_id),
  CONSTRAINT fk_ofs_adj_oficio FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/075_perfil_semestre.sql
-- ------------------------------------------------------------------------------------------------------------
-- Datos de perfil obligatorios: el alumnado declara su semestre más avanzado (aviso_preferencias.semestre) o que ya
-- concluyó sus estudios. Con eso se habilita Titulación de licenciatura desde 7.º semestre.
-- Repetible: solo agrega la columna si falta.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE aviso_preferencias ADD COLUMN concluyo_estudios TINYINT(1) NOT NULL DEFAULT 0 AFTER periodo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aviso_preferencias' AND COLUMN_NAME = 'concluyo_estudios');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/076_perfil_cambios.sql
-- ------------------------------------------------------------------------------------------------------------
-- Los datos de perfil del alumnado y profesorado se capturan una sola vez; cualquier cambio posterior es una solicitud que
-- valida la Administración o la Subdirección Académica. `datos` y `motivo` se guardan cifrados (App\Core\Cifrado).
-- Repetible.

CREATE TABLE IF NOT EXISTS perfil_cambios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  datos TEXT NOT NULL,
  motivo TEXT NOT NULL,
  estado ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  creado_en DATETIME NOT NULL,
  resuelto_por INT UNSIGNED NULL,
  resuelto_en DATETIME NULL,
  nota VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_perfil_cambios_estado (estado, creado_en),
  KEY idx_perfil_cambios_usuario (usuario_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/077_cuerpos_reconocimientos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Datos oficiales de los Cuerpos Académicos (clave, grado, LGAC, vigencia, integrantes y líder) y reconocimientos SNII y
-- perfil deseable PRODEP del profesorado. Los nombres de integrantes y los reconocimientos se guardan cifrados
-- (App\Core\Cifrado). Solo estructura: los padrones se cargan desde database/datos_privados/. Repetible.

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

-- ------------------------------------------------------------------------------------------------------------
-- migrations/078_plazo_verificacion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Plazo para verificar el correo: 7 días desde la primera vez que la cuenta sin verificar ve el aviso (AccessControl).
-- Repetible. La tabla cuenta_verificacion la crea AccessSchema; si aún no existe, aquí no se hace nada.

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cuenta_verificacion') = 1
    AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cuenta_verificacion' AND COLUMN_NAME = 'aviso_plazo_en') = 0,
    'ALTER TABLE cuenta_verificacion ADD COLUMN aviso_plazo_en DATETIME NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/081_asuntos_avances.sql
-- ------------------------------------------------------------------------------------------------------------
-- Expedientes de asuntos: avances de seguimiento (texto cifrado por la aplicación) y adjuntos ligados a cada avance.
CREATE TABLE IF NOT EXISTS asunto_expediente_avances (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  texto MEDIUMTEXT NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_asunto_avance_expediente (expediente_id, fecha),
  CONSTRAINT fk_asunto_avance_expediente FOREIGN KEY (expediente_id) REFERENCES asunto_expedientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_asunto_avance_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_archivos' AND column_name = 'avance_id'),
  'ALTER TABLE asunto_expediente_archivos ADD COLUMN avance_id BIGINT UNSIGNED NULL AFTER expediente_id', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Próxima fecha de seguimiento: quién la programó y para qué fecha ya se le avisó.
SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expedientes' AND column_name = 'proximo_seguimiento'),
  'ALTER TABLE asunto_expedientes ADD COLUMN proximo_seguimiento DATE NULL, ADD COLUMN proximo_por INT UNSIGNED NULL, ADD COLUMN proximo_avisado DATE NULL', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/082_asuntos_folios_retirados.sql
-- ------------------------------------------------------------------------------------------------------------
-- Folios de hojas impresas cuyo caso se eliminó: no se vuelven a abrir.
CREATE TABLE IF NOT EXISTS asunto_folios_retirados (
  oficina VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  folio VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  retirado_por INT UNSIGNED NOT NULL,
  retirado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (oficina, folio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/083_libros_donacion.sql
-- ------------------------------------------------------------------------------------------------------------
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

-- ------------------------------------------------------------------------------------------------------------
-- migrations/084_puestos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Puestos y relevos (docs/PUESTOS.md): quién ocupa cada puesto de una dependencia, con fechas.
-- 1) El puesto de asistente de la dependencia se registra igual que el de titular.
SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE departamento_responsables MODIFY COLUMN cargo enum(''titular'',''jefe'',''coordinador'',''encargado'',''secretario'',''asistente'') NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departamento_responsables' AND COLUMN_NAME = 'cargo' AND COLUMN_TYPE NOT LIKE '%asistente%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- 2) Correo del puesto (por ejemplo, el de una coordinación): sirve de contacto y no para iniciar sesión.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE departamentos ADD COLUMN correo_puesto VARCHAR(120) NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'departamentos' AND COLUMN_NAME = 'correo_puesto');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/085_puestos_pendientes.sql
-- ------------------------------------------------------------------------------------------------------------
-- Puestos anotados para personas que aún no tienen cuenta (docs/PUESTOS.md). Cuando la persona se registra y verifica ese correo,
-- Identidad::vincularDatos crea su nombramiento. Se liga solo por correo verificado, nunca por nombre.
-- El correo se guarda cifrado (App\Core\Cifrado) y se busca por su índice ciego. Solo estructura: ningún dato de personas.
-- Repetible: solo crea la tabla si falta.
CREATE TABLE IF NOT EXISTS puestos_pendientes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  departamento_id SMALLINT UNSIGNED NOT NULL,
  cargo ENUM('titular','jefe','coordinador','encargado','secretario','asistente') NOT NULL,
  correo_cifrado TEXT NOT NULL,
  correo_huella CHAR(66) NOT NULL,
  fecha_inicio DATE NOT NULL,
  creado_por INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aplicado_en DATETIME NULL,
  usuario_id INT UNSIGNED NULL,
  cancelado_en DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_puesto_pend_huella (correo_huella, aplicado_en),
  KEY idx_puesto_pend_depto (departamento_id),
  CONSTRAINT fk_puesto_pend_depto FOREIGN KEY (departamento_id) REFERENCES departamentos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/086_oficios_firma_autografa.sql
-- ------------------------------------------------------------------------------------------------------------
-- Oficios de la Subdirección: firma autógrafa digitalizada (garabato capturado en el celular + sello, quemados en el PDF) como alternativa
-- a la e.firma del SAT (docs/FIRMA_AUTOGRAFA.md). Solo estructura. Repetible.

-- Cómo se firmó cada oficio.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN tipo_firma ENUM(''efirma'',''autografa'') NOT NULL DEFAULT ''efirma'' AFTER pdf_firmado', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'tipo_firma');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Garabatos que llegan del celular y esperan a que el titular los confirme en la computadora. Duran minutos: se cifran en reposo,
-- se borran al usarse o al vencer, y el enlace del celular se guarda solo como huella SHA-256.
CREATE TABLE IF NOT EXISTS ofs_trazos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  trazo MEDIUMTEXT NULL,                       -- PNG en base64 cifrado (App\Core\Cifrado), NULL mientras el celular no lo envía
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vence_en DATETIME NOT NULL,
  recibido_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ofs_trazo_token (token_hash),
  KEY idx_ofs_trazo_oficio (oficio_id, usuario_id),
  CONSTRAINT fk_ofs_trazo_oficio FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/087_oficios_destinos_correo_alumnos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Oficios de la Subdirección: destinatarios por correo (aunque la persona aún no tenga cuenta) y grupos de alumnos por semestre y programa.
--  · ofs_oficio_destinos admite tipo «correo» (ref = índice ciego del correo, nunca el correo en claro) y refs más largas.
--  · ofs_destinatarios guarda el correo cifrado y su índice ciego (persona sin cuenta, anotada por correo).
-- Un oficio dirigido a un correo sin cuenta le aparece cuando se registra y verifica ese correo (docs/VINCULACION_DE_CUENTAS.md).
-- Solo estructura. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficio_destinos MODIFY tipo ENUM(''usuario'',''profesor'',''grupo'',''correo'') NOT NULL, MODIFY ref VARCHAR(80) NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficio_destinos' AND COLUMN_NAME = 'tipo' AND COLUMN_TYPE LIKE '%correo%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_destinatarios ADD COLUMN correo_cifrado TEXT NULL AFTER profesor_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'correo_cifrado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_destinatarios ADD COLUMN correo_huella VARCHAR(80) NULL AFTER correo_cifrado, ADD KEY idx_ofs_dest_huella (correo_huella)', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_destinatarios' AND COLUMN_NAME = 'correo_huella');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/088_oficios_ccp.sql
-- ------------------------------------------------------------------------------------------------------------
-- Oficios de la Subdirección: campo opcional «c.c.p.» (con copia para), una persona por línea. Solo estructura. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN ccp TEXT NULL AFTER cuerpo_html', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'ccp');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/089_firmas_autografas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Firma autógrafa (garabato) sobre cualquier PDF del módulo Firmas, con registro verificable por huella SHA-256.
-- firma_autografas: una fila por firma estampada. sha256_despues es la huella del PDF tal como salió de la plataforma,
-- y con ella la página pública de verificación comprueba que un archivo no se haya modificado.
-- firma_trazos: relevo celular a computadora del garabato (enlace de un solo uso, trazo cifrado que se borra al usarse o al vencer).

CREATE TABLE IF NOT EXISTS firma_autografas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo CHAR(16) NOT NULL,
  solicitud_id INT UNSIGNED NOT NULL,
  documento_id INT UNSIGNED NOT NULL,
  firmante_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  nombre_firmante VARCHAR(160) NOT NULL,
  orden INT UNSIGNED NOT NULL DEFAULT 1,
  sha256_antes CHAR(64) NOT NULL,
  sha256_despues CHAR(64) NOT NULL,
  pagina VARCHAR(10) NOT NULL DEFAULT 'ultima',
  posicion VARCHAR(20) NOT NULL DEFAULT 'abajo_derecha',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_autografa_codigo (codigo),
  KEY idx_firma_autografa_sha (sha256_despues),
  KEY idx_firma_autografa_doc (documento_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS firma_trazos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  solicitud_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  trazo MEDIUMTEXT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vence_en DATETIME NOT NULL,
  recibido_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_trazo_token (token_hash),
  KEY idx_firma_trazo_sol (solicitud_id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT IGNORE INTO ajustes (clave, valor, descripcion) VALUES
  ('firma_electronica_autorizada', '0', 'Firma electrónica (e.firma del SAT en Oficios y PAdES en Firmas): 1 la habilita, 0 la muestra deshabilitada. Mientras no esté autorizada solo se firma con garabato.');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/090_titulacion_comite_modo.sql
-- ------------------------------------------------------------------------------------------------------------
-- Titulación: cómo se eligen los revisores de protocolos de cada licenciatura.
--   'manual'     el responsable del comité (p. ej. el coordinador de la carrera) elige a los profesores con el buscador de personas.
--   'automatico' la plataforma sortea una propuesta equitativa entre el grupo fijo de integrantes del comité.
-- Sin fila (o sin integrantes fijos) rige el modo manual. Es repetible.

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

-- ------------------------------------------------------------------------------------------------------------
-- migrations/091_oficios_areas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Oficios por área (docs/OFICIOS.md): cada oficio lleva la plantilla con que se redactó y los datos de esa plantilla (p. ej. el justificante
-- de faltas: periodo, motivo y lista de alumnos). La columna `serie` (ya existente) identifica al área que emite y su numeración.
-- Solo estructura. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN plantilla VARCHAR(30) CHARACTER SET ascii NOT NULL DEFAULT ''libre'' AFTER serie', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'plantilla');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN datos MEDIUMTEXT NULL AFTER plantilla', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'datos');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/092_nombre_licenciatura_ises.sql
-- ------------------------------------------------------------------------------------------------------------
-- La licenciatura se llama «Ingeniería en Sistemas Energéticos Sustentables» (ISES); la dependencia debe coincidir, con nombre y clave,
-- con el catálogo de Titulación y de la Biblioteca. Solo renombra la dependencia 10. Repetible.

UPDATE departamentos
   SET nombre = 'Coordinación de Docencia de la Licenciatura en Ingeniería en Sistemas Energéticos Sustentables',
       clave = 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_sistemas_energeticos_sustentables'
 WHERE id = 10 AND clave LIKE 'coordinacion\_de\_docencia%\_sistemas';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/093_espacios_tipos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Auditorios y salas (docs/ESPACIOS.md): cada ocupación lleva su tipo (fija con cuánta anticipación puede apartarse), el programa de
-- estudios en los exámenes profesionales y, si la hay, la publicación de «Avisos y eventos» a la que corresponde.
-- Solo estructura (más la marca de los exámenes ya apartados por Titulación). Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE esp_reservas ADD COLUMN tipo VARCHAR(20) CHARACTER SET ascii NULL AFTER fecha', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'esp_reservas' AND COLUMN_NAME = 'tipo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE esp_reservas ADD COLUMN programa_id SMALLINT UNSIGNED NULL AFTER tipo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'esp_reservas' AND COLUMN_NAME = 'programa_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE esp_reservas ADD COLUMN evento_id INT UNSIGNED NULL AFTER programa_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'esp_reservas' AND COLUMN_NAME = 'evento_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

UPDATE esp_reservas SET tipo = 'examen' WHERE tipo IS NULL AND origen = 'titulacion';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/094_libros_donacion_datos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Donación de libros: la Biblioteca registra el número de cuenta, el nombre y el programa de estudios para el que se hace
-- cada donación (docs/DONACION_LIBROS.md). Una persona puede donar en licenciatura y otra vez en posgrado: cada trámite
-- cuenta solo las donaciones de su nivel. Número de cuenta y nombre se guardan cifrados con App\Core\Cifrado
-- (contextos «lib_donaciones.cuenta» y «lib_donaciones.nombre»). Es repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE lib_donaciones ADD COLUMN programa_id SMALLINT UNSIGNED NULL AFTER usuario_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lib_donaciones' AND COLUMN_NAME = 'programa_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE lib_donaciones ADD COLUMN cuenta VARCHAR(255) NULL AFTER programa_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lib_donaciones' AND COLUMN_NAME = 'cuenta');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE lib_donaciones ADD COLUMN nombre VARCHAR(600) NULL AFTER cuenta', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lib_donaciones' AND COLUMN_NAME = 'nombre');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Las donaciones anteriores quedan para el programa de la lista del libro.
UPDATE lib_donaciones d JOIN lib_titulos t ON t.id = d.titulo_id SET d.programa_id = t.programa_id WHERE d.programa_id IS NULL;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE lib_donaciones ADD KEY idx_lib_don_programa (usuario_id, programa_id, anulado_en)', 'DO 0')
          FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lib_donaciones' AND INDEX_NAME = 'idx_lib_don_programa');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE lib_donaciones ADD CONSTRAINT fk_lib_don_programa FOREIGN KEY (programa_id) REFERENCES programas (id)', 'DO 0')
          FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lib_donaciones' AND CONSTRAINT_NAME = 'fk_lib_don_programa');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/095_coasesoria_consejos_firma_area.sql
-- ------------------------------------------------------------------------------------------------------------
-- Titulación de licenciatura (docs/TITULACION.md, docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md):
--  1. La solicitud de aval de coasesoría, en cuanto la firman el asesor y el coasesor, llega sola a la cartera de casos de la
--     Subdirección Académica (consejos_solicitudes con el trámite de origen); el caso y el dictamen se reflejan en el trámite.
--  2. Firma autógrafa (garabato) con área delimitada por quien firma en los formatos con varias firmas: el pasante firma en la
--     misma pantalla que su asesoría (rol «pasante») y su asesoría espera su turno (estado «espera»).
--  3. Recordatorio de documentos devueltos con observaciones (licenciatura y posgrado) hasta que se corrigen.
-- Repetible: solo agrega lo que falta.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_solicitudes ADD COLUMN tit_tramite_id BIGINT UNSIGNED NULL AFTER asunto_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_solicitudes' AND COLUMN_NAME = 'tit_tramite_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_solicitudes ADD COLUMN tit_documento_id BIGINT UNSIGNED NULL AFTER tit_tramite_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_solicitudes' AND COLUMN_NAME = 'tit_documento_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Último estado que ya se reflejó en el trámite (cartera, caso, aprobada, no_aprobada, devuelta): evita avisos repetidos.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_solicitudes ADD COLUMN tit_estado VARCHAR(20) NULL AFTER tit_documento_id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_solicitudes' AND COLUMN_NAME = 'tit_estado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE consejos_solicitudes ADD KEY idx_cons_sol_tit (tit_tramite_id)', 'DO 0')
          FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_solicitudes' AND INDEX_NAME = 'idx_cons_sol_tit');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Firmas de Titulación: turno en espera (la asesoría firma después del pasante), área que delimita quien firma y modo de firma.
ALTER TABLE tit_firmas_externas MODIFY estado ENUM('espera','pendiente','firmada','cancelada') NOT NULL DEFAULT 'pendiente';

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_firmas_externas ADD COLUMN area VARCHAR(200) NULL AFTER caja', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_firmas_externas' AND COLUMN_NAME = 'area');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_firmas_externas ADD COLUMN metodo VARCHAR(12) NULL AFTER area', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_firmas_externas' AND COLUMN_NAME = 'metodo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_firmas_externas ADD COLUMN codigo CHAR(16) NULL AFTER metodo', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_firmas_externas' AND COLUMN_NAME = 'codigo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Relevo del garabato por QR y registro de huellas de /verificar-pdf, compartidos con Titulación (contexto «titulacion»:
-- solicitud_id es entonces el id de tit_firmas_externas y documento_id el de tit_documentos).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_trazos ADD COLUMN contexto VARCHAR(20) NULL AFTER id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_trazos' AND COLUMN_NAME = 'contexto');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_autografas ADD COLUMN contexto VARCHAR(20) NULL AFTER id', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_autografas' AND COLUMN_NAME = 'contexto');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Último recordatorio de un documento devuelto con observaciones.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE tit_documentos ADD COLUMN recordado_en DATETIME NULL AFTER revisado_en', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'recordado_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_documentos ADD COLUMN recordado_en DATETIME NULL AFTER revisado_en', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_documentos' AND COLUMN_NAME = 'recordado_en');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/096_posgrado_firma_direccion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Posgrado (docs/TITULACION.md): cuando la persona que firma por la Coordinación de Estudios Avanzados forma parte del
-- sínodo o de la dirección de tesis, su oficio de invitación y sus constancias los firma la Dirección de la Facultad
-- (rol «direccion_fi»), como en los machotes de la Coordinación. Repetible: solo cambia la columna si aún no lo tiene.

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE pos_firmas MODIFY COLUMN rol ENUM(''director'',''sinodal'',''coordinacion'',''egresado'',''direccion_fi'') NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_firmas' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%direccion_fi%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/097_posgrado_firma_codirector.sql
-- ------------------------------------------------------------------------------------------------------------
-- El voto aprobatorio lo firman, además del director, el codirector y el tutor cuando los hay (Art. 64, fracción III del REA).
-- Repetible: solo cambia la columna si todavía no admite esos roles.

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE pos_firmas MODIFY COLUMN rol ENUM(''director'',''sinodal'',''coordinacion'',''egresado'',''direccion_fi'',''codirector'',''tutor'') NOT NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_firmas' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%codirector%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/098_validacion_cotejo_apoyo_grado.sql
-- ------------------------------------------------------------------------------------------------------------
-- Documentos que se suben «por enviar» (borrador) y se mandan a validación con un botón, en posgrado y licenciatura;
-- cotejo por documento en posgrado (quién y cuándo) y dependencia «Apoyo a Grado» para asignar ese papel a una cuenta.
-- Repetible.

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE pos_documentos MODIFY COLUMN estado ENUM(''subido'',''validado'',''devuelto'',''recibido'',''reemplazado'',''borrador'') NOT NULL DEFAULT ''subido''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_documentos' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE NOT LIKE '%borrador%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_documentos ADD COLUMN cotejado_por INT UNSIGNED NULL AFTER revisado_en, ADD COLUMN cotejado_en DATETIME NULL AFTER cotejado_por', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_documentos' AND COLUMN_NAME = 'cotejado_por');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE tit_documentos MODIFY COLUMN estado ENUM(''en_revision'',''aprobado'',''rechazado'',''no_aplica'',''reemplazado'',''borrador'') NOT NULL DEFAULT ''en_revision''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tit_documentos' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE NOT LIKE '%borrador%');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO departamentos (id, clave, nombre, area_id, origen_mo)
SELECT m.id, 'apoyo_a_grado', 'Apoyo a Grado (Coordinación de Estudios Avanzados)',
       (SELECT area_id FROM departamentos WHERE clave = 'coordinacion_de_estudios_avanzados' LIMIT 1), 'Alta en la plataforma (dic 2026)'
FROM (SELECT MAX(id) + 1 AS id FROM departamentos) m
WHERE NOT EXISTS (SELECT 1 FROM departamentos WHERE clave = 'apoyo_a_grado');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/099_posgrado_comites_sinodo.sql
-- ------------------------------------------------------------------------------------------------------------
-- Posgrado: qué integrantes del comité (asesor, coasesor y tutor) pueden estar en el sínodo del previo y del definitivo por
-- programa, y datos que la Coordinación agrega a los comités tutorales de pos_comites (migración 053): el protocolo registrado
-- ante la Secretaría de Ciencias y la cuenta de cada integrante. Repetible. Solo estructura.

CREATE TABLE IF NOT EXISTS pos_programa_sinodo (
  programa_id smallint unsigned NOT NULL,
  previo_director tinyint(1) NOT NULL DEFAULT 1,
  previo_codirector tinyint(1) NOT NULL DEFAULT 1,
  previo_tutor tinyint(1) NOT NULL DEFAULT 1,
  definitivo_director tinyint(1) NOT NULL DEFAULT 1,
  definitivo_codirector tinyint(1) NOT NULL DEFAULT 1,
  definitivo_tutor tinyint(1) NOT NULL DEFAULT 1,
  previo_max tinyint unsigned DEFAULT NULL,
  definitivo_max tinyint unsigned DEFAULT NULL,
  actualizado_por int unsigned DEFAULT NULL,
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (programa_id),
  CONSTRAINT fk_pos_prog_sinodo_programa FOREIGN KEY (programa_id) REFERENCES programas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_comites ADD COLUMN protocolo_ruta VARCHAR(255) NULL, ADD COLUMN protocolo_huella CHAR(64) NULL, ADD COLUMN protocolo_por INT UNSIGNED NULL, ADD COLUMN protocolo_en DATETIME NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_comites' AND COLUMN_NAME = 'protocolo_ruta');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_comite_miembros ADD COLUMN usuario_id INT UNSIGNED NULL AFTER profesor_id, ADD KEY idx_pos_comite_miembro_usuario (usuario_id), ADD CONSTRAINT fk_pos_comite_miembro_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_comite_miembros' AND COLUMN_NAME = 'usuario_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/100_garabato_guardado.sql
-- ------------------------------------------------------------------------------------------------------------
-- Garabato guardado de quienes firman muchos documentos (coordinadores de carrera, Subdirector Académico, Director,
-- coordinación de posgrado): se dibuja una vez y se reutiliza. El trazo se guarda cifrado (App\Core\Cifrado), nunca en claro.
-- Repetible. Solo estructura.
CREATE TABLE IF NOT EXISTS usuario_garabatos (
  usuario_id int unsigned NOT NULL,
  png mediumtext NOT NULL,
  actualizado_en timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_usuario_garabato_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/101_posgrado_sinodo_reglas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Posgrado: regla de operación de los planes curriculares sobre el sínodo. En MCI, DCI, DCTBC y MIAA solo puede ser
-- propietario el director o el codirector, no ambos; en MICS y MMT pueden estar los dos. Repetible: la regla se carga solo al crear la columna, para no pisar lo que la Coordinación cambie después en Configuración.

SET @regla_nueva = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_programa_sinodo' AND COLUMN_NAME = 'solo_uno_director');
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pos_programa_sinodo ADD COLUMN solo_uno_director TINYINT(1) NOT NULL DEFAULT 0 AFTER definitivo_tutor', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pos_programa_sinodo' AND COLUMN_NAME = 'solo_uno_director');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT IGNORE INTO pos_programa_sinodo (programa_id)
SELECT id FROM programas WHERE nivel = 'posgrado' AND siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA', 'MICS', 'MMT');

UPDATE pos_programa_sinodo s JOIN programas p ON p.id = s.programa_id
   SET s.solo_uno_director = IF(p.siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA'), 1, 0)
 WHERE @regla_nueva = 1 AND p.nivel = 'posgrado' AND p.siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA', 'MICS', 'MMT');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/102_consejos_redacciones_preparadas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Redacciones preparadas del acuerdo del Consejo Académico: antes de la sesión se escribe, caso por caso, cómo quedaría el acuerdo si se avala,
-- si se avala con condición o si no se avala. En la sesión, al elegir la decisión, el cuadro del acuerdo se llena con esa redacción y se
-- edita en pleno; lo que se guarda en la sesión (acuerdo_academico) es la respuesta definitiva y no toca estas redacciones.
-- Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE consejos_asuntos ADD COLUMN redac_avala TEXT NULL", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'redac_avala');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE consejos_asuntos ADD COLUMN redac_no_avala TEXT NULL", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'redac_no_avala');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE consejos_asuntos ADD COLUMN redac_condiciona TEXT NULL", 'DO 0')
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'consejos_asuntos' AND COLUMN_NAME = 'redac_condiciona');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/103_planes_de_estudio.sql
-- ------------------------------------------------------------------------------------------------------------
-- Planes de estudio de las licenciaturas (menú Documentos → Planes de estudio): plan curricular, asignaturas por periodo y los
-- documentos de cada una (programa de estudios, guía de evaluación, guía pedagógica, guion instruccional…).
-- Los PDF viven en storage/planes/ y el contenido se carga con tools/planes/cargar.py (docs/PLANES_DE_ESTUDIO.md). Repetible.

CREATE TABLE IF NOT EXISTS plan_estudios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programa_id SMALLINT UNSIGNED NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL COMMENT 'Año de aprobación del plan',
  creditos SMALLINT UNSIGNED NULL,
  vigente TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_plan (programa_id, anio),
  CONSTRAINT fk_plan_programa FOREIGN KEY (programa_id) REFERENCES programas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS plan_asignaturas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  periodo TINYINT UNSIGNED NOT NULL,
  optativa TINYINT(1) NOT NULL DEFAULT 0,
  linea VARCHAR(80) NULL COMMENT 'Línea de acentuación de las optativas',
  orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_asignatura (plan_id, nombre),
  CONSTRAINT fk_asignatura_plan FOREIGN KEY (plan_id) REFERENCES plan_estudios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS plan_documentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  asignatura_id INT UNSIGNED NULL COMMENT 'NULL: documento del plan completo',
  tipo VARCHAR(30) NOT NULL COMMENT 'Clave de App\\Modules\\Planes\\Planes::TIPOS',
  titulo VARCHAR(200) NOT NULL,
  archivo VARCHAR(255) NOT NULL COMMENT 'Ruta dentro de storage/',
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  paginas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  sha256 CHAR(64) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_archivo (archivo),
  KEY ix_asignatura (asignatura_id, tipo),
  CONSTRAINT fk_documento_plan FOREIGN KEY (plan_id) REFERENCES plan_estudios (id) ON DELETE CASCADE,
  CONSTRAINT fk_documento_asignatura FOREIGN KEY (asignatura_id) REFERENCES plan_asignaturas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/104_planes_anteriores.sql
-- ------------------------------------------------------------------------------------------------------------
-- Planes de estudio anteriores (menú Documentos → Planes de estudio): un plan con nombre no vigente se muestra aparte,
-- con un selector de plan, para no revolver sus programas con los del plan vigente. Repetible.

-- Columna nombre: nombre del plan anterior (Plan F2 (2004)…); NULL en el vigente.
SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'plan_estudios' AND column_name = 'nombre'),
  'ALTER TABLE plan_estudios ADD COLUMN nombre VARCHAR(80) NULL AFTER anio', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/126_perfil_whatsapp.sql
-- ------------------------------------------------------------------------------------------------------------
-- WhatsApp opcional de alumnado y profesorado («Mi perfil»), solo para notificaciones académicas. El número se guarda
-- cifrado (App\Core\Cifrado, contexto usuario_whatsapp.numero#<usuario_id>); borrarlo elimina la fila y, con ella, el consentimiento. Solo estructura. Repetible.

CREATE TABLE IF NOT EXISTS usuario_whatsapp (
  usuario_id INT UNSIGNED NOT NULL,
  numero VARCHAR(255) NOT NULL,
  acepta_en DATETIME NOT NULL,   -- cuándo aceptó recibir notificaciones académicas por WhatsApp
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_usuario_whatsapp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/129_firma_lugar_y_correccion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Lugar de la firma autógrafa: recuadro que elige cada firmante en «Firmas de documentos» (por documento) y recuadro de un oficio cuya
-- firma se corrigió. JSON en puntos PDF: página desde 0; x, y desde la esquina superior izquierda; w, h. NULL = lugar de siempre.
-- Solo estructura. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_autografas ADD COLUMN area VARCHAR(160) DEFAULT NULL AFTER posicion', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_autografas' AND COLUMN_NAME = 'area');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD COLUMN firma_caja VARCHAR(160) DEFAULT NULL AFTER tipo_firma', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND COLUMN_NAME = 'firma_caja');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/130_acuerdos_evaluacion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Acuerdos de evaluación (docs/ACUERDOS_DE_EVALUACION.md): grupos de clase, alumnos que se unen con código, acuerdo con sus rubros, sesiones y
-- asistencias, QR del alumno por semestre y justificantes. Solo estructura. Repetible.
-- En Firmas: plazo de la solicitud (vence_en, estado «vencida») y recuadro sugerido de cada firmante (area, JSON en puntos PDF).

CREATE TABLE IF NOT EXISTS gru_grupos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  profesor_id INT UNSIGNED NOT NULL,
  periodo CHAR(6) NOT NULL COMMENT 'Semestre del calendario escolar, p. ej. 2027-A',
  programa VARCHAR(12) NOT NULL COMMENT 'Siglas del programa',
  nivel ENUM('licenciatura','posgrado') NOT NULL DEFAULT 'licenciatura',
  clave VARCHAR(20) NOT NULL DEFAULT '',
  materia VARCHAR(160) NOT NULL,
  grupo VARCHAR(20) NOT NULL,
  codigo CHAR(6) CHARACTER SET ascii NOT NULL,
  abierto TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Recibe solicitudes con el código',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_codigo (codigo),
  UNIQUE KEY uq_gru_grupo (profesor_id, periodo, programa, materia, grupo),
  KEY idx_gru_periodo (periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_alumnos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grupo_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  estado ENUM('pendiente','aceptado','rechazado') NOT NULL DEFAULT 'pendiente',
  solicitado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_alumno (grupo_id, usuario_id),
  KEY idx_gru_alumno_usuario (usuario_id, estado),
  CONSTRAINT fk_gru_alumno_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_acuerdos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grupo_id INT UNSIGNED NOT NULL,
  version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  modo ENUM('libre','plataforma','pdf') NOT NULL COMMENT 'libre: archivo sin firma. plataforma: con rubros, a firma. pdf: archivo propio, a firma',
  notas TEXT NULL,
  archivo VARCHAR(255) NULL,
  nombre_archivo VARCHAR(200) NULL,
  solicitud_id INT UNSIGNED NULL COMMENT 'firma_solicitudes.id',
  recuadros SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Lugares de las hojas de firmas',
  vigente TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_acuerdo (grupo_id, version),
  KEY idx_gru_acuerdo_solicitud (solicitud_id),
  CONSTRAINT fk_gru_acuerdo_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_rubros (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  acuerdo_id INT UNSIGNED NOT NULL,
  orden TINYINT UNSIGNED NOT NULL,
  rubro VARCHAR(120) NOT NULL,
  descripcion VARCHAR(600) NOT NULL DEFAULT '',
  valor DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_gru_rubro (acuerdo_id, orden),
  CONSTRAINT fk_gru_rubro_acuerdo FOREIGN KEY (acuerdo_id) REFERENCES gru_acuerdos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_sesiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grupo_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  hora TIME NOT NULL,
  modalidad ENUM('presencial','teams') NOT NULL DEFAULT 'presencial',
  tema VARCHAR(160) NOT NULL DEFAULT '',
  huella CHAR(64) CHARACTER SET ascii NULL COMMENT 'SHA-256 del reporte de Teams, para no importarlo dos veces',
  creado_por INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gru_sesion_huella (grupo_id, huella),
  KEY idx_gru_sesion (grupo_id, fecha),
  CONSTRAINT fk_gru_sesion_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_asistencias (
  sesion_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  metodo ENUM('qr','manual','teams') NOT NULL,
  minutos SMALLINT UNSIGNED NULL,
  registrado_por INT UNSIGNED NOT NULL,
  registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (sesion_id, usuario_id),
  KEY idx_gru_asistencia_usuario (usuario_id),
  CONSTRAINT fk_gru_asistencia_sesion FOREIGN KEY (sesion_id) REFERENCES gru_sesiones (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_qr (
  usuario_id INT UNSIGNED NOT NULL,
  periodo CHAR(6) NOT NULL,
  codigo CHAR(12) CHARACTER SET ascii NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id, periodo),
  UNIQUE KEY uq_gru_qr (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_justificantes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  alumno_id INT UNSIGNED NOT NULL,
  serie VARCHAR(40) NOT NULL COMMENT 'Área que resuelve (App\\Modules\\Oficios\\Services\\Areas)',
  origen ENUM('solicitud','emitido') NOT NULL DEFAULT 'solicitud',
  caso ENUM('institucional','externo','salud') NOT NULL,
  evento VARCHAR(200) NOT NULL DEFAULT '' COMMENT 'Nombre del evento o institución de salud',
  inicio DATE NOT NULL,
  fin DATE NOT NULL,
  descripcion TEXT NULL COMMENT 'Cifrado',
  estado ENUM('solicitado','por_subsanar','aprobado','negado') NOT NULL DEFAULT 'solicitado',
  negativa TEXT NULL COMMENT 'Cifrado: explicación de la primera negativa',
  negativa_final TEXT NULL COMMENT 'Cifrado: explicación de la negativa definitiva',
  negado_en DATETIME NULL,
  subsanacion TEXT NULL COMMENT 'Cifrado: lo que aclaró el alumno',
  subsanado_en DATETIME NULL,
  responder_antes DATE NULL,
  resuelto_por INT UNSIGNED NULL,
  resuelto_en DATETIME NULL,
  oficio_id INT UNSIGNED NULL COMMENT 'ofs_oficios.id',
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_gru_jus_alumno (alumno_id, estado, inicio, fin),
  KEY idx_gru_jus_serie (serie, estado),
  KEY idx_gru_jus_oficio (oficio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_justificante_archivos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  justificante_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  ruta VARCHAR(255) NOT NULL COMMENT 'Archivo cifrado en storage/',
  tipo VARCHAR(40) NOT NULL,
  bytes INT UNSIGNED NOT NULL,
  etapa ENUM('solicitud','subsanacion') NOT NULL DEFAULT 'solicitud',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_gru_jus_archivo (justificante_id),
  CONSTRAINT fk_gru_jus_archivo FOREIGN KEY (justificante_id) REFERENCES gru_justificantes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS gru_justificante_avisos (
  justificante_id INT UNSIGNED NOT NULL,
  grupo_id INT UNSIGNED NOT NULL,
  enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (justificante_id, grupo_id),
  CONSTRAINT fk_gru_jus_aviso FOREIGN KEY (justificante_id) REFERENCES gru_justificantes (id) ON DELETE CASCADE,
  CONSTRAINT fk_gru_jus_aviso_grupo FOREIGN KEY (grupo_id) REFERENCES gru_grupos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_solicitudes ADD COLUMN vence_en DATETIME DEFAULT NULL AFTER paso_actual', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_solicitudes' AND COLUMN_NAME = 'vence_en');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE firma_solicitudes MODIFY COLUMN estado ENUM(''en_ruta'',''completada'',''rechazada'',''cancelada'',''vencida'') NOT NULL DEFAULT ''en_ruta''', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_solicitudes' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE NOT LIKE '%vencida%');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE firma_firmantes ADD COLUMN area VARCHAR(160) DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_firmantes' AND COLUMN_NAME = 'area');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/131_mcp_solicitudes.sql
-- ------------------------------------------------------------------------------------------------------------
-- Solicitudes de llave MCP (docs/MCP.md, «Llaves»): la persona la pide en Herramientas, la administración o la Subdirección Académica la aprueba y ella
-- misma genera su llave. La última solicitud de cada persona dice si puede tener llave. Solo estructura. Repetible.

CREATE TABLE IF NOT EXISTS mcp_solicitudes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  motivo VARCHAR(400) NOT NULL DEFAULT '',
  estado ENUM('pendiente','aprobada','negada','retirada') NOT NULL DEFAULT 'pendiente',
  nota VARCHAR(400) DEFAULT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_por INT UNSIGNED DEFAULT NULL,
  resuelto_en DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_mcp_solicitud_usuario (usuario_id, id),
  KEY idx_mcp_solicitud_estado (estado),
  CONSTRAINT fk_mcp_solicitud_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_mcp_solicitud_resuelve FOREIGN KEY (resuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/132_mis_clases.sql
-- ------------------------------------------------------------------------------------------------------------
-- «Mis clases» (docs/MIS_CLASES.md): horario del grupo, temas del programa de estudios, planeación didáctica por semanas
-- (la de la Facultad y la de cada profesor), exámenes con fecha y hora, tema visto en cada sesión, calificaciones de parciales
-- que registra el alumno, evidencias del curso y disponibilidad para el próximo semestre. Repetible.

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

-- ------------------------------------------------------------------------------------------------------------
-- migrations/133_pagos_examenes.sql
-- ------------------------------------------------------------------------------------------------------------
-- «Pagos de exámenes» (docs/PAGOS_EXAMENES.md): exámenes extraordinarios pagados, por periodo y por corte, ya sumados por
-- carrera, profesor y materia. Sale del reporte de referencias de Servicios Escolares; aquí no se guarda ningún dato de alumnos:
-- de cada pago solo queda una huella de su referencia, para que un corte posterior no lo vuelva a contar. Repetible.

CREATE TABLE IF NOT EXISTS pex_periodos (
  periodo VARCHAR(8) NOT NULL PRIMARY KEY COMMENT '2026B, 2027A…',
  costo_unitario DECIMAL(8,2) NOT NULL DEFAULT 69.50 COMMENT 'Lo que recibe el profesor por examen',
  centro_costo VARCHAR(30) NOT NULL DEFAULT '',
  proyecto VARCHAR(30) NOT NULL DEFAULT '',
  elaboro VARCHAR(160) NOT NULL DEFAULT '',
  autorizo VARCHAR(160) NOT NULL DEFAULT '',
  cotejo VARCHAR(160) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Un corte es una carga del reporte: trae solo los pagos que no estaban en los cortes anteriores del periodo.
CREATE TABLE IF NOT EXISTS pex_cortes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  periodo VARCHAR(8) NOT NULL,
  numero SMALLINT UNSIGNED NOT NULL,
  fecha DATE NULL COMMENT 'Fecha del formato. NULL: la del día en que se descarga',
  folio VARCHAR(40) NOT NULL DEFAULT '',
  examenes INT UNSIGNED NOT NULL DEFAULT 0,
  repetidos INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Pagos del archivo que ya estaban en un corte anterior',
  otros_conceptos INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Pagos del archivo que no eran extraordinarios',
  sin_profesor INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Extraordinarios sin profesor en el reporte, quedan para un corte posterior',
  cargado_por INT UNSIGNED NULL,
  cargado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pex_corte (periodo, numero),
  CONSTRAINT fk_pex_corte_periodo FOREIGN KEY (periodo) REFERENCES pex_periodos (periodo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS pex_renglones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  corte_id INT UNSIGNED NOT NULL,
  carrera VARCHAR(8) NOT NULL COMMENT 'ICI, ICO, IEL, IME, ISES, IIA u OTR',
  profesor VARCHAR(160) NOT NULL,
  materia VARCHAR(200) NOT NULL,
  cantidad SMALLINT UNSIGNED NOT NULL,
  KEY ix_pex_renglon (corte_id, carrera, profesor),
  CONSTRAINT fk_pex_renglon_corte FOREIGN KEY (corte_id) REFERENCES pex_cortes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Huella de cada pago ya incluido en un corte (16 caracteres del SHA-256 de «periodo|referencia»). No identifica al alumno.
CREATE TABLE IF NOT EXISTS pex_pagos (
  periodo VARCHAR(8) NOT NULL,
  huella CHAR(16) CHARACTER SET ascii NOT NULL,
  corte_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (periodo, huella),
  KEY ix_pex_pago_corte (corte_id),
  CONSTRAINT fk_pex_pago_corte FOREIGN KEY (corte_id) REFERENCES pex_cortes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/134_pagos_examenes_tipos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Pagos de exámenes: tres tipos de examen, cada uno con su costo y su cuaderno (docs/PAGOS_EXAMENES.md).
-- E extraordinario, T título de suficiencia, S título de suficiencia de segundo curso. Repetible.
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pex_renglones ADD COLUMN tipo CHAR(1) CHARACTER SET ascii NOT NULL DEFAULT 'E' COMMENT 'E extraordinario, T titulo de suficiencia, S titulo de segundo curso' AFTER corte_id", 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pex_renglones' AND COLUMN_NAME = 'tipo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pex_periodos ADD COLUMN costo_titulo DECIMAL(8,2) NOT NULL DEFAULT 0 COMMENT 'Pago por examen a titulo de suficiencia' AFTER costo_unitario", 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pex_periodos' AND COLUMN_NAME = 'costo_titulo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pex_periodos ADD COLUMN costo_segundo DECIMAL(8,2) NOT NULL DEFAULT 0 COMMENT 'Pago por examen a titulo de suficiencia de segundo curso' AFTER costo_titulo", 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pex_periodos' AND COLUMN_NAME = 'costo_segundo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/135_departamento_de_contabilidad.sql
-- ------------------------------------------------------------------------------------------------------------
-- Departamento de Contabilidad como dependencia, para asignar ahí a su titular y darle «Pagos de exámenes». Repetible.

INSERT INTO departamentos (id, clave, nombre, area_id, origen_mo)
SELECT m.id, 'departamento_de_contabilidad', 'Departamento de Contabilidad',
       (SELECT area_id FROM departamentos WHERE clave = 'subdireccion_administrativa' LIMIT 1), 'Alta en la plataforma (dic 2026)'
FROM (SELECT MAX(id) + 1 AS id FROM departamentos) m
WHERE NOT EXISTS (SELECT 1 FROM departamentos WHERE clave = 'departamento_de_contabilidad');

-- ------------------------------------------------------------------------------------------------------------
-- migrations/136_pagos_examenes_fechas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Pagos de exámenes por intervalo de fechas (docs/PAGOS_EXAMENES.md): cada pago guarda su tipo, carrera, profesor, materia y
-- la fecha de pago del reporte. Ningún dato del alumno. pex_renglones (sumas por carga) deja de usarse. Repetible.
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pex_pagos ADD COLUMN tipo CHAR(1) CHARACTER SET ascii NOT NULL DEFAULT 'E', ADD COLUMN carrera VARCHAR(8) NOT NULL DEFAULT 'OTR', ADD COLUMN profesor VARCHAR(160) NOT NULL DEFAULT '', ADD COLUMN materia VARCHAR(200) NOT NULL DEFAULT '', ADD COLUMN fecha_pago DATE NULL COMMENT 'Fecha de pago del reporte', ADD KEY ix_pex_pago_fecha (periodo, fecha_pago)", 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pex_pagos' AND COLUMN_NAME = 'fecha_pago');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/137_avisos_de_firma.sql
-- ------------------------------------------------------------------------------------------------------------
-- Avisos por correo de «te toca firmar» (docs/FIRMAS_UNICA.md, «Aviso por correo»): registro de lo enviado y de lo retenido por vacaciones.
-- Solo guarda la cuenta, el título y la ruta; ningún contenido del documento. Repetible.
CREATE TABLE IF NOT EXISTS avisos_firma (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT NOT NULL,
  origen VARCHAR(20) CHARACTER SET ascii NOT NULL,
  titulo VARCHAR(200) NOT NULL,
  pide VARCHAR(160) NOT NULL DEFAULT '',
  ruta VARCHAR(200) NOT NULL,
  estado ENUM('retenido','enviando','enviado','fallido','omitido') NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviado_en DATETIME NULL,
  KEY ix_aviso_firma_persona (usuario_id, origen, estado),
  KEY ix_aviso_firma_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una misma firma puede ir en varios lugares del PDF: `area` guarda un recuadro {p,x,y,w,h} o una lista de ellos.
SET @s = (SELECT IF(COUNT(*) = 1, 'ALTER TABLE firma_autografas MODIFY COLUMN area TEXT DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'firma_autografas' AND COLUMN_NAME = 'area' AND DATA_TYPE = 'varchar');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/138_correos_retenidos.sql
-- ------------------------------------------------------------------------------------------------------------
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

-- ------------------------------------------------------------------------------------------------------------
-- migrations/139_examenes_en_linea.sql
-- ------------------------------------------------------------------------------------------------------------
-- Exámenes de titulación y de grado en línea: autorizaciones por trámite (docs/EXAMENES_PERIODO_Y_MODALIDAD.md). El motivo puede hablar de la
-- situación personal de quien se gradúa: se guarda cifrado (App\Core\Cifrado). Repetible.
CREATE TABLE IF NOT EXISTS exa_en_linea (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nivel ENUM('licenciatura','posgrado') NOT NULL,
  tramite_id INT UNSIGNED NOT NULL COMMENT 'tit_tramites.id o pos_tramites.id, según el nivel',
  examen ENUM('previo','definitivo') NOT NULL,
  motivo TEXT NOT NULL,
  autorizado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  retirado_por INT UNSIGNED NULL,
  retirado_en DATETIME NULL,
  KEY ix_exa_en_linea (nivel, tramite_id, examen, retirado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/140_vocal_a_distancia.sql
-- ------------------------------------------------------------------------------------------------------------
-- Examen de grado con un vocal a distancia (Art. 67 Bis del Reglamento de los Estudios Avanzados): además de «todo en línea», la
-- autorización por trámite puede ser para un solo vocal. docs/EXAMENES_PERIODO_Y_MODALIDAD.md. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE exa_en_linea ADD COLUMN vocal_correo VARCHAR(190) NULL COMMENT ''si tiene valor, solo este vocal participa a distancia'' AFTER motivo, ADD COLUMN vocal_nombre VARCHAR(160) NULL AFTER vocal_correo, ADD COLUMN plataforma VARCHAR(80) NULL AFTER vocal_nombre, ADD COLUMN solicitado_el DATE NULL AFTER plataforma', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exa_en_linea' AND COLUMN_NAME = 'vocal_correo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/141_alerta_de_asistencia.sql
-- ------------------------------------------------------------------------------------------------------------
-- Mis clases: aviso al alumno cuando baja del mínimo de asistencia (se avisa una vez por descenso) y relación de asistencia del grupo
-- enviada a firma del profesor. docs/MIS_CLASES.md, «Alerta temprana» y «Relación de asistencia». Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_alumnos ADD COLUMN aviso_asistencia TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = ya se le avisó que está abajo del mínimo de asistencia''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_alumnos' AND COLUMN_NAME = 'aviso_asistencia');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_grupos ADD COLUMN relacion_solicitud_id INT UNSIGNED NULL COMMENT ''última relación de asistencia enviada a firma (firma_solicitudes.id)''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_grupos' AND COLUMN_NAME = 'relacion_solicitud_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/143_sin_catalogo_de_grupos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Mis clases: los grupos se eligen de las asignaturas de los planes de estudio vigentes; el catálogo de grupos de la migración 142
-- (retirada) ya no se usa. Solo traía copia de los grupos que ya existían. docs/MIS_CLASES.md. Repetible.

DROP TABLE IF EXISTS cls_grupos_catalogo;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/144_anotacion_de_sesion.sql
-- ------------------------------------------------------------------------------------------------------------
-- Mis clases: la anotación del profesor se escribe al pasar lista, junto al tema visto, y ya no en la planeación didáctica.
-- docs/MIS_CLASES.md. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_sesiones ADD COLUMN nota VARCHAR(300) NOT NULL DEFAULT '''' COMMENT ''anotación del profesor sobre la sesión (faltó tiempo, sobró, etc.)''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_sesiones' AND COLUMN_NAME = 'nota');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/145_parciales_del_grupo.sql
-- ------------------------------------------------------------------------------------------------------------
-- Mis clases: cada grupo decide cuántos exámenes parciales aplica (dos por omisión) y en qué semana va cada uno; por eso el tipo de
-- examen deja de ser una lista cerrada de dos. docs/MIS_CLASES.md. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE gru_grupos ADD COLUMN parciales TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT ''número de exámenes parciales del grupo''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gru_grupos' AND COLUMN_NAME = 'parciales');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
ALTER TABLE cls_examenes MODIFY tipo VARCHAR(12) NOT NULL COMMENT 'parcial1, parcial2, …';
ALTER TABLE cls_calificaciones MODIFY tipo VARCHAR(12) NOT NULL COMMENT 'parcial1, parcial2, …';

-- ------------------------------------------------------------------------------------------------------------
-- migrations/146_acreditaciones_comision_y_cedulas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Acreditaciones, etapa 2b: la comisión anual de la carrera ante los HH. Consejos (un oficio por carrera, organismo y año, y su
-- constancia de cumplimiento) y las cédulas del organismo capturadas como registros por periodo. Repetible.

CREATE TABLE IF NOT EXISTS acr_comisiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programa_id INT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  anio SMALLINT UNSIGNED NOT NULL,
  estado ENUM('enviada','aprobada','cumplida','constancia') NOT NULL DEFAULT 'enviada',
  solicitud_asignacion_id INT UNSIGNED NULL,
  firma_comision_id INT UNSIGNED NULL,
  solicitud_cumplimiento_id INT UNSIGNED NULL,
  firma_constancia_id INT UNSIGNED NULL,
  enviada_por INT UNSIGNED NOT NULL,
  enviada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aprobada_por INT UNSIGNED NULL,
  aprobada_en DATETIME NULL,
  UNIQUE KEY uq_acr_comision (programa_id, perfil, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
CREATE TABLE IF NOT EXISTS acr_cedulas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programa_id INT UNSIGNED NOT NULL,
  perfil VARCHAR(40) NOT NULL,
  cedula VARCHAR(20) NOT NULL,
  periodo CHAR(5) NOT NULL,
  datos MEDIUMTEXT NOT NULL COMMENT 'JSON: lista de registros, cada uno con un valor por campo de la cédula',
  estado ENUM('borrador','cerrada','validada','observada') NOT NULL DEFAULT 'borrador',
  capturada_por INT UNSIGNED NOT NULL,
  capturada_papel VARCHAR(20) NOT NULL DEFAULT '',
  cerrada_en DATETIME NULL,
  revisada_por INT UNSIGNED NULL,
  revisada_en DATETIME NULL,
  observacion VARCHAR(500) NOT NULL DEFAULT '',
  actualizada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_acr_cedula (programa_id, perfil, cedula, periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/147_ayuda_videos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Enlaces a los videos de los tutoriales en YouTube, por indirección con token no adivinable (migración repetible).
-- La ayuda, las páginas del sitio y el PDF enlazan a /ayuda/video/<token>, donde el token es una cadena alfanumérica
-- aleatoria (no el número de guía), para que nadie abra el video de otra guía adivinando la dirección. La tabla guarda,
-- por guía, su token fijo y la URL real de YouTube, que puede cambiar al re-subir el video sin tocar páginas ni el PDF.
-- Si no hay URL, la redirección muestra «video en preparación». El servicio tolera que la tabla aún no exista.
CREATE TABLE IF NOT EXISTS ayuda_videos (
  guia           VARCHAR(16)  NOT NULL PRIMARY KEY,
  token          VARCHAR(32)  NOT NULL,
  titulo         VARCHAR(255) NOT NULL DEFAULT '',
  url            TEXT         NULL,
  actualizado_en DATETIME     NULL,
  UNIQUE KEY uk_ayuda_videos_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/148_pagos_examenes_profesor.sql
-- ------------------------------------------------------------------------------------------------------------
-- «Mis pagos de exámenes» (docs/PAGOS_EXAMENES.md): el profesor ve lo suyo por periodo y qué alumnos pagaron. De cada pago se
-- guarda el nombre del alumno, cifrado. pex_profesores dice de qué ficha del directorio es cada nombre del reporte; una persona
-- autorizada lo confirma y sin esa confirmación el profesor no ve nada. Repetible.
SET @s = (SELECT IF(COUNT(*) = 0, "ALTER TABLE pex_pagos ADD COLUMN alumno VARCHAR(600) CHARACTER SET ascii NULL COMMENT 'Nombre del alumno, cifrado (pex_pagos.alumno)', ADD KEY ix_pex_pago_profesor (profesor)", 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pex_pagos' AND COLUMN_NAME = 'alumno');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS pex_profesores (
  nombre VARCHAR(160) NOT NULL PRIMARY KEY COMMENT 'Como viene en el reporte',
  profesor_id INT UNSIGNED NOT NULL,
  confirmado_por INT UNSIGNED NULL,
  confirmado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_pex_profesor (profesor_id),
  CONSTRAINT fk_pex_profesor_ficha FOREIGN KEY (profesor_id) REFERENCES profesores (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/149_correos_alumnos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Relación entre el correo institucional de cada alumno y su número de cuenta, para registrarlo solo al verificar el correo
-- (docs/PADRON_ALUMNOS.md, «Número de cuenta por correo»). Solo índices ciegos: ni el correo ni el número se guardan aquí en claro;
-- el número se lee del padrón, que ya está cifrado. Solo estructura. Repetible.

CREATE TABLE IF NOT EXISTS alumnos_correos (
  correo_indice CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY COMMENT 'Índice ciego del buzón (uaemex.mx y alumno.uaemex.mx son el mismo)',
  cuenta_indice CHAR(64) CHARACTER SET ascii NOT NULL COMMENT 'El mismo índice de alumnos_padron.cuenta_indice',
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_alumno_correo_cuenta (cuenta_indice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/150_correos_de_avisos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Correo que acompaña a una notificación de Traza FI cuando a alguien le toca hacer algo (App\Core\CorreoAviso, docs/GUIA_MODULOS.md):
-- cola con espera en vacaciones y al llegar al tope diario, y conteo por hora de lo que sale de la cuenta de correo. Solo estructura. Repetible.

CREATE TABLE IF NOT EXISTS avisos_correo (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  notificacion_id BIGINT UNSIGNED NOT NULL,
  estado ENUM('pendiente','enviando','enviado','omitido','fallido') NOT NULL DEFAULT 'pendiente',
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resuelto_en DATETIME NULL,
  UNIQUE KEY uq_aviso_correo (notificacion_id),
  KEY ix_aviso_correo_estado (estado, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS correos_conteo (
  hora DATETIME NOT NULL PRIMARY KEY COMMENT 'Inicio de la hora',
  enviados INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Destinatarios de los correos que aceptó el proveedor'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/151_asuntos_oficio_por_qr.sql
-- ------------------------------------------------------------------------------------------------------------
-- Casos del cuaderno con QR (docs/CASOS_DEL_CUADERNO.md): la persona del caso envía su oficio desde el QR de la hoja y ve el seguimiento.
-- Solo estructura; las huellas de los folios impresos se cargan con tools/sa/registrar_folios.py. Repetible.

CREATE TABLE IF NOT EXISTS asunto_expediente_personas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  expediente_id BIGINT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  estado ENUM('por_confirmar','confirmada','descartada') NOT NULL DEFAULT 'por_confirmar',
  resuelto_por INT UNSIGNED NULL,
  resuelto_en DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_asunto_persona (expediente_id, usuario_id),
  KEY ix_asunto_persona_usuario (usuario_id),
  CONSTRAINT fk_asunto_persona_expediente FOREIGN KEY (expediente_id) REFERENCES asunto_expedientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_asunto_persona_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asunto_folios_impresos (
  oficina VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 del folio, que no se guarda',
  registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (oficina, huella)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- reservada = 1: solo la ve quien gestiona el caso.
SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_avances' AND column_name = 'reservada'),
  'ALTER TABLE asunto_expediente_avances ADD COLUMN reservada TINYINT(1) NOT NULL DEFAULT 0', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'asunto_expediente_archivos' AND column_name = 'reservada'),
  'ALTER TABLE asunto_expediente_archivos ADD COLUMN reservada TINYINT(1) NOT NULL DEFAULT 0', 'DO 0'
); PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/152_ayuda_videos_vertical.sql
-- ------------------------------------------------------------------------------------------------------------
-- Segundo enlace por tutorial: el video vertical, para celular (migración repetible).
-- «url» queda como el horizontal (computadora). La dirección /ayuda/video/<token> elige según el dispositivo.
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ayuda_videos ADD COLUMN url_vertical TEXT NULL AFTER url', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ayuda_videos' AND COLUMN_NAME = 'url_vertical');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/153_oficios_series_comision_constancia.sql
-- ------------------------------------------------------------------------------------------------------------
-- Comisiones (SA/COM) y constancias (SA/CONST) de la Subdirección con numeración propia: el mismo número puede existir en ACAD/FI, SA/COM y
-- SA/CONST del mismo año. La unicidad pasa del número suelto al folio completo, que ya incluye la serie y el año.
-- Solo estructura. Repetible.

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_oficios ADD UNIQUE KEY uq_ofs_folio (serie, numero_texto)', 'DO 0')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND INDEX_NAME = 'uq_ofs_folio');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE ofs_oficios DROP INDEX uq_ofs_numero, ADD KEY idx_ofs_numero (serie, anio, numero)', 'DO 0')
  FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_oficios' AND INDEX_NAME = 'uq_ofs_numero');
PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/154_oficios_versiones.sql
-- ------------------------------------------------------------------------------------------------------------
-- Borradores compartidos de oficios: versiones del contenido (quién cambió qué) y lo último que vio cada persona. Solo estructura. Repetible.

CREATE TABLE IF NOT EXISTS ofs_versiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  contenido MEDIUMTEXT NOT NULL,                -- JSON cifrado: asunto, destinatario, cuerpo, copias, quién firma y fecha
  creado_en DATETIME NOT NULL,
  actualizado_en DATETIME NOT NULL,             -- los guardados seguidos de una misma persona forman una sola versión
  PRIMARY KEY (id),
  KEY idx_ofs_ver (oficio_id, id),
  CONSTRAINT fk_ofs_ver FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS ofs_vistas (
  oficio_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL DEFAULT 0,   -- última versión que vio (0, la original)
  visto_en DATETIME NOT NULL,
  presente_en DATETIME NULL,                    -- lo tiene abierto en la pantalla de borradores
  PRIMARY KEY (oficio_id, usuario_id),
  CONSTRAINT fk_ofs_vista FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/155_oficios_entregas.sql
-- ------------------------------------------------------------------------------------------------------------
-- Entrega de un oficio firmado a cada persona implicada: a quién le llegó, a quién no y qué falta reintentar. Solo estructura. Repetible.

CREATE TABLE IF NOT EXISTS ofs_entregas (
  oficio_id INT UNSIGNED NOT NULL,
  version CHAR(16) NOT NULL,                    -- inicio de la huella del PDF firmado, para que una sustitución se entregue de nuevo
  clave VARCHAR(80) NOT NULL,                   -- índice ciego del correo o, sin correo, huella del nombre
  nombre VARCHAR(160) NOT NULL,
  estado ENUM('pendiente','enviando','enviado','fallo','sin_correo') NOT NULL DEFAULT 'pendiente',
  avisado TINYINT(1) NOT NULL DEFAULT 0,        -- ya se dejó la notificación en Traza FI
  intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  actualizado_en DATETIME NOT NULL,
  PRIMARY KEY (oficio_id, version, clave),
  CONSTRAINT fk_ofs_entrega FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/156_oficios_externos.sql
-- ------------------------------------------------------------------------------------------------------------
-- Entrega de oficios a personas externas: enlace personal de descarga sin cuenta, entrega por otro medio y aviso agrupado a la Coordinación.
-- Solo estructura. Repetible.

CREATE TABLE IF NOT EXISTS ofs_enlaces (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  oficio_id INT UNSIGNED NOT NULL,
  version CHAR(16) NOT NULL,                    -- inicio de la huella del PDF firmado: con otra versión el enlace deja de entregarlo
  clave VARCHAR(80) NOT NULL,                   -- la misma de ofs_entregas
  nombre VARCHAR(160) NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii NOT NULL,  -- el token solo viaja en el correo
  creado_por INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  anulado_en DATETIME NULL,
  descargas INT UNSIGNED NOT NULL DEFAULT 0,
  primera_descarga DATETIME NULL,
  ultima_descarga DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ofs_enlace (token_hash),
  KEY idx_ofs_enlace (oficio_id, version, clave),
  CONSTRAINT fk_ofs_enlace FOREIGN KEY (oficio_id) REFERENCES ofs_oficios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_entregas MODIFY estado ENUM(''pendiente'',''enviando'',''enviado'',''fallo'',''sin_correo'',''otro_medio'') NOT NULL DEFAULT ''pendiente''', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_entregas' AND COLUMN_NAME = 'estado' AND COLUMN_TYPE LIKE '%otro_medio%');
PREPARE x FROM @s; EXECUTE x; DEALLOCATE PREPARE x;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE ofs_entregas ADD COLUMN aviso_area_en DATETIME NULL AFTER intentos', 'DO 0')
          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ofs_entregas' AND COLUMN_NAME = 'aviso_area_en');
PREPARE x FROM @s; EXECUTE x; DEALLOCATE PREPARE x;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/157_reins_traslapes.sql
-- ------------------------------------------------------------------------------------------------------------
-- Traslapes en altas y bajas (docs/REINSCRIPCIONES.md, «Traslapes»): máximo permitido por carrera y periodo, grupos ofertados con
-- su horario y horario inscrito de cada alumno. Solo estructura: los datos se cargan en Configuración. Repetible.

-- Sin renglón, la carrera no permite traslapes.
CREATE TABLE IF NOT EXISTS reins_traslapes (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  siglas VARCHAR(12) NOT NULL,
  maximo SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Minutos permitidos en cada cruce: 0, 30, 60 o 90',
  cambiado_por INT UNSIGNED NULL,
  cambiado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (periodo_id, siglas),
  CONSTRAINT fk_reins_traslape_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id),
  CONSTRAINT fk_reins_traslape_usuario FOREIGN KEY (cambiado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reins_grupos (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  clave VARCHAR(12) NOT NULL,
  grupo VARCHAR(12) NOT NULL,
  dia TINYINT UNSIGNED NOT NULL COMMENT '1 = lunes … 6 = sábado, 0 = grupo sin horario en el archivo',
  inicio SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Minutos desde las 00:00',
  fin SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  nombre VARCHAR(160) NOT NULL DEFAULT '',
  PRIMARY KEY (periodo_id, clave, grupo, dia, inicio),
  CONSTRAINT fk_reins_grupo_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS reins_horarios (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  cuenta_indice CHAR(64) NOT NULL COMMENT 'Índice ciego del número de cuenta normalizado',
  clases TEXT NOT NULL COMMENT 'Horario inscrito según SICDE, cifrado',
  fecha_dato DATE NOT NULL COMMENT 'Día en que se extrajo de SICDE',
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (periodo_id, cuenta_indice),
  CONSTRAINT fk_reins_horario_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Última carga de cada archivo, sin su contenido.
CREATE TABLE IF NOT EXISTS reins_cargas (
  periodo_id SMALLINT UNSIGNED NOT NULL,
  tipo ENUM('grupos','horarios') NOT NULL,
  fecha_dato DATE NOT NULL,
  registros INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Grupos o alumnos del último archivo',
  cargado_por INT UNSIGNED NULL,
  cargado_en DATETIME NOT NULL,
  PRIMARY KEY (periodo_id, tipo),
  CONSTRAINT fk_reins_carga_periodo FOREIGN KEY (periodo_id) REFERENCES reins_periodos (id),
  CONSTRAINT fk_reins_carga_usuario FOREIGN KEY (cargado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ------------------------------------------------------------------------------------------------------------
-- migrations/158_reins_historial.sql
-- ------------------------------------------------------------------------------------------------------------
-- Asignaturas sugeridas en altas y bajas (docs/REINSCRIPCIONES.md, «Asignaturas sugeridas»): situación de cada asignatura según SICDE,
-- sin calificaciones, y lo que pide cada plan. Solo estructura: el historial se carga en Configuración. Repetible.

CREATE TABLE IF NOT EXISTS reins_historial (
  cuenta_indice CHAR(64) NOT NULL COMMENT 'Índice ciego del número de cuenta normalizado',
  materias TEXT NOT NULL COMMENT 'Por plan: aprobada, reprobada, inscrita o pendiente. Cifrado y sin calificaciones',
  fecha_dato DATE NOT NULL COMMENT 'Día en que se extrajo de SICDE',
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (cuenta_indice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Sin renglón, la seriación del plan no está confirmada y no se dice cuántas optativas faltan.
CREATE TABLE IF NOT EXISTS reins_planes (
  plan_version VARCHAR(20) NOT NULL,
  seriacion_completa TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = reins_ua.seriacion se cotejó con el mapa curricular',
  optativas TINYINT UNSIGNED NULL COMMENT 'Optativas que pide el plan, NULL = sin confirmar',
  PRIMARY KEY (plan_version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- La de Civil 2019 ya estaba en el catálogo y coincide completa con su mapa curricular.
INSERT IGNORE INTO reins_planes (plan_version, seriacion_completa) VALUES ('ICI-F19', 1);


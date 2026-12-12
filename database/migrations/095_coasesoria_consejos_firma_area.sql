-- Titulación de licenciatura (docs/TITULACION.md, docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md):
--  1. La solicitud de aval de coasesoría, en cuanto la firman el asesor y el coasesor, llega sola a la cartera de casos de la
--     Subdirección Académica (consejos_solicitudes con el trámite de origen); el caso y el dictamen se reflejan en el trámite.
--  2. Firma autógrafa (garabato) con área delimitada por quien firma en los formatos con varias firmas: el pasante firma en la
--     misma pantalla que su asesoría (rol «pasante») y su asesoría espera su turno (estado «espera»).
--  3. Recordatorio de documentos devueltos con observaciones (licenciatura y posgrado) hasta que se corrigen.
-- Repetible: solo agrega lo que falta.
SET NAMES utf8mb4;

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

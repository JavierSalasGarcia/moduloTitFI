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

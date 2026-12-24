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

-- Plazo para verificar el correo: 7 días desde la primera vez que la cuenta sin verificar ve el aviso (AccessControl).
-- Repetible. La tabla cuenta_verificacion la crea AccessSchema; si aún no existe, aquí no se hace nada.

SET NAMES utf8mb4;

SET @s = (SELECT IF(
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cuenta_verificacion') = 1
    AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cuenta_verificacion' AND COLUMN_NAME = 'aviso_plazo_en') = 0,
    'ALTER TABLE cuenta_verificacion ADD COLUMN aviso_plazo_en DATETIME NULL', 'DO 0'));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

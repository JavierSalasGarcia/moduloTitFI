-- Donación de libros: la Biblioteca registra el número de cuenta, el nombre y el programa de estudios para el que se hace
-- cada donación (docs/DONACION_LIBROS.md). Una persona puede donar en licenciatura y otra vez en posgrado: cada trámite
-- cuenta solo las donaciones de su nivel. Número de cuenta y nombre se guardan cifrados con App\Core\Cifrado
-- (contextos «lib_donaciones.cuenta» y «lib_donaciones.nombre»). Es repetible.
SET NAMES utf8mb4;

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

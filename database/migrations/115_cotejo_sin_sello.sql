-- El cotejo con el original se registra (quién, cuándo y huella) sin estampar sello ni firma en el PDF. Solo estructura. Repetible.
-- «sello» y «pades» se conservan para los registros anteriores.
SET NAMES utf8mb4;

ALTER TABLE tit_documentos MODIFY cotejo_tipo ENUM('sello','pades','registro') NULL;

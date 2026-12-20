-- Auditorios y salas (docs/ESPACIOS.md): permisos para apartar por función (personal de una dependencia, su titular o la coordinación
-- de un programa) y por correo para quien aún no tiene cuenta. Los de una persona con cuenta siguen en esp_autorizados.
-- Solo estructura. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS esp_permisos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    espacio_id INT UNSIGNED NOT NULL,
    tipo ENUM('departamento','titular','programa','correo') NOT NULL,
    referencia VARCHAR(70) CHARACTER SET ascii NOT NULL COMMENT 'id de la dependencia o del programa, o huella del correo',
    correo_cifrado TEXT NULL,
    creado_por INT UNSIGNED NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_esp_permiso (espacio_id, tipo, referencia),
    CONSTRAINT fk_esp_perm_espacio FOREIGN KEY (espacio_id) REFERENCES esp_espacios (id) ON DELETE CASCADE,
    CONSTRAINT fk_esp_perm_creador FOREIGN KEY (creado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

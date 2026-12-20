-- Correos al alumno cuando la Subdirección Académica cambia sus datos en «Validar registros» (docs/PADRON_ALUMNOS.md): borrador, envío y
-- acuse de recibido. Mensaje, cambios y destinatario van cifrados. Solo estructura y un ajuste. Repetible.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS padron_avisos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id INT UNSIGNED NOT NULL,
    estado ENUM('borrador','enviado','omitido') NOT NULL DEFAULT 'borrador',
    cambios TEXT NOT NULL,
    mensaje TEXT NULL,
    destinatario TEXT NULL,
    copia VARCHAR(255) NULL,
    creado_por INT UNSIGNED NULL,
    firma VARCHAR(255) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    enviado_en DATETIME NULL,
    acuse_en DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_padron_aviso_estado (estado, enviado_en),
    CONSTRAINT fk_padron_aviso_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT fk_padron_aviso_autor FOREIGN KEY (creado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ajustes (clave, valor, descripcion) VALUES
    ('padron_correo_copia', 'academica_fi@uaemex.mx', 'Validar registros: copia de los correos que avisan al alumno de un cambio en sus datos (vacío = sin copia)');

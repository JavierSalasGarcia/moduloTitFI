-- WhatsApp opcional de alumnado y profesorado («Mi perfil»), solo para notificaciones académicas. El número se guarda
-- cifrado (App\Core\Cifrado, contexto usuario_whatsapp.numero#<usuario_id>); borrarlo elimina la fila y, con ella, el consentimiento. Solo estructura. Repetible.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS usuario_whatsapp (
  usuario_id INT UNSIGNED NOT NULL,
  numero VARCHAR(255) NOT NULL,
  acepta_en DATETIME NOT NULL,   -- cuándo aceptó recibir notificaciones académicas por WhatsApp
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (usuario_id),
  CONSTRAINT fk_usuario_whatsapp_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

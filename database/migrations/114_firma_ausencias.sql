-- Firmas y acuses que la administración hizo por otra persona con «Entrar como…» (App\Core\FirmaAusencia). Solo estructura. Repetible.
-- contexto + registro_id señalan la firma en la tabla de su módulo; titular_id es por quien se firmó y admin_id quien lo hizo.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS firma_ausencias (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contexto VARCHAR(40) CHARACTER SET ascii NOT NULL,
  registro_id BIGINT UNSIGNED NOT NULL,
  titular_id INT NOT NULL,
  admin_id INT NOT NULL,
  por_ausencia TINYINT(1) NOT NULL DEFAULT 1,
  sha256 CHAR(64) CHARACTER SET ascii NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_firma_ausencia_registro (contexto, registro_id),
  KEY ix_firma_ausencia_titular (titular_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

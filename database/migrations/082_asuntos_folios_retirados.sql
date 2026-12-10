-- Folios de hojas impresas cuyo caso se eliminó: no se vuelven a abrir.
CREATE TABLE IF NOT EXISTS asunto_folios_retirados (
  oficina VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  folio VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  retirado_por INT UNSIGNED NOT NULL,
  retirado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (oficina, folio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

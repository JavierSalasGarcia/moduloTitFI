-- Exámenes de titulación y de grado en línea: autorizaciones por trámite (docs/EXAMENES_PERIODO_Y_MODALIDAD.md). El motivo puede hablar de la
-- situación personal de quien se gradúa: se guarda cifrado (App\Core\Cifrado). Repetible.
CREATE TABLE IF NOT EXISTS exa_en_linea (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nivel ENUM('licenciatura','posgrado') NOT NULL,
  tramite_id INT UNSIGNED NOT NULL COMMENT 'tit_tramites.id o pos_tramites.id, según el nivel',
  examen ENUM('previo','definitivo') NOT NULL,
  motivo TEXT NOT NULL,
  autorizado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  retirado_por INT UNSIGNED NULL,
  retirado_en DATETIME NULL,
  KEY ix_exa_en_linea (nivel, tramite_id, examen, retirado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

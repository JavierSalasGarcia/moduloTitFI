-- Puestos anotados para personas que aún no tienen cuenta (docs/PUESTOS.md). Cuando la persona se registra y verifica ese correo,
-- Identidad::vincularDatos crea su nombramiento. Se liga solo por correo verificado, nunca por nombre.
-- El correo se guarda cifrado (App\Core\Cifrado) y se busca por su índice ciego. Solo estructura: ningún dato de personas.
-- Repetible: solo crea la tabla si falta.
CREATE TABLE IF NOT EXISTS puestos_pendientes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  departamento_id SMALLINT UNSIGNED NOT NULL,
  cargo ENUM('titular','jefe','coordinador','encargado','secretario','asistente') NOT NULL,
  correo_cifrado TEXT NOT NULL,
  correo_huella CHAR(66) NOT NULL,
  fecha_inicio DATE NOT NULL,
  creado_por INT UNSIGNED NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aplicado_en DATETIME NULL,
  usuario_id INT UNSIGNED NULL,
  cancelado_en DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_puesto_pend_huella (correo_huella, aplicado_en),
  KEY idx_puesto_pend_depto (departamento_id),
  CONSTRAINT fk_puesto_pend_depto FOREIGN KEY (departamento_id) REFERENCES departamentos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

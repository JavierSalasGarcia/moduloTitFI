-- Enlaces a los videos de los tutoriales en YouTube, por indirección con token no adivinable (migración repetible).
-- La ayuda, las páginas del sitio y el PDF enlazan a /ayuda/video/<token>, donde el token es una cadena alfanumérica
-- aleatoria (no el número de guía), para que nadie abra el video de otra guía adivinando la dirección. La tabla guarda,
-- por guía, su token fijo y la URL real de YouTube, que puede cambiar al re-subir el video sin tocar páginas ni el PDF.
-- Si no hay URL, la redirección muestra «video en preparación». El servicio tolera que la tabla aún no exista.
CREATE TABLE IF NOT EXISTS ayuda_videos (
  guia           VARCHAR(16)  NOT NULL PRIMARY KEY,
  token          VARCHAR(32)  NOT NULL,
  titulo         VARCHAR(255) NOT NULL DEFAULT '',
  url            TEXT         NULL,
  actualizado_en DATETIME     NULL,
  UNIQUE KEY uk_ayuda_videos_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

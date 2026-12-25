-- Enlaces a los videos de los tutoriales en YouTube, por clave de guía (migración repetible).
-- La ayuda, las páginas del sitio y el PDF enlazan SIEMPRE a /ayuda/video/<clave> (redirección estable); aquí se guarda
-- la URL real de YouTube, que puede cambiar cuando se vuelve a subir el video. Si no hay URL, la redirección muestra
-- «video en preparación». Así el enlace existe (incluso en el PDF, «como si ya estuviera en YouTube») antes de subirlo.
CREATE TABLE IF NOT EXISTS ayuda_videos (
  clave          VARCHAR(16)  NOT NULL PRIMARY KEY,
  titulo         VARCHAR(255) NOT NULL DEFAULT '',
  url            TEXT         NULL,
  actualizado_en DATETIME     NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

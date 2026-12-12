-- La licenciatura se llama «Ingeniería en Sistemas Energéticos Sustentables» (ISES); la dependencia debe coincidir con el catálogo de
-- Titulación y de la Biblioteca. Se conserva la clave interna. Solo renombra la dependencia. Repetible.
SET NAMES utf8mb4;
UPDATE departamentos
   SET nombre = 'Coordinación de Docencia de la Licenciatura en Ingeniería en Sistemas Energéticos Sustentables'
 WHERE clave = 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_sistemas'
   AND nombre = 'Coordinación de Docencia de la Licenciatura en Ingeniería en Sistemas';

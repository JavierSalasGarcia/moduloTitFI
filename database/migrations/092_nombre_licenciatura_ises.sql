-- La licenciatura se llama «Ingeniería en Sistemas Energéticos Sustentables» (ISES); la dependencia debe coincidir, con nombre y clave,
-- con el catálogo de Titulación y de la Biblioteca. Solo renombra la dependencia 10. Repetible.
SET NAMES utf8mb4;
UPDATE departamentos
   SET nombre = 'Coordinación de Docencia de la Licenciatura en Ingeniería en Sistemas Energéticos Sustentables',
       clave = 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_sistemas_energeticos_sustentables'
 WHERE id = 10 AND clave LIKE 'coordinacion\_de\_docencia%\_sistemas';

-- Departamento de Contabilidad como dependencia, para asignar ahí a su titular y darle «Pagos de exámenes». Repetible.
SET NAMES utf8mb4;

INSERT INTO departamentos (id, clave, nombre, area_id, origen_mo)
SELECT m.id, 'departamento_de_contabilidad', 'Departamento de Contabilidad',
       (SELECT area_id FROM departamentos WHERE clave = 'subdireccion_administrativa' LIMIT 1), 'Alta en la plataforma (dic 2026)'
FROM (SELECT MAX(id) + 1 AS id FROM departamentos) m
WHERE NOT EXISTS (SELECT 1 FROM departamentos WHERE clave = 'departamento_de_contabilidad');

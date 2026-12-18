-- 109: asignaturas que faltaban en reins_ua según el Plan-Versión de SICDE (ICO-F19 e ISES-F24). Información pública. Repetible.
-- Las LINC62-76 quedan sin carácter ni periodo ideal hasta confirmarlos: la solicitud los muestra solo cuando existen.
INSERT INTO reins_ua (plan_version, clave, nombre, caracter, periodo_ideal) VALUES
('ICO-F19', 'LINC62', 'NORMATIVIDAD DE LA INTELIGENCIA ARTIFICIAL', '', ''),
('ICO-F19', 'LINC63', 'GOBERNANZA DE TI', '', ''),
('ICO-F19', 'LINC64', 'REALIDAD VIRTUAL Y AUMENTADA', '', ''),
('ICO-F19', 'LINC65', 'WEB SERVICES', '', ''),
('ICO-F19', 'LINC66', 'DISEÑO Y PROGRAMACION DE VIDEOJUEGOS', '', ''),
('ICO-F19', 'LINC67', 'AUDITORIA INFORMATICA', '', ''),
('ICO-F19', 'LINC68', 'MICROSERVICIOS', '', ''),
('ICO-F19', 'LINC69', 'MACHINE LEARNING', '', ''),
('ICO-F19', 'LINC70', 'DEEP LEARNING', '', ''),
('ICO-F19', 'LINC71', 'CIBERSEGURIDAD', '', ''),
('ICO-F19', 'LINC72', 'KNOWLEDGE REPRESENTATION', '', ''),
('ICO-F19', 'LINC73', 'ARTIFICIAL INTELLIGENCE IOT', '', ''),
('ICO-F19', 'LINC74', 'INSTRUMENTACION Y AUTOMATIZACION', '', ''),
('ICO-F19', 'LINC75', 'PRINCIPIOS SOLID Y PATRONES DE DISEÑO', '', ''),
('ICO-F19', 'LINC76', 'COMPUTO CUANTICO', '', ''),
('ISES-F24', 'LISE68', 'QUIMICA ORGANICA Y ORGANOMETALICA', 'OBL', '2'),
('ISES-F24', 'LISE69', 'INGENIERIA DE AEROMOTORES', 'OPT', '6')
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

-- 110: tres nombres de asignatura que diferían de SICDE, cotejados por clave. Información pública. Repetible.
UPDATE reins_ua SET nombre = 'MECANICA DEL MEDIO CONTINUO' WHERE plan_version = 'ISES-F24' AND clave = 'LISE32';
UPDATE reins_ua SET nombre = 'ANALISIS DE FOURIER (OPTATIVA)' WHERE plan_version = 'ICO-F3' AND clave = 'L41022';
UPDATE reins_ua SET nombre = 'LECTURA Y REDACCION (OPTATIVA)' WHERE plan_version = 'ICO-F3' AND clave = 'L41029';

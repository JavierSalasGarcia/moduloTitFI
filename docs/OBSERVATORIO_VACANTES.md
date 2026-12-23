# Observatorio de vacantes

`/herramientas/vacantes` (Herramientas → «Observatorio de vacantes»), para toda cuenta con sesión. Muestra qué piden los
empleadores a las ingenierías, para decidir énfasis en los contenidos y para que el alumnado complemente su formación.
**No es bolsa de trabajo:** no muestra anuncios, empresas ni enlaces para postularse; solo estadísticas.

## De dónde salen los datos

El recolector vive fuera del sitio, en la computadora del responsable (`D:\SA\empleos`, ver su `LEEME.md`): captura el Portal
del Empleo (y Adzuna y Jooble cuando tengan llave), limpia, ubica por municipio con el catálogo de INEGI, quita duplicados,
clasifica por carrera y extrae requisitos. Publica un solo archivo: `storage/empleos/visor.json`
(`python empleos.py publicar`, que usa `tools/subir/subir.py storage`). El sitio no captura nada ni tiene tablas de esto.

`visor.json` trae una fila por vacante de ingeniería sin duplicar: fecha, entidad, municipio, carreras, salario, nivel,
experiencia, contrato, jornada, inglés, situación académica, viaje, inclusión, puesto y requisitos. **Sin empresa ni texto del
anuncio.** El banco completo, con texto, queda solo en la computadora del responsable.

## En el sitio

- `HerramientasController::vacantes()` arma la página y los filtros; `vacantesDatos()` entrega el archivo tal cual (con sesión).
- `public/assets/js/vacantes.js` calcula todo en el navegador: mapa (SVG propio, sin bibliotecas), indicadores y tableros.
- `public/assets/empleos/geo/`: límites simplificados de INEGI, `estados.json` y `mun_XX.json` por entidad (se cargan al pedirlos).
- Vistas del mapa: República, Zona centro (CDMX, México, Hidalgo, Morelos, Puebla, Querétaro y Tlaxcala), Estado de México y CDMX
  (cada una se puede quitar) y Por municipio (de la entidad que se elija). Un clic en una región filtra los tableros; se pueden
  elegir varias. La tabla «Vacantes por entidad/municipio» dice lo mismo que el mapa para lector de pantalla y teclado.
- El mapa se colorea por número de vacantes, vacantes por 100 mil habitantes, salario mediano o porcentaje de ingeniería entre
  todas las vacantes de la entidad.
- Con menos de 30 vacantes filtradas se avisa que los porcentajes se tomen con reserva; la mediana de salario pide 3 o más.

## Reglas

- No agregar empresas, texto de anuncios ni enlaces a las vacantes: el visor es estadístico.
- Una fuente nueva se agrega en el recolector, no en el sitio, y solo si sus condiciones permiten la lectura automática.
- El formato de `visor.json` lo define `observatorio/exportar.py`; si cambia, se cambia `vacantes.js` en el mismo commit.

# Calendario escolar

`App\Core\CalendarioEscolar` guarda las fechas oficiales por semestre y es la única fuente para:

- la página **Documentos → Calendario Escolar** (`/recursos/1`, vista `Recursos/views/calendario_escolar.php`): semestre en curso por omisión
  (`?semestre=2027-A` para otro), lo que sigue, filtros por tipo, fechas por mes y el PDF oficial;
- los **días sin labores** (suspensiones y vacaciones) que no cuentan como hábiles en los plazos y fechas de examen de Titulación y Posgrado
  (`Titulacion\Services\Calendario`). En Titulación → Configuración solo se capturan días adicionales.

## Agregar un semestre

1. Transcribir las fechas del PDF oficial en `SEMESTRES` (clave, primer y último mes, PDF y eventos).
2. Subir el PDF: `python tools/subir/subir.py storage <archivo.pdf> recursos/calendario_escolar_<clave>.pdf`.
3. Comprobar la página y publicar. El cambio de semestre en curso es automático según el mes.

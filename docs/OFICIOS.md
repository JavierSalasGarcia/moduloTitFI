# Emitir oficio: oficios por área

Una sola entrada de menú, **«Emitir oficio»** (`/oficios/subdireccion`, la URL se conserva por los correos, QR y la API), para toda dependencia con titular vigente en *Puestos y relevos*: la Subdirección Académica, las Coordinaciones de Docencia, la de Estudios Avanzados, los Departamentos, etc. Cada área emite sus oficios de la misma forma que la Subdirección.

## Reglas
- **Área = columna `serie` de `ofs_oficios`.** `subdireccion` (dept. 24) y `jefatura` (Evaluación Profesional y Grado) conservan sus contadores históricos (`ACAD/FI/NNN/AAAA`, `FI/DEPyG/NNN/AAAA`); el resto usa `dep_<id del departamento>` y el formato `FI/<siglas>/NNN/AAAA` (Coordinaciones de Docencia: `FI/CD-<licenciatura>/NNN/AAAA`). Los formatos se pueden cambiar con el ajuste `titulacion_oficio_formato_<serie>`. Contadores en `tit_oficio_series`.
- **Quién redacta y envía a firma:** el titular y las personas con puesto vigente en el área (asistente); en la Subdirección, además, quien tenga `consejos.gestor`; administración ayuda a cualquier área menos la Subdirección. **Firma:** solo el titular vigente del área (`Areas::firma`). Un oficio de otra área responde 404.
- **Tipo de firma:** la e.firma del SAT solo está implementada para la Subdirección (y sigue apagada hasta que `FirmaElectronica::autorizada()`); las demás áreas firman con firma autógrafa. El sello de la Subdirección solo se estampa en sus oficios.
- Los oficios en firma aparecen en `/firmas` → «Por firmar» de quien los firma.
- Lógica en `app/Modules/Oficios/Services/Areas.php` y `OficiosAccess`. Migración 091: `ofs_oficios.plantilla` (`libre`, `justificante`) y `datos` (campos de la plantilla).

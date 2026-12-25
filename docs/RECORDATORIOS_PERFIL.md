# Datos de perfil en los formatos y recordatorios para completarlos

Los formatos de Titulación y Posgrado toman de la cuenta de cada profesor, buscada por su correo, estos datos:

- **Vigencia de la firma electrónica UAEMéx** (`usuarios.fise_vigencia`): firma del acta en el SICDE.
- **Grado académico** (`usuarios.grado`): tratamiento «Dr.», «M. en C.», etc.
- **Género** (`usuarios.genero`): «Dr./Dra.», «el/la».

No hay campo de cédula profesional en el perfil.

## En la pantalla del personal

En `posgrado/gestion/{id}` (director, codirector, tutor y sínodo) y en `titulacion/gestion/{id}` (jurado asignado),
el bloque «Datos que los formatos toman del perfil» muestra a quién le falta algo. Lo arma la vista común
`app/Views/recordatorios_perfil.php`, que solo ve el personal de Titulación o Posgrado
(`App\Core\RecordatoriosPerfil::puedeEnviar()`).

- **Enviar recordatorio** (`POST /perfil/recordatorio`) manda un correo y una notificación en Traza FI con el enlace a
  «Mi perfil». A quien no tiene cuenta lo invita a crearla con ese correo.
- El mensaje es amable y enumera las fechas y horas en que ya se le pidió.
- Cada envío queda en `perfil_recordatorios` (migración 116). Junto al botón se ve el último envío.
- Entre dos envíos a la misma persona deben pasar al menos 10 minutos.
- El botón desaparece cuando la persona registra el dato: el estado se calcula en cada carga.

Para pedir otro dato del perfil, agrégalo a `RecordatoriosPerfil::DATOS` y a la consulta de `faltantes()`.

## Formato 26 de posgrado

El formato 26 es el «Formato de revisión para autorización de evaluación de grado», de la Dirección de Servicios Escolares.

- La Auxiliar de Estudios Avanzados marca sus nueve casillas en el renglón 26 de los requisitos (`POST /posgrado/gestion/{id}/revision`).
- Traza FI sugiere las que ya respaldan sus registros (`Catalogo::revisionSugerida`):
  - certificado parcial y documentos del nivel anterior validados y cotejados;
  - CURP validada;
  - solicitud firmada;
  - plazo del Art. 53.
- Al guardar, el formato se emite para que lo firme en línea quien firma por la Coordinación de Estudios Avanzados.
- Sin todas las casillas marcadas y el formato firmado, el examen definitivo no se programa.
- No cuenta entre los requisitos para proponer el sínodo.

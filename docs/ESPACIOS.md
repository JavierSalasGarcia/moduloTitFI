# Auditorios y salas (`/espacios`)

Una sola pantalla: selector del lugar, calendario del mes, horas del día (07:00–22:00 en medias horas) coloreadas por tipo y, al pulsar el tipo, el detalle.

## Quién hace qué

- **Toda persona con cuenta** (alumnado incluido) ve el horario ocupado, el tipo y, si la hay, la publicación ligada (que ya es pública en Avisos y eventos), y puede añadir ese evento a su agenda.
- **El detalle no es público**: la descripción, la persona responsable, quién registró y el programa solo se envían a la página de quienes pueden apartar ese lugar (y de quien registró la ocupación). También vale para los exámenes de Titulación.
- **Editores de un lugar**: los autoriza quien administra, de tres maneras que se suman:
  - por nombre (`esp_autorizados`);
  - por función (`esp_permisos`): todo el personal de una dependencia, solo su titular, o la coordinación de un programa. `Permisos` lo
    resuelve en cada petición con los puestos (`docs/PUESTOS.md`) y `programa_responsables` vigentes, así que quien releva lo hereda;
  - por correo (`esp_permisos`, cifrado y con índice ciego), para quien aún no tiene cuenta: vale al entrar con ese correo verificado.

  Las cuentas de alumnos y egresados nunca apartan, aunque estén adscritas a la dependencia.
- Qué pueden hacer los editores: arrastran sobre horas libres para apartarlas y sobre una ocupación que ellos registraron para liberar horas (todas o una parte); la ligan con un evento. No ven quién más edita.
- **Quienes administran el módulo** (rol admin o `esp_administradores`): además añaden y quitan editores con el buscador universal de personas, editan los datos de los lugares, liberan cualquier ocupación. Solo la administración general nombra administradores.

A quien no puede algo, ese control no le aparece; las rutas responden «Página no encontrada» (regla del sitio).

## Tipos y anticipación

`Agenda::TIPOS` (se valida en el servidor, para todas las personas, administración incluida):

| Tipo | Se puede apartar | Extra |
|---|---|---|
| Examen profesional | hasta 2 meses antes | programa de estudios (licenciatura o posgrado) |
| Evento académico | de 0 a 8 días antes | |
| Coloquio, congreso o taller | de 0 días a 1 mes antes | |
| Clase | de 0 a 2 días antes | |
| Otros | de 0 a 2 días antes | plazo corto a propósito, para que no sustituya a los demás |

En todos se elige primero el tipo y el detalle del evento es obligatorio. No hay reservas periódicas: cada ocupación se aparta por separado (las series que hubiera de antes todavía se pueden cancelar completas). Excepción a los plazos: **Titulación** (`origen = 'titulacion'`) aparta los exámenes con sus propias reglas (`Titulacion\Services\AgendaExamen`); el pasante elige el lugar entre los permitidos en Titulación → Configuración (ajuste `titulacion_examen_espacio`, uno o varios ids separados por comas) y los oficios y avisos llevan el lugar elegido; esas ocupaciones se marcan como `examen` y solo la administración las libera, completas.

## Datos

`esp_reservas.tipo`, `programa_id` y `evento_id` (migración 093); `esp_permisos` (migración 111). Lo anterior sin tipo se muestra como «Ocupado». Archivos: `app/Modules/Espacios/`, `public/assets/js/espacios.js` (con ratón se elige al arrastrar; con el dedo hay que mantener presionado 0.4 s antes de arrastrar, para que deslizar siga desplazando la página; la × de la selección, «Quitar selección», Esc o Supr la deshacen).

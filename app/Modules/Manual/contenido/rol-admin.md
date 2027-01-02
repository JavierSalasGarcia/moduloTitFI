---
titulo: Manual de administración de la plataforma
resumen: Personas y permisos, ajustes, registro de acciones, padrón, y publicación del sitio.
roles: admin
orden: 16
pdf: admin
---
# Administración de la plataforma

La cuenta de administración ve todos los módulos y además administra personas, permisos y ajustes generales.

## Tareas de administración

| Necesito… | Dónde |
|---|---|
| Crear, editar o desactivar cuentas y asignar roles | {{menu:ajustes/usuarios}} |
| Revisar quién ha entrado y dar soporte como otra persona | Ajustes, «Cuentas y acceso» |
| Consultar el registro de acciones | {{menu:ajustes/auditoria}} |
| Cambiar leyendas, departamentos y ajustes generales | {{menu:ajustes}} |
| Configurar el asistente y sus claves | Ajustes, «Inteligencia artificial» |
| Cargar el padrón de alumnos de SICDE | {{menu:padron}} |
| Validar registros que no coincidieron con el padrón | {{menu:padron/validar}} |
| Ver cuántos alumnos y profesores se han registrado entre dos fechas | {{menu:registros}} |
| Enlazar profesores con sus cuentas | {{menu:profesores/rrhh}} |
| Conceder accesos por persona con vigencia | {{menu:concesiones}} |
| Definir fechas, traslapes permitidos, horarios, historial y revisores de reinscripción | {{menu:reinscripciones/configuracion}} |

## Roles

| Rol | Para quién |
|---|---|
| Alumno | Alumnado de licenciatura y posgrado. |
| Profesor | Profesorado; puede sumar programas y responsabilidades. |
| Coordinador | Coordinaciones de docencia y de posgrado. |
| Operativo | Personal de un departamento. |
| Titular | Responsable de un área; firma por ella. |
| Bibliotecario | Personal de la Biblioteca. |
| Administrador | Administración de la plataforma. |

Una persona puede tener roles adicionales y un puesto vigente que define su rol y su dependencia. Los casos especiales se resuelven con concesiones por persona y con vigencia, no cambiando el rol.

## Dar soporte como otra persona

Desde «Cuentas y acceso» puedes entrar temporalmente como otra persona para ver lo que ella ve. Mientras lo haces no puedes cambiar sus credenciales, todo queda en el registro de acciones a tu nombre y la sesión termina sola. Esta función no está disponible por MCP.

## Registro de acciones

Cada página abierta y cada cambio en la base quedan registrados con persona, fecha y resultado. {{menu:ajustes/auditoria}} permite buscar por persona o por acción; las acciones hechas por MCP aparecen con el prefijo `mcp::`.

## Mantenimiento del sitio y de este manual

La publicación (local, GitHub y producción), la prueba de punta a punta y el mantenimiento del manual están documentados para quien modifica el sitio en `AGENTS.md`, `docs/MCP.md` y `docs/MANUAL.md` del repositorio.

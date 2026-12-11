# Destinatarios de los oficios de la Subdirección

Un oficio firmado (con e.firma o autógrafa) aparece en **Avisos y eventos → Oficios** (`/eventos/oficios`) de quienes son sus destinatarios. Se decide al firmar (`Destinatarios::indexar` llena `ofs_oficio_destinos`) y se resuelve al consultar (`Destinatarios::recibidos` / `leDirige`).

## Cómo se elige a quién va (formulario `sub_form.php`)

1. **Guardados y grupos**: catálogo `ofs_destinatarios` (personas reutilizables y grupos de profesores: todos, tiempo completo, medio tiempo, asignatura, técnicos y por programa).
2. **Persona por nombre o correo** con `SelectorPersonas` (`GET /oficios/subdireccion/personas`, incluye alumnado). Al elegir una cuenta se precargan nombre con grado y cargo probable (`sugerencia`), editables, y se guarda en el catálogo enlazada a la cuenta (y a su ficha de profesor si la tiene).
   - **Correo sin cuenta**: se admite escribirlo; queda cifrado (`correo_cifrado`) con su índice ciego (`correo_huella`) y el destino `correo`. Si ese correo ya pertenece a una cuenta o a una ficha del directorio, se enlaza a ellas. La persona ve el oficio cuando **verifica** ese correo (nunca por nombre, `docs/VINCULACION_DE_CUENTAS.md`).
3. **Alumnado**: casilla «Dirigir también a alumnas y alumnos» con semestres (1.º–10.º) y programas; sin marcar = todos. Se imprime como destinatario «Alumnas y alumnos de la Facultad de Ingeniería» con los semestres y programas.

## Claves en `ofs_oficio_destinos` (migración 087)

`usuario` (id de cuenta), `profesor` (id del directorio), `grupo` (`profesores`, `ptc`, `programa:N`, `alumnos:S:P`), `correo` (índice ciego). Alumnado: una clave por combinación semestre × programa, con 0 = cualquiera; el alumno consulta con `alumnos:{0,su semestre}:{0,sus programas}`.

## Reglas

- El semestre del alumno es el que declara en su perfil **para el periodo vigente** (`Clasificacion::preferencias`); quien no lo declaró solo ve lo dirigido a todos los semestres.
- Ve por correo solo quien tiene el correo verificado (`Identidad::verificado`).
- El menú «Oficios» está disponible para todos los roles.
- Aún no hay aviso push ni correo al firmar un oficio (pendiente: seguir `Segmentación por defecto` de AGENTS.md).

## Cargo y copias por oficio

- Cada destinatario elegido muestra un cuadro **«Cargo en este oficio»** editable: una persona puede tener varios cargos y el del catálogo es solo la sugerencia. Lo editado se guarda en la copia del oficio (`ofs_oficios.destinatarios`), no cambia el catálogo.
- Campo opcional **c.c.p.** (`ofs_oficios.ccp`, migración 088): una persona por línea (máx. 10); se imprime bajo el cargo del firmante.

### Edición por oficio y bandeja (actualización)

- Cada destinatario y cada c.c.p. se carga del buscador pero se edita en el oficio: **nombre**, **cargo** y la casilla **«Va a su bandeja de Oficios»**. Sin marcar, la persona se imprime pero el oficio no le aparece en el menú (`bandeja:false` en la copia; `Destinatarios::indexar` la omite).
- `ofs_oficios.ccp` ahora guarda una lista JSON (`Destinatarios::copias()` también lee el formato antiguo de una línea por persona). Las copias con cuenta o ficha y con la casilla marcada se indexan junto con los destinatarios (`Destinatarios::conCopias`). Una copia «solo texto» no tiene bandeja.
- El botón «+ Agregar una persona por nombre o correo» pide si se agrega como destinatario o como c.c.p.

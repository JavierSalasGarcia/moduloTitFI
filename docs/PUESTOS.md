# Puestos y relevos

**Principio.** Cada persona entra con su cuenta personal. Un puesto (titular o asistente de una dependencia, jefatura,
coordinación) es un nombramiento con fechas que la persona ocupa; cuando cambia el ocupante no cambian las cuentas.
La cuenta genérica `xxx@uaemex.mx` de una coordinación es el **correo del puesto** (contacto), no una cuenta para iniciar sesión.

Plan completo y decisiones: ver las cinco etapas más abajo. Hoy está hecha la **etapa 1**.

## Etapa 1: registro de puestos (migración 084)

- Pantalla `/ajustes/puestos` (solo `admin`, módulo `Puestos`): por dependencia, quién ocupa cada puesto hoy, correo del puesto,
  asignar o relevar, y terminar un nombramiento. Para elegir a la persona se usa `SelectorPersonas`.
- Datos: `departamento_responsables` (con `fecha_inicio`, `fecha_fin`, `activo`; el puesto `asistente` se agregó en la 084) y
  `departamentos.correo_puesto` (solo correos `…@uaemex.mx`).
- Titular, jefatura, coordinación, encargo y secretaría son de una sola persona a la vez: al asignar a otra, el nombramiento
  anterior termina el día anterior y se conserva. Puede haber varios asistentes.
- Cada cambio queda en la auditoría (`puestos::asignar`, `puestos::terminar`, `puestos::correo`).
- La pantalla muestra también quién está marcado «Titular» o «Asistente» en Usuarios, para ver qué falta registrar.
- Efecto actual: `Autoridades` y `Firmantes` ya prefieren este registro sobre la marca de la cuenta. **Aún no concede permisos**:
  estos siguen viniendo de `usuarios.rol`, `departamento_id` y `usuario_roles`.

## Etapas siguientes

2. Permisos calculados desde el puesto vigente (`Auth::departamentoIds()` en lugar de solo `departamento_id`) en Tickets,
   Solicitudes, Oficios, Titulación, Posgrado, Seguimiento, Alumnos, Comisiones, Grupos de firma, Inicio, Directorio, Funciones,
   Archivo documental y Eventos; destinatarios de avisos.
3. Subdirector, Director y gestores salen solo del registro (hoy `SubdireccionFirma::esSubdirector` compara el correo y
   `app/config.php` trae correos escritos a mano). Cada firma guarda persona y cargo.
4. Relevo con vista previa y reasignación de lo pendiente (trámites tomados, constancias por firmar, reuniones, encuestas y
   grupos creados para la dependencia). Quien deja el puesto pierde el acceso ese día.
5. Retiro de cuentas genéricas: se asigna el puesto a la cuenta personal, se mueve la ficha de profesor, se emite de nuevo la
   llave de la API y, tras dos semanas de convivencia, se desactiva el acceso genérico sin borrar su historial. El correo
   genérico no se agrega como correo personal de nadie.

## Cuidados

- Sin el registro de un puesto, `Autoridades` sigue usando la marca de la cuenta; con él, el registro manda. Al registrar a una
  persona como titular de la Subdirección Académica mientras su cuenta genérica siga marcada como titular, la lista de
  firmantes de Constancias mostraría a las dos cuentas: por eso esa dependencia se registra en la etapa 3 junto con el retiro.
- Nunca se borran nombramientos: se terminan.

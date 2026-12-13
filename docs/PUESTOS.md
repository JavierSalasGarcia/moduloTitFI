# Puestos y relevos

**Principio.** Cada persona entra con su cuenta personal. Un puesto (titular o asistente de una dependencia, jefatura,
coordinación) es un nombramiento con fechas que la persona ocupa; cuando cambia el ocupante no cambian las cuentas.
La cuenta genérica `xxx@uaemex.mx` de una coordinación es el **correo del puesto** (contacto), no una cuenta para iniciar sesión.

Plan completo y decisiones: ver las cinco etapas más abajo. Hoy están hechas las **etapas 1 a 4**.

## Etapa 1: registro de puestos (migración 084)

- Pantalla `/ajustes/puestos` (solo `admin`, módulo `Puestos`): por dependencia, quién ocupa cada puesto hoy, correo del puesto,
  asignar o relevar, y terminar un nombramiento. Para elegir a la persona se usa `SelectorPersonas`.
- Datos: `departamento_responsables` (con `fecha_inicio`, `fecha_fin`, `activo`; el puesto `asistente` se agregó en la 084) y
  `departamentos.correo_puesto` (solo correos `…@uaemex.mx`).
- Titular, jefatura, coordinación, encargo y secretaría son de una sola persona a la vez: al asignar a otra, el nombramiento
  anterior termina el día anterior y se conserva. Puede haber varios asistentes.
- Cada cambio queda en la auditoría (`puestos::asignar`, `puestos::terminar`, `puestos::correo`).
- La pantalla muestra también quién está marcado «Titular» o «Asistente» en Usuarios, para ver qué falta registrar.
- `Autoridades` y `Firmantes` prefieren este registro sobre la marca de la cuenta.

## Etapa 2: permisos desde el puesto

`App\Core\Puestos::aplicar()` se ejecuta dentro de `AccessControl::user()`, que recarga la cuenta en cada petición; por eso un
alta, un relevo o un término surten efecto de inmediato y no hay que volver a iniciar sesión.

- Quien tiene un puesto vigente (titular, jefatura, coordinación, encargo, secretaría) recibe el rol `titular` de esa dependencia;
  el asistente, `operativo`. Con varios puestos, el primero (titular antes que asistente) es el principal y los demás pasan a
  roles adicionales, que ya reconocen `Auth::tieneRol()`, `Auth::departamentoIds()` y el menú.
- Cuentas de profesor, operativo o titular: el puesto sustituye su rol y dependencia principales. El rol de profesor se conserva
  como adicional. Se pierde el acceso de personal de otra dependencia que la cuenta tuviera por la marca de Usuarios: hay que
  registrar ese puesto si debe conservarse.
- Administración, coordinación de posgrado, bibliotecario y otros roles no se reemplazan: reciben el puesto como rol adicional.
  Alumnado y egresados no se tocan.
- También consultan el registro: quién puede conceder accesos (`Acceso::puedeConceder`, `dependenciasQueConcede`), el correo del
  personal de Titulación y Posgrado (`RevisionRepository::correosPersonal`) y quién recibe todos los avisos de Coordinaciones
  (`Clasificacion::recibenTodo`).
- Pendiente de afinar: las bandejas que solo miran `Auth::departamentoId()` (la dependencia principal) no cubren a una persona con
  varios puestos en dependencias distintas; sigue valiendo el puesto principal. Los correos al personal de una dependencia siguen
  incluyendo también a las cuentas marcadas en Usuarios hasta la etapa 5.

## Etapa 3: firmas y autoridades

- `SubdireccionFirma::esSubdirector`, `esDirector` y `esJefeTitulacion` comparan la **cuenta** con quien ocupa el puesto en el
  registro (`Autoridades`), ya no el correo. El asistente de la Subdirección puede ser quien tenga el puesto de asistente de esa
  dependencia o, mientras dure la transición, estar en la lista anterior `tit_asistentes`.
- Las llaves de API (Samy, oficios, casos) no tienen sesión: `SubdireccionFirma::esCuentaDelSubdirector()` acepta a la persona
  que ocupa el puesto y, durante la convivencia, a la cuenta cuyo correo es el **correo del puesto** (`departamentos.correo_puesto`
  de la Subdirección Académica). `AsuntosAccess::esGestorDeCuenta()` aplica lo mismo a las oficinas de Seguimiento.
- Quien ocupa un puesto en las dependencias de Titulación, Posgrado o de una oficina de Seguimiento queda como personal o gestor
  sin necesidad de aparecer en `app/config.php`. Esos correos escritos a mano se quitan en la etapa 5, junto con la cuenta genérica.
- `Firmantes` (Constancias) ya no repite a la persona del puesto y a la cuenta marcada de la misma dependencia.
- Cada firma ya guarda la cuenta de quien firmó y la capacidad (personal o delegada) en `tit_firmas_subdireccion`.
- Para que la Subdirección pase a la cuenta personal: registrar el puesto de titular de la Subdirección Académica en
  `/ajustes/puestos` y poner su correo del puesto; el relevo es inmediato.

## Etapa 4: relevo con vista previa

- En «Asignar o relevar» de `/ajustes/puestos`, al elegir un puesto de una sola persona aparece quién sale (pierde los accesos de la
  dependencia ese día) y lo que deja a su nombre.
- Se pueden pasar a quien entra, marcándolo: las **constancias en espera de su firma** (cambia el firmante) y las **carpetas y documentos
  de Ingesta** que ingresó para la dependencia con alcance «departamento». Lo ya firmado, cerrado o de alcance propio conserva a su autor.
- Los accesos por persona que concedió para la dependencia solo se informan: siguen vigentes hasta su fecha y se revocan desde
  Concesiones si hace falta.
- Código: `app/Modules/Puestos/Relevo.php` (una fuente por tipo de pendiente; para sumar otra se agrega en `pendientes()` y `traspasar()`),
  `GET /ajustes/puestos/previa` y el campo `traspasar[]` de `POST /ajustes/puestos/asignar`. Todo queda en la auditoría (`puestos::asignar`).
- Los trámites de Tickets, Solicitudes, Reuniones y Encuestas no se mueven: se atienden por dependencia y quien entra los ve con su puesto.

## Quien aún no tiene cuenta

En «Asignar o relevar» de cada dependencia, «Si aún no tiene cuenta» anota el puesto con el **correo institucional** de la persona
(tabla `puestos_pendientes`, migración 085; el correo va cifrado y se busca por índice ciego). Cuando esa persona se registra y verifica
ese correo, `Identidad::vincularDatos` ejecuta `Puestos\Pendientes::vincular` y crea el nombramiento, con el relevo del anterior
si el puesto es de una sola persona. Se liga solo por correo verificado, nunca por nombre. Se puede retirar la anotación mientras
no se aplique. Auditoría: `puestos::anotar` y `puestos::ligado`.

## Retiro hecho (2026-12-13)

Subdirección Académica y Extensión y Vinculación ya no tienen cuenta genérica: se desactivaron (sin borrar su historial),
la Subdirección no tiene correo del puesto y la llave de la API «Samy» pertenece a la cuenta personal del Subdirector. Las
cuentas genéricas no se vuelven a usar para iniciar sesión ni se agregan como correo de nadie.

## Etapas siguientes
5. Retiro de cuentas genéricas: se asigna el puesto a la cuenta personal, se mueve la ficha de profesor, se emite de nuevo la
   llave de la API y, tras dos semanas de convivencia, se desactiva el acceso genérico sin borrar su historial. El correo
   genérico no se agrega como correo personal de nadie.

## Cuidados

- Sin el registro de un puesto, `Autoridades` sigue usando la marca de la cuenta; con él, el registro manda. Al registrar a una
  persona como titular de la Subdirección Académica mientras su cuenta genérica siga marcada como titular, la lista de
  firmantes de Constancias mostraría a las dos cuentas: por eso esa dependencia se registra en la etapa 3 junto con el retiro.
- Nunca se borran nombramientos: se terminan.

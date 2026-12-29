# Padrón de alumnos y número de cuenta

Fecha: 18 de diciembre de 2026. Migración `105_padron_alumnos.sql`. Código: `App\Core\PadronAlumnos`, módulo `Padron`.

## Para qué sirve

Todo autorregistro con un correo de uaemex.mx queda con rol de alumno, también el de personas de otras facultades. El
padrón de Servicios Escolares permite comprobar que quien dice ser alumno es de la Facultad, llenar su carrera y su plan, y
(más adelante) ofrecerle las unidades de aprendizaje de su plan en los movimientos de reinscripción.

## De dónde sale el padrón

SICDE (controlescolar.uaemex.mx, sesión del Subdirector Académico): **Plan-Versión → Oferta académica → Alumnos**.
No tiene botón de exportar; la lista se filtra (por ejemplo «Clave periodo de inicio» mayor o igual a 2016A), se muestra
de 200 en 200 y se recorre página por página. El CSV lleva las columnas `cuenta, apellido_paterno, apellido_materno,
nombre, plan_version, programa, plan, periodo_inicio, periodo_termino, periodo_baja, fecha_baja`. SICDE no expone el
correo del alumno. El archivo es dato personal: vive fuera del repositorio (`database/datos_privados/padron/`).

La carga se hace en **Gestión → Padrón de alumnos** (`/padron`), solo Subdirector Académico o administración.
Es repetible: actualiza por número de cuenta y Plan-Versión y nunca borra.

## Cómo se guarda

`alumnos_padron` guarda número de cuenta y nombre cifrados (`Cifrado::cifrar`, contexto ligado al índice) con índice
ciego del número (`cuenta_indice`) y de la huella del nombre (`nombre_huella`). Sin llave de cifrado la carga se rechaza.
`programa_id` se llena cuando las siglas de SICDE coinciden con `programas.siglas` (licenciaturas).

`alumno_cuentas` guarda el número que declaró cada alumno (cifrado) y su estado: `validada`, `pendiente` o `rechazada`.

## Comparación

El número se normaliza (sin espacios ni ceros a la izquierda). El nombre se compara con `PadronAlumnos::huellaNombre`:
sin mayúsculas, acentos, eñes, partículas ni orden. Si número y nombre coinciden y nadie más tiene ese número validado,
queda `validada` y se llena `usuarios.programa_id` si estaba vacío. Si no, queda `pendiente` con el motivo
(`no_encontrada`, `nombre_distinto`, `otra_cuenta`, `sin_padron`, `sin_verificar`).

Un número solo se valida si la persona ya verificó su correo. Antes queda `pendiente` con motivo `sin_verificar`: no aparta el número, no aparece
en «Validar registros» y se compara solo en cuanto verifica (`RegistroController::compararCuenta`).

## Dónde lo captura el alumno

- **Registro** (`/registro`): campo obligatorio, salvo para quien marca «Soy profesor(a)», a quien no se le pide. Sirve para corroborar
  los datos: el alumno no puede saber si la Facultad ya tiene su número (Subdirector Académico, 29 dic 2026).
- **Mi perfil** (`/perfil#numero-cuenta`): para las cuentas que ya existían o si se rechazó. Mientras falte, cada
  página muestra una franja (no ventana emergente) que lleva al perfil (`layouts/app.php`, `PadronAlumnos::faltaEnSesion`).
  No es un dato obligatorio de `DatosRequeridos`: no bloquea el sitio.

## Número de cuenta por correo (migración 149, 29 dic 2026)

`alumnos_correos` relaciona el buzón de cada alumno con su número de cuenta. Solo guarda índices ciegos: el número se lee del padrón, ya cifrado.
`@alumno.uaemex.mx` y `@uaemex.mx` cuentan como el mismo buzón.

- **Al verificar el correo** (nunca antes, para no revelar el número a quien escriba un correo ajeno), `PadronAlumnos::asignarPorCorreo` registra
  el número si la cuenta no tiene uno validado o rechazado. Exige dos palabras del nombre en común con el padrón; si no, o si otra cuenta ya
  tiene ese número, queda en «Validar registros». Si el alumno escribió otro número, **nunca se sustituye**: queda pendiente con motivo `correo_distinto`,
  se le pide compararlo con su credencial (puede corregirlo una vez en Mi perfil) y quien valida ve el número que corresponde a su correo.
- **Qué hace el alumno:** revisar en el aviso de arriba que su número, nombre y plan estén bien y, si no, enviar «¿Tus datos no son correctos?»
  (`/reinscripciones/datos`). Si su correo no está en la relación, lo escribe en Mi perfil, como antes.
- **Carga:** `python tools/cargar_correos_alumnos.py <libro.xlsx>` (`--simular` solo cuenta). Omite los dudosos de la hoja «Por revisar», lo que no
  coincide con el padrón en número y nombre, y lo que se contradice. Repetible; conviene cada semestre, después de cargar el padrón. También lo aplica a las cuentas
  ya verificadas sin número. No envía correos.
- Prueba local: `php tools/prueba_correos_alumnos.php`.

## Validación

**Trámites → Validar registros** (`/padron/validar`), solo Subdirector Académico o administración: números de cuenta
pendientes (con lo que dice el padrón para comparar) y registros de profesores por confirmar
(`CargaRrhh::cuentasPorEnlazar`, la misma lista de «Directorio de profesores», que sigue funcionando). Al rechazar un
número se pide el motivo, que el alumno ve en su perfil para corregirlo.

Cada número en revisión se muestra con `Padron\Services\Detalle`: qué pasó, qué conviene hacer, la comparación de la cuenta con el padrón
(palabras distintas marcadas), la otra cuenta que ya tiene el número y, si no coincide, los registros parecidos del padrón por nombre o por
número. **Una persona, una cuenta:** si las dos cuentas tienen el mismo número y nombre, `PadronAlumnos::unificar`
conserva la que se elija, deshabilita la otra (`usuarios.activo = 0`, sin borrarla) y prepara el correo; se niega si la que se deshabilitaría tiene
trámites u otros registros, que deben pasarse antes a mano. La pantalla nombra cada cuenta por su correo (nunca «esta» o «la otra»), recomienda cuál conservar y sigue tres reglas del
Subdirector Académico (21 dic 2026): manda el correo verificado (el servidor se niega a conservar uno sin verificar si el otro sí lo está), valen los
datos de SICDE (al unificar corrige la carrera) y hay una sola cuenta por estudiante. Si los nombres difieren solo se ofrece «Pasar el número a [correo]»
(`pasarNumero`), que no deshabilita a nadie. El registro rechaza un número que ya tiene validado una cuenta activa y verificada (`titularDelNumero`).

**Emparejamiento por nombre (20 dic 2026, a petición del Subdirector Académico).** A las cuentas de alumno con correo verificado y sin número se
les cargó el del padrón cuando el nombre coincidía completo con un solo número, nadie más lo tenía y el correo concordaba con el nombre. Fue una
carga única; cada una quedó en la bitácora como `padron::cuenta_emparejada`. Las cuentas sin verificar no se cargaron: registran su número al verificar.

### Correo al alumno (migración 112)

Validar, pasar, corregir o rechazar prepara en `padron_avisos` un borrador para el alumno (`Padron\Services\Avisos`) con lo que cambió, antes y
después, y quién lo hizo: quien ocupa la Subdirección Académica firma con su nombre y cargo; otra persona de la administración, con los suyos.
Quien valida lo revisa y lo envía u omite en la misma pantalla; nada sale solo. Va únicamente al correo verificado, con copia al ajuste
`padron_correo_copia` (editable en cada envío). El alumno acusa de recibido en `/padron/acuse/{código}` (aleatorio, del que solo se guarda la huella, migración 113) con su sesión, para que la copia no pueda
acusar por él. Mensaje, cambios y destinatario se guardan cifrados.

## Cambio del número de cuenta (migración 107)

El alumno puede cambiar una sola vez un número ya registrado (validado o en revisión), desde Mi perfil; corregir un número rechazado no
cuenta. El número nuevo vuelve a compararse con el padrón (si no coincide, va a «Validar registros») y el anterior queda cifrado en
`alumno_cuentas.cuenta_anterior`. La administración, al actuar como el alumno, lo cambia sin límite. Las solicitudes de reinscripción
guardan el número vigente al momento de guardarse o enviarse; con el número en revisión no se pueden enviar trámites hasta validarlo.

Al cargar el padrón, `PadronAlumnos::revalidarPendientes()` vuelve a comparar los números en revisión por falta de padrón, número no
encontrado o nombre distinto; los que ahora coinciden (y nadie más tiene validados) quedan validados y reciben su carrera.

En «Validar registros», la Subdirección Académica o la administración pueden corregir nombre, correo (institucional, libre; se da por
verificado) y, en alumnos, número de cuenta (`PadronAlumnos::corregirRegistro`); al guardar se vuelve a comparar con el padrón.
Solo se corrigen registros que están en esa pantalla. Si el correo anterior nunca se verificó, no se conserva como alias: un alias sirve
para recuperar el acceso y ese buzón puede ser de otra persona.

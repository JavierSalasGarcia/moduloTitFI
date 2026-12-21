# Donación de libros para título y grado (módulo `Libros`)

Para obtener el título o el grado, cada egresado dona a la Biblioteca un ejemplar de la lista de su licenciatura o
posgrado. Pantalla: `/titulacion/libros`. Tablas: `lib_titulos` y `lib_donaciones` (migraciones 083 y 094).

## Quién hace qué

| Quién | Puede |
|---|---|
| Egresado (alumno con Titulación a la vista, o de posgrado; también cuentas de egresado externo) | Ver la lista de su programa y sus donaciones registradas. |
| **Bibliotecario** (rol `bibliotecario`) | Ver todas las listas, registrar quién donó cada ejemplar, anular un registro y ver el historial. |
| Coordinación de cada carrera (titular u operativo de su dependencia, o su coordinador) | Agregar, corregir y retirar libros **de su carrera**, y fijar cuántos se necesitan. |
| Coordinación de Estudios Avanzados | Lo mismo, en las listas de posgrado. |
| `admin` | Todo lo anterior. |

La regla vive en `app/Modules/Libros/LibrosAccess.php` y se comprueba en el servidor en cada acción.

El rol Bibliotecario se asigna en **Administrar → Usuarios**, como cualquier otro rol. Ve además las áreas generales
de la comunidad (avisos, eventos, directorio, tickets, etc.).

## Reglas

- Una lista por programa. El mismo libro puede estar en varias listas.
- «Faltan» = requeridos − donados vigentes. Por defecto se requieren **2** ejemplares de cada libro; cada coordinación
  ajusta la cifra (0 = ya no se pide). «En la biblioteca» es la existencia previa del formato de revisión
  bibliográfica y no se descuenta de los requeridos.
- Un libro retirado deja de ofrecerse, pero conserva sus donaciones.
- Las donaciones no se borran: se anulan, y queda quién y cuándo.
- **Qué registra la Biblioteca** (migración 094): la cuenta de Traza FI del estudiante (buscador de personas), su
  **número de cuenta**, su **nombre** (si se deja vacío, el de su cuenta) y el **programa de estudios para el que dona**
  (`lib_donaciones.programa_id`; por omisión, el de la lista del libro). Número de cuenta y nombre se guardan cifrados con
  `App\Core\Cifrado` (contextos `lib_donaciones.cuenta` y `lib_donaciones.nombre`). Una misma persona puede tener una
  donación para su licenciatura y otra para su posgrado: **cada trámite cuenta solo las de su nivel**
  (`Libros::deUsuario($id, 'licenciatura'|'posgrado')`); la de licenciatura no sirve para el grado.
- **En el expediente**: el registro de la Biblioteca aparece en el trámite de licenciatura (lo ven el pasante, su asesor y
  su coasesor) y en el de posgrado (el egresado, su director y su codirector), con libro, programa, fecha, nombre y número
  de cuenta; también en las pantallas de validación de Titulación y de la Auxiliar de Estudios Avanzados, para cotejarlo con el comprobante
  (`Libros/views/_aviso_tramite.php`).
- La Biblioteca emite su comprobante **en otra plataforma que no se conecta con Traza FI**: lo entrega en papel y el
  egresado lo escanea y lo sube a su trámite. El requisito que detiene el trámite es ese documento
  (`contra_recibo_donacion` en licenciatura, `donacion_libro` en posgrado); registrar la donación aquí solo actualiza el
  contador y no aprueba nada.
- Es requisito en licenciatura y en posgrado. El trámite recomienda comprar con anticipación **desde que se abre el
  expediente** (licenciatura: hasta que Titulación valida el comprobante; posgrado: mientras se reúnen los requisitos,
  hasta el cotejo), con `Libros/views/_aviso_tramite.php` y `_consejo.php`.
- La donación **no tiene que hacerse el año en que la persona se titula u obtiene el grado**: el registro de
  `lib_donaciones` es de la cuenta y no caduca; el trámite lo muestra con su fecha cuando llegue el requisito. La ayuda de
  los requisitos `contra_recibo_donacion` y `donacion_libro` lo dice igual.

## Carga de las listas

Origen: los «Formatos de revisión bibliográfica» (.xlsm) de cada coordinación. No se versionan.

```powershell
python tools/libros_a_json.py <carpeta de los .xlsm> database/datos_privados/083_libros.json
```

```powershell
python tools/subir/subir.py storage database/datos_privados/083_libros.json libros/083.json
```

```powershell
python tools/subir/subir.py php -e 'return \App\Modules\Libros\Services\Libros::importar(dirname(APP_RAIZ) . "/storage/libros/083.json");'
```

La carga es repetible: solo agrega los libros que faltan y nunca cambia lo que ya capturaron las coordinaciones.
Los formatos no indican cuántos ejemplares se necesitan, y no hay formatos de posgrado: esas listas las captura la
Coordinación de Estudios Avanzados.

# Regla: un solo lugar para firmar (bandeja única «Por firmar»)

**Todo lo que espera la firma de una persona —documentos, constancias, oficios, acuses, actas, trámites de cualquier módulo— se
concentra en un solo lugar: `/firmas`, pestaña «Por firmar» (módulo Firmas).** Quien firma no debe buscar en cada módulo ni
depender del departamento por el que llegó el documento.

## Quién y qué

- Aplica a todas las personas que firman: **coordinaciones, Subdirector Académico, Director**, jefaturas, titulares, profesores y
  alumnos (acuses). El menú «Firmas de documentos» está disponible para todos los roles, incluido `coordinador`.
- Lo que le llega a una persona se decide **por la persona designada como firmante** (`firmante_id`, correo del firmante o la
  autoridad vigente), nunca por el departamento, la dependencia o el módulo de origen. Una constancia dirigida a la
  Coordinación de Docencia de Mecánica y otra al Subdirector aparecen en la misma bandeja de quien debe firmarlas.
- La bandeja muestra lo pendiente de firmar. Las constancias ya firmadas se consultan en «Constancias firmadas» y lo que cada
  quien firmó **no** se mezcla con lo que recibió (ver `docs/CONSEJOS.md` y el módulo Constancias).

## Cómo lo hace un módulo (obligatorio para todo flujo de firma nuevo o modificado)

1. **No crees una bandeja ni una entrada de menú propia de «por firmar».** Reutiliza `/firmas`.
2. Declara en el `module.json` del módulo una función proveedora:

   ```json
   "por_firmar": "App\Modules\MiModulo\MiController::porFirmar"
   ```

3. Esa función `public static` devuelve, solo para la persona con sesión (`Auth::id()`), una lista de renglones:

   ```php
   ['tipo' => 'Constancia', 'texto' => 'Constancia CEA/CONST/004 · Ana Pérez (solicita …)',
    'enlace' => 'constancias/firmar/12', 'fecha' => '2026-11-20 10:00:00']
   ```

   `tipo` es la etiqueta corta (Constancia, Firma, Oficio…); `texto` dice qué se firma y quién lo pide; `enlace` es la ruta
   relativa donde se firma (la pantalla de firma sigue viviendo en el módulo); `fecha` es la de envío a firma (puede ser `null`).
   Muchos documentos iguales de un mismo lote van en un solo renglón con su total, como hace Oficios.
4. `App\Core\PorFirmar::lista()` reúne los proveedores de todos los módulos y `FirmasController::index` los pinta en la pestaña
   «Por firmar». Un proveedor que lance excepción se registra en el log y no afecta a los demás.
5. Conserva además el proveedor `pendientes` del módulo (bandeja de Notificaciones y su insignia); lo habitual es que
   `por_firmar` sea el subconjunto de `pendientes` con `tipo` «Firma».
6. No dupliques la entrada en el menú lateral: la pantalla de firma se abre desde la bandeja única o desde el enlace del correo
   de aviso. Titulación y Posgrado ya no tienen entrada propia de firmas en el menú (sus pantallas de firma se abren desde la bandeja única).
7. Toda ruta de firma sigue comprobando que la persona sea el firmante designado (404 en otro caso) y deja registro en la
   auditoría.

## Aviso por correo a quien le toca firmar

Hay quien no tiene habilitadas las notificaciones: todo envío a firma avisa **en Traza FI y además por correo**. Lo hace
`App\Core\AvisoFirma`, después de responder a quien envía; un fallo nunca interrumpe el envío.

- Un flujo nuevo llama a `AvisoFirma::pedir($usuarioId, $origen, $titulo, $ruta)`, o a `AvisoFirma::solicitud($id)` si usa las tablas de
  Firmas. Con `$notificar = false` si el módulo ya dejó su propia notificación. Una ruta nueva se agrega a `sigueEsperando()`.
- Lo usan Firmas de documentos (al crear la solicitud y al avanzar de paso), acuerdos de evaluación, comisiones de Metas y oficios.
  Titulación, Posgrado y Constancias mandan el suyo, con sus propios servicios.
- En una ruta en orden, a cada persona le llega cuando es su turno. Varios documentos de un mismo envío van en un solo correo; en los
  oficios, a lo más un correo por hora. Quien se manda algo a sí mismo no recibe aviso.
- **A quien envió a firma** (`AvisoFirma::aCreador`, 29-dic-2026): notificación en Traza FI cuando ya firmaron todos (sin correo) o alguien
  rechaza (con correo); no si lo cerró esa misma persona. El motivo se lee en la solicitud. En reinscripciones, el alumno recibe la suya al devolverse,
  autorizarse o no autorizarse (`Reinscripciones::avisar`). Prueba: `php tools/prueba_avisos_firma.php`.
- **En vacaciones no sale correo a nadie** (`CalendarioEscolar::enVacaciones`): queda `retenido` en `avisos_firma` (migración 137) y sale con
  las primeras visitas al sitio después del periodo, uno por persona y solo con lo que siga sin firmar. La notificación en Traza FI no espera.
- **Titulación, Posgrado, Constancias y Consejos** tampoco mandan correo en vacaciones (24-dic-2026): `App\Core\CorreoRetenido` guarda
  **todos** sus correos, no solo los de firma, cifrados en `correos_retenidos` (migración 138) y salen al regreso. Del mismo aviso
  repetido sale solo el último, y no sale si ya se firmó, se canceló o venció su enlace. Los plazos de los enlaces personales cuentan desde
  el fin del periodo (`CalendarioEscolar::inicioPlazo`). Excepción: los accesos de egresados (`acceso_egresado`), que sí salen.
- En la copia local, sin token de correo, los mensajes quedan en `storage/logs/firmas-correos.log`.

## Tipos de firma en toda pantalla de firma

Toda pantalla donde alguien firma ofrece **firma electrónica y firma autógrafa (garabato)**; la electrónica aparece deshabilitada
mientras no esté autorizada. Detalle y verificación por huella: `docs/FIRMA_AUTOGRAFA_DOCUMENTOS.md`.

## Proveedores registrados hoy

| Módulo | Función | Qué aporta |
|---|---|---|
| Constancias | `FirmaController::porFirmar` | Constancias en firma cuyo firmante designado es la persona, de cualquier departamento. |
| Oficios de la Subdirección | `SubdireccionController::porFirmar` | Oficios en firma; solo los ve el titular de la Subdirección Académica (firma con e.firma del SAT). |
| Titulación | `PanelController::porFirmar` | Firmas externas, y firma electrónica de la Subdirección. |
| Posgrado | `FirmaController::porFirmar` | Firmas de evaluación de grado y de la Coordinación. |
| Firmas | (la propia tabla de la pestaña) | Solicitudes de firma de documentos con ruta secuencial o paralela. |

## Para quien lea esto como IA

Antes de agregar «una bandeja de firmas», «un botón de mis firmas» o un menú «Por firmar» en cualquier módulo, **reutiliza esta
regla**: registra `por_firmar` y enlaza a tu pantalla de firma. Si el flujo es nuevo, agrégalo a la tabla anterior.

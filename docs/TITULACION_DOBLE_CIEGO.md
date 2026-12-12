# Revisión de protocolos en doble ciego

Resumen del flujo de revisión de protocolos de titulación de licenciatura (`app/Modules/Titulacion`). Complementa «Revisión de protocolos por comisiones» de `docs/TITULACION.md`. Migración `080_titulacion_doble_ciego.sql`.

## Quién sabe qué

| Persona | Ve al pasante y a la asesoría | Ve a los revisores |
|---|---|---|
| Revisor (integrante del comité) | **No**, hasta que el protocolo se aprueba y se emite su constancia | (a sí mismo) |
| Pasante | (a sí mismo) | **No, nunca**: sus observaciones llegan como «Revisor 1, 2…» y los anexos se descargan como «Anexo del revisor N» |
| Asesor y coasesor («Mis asesorados») | Sí | **No, nunca**: ven el expediente igual que el pasante |
| Responsable del comité (encargado), Titulación, Subdirección, Coordinador de la carrera | Sí | Sí |

- El revisor solo descarga la **copia anónima** (`ProtocoloPdf::generar($t, true)`, guardada en `tit_revisiones.anonimo_ruta`): título, modalidad y secciones del protocolo, sin nombre, cuenta, asesor, coasesor, datos de contacto ni firmas. Nunca recibe el PDF firmado (`RevisionController::entregarProtocolo` → `RevisionProtocolo::rutaAnonima`; si falta, la genera).
- Los correos, avisos de bandeja, la lista «Protocolos por evaluar», «Mis pendientes» y el PDF de la revisión firmada del revisor llevan el folio y el título, no el nombre del pasante (el PDF dice «Reservado (doble ciego)»).
- Quién ve los nombres de los revisores lo decide `TitulacionAccess::veRevisores` (Titulación, supervisión, responsable del comité y Coordinador de Docencia de la carrera). Las constancias de los revisores (que llevan su nombre) no se listan en la ruta del trámite ni se descargan desde el expediente para el pasante y su asesoría (`Services\DobleCiego::constanciaReservada`); cada revisor ve la suya.
- `TitulacionAccess::participa()` (ruta del trámite y protocolo registrado) cuenta a un revisor solo cuando el protocolo ya se aprobó: antes no puede llegar a datos del pasante por la dirección.
- Los anexos de los revisores se guardan sin autor (`DobleCiego::limpiarMetadatos`): en PDF se vacían autor y última modificación (diccionario de información y XMP, con el mismo largo para no romper el archivo); en .docx y .odt, autor del documento y de comentarios y control de cambios. No se acepta .doc (formato binario que no se puede limpiar). El texto lo cuida el revisor: la pantalla le pide no escribir su nombre.
- El revisor no puede ser quien asesora o coasesora a ese pasante: el sorteo lo excluye y `asignar` lo omite (`RevisionProtocolo::asesoriaCorreos`).
- El formato del protocolo no pide nombres en el texto: los campos con datos identificables (asesor, coasesor, investigador responsable de residencia, nombre/razón social/domicilio de la unidad económica en autoempleo) llevan `prof*` o `reservado` en `Catalogo::protocolo()` y se omiten de la copia anónima. Un campo nuevo que identifique al pasante o a su asesoría debe marcarse `reservado => true`.

## Etapas

1. El pasante captura el protocolo, la plataforma lo firma por él y la asesoría firma por correo (sin cambios). Al completarse las firmas se abre una vuelta y se genera la copia anónima.
2. **Sorteo equitativo** (`RevisionProtocolo::proponer`): entre los integrantes activos que no son el responsable ni la asesoría, se eligen quienes llevan **menos revisiones** (total histórico sin retiradas, luego pendientes) y los empates se rompen al azar. En una vuelta corregida se propone primero a quienes revisaron la anterior. Se guarda en `propuesta_miembros`; el responsable ve la carga de cada integrante, aprueba la propuesta con «Enviar a revisión», cambia casillas o pulsa «Sortear otra propuesta». Revisores por protocolo: ajuste `titulacion_revisores_protocolo` (3).
3. **Plazo**: **3 días hábiles en la primera ronda** (`titulacion_dias_primera_ronda`); las siguientes usan `titulacion_dias_revision` (7). Calendario hábil: `Calendario::diasRonda`.
4. **Recordatorios** (`Services/RevisionRecordatorios`): a partir del día hábil siguiente al plazo (día 4 en la primera ronda) cada revisor sin firmar recibe correo + aviso en su bandeja con un enlace nuevo, con copia (correo y bandeja) al responsable del comité; se repite cada 3 días. Corre con cron diario `php tools/recordar_revisiones.php` y, de respaldo, una vez por hora cuando alguien entra al módulo (`TitulacionBase::privado`).
5. El responsable ve el estado de todas las revisiones (semáforo por revisor, «Mi comité de revisión»).
6. **Resultado**: las observaciones de cada revisor (solo «Revisor N», sin nombre) y sus anexos (hasta 5 PDF/Word por revisor, tabla `tit_revision_adjuntos`) se integran en un solo mensaje con la plantilla precargada y editable del responsable; los anexos se agregan al final con su enlace de descarga (`Archivos` acción `revision_anexo`; el pasante solo los abre concluida la vuelta). Se envía a Notificaciones y por correo.
7. El pasante sube su versión corregida (nueva vuelta) y el responsable decide: otra ronda de revisión o aprobar.
8. **Protocolo registrado** (`Services/ProtocoloRegistrado`): al aprobar, la plataforma antepone una portada (folio, pasante, cuenta, licenciatura, título, asesoría, vueltas, fecha y sello del responsable; sin los nombres de los revisores) al protocolo firmado y lo entrega por correo al pasante, a la asesoría (enlace personal sin cuenta, `titulacion/registrado/t/{token}`; solo se guarda la huella) y al responsable. El oficio de aprobación del tema sigue su curso de firmas.

## Quién ve todos los protocolos

`/titulacion/protocolos/todos` («Protocolos en curso y registrados»), solo lectura: personal de Titulación, administración y Subdirección Académica ven todas las carreras; el responsable del comité y el Coordinador (de Docencia) de la carrera, las suyas (`TitulacionAccess::carrerasProtocolos`).

## Recordatorio de coasesoría

El formato para autorizar a un coasesor debe someterse a los H.H. Consejos Académico y de Gobierno **antes del examen previo**. Aparece en la ayuda del campo «Coasesor» del protocolo, en la descripción de las etapas «Protocolo y aprobación del tema» y «Solicitud de revisión del trabajo escrito (examen previo)», en el formato «Solicitud para coasesorar» y en la portada del protocolo registrado.

## Pruebas

Sin servidor web: sorteo, plazos, recordatorios y portada se verificaron con scripts contra la base local (ver `tools/prueba_*.php`). Probar a mano: asignar con el sorteo, abrir como revisor y comprobar que el PDF y las pantallas no traen nombres; vencer `fecha_limite` y ejecutar `php tools/recordar_revisiones.php`.

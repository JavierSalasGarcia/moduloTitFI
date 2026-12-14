# Examen previo de posgrado en Traza FI

El examen previo (evaluación previa) se tramita en la plataforma como el **momento 0** del trámite de grado
(`app/Modules/Posgrado`). Sigue la guía «Requisitos para exámenes previos» de la Coordinación de Estudios Avanzados (CEA)
y el formato «Visto Bueno para realización de evaluación previa». Después del previo, el trámite sigue con los momentos 1 a
4 del examen definitivo (examen de grado).

**Regla:** los requisitos del previo se envían **antes** de poder solicitar el examen de grado. Mientras no exista el hito
`resultado_previo`, ningún momento del definitivo cuenta como hecho y se rechazan el voto aprobatorio, el cotejo, la
propuesta de sínodo y la programación.

## Requisitos (guía de la CEA)

| Guía | En la plataforma |
|---|---|
| 1. Constancia de registro de protocolo ante la Secretaría de Ciencias | PDF `registro_protocolo` (el mismo requisito del definitivo: se valida una vez) |
| 2. Constancia de análisis de autenticidad (Art. 55 REA) | PDF `certificado_autenticidad` (compartido con el definitivo) |
| 3. Oficio de solicitud de evaluación previa del director, dirigido a la CEA | `solicitud_previo`: lo llena la plataforma y lo firma el director en línea |
| 4. Visto bueno firmado por todo el sínodo | `vb_previo`: cada sinodal contesta Sí/No (tesis concluida, entregada, revisión en el periodo) y firma en su renglón |
| 5. Folio del Sistema de Seguimiento de Egresados (o constancia de falla) | PDF `folio_egresados` (compartido con el definitivo) |
| Tesis por artículo: primera hoja con la línea de autores | PDF `articulo_previo` (solo modelo «por artículo») |
| En línea: reporte final de observaciones firmado por el sínodo | PDF `reporte_previo` (solo en línea, después del examen; la USB va en persona) |

## Flujo

1. **Propuesta** (`POST posgrado/tramite/{id}/previo`): la capturan el egresado o su director o codirector: fecha (al
   menos 10 días hábiles; se sugieren 15), hora (07:00–20:00), modalidad (presencial o en línea con plataforma), modelo de
   tesis (tradicional o por artículo) y los siete integrantes con correo (Art. 65 del REA: cinco propietarios y dos
   suplentes, a lo más un propietario externo al programa; la misma regla vale para el definitivo). «Guardar y enviar a firma» emite la solicitud
   (firma el director) y el visto bueno (firma cada sinodal), cada quien con su enlace personal por correo. Si cambian
   nombres, fecha u hora antes de que firmen todos, los documentos se regeneran y se piden de nuevo las firmas.
2. **Requisitos**: el egresado o su dirección suben los PDF; Apoyo a Grado los valida o devuelve.
3. **Programación** (`POST posgrado/gestion/{id}/previo/programar`, Apoyo a Grado): pide requisitos validados, la firma del
   director y de todo el sínodo, sin respuestas «No», y la fecha a 10 días hábiles o más de la **recepción total** (la última
   validación o firma). **No hay salvedades**: con una falta no se programa. El definitivo tampoco admite salvedades y su
   fecha queda a 10 días hábiles o más (Art. 66). Al programar se emiten los
   oficios de invitación y el acuse (`invitaciones_previo`, `acuse_previo`) para la firma de la Coordinación y se avisa al
   egresado, al director y codirector y a la Coordinación. Se puede reprogramar; también devolver la propuesta
   (`…/previo/devolver`), lo que cancela la solicitud, el visto bueno y sus firmas.
4. **Invitaciones**: firmadas por la Coordinación, cada sinodal recibe por correo su invitación y acusa de recibido en
   línea. El egresado le entrega la tesis. Los acuses deben quedar al menos 2 días antes; Apoyo a Grado puede cerrar sin
   todos con justificación (`…/previo/cerrar-acuse`).
5. **Registro** (`…/previo/resultado`): Apoyo a Grado registra la fecha en que se realizó y confirma que revisó el Libro de
   Exámenes Previos (el acta se llena a mano). En línea, primero valida el reporte final de observaciones. La fecha queda
   como `fecha_previo` del interesado (va en el voto aprobatorio) y el trámite pasa al momento 1.

**Previo presentado antes de Traza FI**: el egresado no puede declararlo. Sube los requisitos, Apoyo a Grado los valida y
registra el previo (`…/previo/resultado` con `externo=1`): confirma que tiene el oficio del director y el visto bueno
firmado, que revisó el Libro de Exámenes Previos y anota de dónde consta.

## Pendiente de automatizar (hoy se revisa a mano)

- Art. 64 III: voto aprobatorio del codirector y del tutor (la plataforma solo pide el del director).
- Art. 53: plazos desde la última calificación (hoy el egresado declara si necesita autorización).
- Art. 65: presidente y secretario del sínodo por antigüedad.

## Quién ve qué y recordatorios

- El egresado, su director y codirector (por correo, `PosgradoAccess::rolDireccion`) y Apoyo a Grado ven el mismo flujo:
  requisitos, firmas por persona, programación, invitaciones y acuses.
- **Recordatorios** (`POST posgrado/tramite/{id}/recordar`, `Posgrado\Services\Recordatorios`): la tarjeta «Quién falta y
  recordatorios» lista a quien tiene algo pendiente: firmantes por enlace (se les reenvía un enlace nuevo), la Coordinación
  (documentos por firmar), Apoyo a Grado (cuando el paso le toca) y el egresado (lo recuerdan su dirección o el personal).
  Cada destinatario recibe a lo más un recordatorio cada 12 horas por trámite (`pos_eventos` tipo `rec:<clave>`); queda en
  la bitácora quién lo mandó. Sirve también para los firmantes del definitivo.
- Avisos: `Aviso::direccion` (director y codirector), `Aviso::apoyo` (personal de `posgrado.departamentos`/`gestores`),
  `Aviso::coordinacion` (correo del ajuste `posgrado_coordinador_correo`) y `Aviso::egresado`.

## Firma electrónica UAEMéx (FISE) en el examen definitivo

No confundir con la firma electrónica del sitio (aún no aprobada). La FISE es la firma institucional con la que el sínodo
firma el acta en el SICDE; su vigencia se registra en Traza FI (`usuarios.fise_vigencia`, «Mi perfil»; en posgrado también
al firmar el visto bueno del definitivo). Al programar un **examen definitivo** de licenciatura (cuando el Coordinador de
Docencia firma la asignación del jurado, `Titulacion\Services\Jurado::firmarAsignacion`) o de posgrado
(`GestionController::programacion`), `Perfil\FirmaUaemex::revisarParaExamen` revisa la vigencia de cada sinodal a la fecha del
examen. **No impide programar**: a quien no la tenga registrada o la tenga vencida ese día se le manda un aviso urgente
(bandeja, push y correo) para renovarla en fise.uaemex.mx y registrar la nueva vigencia al menos 5 días naturales antes del
examen; queda en la bitácora del personal y, en posgrado, se avisa también al director. El visto bueno del previo no pide
vigencia (el acta del previo se llena a mano).

## Archivos

`Catalogo` (momento 0, `requisitosPrevio`, constantes `PREVIO_*`), `Flujo` (`evaluarPrevio`, `pasoPrevio`, `externosAlPrograma`),
`Services/Formatos` (`datosPara`, `solicitudPrevio` y variantes previas de visto bueno, invitaciones y acuse),
`Services/Firmas` (firmantes desde `datos.previo.miembros`), `Services/Recordatorios`, `Services/Aviso`,
`TramiteController` (`previo`, `recordar`), `GestionController` (`previo*`), vistas `tramite.php`,
`gestion_tramite.php`, `firma.php`, `_firmantes.php`. Sin migración: todo vive en `pos_tramites.datos` (cifrado),
`pos_hitos` (`programacion_previo`, `acuse_previo_cierre`, `resultado_previo`), `pos_firmas` y `pos_eventos`.

# Módulo Titulación

Trámite de evaluación profesional en línea. Entradas de menú: **Licenciatura**, **Posgrado** (reservada) y **Validar trámites** (personal).

## Flujo

El pasante elige entre *sin trabajo escrito* (Aprovechamiento, EGEL, Créditos en estudios avanzados) y *con trabajo escrito* (Artículo, Ensayo, Memoria, Aplicación, Autoempleo, Residencia, Tesina, Tesis). El asistente recorre etapas definidas en `Catalogo.php`: captura de datos (una sola vez), formatos llenados para firmar, subida de PDF por documento y pasos propios del departamento (autorizaciones, oficios, fechas y resultado). El personal valida cada PDF (validar o devolver con observaciones) y registra los hitos; el sistema avanza solo cuando la etapa queda completa.

## Quién ve la titulación de licenciatura

Alumnado de licenciatura desde 7.° semestre o con estudios concluidos (lo declara en `perfil/completar`; ver `docs/CONTEXTO_DEL_SITIO.md`, §4),
quien ya tiene un trámite y las cuentas de egresado. Antes de crear el trámite se pide confirmación. Administración ve todas las funciones; el
dictamen de un comité lo firma solo quien lo encabeza.

## Instalación

1. Aplicar `database/migrations/017_titulacion.sql` (crea `tit_*` y el ajuste `titulacion_subdirector`).
2. Copiar `app/Modules/Titulacion/`. Los archivos subidos se guardan en `storage/titulacion/<id>/`.
3. Personal autorizado: cuentas con rol titular, operativo o coordinador en las dependencias de `titulacion.departamentos` (`app/config.php`), los correos de `titulacion.gestores` y los administradores.
4. El nombre del Subdirector Académico se captura una vez en **Ajustes** (`titulacion_subdirector`) y se imprime en todos los formatos.

## Cuando cambien los formatos oficiales

Reemplazar los archivos en `docs/licenciatura/` y ejecutar `python3 tools/titulacion_preparar.py` (requiere `pdfplumber`, `pypdf` y `pypdfium2`). Regenera `plantillas/` y `formatos/pdf_specs.json`. Los requisitos y documentos por modalidad se editan en `Catalogo.php`.

## Pruebas

`php tools/test_titulacion_formatos.php` genera todos los PDF y Word con datos de ejemplo en un directorio temporal.

## Configuración de formatos y requisitos (solo administración)

Menú **Titulación → Configurar formatos** (`titulacion/configuracion`). Requiere aplicar también `database/migrations/018_titulacion_configuracion.sql`.

- **Formatos**: se puede reemplazar la plantilla de cualquier formato, abrir el **visor de coordenadas** (arrastrar y redimensionar cada campo sobre la plantilla, colocar casillas, ajustar tamaño y alineación, vista previa con datos de ejemplo), retirar un formato para que deje de generarse o pedirse, restablecerlo al original y añadir formatos nuevos a partir de un PDF. La hoja membretada del protocolo también se reemplaza desde ahí.
- **Requisitos documentales**: por documento y por opción de titulación (o para todas) se decide si se pide, si se entrega en físico (se marca con asterisco) y si el original se coteja. Se pueden añadir documentos o entregas presenciales nuevos.
- **Dos validaciones por documento** (licenciatura y posgrado): 1) *formato correcto y legible* y 2) *cotejado con el original*. Son independientes; cada una guarda quién y cuándo. El cotejo puede hacerse en cualquier momento después de que se envía el PDF, los originales los puede llevar un amigo o familiar (licenciatura: Departamento de Titulación; posgrado: Estudios Avanzados, con su Auxiliar) y **no se sella ni se estampa nada** en el documento. Si el PDF se reemplaza, se repiten ambas. En licenciatura el cotejo no detiene las etapas, pero sin ambas validaciones no se solicita el examen definitivo ni se registra la toma de protesta (`Flujo::evaluar`, `sin_cotejo`). En posgrado hacen falta ambas para emitir el oficio de cotejo y, con él, proponer sínodo y programar el definitivo. El examen previo no pide cotejo. Migración `115_cotejo_sin_sello.sql`.
- Los cambios aplican de inmediato a todos los trámites. Quedan en la bitácora de la misma pantalla.
- Las plantillas reemplazadas se guardan en `storage/titulacion_formatos/`. Los PDF deben ser legibles por FPDI (PDF 1.4 sin xref comprimido); el sistema intenta convertirlos con Ghostscript si está disponible y, si no, indica cómo guardarlos.
- Si los PDF oficiales se vuelven a procesar con `tools/titulacion_preparar.py`, las coordenadas editadas en el visor no se pierden: prevalecen sobre las del archivo hasta que se use «Restablecer al original».

## Revisión de protocolos por comisiones

> **Doble ciego (desde la migración 080).** Los revisores reciben solo una copia anónima del protocolo (sin pasante ni asesoría) y no saben de quién es hasta que se aprueba y se emite su constancia; ni el pasante ni su asesoría conocen a sus revisores, los revisores se proponen por sorteo equitativo que el responsable aprueba o edita, la primera ronda dura 3 días hábiles, se recuerda automáticamente desde el día 4 y al aprobar la plataforma entrega el protocolo registrado con portada. Detalle en `docs/TITULACION_DOBLE_CIEGO.md`; donde esta sección diga «nunca quién evaluó» o «7 días hábiles», rige ese documento.

Requiere `database/migrations/019_titulacion_revision_protocolos.sql`. El menú de cada persona muestra solo lo que le toca (las entradas usan `condicion` en `module.json`).

1. **Pasante**: sube su protocolo firmado en la etapa «Protocolo y aprobación del tema» y ve una línea de tiempo (subido, recibido, en la comisión, en evaluación, dictamen). Ve el dictamen consolidado como «Revisor 1, 2…», sin nombres (la revisión es doble ciego en ambos sentidos). Un pasante de licenciatura no ve la entrada de posgrado.
2. **Personal operativo** (*Protocolos recibidos*): recibe aviso por correo, revisa y turna cada protocolo a la comisión de la licenciatura.
3. **Encargado de comisión** (*Mi comisión*): elige a los evaluadores de su comisión; cada uno recibe un enlace personal con fecha límite (por defecto 7 días hábiles). Ve un semáforo por evaluador (verde, ámbar, rojo, azul = firmada), envía recordatorios y, cuando todos firmaron, consolida y firma el dictamen.
4. **Evaluador** (*Protocolos por evaluar*): redacta recomendaciones de forma y de fondo, indica si se aprueba y si requiere al coordinador, y firma; se genera el formato «Revisión de protocolo» (`RevisionProtocolo.pdf`, editable en el visor).
5. Si el dictamen no aprueba, el pasante corrige y sube de nuevo (2ª revisión); si aprueba, el documento queda validado y Titulación continúa con el oficio de aprobación.

**Estructura** (administración, `/titulacion/estructura`): por licenciatura, **un encargado** (normalmente su coordinador; al elegir a otro, el anterior pasa a integrante) y los **integrantes del comité de revisores**. Las personas se eligen con `SelectorPersonas` y deben tener cuenta activa; la comisión las reconoce por su correo (`tit_comision_miembros`). Con el Coordinador de Docencia vigente a la vista se puede asignar como encargado con un botón. Quien aún no se registra se anota con nombre y correo institucional («Anotar a alguien que aún no se registra»): la comisión lo reconoce por su correo y podrá revisar en cuanto verifique su cuenta con ese correo; la lista del cuadro no lo retira, se quita con su propio botón. **Parámetros** (Configurar formatos → Parámetros de revisión): plazo en días hábiles, aviso del semáforo, nivel de firma, días no laborables y vigencia extra del enlace.

### Enlaces con token (seguridad)

El correo del evaluador lleva un enlace personal (`/titulacion/revision/t/<token>`). El token es aleatorio de 256 bits, se guarda solo su huella SHA-256, abre únicamente esa asignación y vence a la fecha límite más la vigencia extra; un recordatorio lo reemplaza y el anterior deja de funcionar. Con el enlace se puede leer el protocolo y guardar borradores sin cuenta, y un banner (no una notificación del navegador) indica que para firmar hace falta una cuenta verificada con ese mismo correo; si ya hay sesión con ese correo, el enlace redirige a la vista normal. Quienes asignan, turnan o dictaminan siempre inician sesión. Los intentos con tokens inválidos tienen límite por IP y quedan en la bitácora de auditoría.

Los avisos usan el correo de la plataforma (`correo.api_token` en `config.local.php`); sin ese token no se envían (en modo `debug` se registran en `storage/logs/titulacion-correos.log`).

## Firma electrónica: mientras no la aprueben los Consejos

Mientras los HH. Consejos Académico y de Gobierno no aprueben la firma electrónica, los sellos que estampa la plataforma se rotulan **«CONFORMIDAD»** con la leyenda *Registro interno*: sirven como evidencia de control interno (quién dio su visto bueno, cuándo y la huella SHA-256 del archivo), no como firma con validez legal. Los oficios y constancias que deban surtir efectos legales se firman en autógrafo. La **firma automática programada** (piloto) debe mantenerse apagada. Al aprobarse la firma electrónica, basta fijar el ajuste `titulacion_rotulo_firma` en `firma` para volver al rótulo «FIRMA ELECTRÓNICA».

## Asesor y coasesor del trabajo

**Mis asesorados** (`/titulacion/asesorados`, en «Me toca atender»): quien aparece como asesor o coasesor en el protocolo (por su correo, el vigente o uno anterior verificado; nunca por nombre) ve cómo va cada estudiante que asesora: etapa, lo que falta del expediente (datos y PDF por subir u observados) y su siguiente paso. Abre el expediente del asesorado y puede llenar los datos y subir los PDF de la etapa en curso; firmar, confirmar, «No me aplica» y dejar el trámite siguen siendo del pasante, y los datos de la propia asesoría no los cambia. Lo que hace queda en la bitácora del trámite con su nombre. La revisión del protocolo sigue en doble ciego: la asesoría ve lo mismo que el pasante y nunca a los revisores (`docs/TITULACION_DOBLE_CIEGO.md`). En **posgrado** el director o codirector de tesis tiene lo mismo en `/posgrado/asesorados` (grupo «Obtención de grado»): captura los datos del egresado y sube sus PDF; los datos de la dirección de tesis, pedir el voto, firmar y proponer el sínodo son del egresado.

**Coasesor en licenciatura: aval de los H.H. Consejos.** Si el protocolo registra coasesor, el expediente lo marca con un aviso rojo (lo ven el pasante, su asesor, su coasesor y Titulación: `views/_aviso_coasesoria.php`) hasta que Titulación valida la **solicitud de aval de coasesoría** dirigida a los H.H. Consejos Académico y de Gobierno (formato `coasesoria`: justificación, datos del sustentante y del asesor, modalidad del trabajo escrito). Es un documento obligatorio de la etapa «Desarrollo del trabajo escrito» (`solicitud_coasesoria`, `solo_si: coasesor`), es decir, después de aprobado el protocolo y antes de solicitar la fecha del examen previo: la etapa no se completa sin él y la siguiente (donde se pide la fecha) queda bloqueada. Se genera sin confirmar antes la etapa (`sin_confirmar`), con la justificación capturada en «Solicitudes y formatos adicionales»; la firman por correo el asesor y el coasesor propuesto (`DocumentosGenerados::generarParaFirmas`) y después la valida Titulación para ingresarla a los Consejos. No aplica si la fecha del previo ya se había fijado.

Las constancias de director y codirector salen de `datos.protocolo` del trámite. Una solicitud de cambio de asesor o de coasesoría solo genera el formato; cuando el Comité o los Consejos la autorizan, el personal la registra en el expediente (panel «Asesor y coasesor»). Si el resultado ya estaba registrado, las constancias de director y codirector se rehacen sobre el mismo archivo y vuelven a firma.

## Registros del departamento (Excel 2015-2026)

La migración `040_titulacion_recientes.sql` solo crea las tablas. Lo que el departamento llevaba en Excel (carpeta `baseDatosTit/recientes`, fuera de git) se carga con `database/datos_privados/040_datos_recientes.sql`, que también queda fuera de git porque el repositorio es público y trae nombres, cuentas, correos y teléfonos de estudiantes: se aplica a mano con `mysql` después de la migración. Ambos archivos los genera `python tools/importar_titulacion_recientes.py` (requiere `openpyxl`) y la carga es repetible: cada tabla tiene una huella o clave única y se usa `INSERT IGNORE`; en `tit_historico` solo se agregan actas que no existen y se llenan vacíos, nunca se sobrescribe lo capturado.

| Excel | Destino |
|---|---|
| Control de libros de licenciaturas (actas) | `tit_historico` (actas nuevas y vacíos) y `tit_actas_aplazamiento` |
| Solicitud EGEL, aprovechamiento y créditos (2015-2026, con las hojas por lote) | `tit_solicitudes_historicas` (las filas repetidas entre hojas se funden en una) |
| Recepción de protocolo y hoja «Protocolos» de Oficios 2026 | `tit_protocolos_recibidos` |
| Control de oficios y Oficios 2026 | `tit_oficios_control` (tipo y persona deducidos del texto) |
| Artículo 5 | `tit_articulo5` |

Consulta: menú **Constancias y oficios → Registros del departamento** (`titulacion/constancias/registros`). Al buscar un expediente en *Registrar o completar un expediente* aparece un recuadro con los antecedentes de esa persona en estos registros.

Fechas: Excel invirtió día y mes en muchas celdas (2026-05-11 era el 5 de noviembre) y repitió años al arrastrar. El importador las corrige por el orden de las filas; las que no pudo decidir se cargan tal cual con `fecha_revisar = 1` (filas en amarillo en la consulta). Las fechas de actas que ya estaban en el historial no se tocan, salvo las que quedaron en el futuro por un año arrastrado (solo cambia el año, y solo si el valor sigue siendo el original). Las demás sospechas quedan en `baseDatosTit/fechas_libro_por_revisar.csv` para revisión humana. La licenciatura de lo recibido sin ella se completa por cuenta con el historial; lo que no tiene cuenta conocida queda sin licenciatura.

## Verificación final del expediente y envío a Servicios Escolares

Requiere `database/migrations/045_titulacion_expediente_final.sql`. Cuando la evaluación profesional concluye con resultado favorable, el personal de Titulación (menú **Titulación → Expedientes a Servicios Escolares**, `titulacion/expedientes`) verifica el expediente con el «Formato de integración de expediente» de la opción de titulación (aprovechamiento, EGEL, créditos, artículo y trabajos escritos; los renglones están en `Services/ExpedienteFinal::renglones`).

- Los documentos que la plataforma ya validó se marcan solos; lo que se entrega en físico (fotografías, acta, dictámenes que no se suben) lo confirma la persona responsable, y los renglones «sólo si aplica» pueden quedar como «No aplica». Con todo cubierto se firma la constancia de verificación («Hago constar…») y el trámite pasa a **verificado**.
- **Exportar** genera una carpeta comprimida (uno o varios expedientes) con los PDF en el orden del formato, el formato llenado, el formato de revisión y un índice con SHA-256; los expedientes pasan a **enviado** y queda un lote en la bitácora. Un verificado puede reabrirse mientras no se envíe.
- El pasante ve en su ruta los pasos «Verificación final» y «Envío a Servicios Escolares».

### Cuentas y recorrido de prueba

`php tools/titulacion_pruebas_semilla.php` crea (solo en bases locales) una cuenta por actor y un pasante por opción; escribe las contraseñas en `cred_titulacion_pruebas.txt` (ignorado por git). `tools/manual_titulacion/` contiene el arnés Playwright que recorre el flujo y toma las capturas para los manuales.

---

# Titulación de Posgrado y navegación simplificada (iniciado el 16 de noviembre de 2026)

Esta sección es la memoria de continuidad del trabajo: léela completa antes de retomarlo en otra sesión.

## Encargo y decisiones tomadas

El Subdirector Académico pidió: (1) un módulo de titulación de posgrado basado en `formulariosPosgrado/` (carpeta local, fuera de git) con los oficios en hoja membretada como en licenciatura; (2) un menú principal simple; (3) que el trámite de licenciatura deje de intimidar al mostrar tantos pasos; (4) presentación atractiva e intuitiva. Decisiones confirmadas con él:

- **Alcance**: flujo completo de evaluación de grado, de los requisitos a las constancias posteriores al examen.
- **Quién captura**: el **egresado**. Él captura sus datos, la propuesta de sínodo, fecha y hora; la plataforma genera los formatos para que el director de tesis y el sínodo firmen **en autógrafo**, y el egresado sube los firmados. La Auxiliar de Estudios Avanzados (Coordinación de Estudios Avanzados) valida, coteja y emite los oficios. Director y sinodales no necesitan cuenta.
- **Publicación**: directo a producción por **FTP** (`ftp.fingenieria.mx`, credenciales en `cred.txt`, fuera de git). Como no pasa por `tools/desplegar.sh`, el marcador `ultimo_commit` del servidor queda atrás: el siguiente `desplegar.sh` verá estos archivos como cambiados en el servidor y habrá que usar `--forzar` una vez, después de confirmar que el commit local contiene lo mismo que se subió.
- **Menú**: corto, con páginas de entrada. Aplica a todo el sitio.

## Arquitectura

**Módulo nuevo `app/Modules/Posgrado/`** (clave `posgrado`, rutas `posgrado/...`, tablas `pos_*`, migración `048_posgrado_evaluacion_grado.sql`). Es autocontenido conforme a `docs/GUIA_MODULOS.md`; de Titulación solo reutiliza servicios de presentación: `Services\Hoja` (hoja membretada, folio y QR de verificación), `Services\Calendario` (días hábiles) y `App\Core\LemaAnual`. No se mezcló con el motor de licenciatura (`Catalogo`/`Flujo`) porque el proceso, los actores y la dependencia que atiende son distintos. La ruta antigua `titulacion/posgrado` redirige a `posgrado`.

El trámite se presenta al egresado en **cuatro momentos**, no en una lista de pasos:

1. **Reúne tus requisitos**: datos del interesado y los requisitos de `REQUISITOS EVALUACION DE GRADO CEA-FI` (los de doctorado y el art. 53 del REA solo cuando aplican; fotografías y USB son entregas físicas que marca el personal). Genera el Voto aprobatorio (R 7) y el Formato de datos del interesado (R 24). Cierra cuando todos los documentos están validados y cotejados con el original y se emite el **Oficio de cotejo**.
2. **Propón sínodo y fecha**: cinco propietarios y dos suplentes (art. 65 del REA), fecha, hora y modelo de tesis. La fecha debe estar al menos a 10 días hábiles (se sugieren 15). Genera la **Solicitud de evaluación de grado** y el **Visto bueno del sínodo**; el egresado sube ambos firmados y el comprobante de firma electrónica vigente (SICDE) de los sinodales.
3. **Invitaciones al sínodo**: el personal confirma fecha y lugar y emite los **oficios de invitación**, el **acuse** y la **notificación al director**; el egresado sube el acuse firmado a más tardar dos días antes.
4. **Examen y cierre**: el personal registra el resultado; el egresado registra su folio del SICDE (48 horas); se emiten las **constancias** de revisores y de director/codirector/tutor, la de no adeudo de equipo y el **formato de integración de expediente**.

Quien firma los oficios (Coordinación de Estudios Avanzados) y los datos de contacto de la Auxiliar de Estudios Avanzados se leen de `ajustes` (claves `posgrado_*`), editables en **Posgrado → Configuración**; los costos de los recibos están en `Posgrado\Catalogo`. Personal autorizado: administradores, `posgrado.gestores` y cuentas titular/operativo/coordinador de `posgrado.departamentos` (`app/config.php`), o concesión `posgrado.personal`.

**Navegación** (`App\Core\InterfaceUi` y `app/Views/layouts/app.php`): el menú lateral muestra un enlace por grupo (Inicio, Trámites, Titulación, Agenda, Comunidad, Recursos, Administración…). Un grupo con varias entradas abre una **página de entrada** con tarjetas (`seccion/<grupo>`, módulo Portal) construida con las mismas entradas de los manifiestos, así que permisos, roles y `condicion` no cambian: solo cambia dónde se muestran. Los módulos siguen declarando su menú igual que antes.

**Licenciatura**: solo cambió la presentación (vistas de `Titulacion`), no el flujo ni las rutas. La entrada pregunta primero «¿con o sin trabajo escrito?», el trámite abre con una sola tarjeta «Tu siguiente paso» y el recorrido completo queda plegado y agrupado por etapa.

## Método de trabajo

La sesión de IA que orquesta escribe las especificaciones, reparte el trabajo en tres agentes con archivos disjuntos (Posgrado; navegación; presentación de licenciatura), revisa sus reportes y el código, prueba en un clon local (PHP 8.3 + MariaDB, sesión simulada) y publica. Los archivos de `formulariosPosgrado/` son la fuente de los textos de cada oficio.

## Datos académicos de posgrado (18 de noviembre de 2026)

Migración `053_posgrado_academico.sql`: `asignaturas` (catálogo con programa y horas), `profesor_asignaturas` (quién imparte qué en cada periodo), `pos_comites` (comité tutoral por estudiante; nombre y número de cuenta cifrados con `Cifrado` e índice ciego) y `pos_comite_miembros` (director, codirector, tutores; `profesor_id` cuando el nombre coincide de forma única con una ficha del directorio, si no queda el nombre). Carga repetible desde los Excel de la carpeta EXCELES: `python tools/exceles_posgrado_a_json.py <carpeta> database/datos_privados/053_posgrado_academico.json` y `php tools/importar_posgrado_academico.php database/datos_privados/053_posgrado_academico.json` (`--simular` para probar). En producción: 41 asignaturas, 97 asignaciones profesor–asignatura 2026B, 64 adscripciones a programas específicos, 64 comités con 144 integrantes (106 ligados a su ficha; 26 nombres sin ficha, sobre todo externos o escritos distinto) y el coordinador de MCI. Faltan cuentas para registrar los coordinadores de DCTBC, MIAA y MICS, y RFC para los de DCI y MMT. La base local (XAMPP) se carga con el mismo importador cuando MySQL esté encendido.

## Plantillas para solicitar constancias (18 de noviembre de 2026)

Migración `052_constancias_plantillas.sql` (`cst_plantillas`, `cst_plantillas_historial`, `cst_solicitudes.plantilla_id`; servicio `Constancias\Services\Plantillas`). Editor en `titulacion/constancias/textos` para quien puede editar los textos: crear, editar, duplicar, activar/desactivar y vista previa en PDF. Marcadores `{clave}` (texto, fecha, número, texto largo o tabla); `{fecha_letras}`, `{firmante}`, `{cargo_firmante}` y `{suscribe}` se llenan solos. Al solicitar se elige la plantilla y el texto resultante queda editable antes de la vista previa.

## Cambios del 17 de noviembre de 2026 (cuarta entrega)

**Constancias en el menú principal** (módulo `app/Modules/Constancias`, migración `051_constancias.sql`, tablas `cst_folios`, `cst_solicitudes`, `cst_historial`). Grupo «Constancias» con dos categorías (Consejos y las constancias de Titulación tienen ahora su propio grupo): «Constancias firmadas», lista única de las ya firmadas, ordenable por fecha de emisión, de firma o departamento, que reúne sin copiar datos las de Titulación (`tit_constancias`), Posgrado (`pos_generados`) y las solicitadas aquí (`Services/Indice`); cada quien ve las que recibió ya firmadas, el personal las de su departamento y administración y Subdirección todas. «Solicitar una constancia» (solo personal): destinatario («A QUIEN CORRESPONDA» por omisión), cuerpo escrito (negritas con `**`, tablas con `|`) o en .docx (párrafos y tablas; sin macros, máx. 2 MB), persona a quien se extiende y firmante elegido entre titulares y coordinadores. Hoja membretada, folio `<SIGLAS>/CONST/<n>/<AAAA>` consecutivo por departamento firmante (siglas en el ajuste `constancias_siglas` o derivadas del nombre) y QR a `constancias/verificar/{codigo}` (única ruta pública). El firmante recibe un correo con enlace a `constancias/firmar/{id}`, firma con sesión (sello «CONFORMIDAD») o devuelve con observación; firmada, avisa al solicitante y a la persona. Las entradas de constancias de Titulación se movieron a este grupo (mismas rutas). Datos de la solicitud cifrados con `Cifrado`.

**Regreso tras el login**: el Router recuerda el destino de un GET sin sesión y `Auth::destinoPermitido` acepta los enlaces de los avisos (firmas de constancias y de posgrado, pendientes y constancias de titulación, notificaciones).

**Constancias históricas**: las 61 que esperaban firma de la Subdirección se regeneraron con fecha 17/11/2026 y se firmaron a nombre del Dr. Javier Salas García (cuenta academica_fi@uaemex.mx). `Persona::tratamiento` ya no antepone «Doctorado» cuando el nombre trae «DR.» y abrevia el grado; el aviso de constancia firmada se reescribió. Los enlaces de correo se arman con `app.url_publica` sin `url()`: un script fuera del front controller los había generado bajo `/ca_dsyc/` (se corrigieron las notificaciones y se mandó aclaración a los 19 profesores). **Regla para scripts auxiliares en el servidor: no generar correos desde ellos sin revisar los enlaces.**

## Cambios del 17 de noviembre de 2026 (tercera entrega)

**Borrar, dejar en pausa y retomar una modalidad** (licenciatura y posgrado; servicios `Titulacion\Services\Abandono` y `Posgrado\Services\Abandono`, migración `050_abandono_modalidades.sql`: estado `abandonado`, `abandonado_en`, `abandonos`). Solo una modalidad activa por persona: iniciar o retomar otra pide confirmar y la actual se borra o se abandona. Se **borra definitivamente** solo si nadie más intervino (cualquier acción ajena: validación, cotejo, firma hecha, revisión o dictamen del comité, oficio, constancia, hito del personal, jurado ratificado); si hubo intervención pasa a **abandonado**: se conserva todo, las constancias siguen vigentes para quienes participaron, las firmas pendientes quedan en pausa, el personal lo ve con su filtro y no como pendiente, y el pasante lo retoma donde se quedó desde «Abandonadas». Rutas `…/tramite/{id}/dejar`, `…/tramite/{id}/retomar` y la confirmación de cambio de modalidad. La antigua acción «cancelar» ya no pone `cancelado`.

**Manuales.** Licenciatura: un PDF por actor y opción y un consolidado por actor (9 actores × 11 opciones). Posgrado: egresado, director, sinodal, Coordinación, la Auxiliar de Estudios Avanzados y supervisión, por modalidad y consolidado. 123 PDF de 4 a 39 páginas, todos menores a 4 MB, con capturas reales de datos ficticios. Se descargan sin iniciar trámite desde la página de cada opción (`titulacion/licenciatura/modalidad/{clave}`, `posgrado/modalidad/{clave}`), desde las tablas comparativas `titulacion/manuales` y `posgrado/manuales`, y cada actor ve su consolidado en sus pendientes. Rutas `titulacion/manual/{actor}/{opcion}` y `posgrado/manual/{actor}/{modalidad}` (sesión, listas blancas, adjunto `no-store`). Los PDF viven en `storage/manuales/` (no versionado; se suben por FTP). Para regenerar: `php tools/manual_titulacion/semilla_manuales.php`, `python3 tools/manual_titulacion/recorrido.py`, `python3 tools/manual_posgrado/recorrido.py`, `python3 tools/manual_titulacion/recortar_capturas.py <img>`, `bash tools/manuales_publicar.sh`, `bash tools/manual_titulacion/probar_descargas.sh` (solo en una base local; variables `MANUAL_BASE`, `MANUAL_CHROME`, `MANUAL_LOGIN`). Los `.tex` se regeneran completos: el texto se corrige en los diccionarios de cada `generar_latex.py`. Las capturas (`docs/manuales/*/img/`) no se versionan. Los manuales anteriores quedaron en `.tmp/manuales_anteriores_20261116` (local).

**Pendientes.** Las modalidades de posgrado distintas de tesis comparten el recorrido de tesis (capturas hasta el voto del director). `tools/titulacion_pruebas_semilla.php` falla en bases sin `programa_id=1`; `docs/PLAN_PRUEBAS_MANUALES_TITULACION.md` describe el arnés anterior.

## Cambios del 17 de noviembre de 2026 (segunda entrega)

**Firmas en línea en Posgrado (sin firmas autógrafas).** Igual que en licenciatura: cada firmante recibe un enlace personal por correo (`/posgrado/firma/t/{token}`, token de 32 bytes, solo su SHA-256 en `pos_firmas`, vigencia `posgrado_token_dias`, reenvío que invalida el anterior, 30 intentos por IP cada 15 min) y la plataforma estampa con `Titulacion\Services\SelloPdf` un sello «CONFORMIDAD · registro interno» mientras los Consejos no aprueben la firma electrónica. Firman: el director (voto aprobatorio y solicitud), cada sinodal (visto bueno con sus respuestas Sí/No en su renglón, y acuse de su invitación), la Coordinación de Estudios Avanzados con sesión en `posgrado/firmas` (cotejo, no adeudo, invitaciones, acuse, notificación, constancias, integración) y el egresado (formato de datos). Los externos firman sin cuenta; quien tiene cuenta con ese correo firma también desde sus pendientes. Firma por la Coordinación quien tenga el correo del ajuste `posgrado_coordinador_correo` o sea `titular` de un departamento de `posgrado.departamentos`; administración y Subdirección solo supervisan. Si cambian los datos antes de que firmen todos, el documento se regenera y sus firmas se cancelan; firmado por todos, sus datos quedan fijos (la Auxiliar de Estudios Avanzados puede anular un voto o formato de datos antes del cotejo). Servicio `Posgrado\Services\Firmas`, controlador `FirmaController`, migración `049_posgrado_firmas.sql`.

**Vigencia de la firma electrónica UAEMéx (FISE, la del acta en el SICDE de Control Escolar; distinta del sello de la plataforma).** Campo «Vigencia de mi firma electrónica UAEMéx» en Mi perfil (`usuarios.fise_vigencia`, con la indicación de verificarla en https://fise.uaemex.mx/). Cada sinodal la declara al dar su visto bueno (precargada si tiene cuenta; al firmar se actualiza su perfil). La vigencia **no impide programar** el examen definitivo (licenciatura o posgrado): al programarlo, `FirmaUaemex::revisarParaExamen` revisa la de cada sinodal a la fecha del examen y a quien no la tenga vigente le manda un aviso urgente (bandeja, push y correo) para renovarla y registrar la nueva vigencia al menos 5 días naturales antes; queda en la bitácora del personal (detalle en `docs/POSGRADO_PREVIO.md`). En el visto bueno de posgrado se sigue mostrando la alerta si no alcanza un mes después del examen, y el sinodal corrige la fecha desde su mismo enlace. Ya no se sube comprobante en PDF. Aviso único en Notificaciones cuando falta un mes o menos (`usuarios.fise_avisada`), generado por el proveedor `pendientes` de Perfil (`Perfil\FirmaUaemex`), que se ejecuta al navegar el sitio.

**Visibilidad por actores.** Administración y Subdirector Académico (correo que resuelve `SubdireccionFirma::correoSubdirector()`) ven siempre Licenciatura y Posgrado. Licenciatura (`TitulacionAccess::menuLicenciatura` y `esActor`): pasantes de licenciatura, personal de Titulación, evaluadores, encargados de comisión, quien firma, quien tiene constancias y quien aparece como asesor, sinodal o coordinador de docencia. Posgrado (`PosgradoAccess::veTramite`, `menuGestion`, `tieneFirmas`): alumnos de posgrado, personal de Estudios Avanzados y quien tiene firmas de Posgrado con su correo (director o sinodal, que ven solo «Posgrado: firmas»). Las rutas privadas responden 403/404 a quien no es actor. `posgrado.publicado` = `true`.

**Pendiente de esta entrega.** Envío real de correo sin probar (solo el registro de depuración); reprogramación completa después de «aplazado» sin probar; una cuenta con correo aún no verificado no puede firmar desde su enlace sin cerrar sesión. Siguen vigentes los pendientes 2 a 7 de la sección siguiente, salvo el 2 (ya resuelto con la anulación por la Auxiliar de Estudios Avanzados).

## Estado al 17 de noviembre de 2026 (publicado en producción)

**Publicado.** El 17 de noviembre de 2026 se subieron por FTP 39 archivos a `fingenieria.mx` (módulo `Posgrado` completo, navegación corta, vistas de licenciatura, `app/config.php`, `ux.css`, migración 048 y `actualizar.sql`) y se aplicó la migración `048_posgrado_evaluacion_grado.sql` en la base de producción (tablas `pos_tramites`, `pos_documentos`, `pos_hitos`, `pos_eventos`, `pos_generados`). Comprobado en el servidor (PHP 8.5): sin errores de sintaxis, 36 módulos válidos, la hoja membretada genera PDF y la llave de cifrado está disponible. La copia de los 16 archivos reemplazados está en `.tmp/respaldo_servidor_antes_20261117.tgz` (local, fuera de git) por si hay que revertir. Como no se usó `tools/desplegar.sh`, el siguiente despliegue con ese guion necesitará `--forzar` una vez.

**Qué quedó.**
- Navegación: `InterfaceUi::GRUPOS` y `InterfaceUi::navegacion()` (un cálculo por petición), un enlace por grupo en `layouts/app.php`, páginas de entrada `seccion/<slug>` (`Portal\SeccionController`), migas Inicio / Grupo / Página. Las tarjetas toman su texto del campo `descripcion` de cada entrada de menú del manifiesto (nuevo, opcional) o del catálogo `consulta`. `posgrado` y `concursos` se agrupan en Titulación y Comunidad; `seguridad` y `perfil` en Recursos → «Mi cuenta». Administrador: de 58 enlaces a 9; alumno: de 28 a 8.
- Licenciatura (solo vistas): entrada con «¿Cómo quieres titularte?», tarjeta «Tu siguiente paso», barra por etapas. **Regla del Subdirector: nunca mostrar conteos de pasos («1 de 41 pasos»); solo etapas, con «Lista», «En curso» o «Más adelante».**
- Posgrado: `app/Modules/Posgrado/` (controladores `Tramite`, `Gestion`, `Configuracion`; `Catalogo` con los requisitos; `Flujo` con los cuatro momentos; `Services/Formatos` con los 12 documentos; `Services/Aviso`). `php tools/test_posgrado_formatos.php` genera los 24 PDF de prueba.

**Particularidades de Posgrado que conviene conocer.**
- `datos` de trámites e hitos se guardan cifrados con `App\Core\Cifrado`.
- Los oficios de posgrado no llevan QR de verificación (el verificador depende de `tit_tramites`); llevan folio `PG-AAAA-0000` y número de hoja en un pie propio (`Formatos`, escrito por reflexión sobre FPDF porque `Hoja` es `final`).
- Los avisos usan `Notificaciones::crear` y `HostingerMailer`; el envío real de correo no se probó.
- Quien firma y el contacto de la Auxiliar de Estudios Avanzados se editan en `posgrado/configuracion`; por omisión el nombre de contacto va vacío y no se incluyen correos personales ni celulares.

**Pendiente.**
1. Probar en producción con cuentas reales de cada papel (egresado de maestría y de doctorado, la Auxiliar de Estudios Avanzados): la verificación con sesión solo se hizo en el clon local.
2. Pantalla para que el personal corrija los datos del interesado después del cotejo (hoy quedan bloqueados).
3. Invitación al sínodo cuando la integrante es la propia Coordinadora (debe firmarla el Director).
4. Formato de pago de sinodales (`FORMATO para pago de sinodales...xlsx`).
5. Decidir si las cuentas de egresado externo (correo personal) pueden entrar a `posgrado` y a `seccion/*`: hoy `Router` y `ModuleManager` las limitan a `titulacion`, por eso su menú se pinta sin páginas de entrada.
6. En el servidor siguen 21 archivos `.bak*` en `app/Modules/Titulacion` (contrario a `docs/DESPLIEGUE.md`).
7. Revisar en móvil las pantallas de gestión y configuración de Posgrado.

## Seguimiento y rezagos, y elección de revisores (2026-12-11, migración 090; publicado el 2026-12-12)

- **`/titulacion/trazabilidad`** («Seguimiento y rezagos», pestaña de Protocolos): una fila por trámite de licenciatura de todas las carreras con paso actual, «en manos de», días hábiles sin movimiento y **semáforo** (`Services\Trazabilidad`). Lo ven Titulación, administración, Subdirección, responsables de comité y Coordinador de la carrera (de sus carreras o de todas) y los **revisores**, estos **sin nombres** (doble ciego: solo folio, carrera y avance). Verde < 10 días hábiles sin movimiento, ámbar desde 10, rojo desde 20 (ajustes `titulacion_traza_ambar` / `titulacion_traza_rojo`); con el protocolo en Titulación o con el responsable del comité, 3 y 6; una revisión con plazo vencido es rojo; en pausa gris; concluido azul. Es solo consulta; Titulación tiene en cada fila el botón «Expediente» (`/titulacion/gestion/{id}`) para atender al rezagado.
- **Cómo se eligen los revisores** por licenciatura (`RevisionRepository::modo`): **no se configura, se decide solo**. Si el comité tiene integrantes fijos (rol `miembro`, no invitados) de dónde escoger, los revisores se **sortean** entre ellos (propuesta equitativa que el responsable aprueba o ajusta); si no tiene ninguno, el responsable los **elige a mano** con el buscador de personas (`POST /titulacion/comision/{id}/asignar-manual`) y quien no es del grupo queda como **invitado** (`tit_comision_miembros.invitado = 1`, fuera del sorteo y de Estructura). Cambia en cuanto se agregan o retiran integrantes en Estructura. Con sorteo, si ya no queda ningún integrante disponible para completar los revisores de la vuelta (p. ej. el único libre es el asesor), el responsable completa a mano. La tabla `tit_comision_modo` de la migración 090 quedó sin uso (un primer diseño con modo configurable que se descartó el mismo día).
- **Entrar como otra persona**: Ajustes → Cuentas y acceso tiene ahora un buscador de personas (`GET /ajustes/accesos/personas`) que alimenta el mismo `impersonar` de siempre (contraseña del administrador, 30 min, auditado; no se suplantan cuentas de administración).

## Coasesoría ante los Consejos, firma con área delimitada y observaciones con aviso (2026-12-12, migración 095)

**Coasesoría → Subdirección → Consejos (`Services\Coasesoria`).** En cuanto firman el asesor y el coasesor la solicitud de aval de coasesoría (`solicitud_coasesoria`), `FirmasExternas` llama a `Coasesoria::enviarAConsejos`: se crea la solicitud en la cartera de los Consejos (`consejos_solicitudes` con `tit_tramite_id`, `tit_documento_id`, `tit_estado`; estado `visto_bueno`, plantilla `titulacion_coasesoria`, folio `SC-AAAA-NNNN`), con el oficio firmado como PDF y aviso a quienes reciben la cartera y al pasante. No pasa por la validación del Departamento ni por el Vo. Bo. de coordinación (AG28): el formato ya lo firmaron en línea asesor y coasesor. El expediente muestra en el aviso de coasesoría y en la bitácora: «enviada a la Subdirección» → «caso A_n de la reunión …» (con las fechas de cada Consejo y el aval del Académico) → «aprobada» o «no aprobada» (con el acuerdo) → «Ver el dictamen nº …» (el escaneado del dictamen se copia al expediente como `dictamen_coasesoria`). La Subdirección puede **devolverla a Titulación** sin ingresarla (razón ≥ 10 caracteres): el documento queda con observaciones y se pide generarlo de nuevo. Los ganchos están en `Consejos\Services\Solicitudes::incorporar`, `SesionController::terminar/reabrir`, `OficioController::subirEscaneado` y `SolicitudController::devolver`; además el trámite y la gestión llaman `Coasesoria::sincronizar` al abrirse (respaldo). Cada cambio avisa por correo y notificación al pasante, asesor y coasesor.

**Firma con área delimitada (`Services\FirmaArea`, `views/firma_externa.php`, `public/assets/js/titulacion-firma-area.js`).** En los formatos con varias firmas (protocolo, solicitudes con Vo. Bo. del asesor, voto aprobatorio, coasesoría) cada firmante ve el PDF (PDF.js local), se le sugiere un recuadro sobre su línea que puede mover, redimensionar o volver a trazar arrastrando, y dibuja su garabato aquí o en el celular (QR, mismo relevo `Firmas\Trazo` con `contexto = 'titulacion'`). El garabato se ajusta dentro del recuadro con nombre, rol, fecha y código; sin QR ni trama. La firma electrónica aparece deshabilitada mientras `FirmaElectronica::autorizada()` sea falso. Cada versión registra su SHA-256 en `firma_autografas` (`contexto = 'titulacion'`, `solicitud_id` = id de `tit_firmas_externas`), así que `/verificar-pdf` reconoce el PDF y muestra la cadena de firmas y el folio del trámite. `tit_firmas_externas` guarda `area`, `metodo` y `codigo`. **El pasante también firma así** (fila con rol `pasante`, sin correo): el formato se genera sin firmar y su asesoría queda en estado `espera` hasta que él firma; entonces recibe el correo. El coasesor del protocolo tiene ahora su propia línea.

**Hoja membretada.** El protocolo (`ProtocoloPdf`) y el formato «Revisión de protocolo» ya usan `Hoja::nueva(..., true)` (la misma hoja de los oficios) en lugar de un encabezado dibujado. La carta de presentación sigue sin membrete porque la imprime la escuela incorporada en su papel.

**Pasos que la plataforma vuelve innecesarios** (comparado con el flujo de fi.uaemex.mx/titulacion/formatosConTrabajo.html):

| Paso de la página (lo hace el personal o el alumno) | En Traza FI |
|---|---|
| Recoger el oficio de aprobación del protocolo, los de asignación de revisores y los de jurado, y entregarlos a cada profesor | Se generan, se firman en línea y llegan por correo con su enlace; cada profesor firma de recibido |
| Entregar 4 engargolados / 7 ejemplares con copia del oficio | El trabajo se sube en PDF; la copia del oficio vive en el expediente |
| Llenar a mano y firmar las solicitudes (previo, definitivo, prórroga, cambios, datos para el título, evaluación) | La plataforma las llena con los datos capturados una sola vez y se firman con garabato en su área |
| Índice o capitulado genérico | Se captura y la plataforma emite el oficio de estructura |
| Validación del Departamento de documentos que la propia plataforma generó y que todos firmaron en línea (`revision_firmada`, `sustentacion_firmada`, `voto_aprobatorio`) | Quedan validados solos al firmar el último (`FirmasExternas::VALIDADOS_AL_FIRMAR`); si llevan firma de la Subdirección entran directo a su bandeja |
| Titulación valida la solicitud de coasesoría y la lleva a la Subdirección | Va sola a la cartera de los Consejos; acuerdo y dictamen se reflejan en el trámite |
| Avisar al alumno de observaciones en ventanilla o por teléfono | Correo + notificación con la razón, pendiente propio y recordatorio semanal |

Siguen siendo del personal: revisar los documentos que sube el alumno (certificados, constancias, comprobantes), el cotejo de originales, fijar fechas y registrar el resultado del examen. **Carta del Repositorio Institucional (`carta_ri`).** La plataforma llena el **formato oficial de la Universidad tal cual** (versión de un autor de fi.uaemex.mx, guardada en `plantillas/pdf/CartaAutorizacionRI.pdf` y `CartaExcepcionRI.pdf`): `Hoja::sobreFormato` pone cada página como fondo y `rellenar()` escribe sobre sus renglones (coordenadas en puntos en `FormatosOficiales::cartaRepositorio`). Página 1, la carta; página 2, la hoja de datos del autor, con el domicilio y la institución donde labora capturados en «Solicitudes y formatos adicionales» (el domicilio se guarda cifrado con `Cifrado`, contexto `titulacion.adicional`, y no entra al registro público de verificación). El pasante firma con garabato en «Nombre y firma» y el mismo trazo se repite en la hoja de datos (caja `pasante_copia`, que `FirmaArea` estampa sin texto). Si el formato oficial cambia, se reemplaza el PDF y se vuelven a medir los renglones. Por omisión es la de autorización, que queda validada sola al firmarse. Si el trabajo está en dictaminación o embargo, el pasante captura medio, folio y fecha de fin del embargo y genera la de excepción (documento con `alternativa`); entonces se pide además la captura de pantalla `evidencia_embargo` (`solo_si = ri_excepcion`, según `datos.ri_tipo`) y el personal revisa ambas. **En Ingeniería el trabajo siempre tiene un solo autor**: las cartas no tienen variante de coautor.

**Observaciones con aviso (licenciatura y posgrado).** Devolver un documento exige la razón (≥ 5 caracteres). En licenciatura ahora llega por correo y como notificación de Traza FI (`GestionController::avisarObservacion`; posgrado ya lo hacía con `Aviso::egresado`). Cada documento con observaciones aparece en los pendientes del alumno («Corregir») hasta que lo subsane, y `Services\Observaciones::siToca` (como mucho una vez al día, con la primera visita) le recuerda cada 7 días (`tit_documentos.recordado_en`, `pos_documentos.recordado_en`).

**Roles del personal que revisa la documentación.**
- Licenciatura: rol **operativo** (o titular/coordinador) en la dependencia «Departamento de Evaluación Profesional y Grado» (o en la Subdirección Académica), o la concesión **`titulacion.personal`** con vigencia.
- Posgrado: rol **operativo** en «Coordinación de Estudios Avanzados» (Auxiliar de Estudios Avanzados), o la concesión **`posgrado.personal`**, que se agregó al catálogo de `App\Core\Acceso` (antes no se podía conceder).

## Formatos contra los oficiales (2026-12-13)

- **Un solo autor** en todas las modalidades; el catálogo ya no menciona trabajos de hasta tres pasantes.
- **Coasesor**: solo en Tesis, Artículo especializado y Reporte de residencia (`Catalogo::MODALIDADES_COASESOR`, `Catalogo::admiteCoasesor`). Son los únicos protocolos oficiales con ese campo y las únicas casillas de la solicitud para coasesorar. En las demás modalidades el protocolo no pide coasesor, `formatosAdicionales($tipo, $modalidad)` no ofrece `coasesoria` y `Flujo::tieneCoasesor` es falso.
- **Solicitud para coasesorar** (`FormatosOficiales::coasesoria`): el coasesor firma sin «Vo.Bo.»; el único Vo.Bo. es el del responsable del área de titulación de la escuela incorporada.
- **Carta de presentación** (incorporadas): se genera en «Solicitudes y formatos adicionales»; el documento `carta_presentacion` lo indica.
- **Artículo especializado**: sin `similitud_final` en la documentación final; lo sustituye la constancia de índices de la revista.
- **Posgrado**: el oficio de solicitud de evaluación de grado (`Formatos::solicitud`) incluye el modelo de tesis (`datos.sinodo.modelo`, o `datos.previo.modelo` si no se capturó) y el encabezado «Sínodo propuesto (Art. 65 del Reglamento de Estudios Avanzados)». El modelo entra en la huella de la solicitud (`Firmas::CAMPOS`).
- **Extensión mínima** en los requisitos de cada modalidad: Artículo 10 cuartillas, Ensayo 35 (Art. 28), Aplicación (Art. 49), Memoria (Art. 36), Autoempleo (Art. 56), Residencia (Art. 62), Tesina (Art. 75) y Tesis (Art. 82) 60, a interlineado máximo de 1.5.
- **Voto aprobatorio**: la fila del asesor dice «Asesor - Revisor», como el oficial.
- **EGEL**: `Hoja::licenciatura(..., $solo)` limita las casillas; las solicitudes de EGEL usan `Catalogo::CARRERAS_EGEL` (las cuatro licenciaturas del formato oficial). Aprovechamiento y Créditos conservan todas.
- **Posgrado, integración de expediente**: en una sola hoja (lista de documentos a 9 pt).
- **Recepción de protocolos**: `Catalogo::RECEPCION_PROTOCOLOS` (7 de enero a 20 de noviembre) y `DIAS_DICTAMEN_PROTOCOLO` (20 días hábiles). `TramiteController` (subida y generación de `protocolo_firmado`) rechaza el primer envío fuera del periodo con `avisoRecepcionProtocolos()`; si el trámite ya tiene vueltas de revisión (`RevisionRepository::rondasDeTramite`), las correcciones se reciben siempre. La etapa muestra el aviso (`recepcionCerrada`).
- **Fecha de nacimiento**: obligatoria en «Tus datos»; `ProtocoloPdf` la imprime en «Datos del pasante» (no va en la copia anónima).
- **Art. 5**: `articulo5` marca los anexos (currículum siempre; oficio del tema en trabajos escritos; prórroga si se capturó). Documento nuevo `cv_art5` junto al dictamen, con la misma condición.
- **Escuelas incorporadas** (`autorizacionEval`): lista de anexos del formato oficial (`anexosAutorizacion`), marcados por modalidad y por los documentos subidos (`const_ingles`, `dictamen_consejos`). `Hoja::casillas` acepta varias claves marcadas.
- **Prórroga**: un año. **Datos para el título**: el nombre lo imprime el sistema.
- **Nadie firma lo dirigido a sí mismo** (migración 096). *Licenciatura*: cuando el sinodal es el Subdirector Académico (`Autoridades::esSubdirector`, por cuenta o correo, nunca por nombre), `Oficios::generar('oficio_sinodal')` pone el bloque de firma del Director y `Jurado` pide la firma con rol `director`; lo mismo en `Constancias::emitir` (revisor, sinodal, asesor…): `Oficios::constancia(..., $porDireccion)` cambia el «quien suscribe» y la firma, y `SubdireccionFirma::solicitar` recibe `director` (`tit_constancias.emisor` sigue en `subdirector`; el piloto automático de la Subdirección no las toma). *Posgrado*: `Formatos::porDireccion($correo)` compara con `PosgradoAccess::correosCoordinacion()` (ajuste `posgrado_coordinador_correo` y titular de la Coordinación); la hoja de invitación de ese integrante, su constancia de revisor y la de director de tesis (por `director_correo`; codirector y tutor no tienen correo) llevan la firma de la Dirección con caja `direccion_fi`. `pos_firmas.rol` admite `direccion_fi`; `PosgradoAccess::puedeFirmarDireccion()` (titular de la Dirección) firma en `/posgrado/firmas` → «Por firmar como Dirección de la Facultad» y el pendiente aparece en `/firmas`. Las invitaciones se envían a los acuses hasta que firman la Coordinación y la Dirección.

## Aplazado, EGEL «Aún no satisfactorio» y fecha con documentos validados (2026-12-21)

Decisiones del Subdirector Académico:

- **«Aplazado» no concluye el trámite.** Al registrarlo, `Services\Aplazamiento` guarda el acta de aplazamiento y el
  intento en `datos._aplazamientos`, borra los hitos `fecha` y `resultado` y cancela la asignación de jurado del examen
  aplazado. El trámite regresa a la etapa `fecha`: con trabajo escrito el pasante elige una nueva fecha (la reserva del
  examen ya presentado no cuenta como «la única») y su sínodo anterior se precarga como propuesta (`_sinodo_propuesto`);
  sin trabajo escrito Titulación captura la nueva toma de protesta. Se conservan validaciones y cotejos. El pasante recibe
  correo y notificación.
- **EGEL «Aún no satisfactorio»** cuenta como evaluación aplazada: la etapa `ceneval` no se completa y el pasante ve
  «Presentar el EGEL por segunda vez» (`POST …/tramite/{id}/egel-segunda`). Se guarda el intento en `_egel_intentos`, la
  solicitud pasa a «Segunda vez» y se piden de nuevo la solicitud firmada, el comprobante y el reporte del CENEVAL. Tras la
  segunda vez con el mismo resultado, el pasante debe acudir a Titulación para elegir otra opción.
- **Fecha del examen solo con documentos validados.** `Flujo::sinValidar()` lista los documentos de la etapa por subir,
  sin enviar, en validación, con observaciones o esperando firmas; mientras haya alguno no se muestra el formulario de fecha
  ni la acepta el servidor, y el aviso dice cuáles faltan. El cotejo con el original sigue exigido aparte (`sin_cotejo`).
- **Doble ciego siempre:** el pasante y su asesoría nunca conocen a los revisores del protocolo (ni en la portada del
  protocolo registrado).
- El resultado se muestra con su nombre (`Catalogo::nombreResultado`), no con la clave guardada.


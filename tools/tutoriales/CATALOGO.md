# Catálogo de tutoriales en video

Plan y avance de los guiones (`guiones/<actor>/<modulo>/<NN_funcion>.yaml`). Cada guion es independiente: prepara sus
propios datos ficticios (`antes`), inicia sesión fuera de cámara (`sesion`) y no depende de otro video ni de otra
captura. La carpeta del guion decide dónde queda el video (`tutoriales_youtube/<actor>/<modulo>/`) y su renglón en
`tutoriales_youtube/catalogo.csv`, que sirve para armar las listas de reproducción de cada curso (campo `cursos`).

Reglas de redacción: tú; frases cortas; sin dominio ni dirección del sitio; «correo institucional» sin detallar
subdominios; sin remitir a una oficina para pedir ayuda; personas y correos ficticios con «ejemplo».

Estado: ✅ guion probado (con Piper en `tutoriales_youtube/_prueba`) · ⬜ pendiente. La versión final con la voz
clonada se genera al final de todos: `TUTORIALES_MOTOR_VOZ=chatterbox … generar.py todos`.

## todos · Para todos
- cuenta: ✅ 01 crear tu cuenta · ✅ 02 restablecer tu contraseña · ✅ 03 verificación en dos pasos ·
  ✅ 04 iniciar sesión · ⬜ 05 entrar con huella o rostro (passkey) · ⬜ 06 cerrar sesión en otros dispositivos
- perfil: ✅ 01 tus datos · ⬜ 02 preferencias de avisos · ⬜ 03 Traza FI en tu teléfono (instalar y avisos push) ·
  ⬜ 04 tu correo institucional adicional
- inicio: ✅ 01 tu página de inicio y el menú · ✅ 02 preguntar qué necesitas · ✅ 03 notificaciones
- avisos: ✅ 01 consultar avisos y eventos · ✅ 02 tu agenda
- apoyo: ✅ 01 pedir apoyo a un área (tickets) · ⬜ 02 ¿a dónde acudir?
- firmas: ⬜ 01 firmar un documento pendiente («Por firmar») · ⬜ 02 verificar un PDF firmado
- constancias: ⬜ 01 pedir una constancia · ⬜ 02 consultar tus constancias firmadas
- comunidad: ✅ 01 buscar en el directorio · ✅ 02 votar en una encuesta · ✅ 03 participar en el foro
- documentos: ✅ 01 guardar tus enlaces · avisos: ✅ 03 auditorios y salas
- otros: ⬜ reuniones (convocar, responder disponibilidad) · ⬜ formularios (responder) · ⬜ fila (turno)

## alumno · Alumnos
- titulacion (licenciatura), una serie por modalidad: aprovechamiento, egel, creditos, articulo, ensayo, memoria,
  aplicacion, autoempleo, residencia, tesina, tesis. Para cada una: ⬜ 01 elegir la modalidad e iniciar el trámite ·
  ⬜ 02 subir documentos y requisitos · ⬜ 03 seguir el estado y atender observaciones · ⬜ 04 etapas propias
  (protocolo, revisión, voto, examen) · ⬜ 05 constancias y expediente final.
  Escenas comunes (iniciar, documentos, estado) se repiten en cada guion: así cada video es independiente.
- otros: ⬜ justificantes · ⬜ expediente de formación integral · ⬜ cambiar de modalidad o abandonarla

## egresado · Egresados
- ⬜ registrarte sin correo institucional · ⬜ seguir tu trámite de titulación

## profesor · Profesores
- ⬜ perfil académico (SNII/PRODEP, cuerpo académico, programas) · ⬜ oficios recibidos · ⬜ comisiones ·
  ⬜ presentar un asunto a los Consejos · ⬜ mis comisiones de Consejos

## asesor · Asesoría y revisión de tesis (licenciatura)
- ⬜ aceptar una asesoría · ⬜ revisar un protocolo (comité) · ⬜ dar el voto aprobatorio · ⬜ firmar como sinodal ·
  ⬜ mis asesorados · ⬜ mis pendientes

## coordinacion · Coordinaciones de carrera
- ⬜ validar trámites de titulación · ⬜ protocolos recibidos y en curso · ⬜ seguimiento y rezagos ·
  ⬜ asignar comité o jurado · ⬜ evidencias por carrera (acreditación) · ⬜ publicar un aviso o evento

## titulacion · Departamento de Titulación
- ⬜ validar trámites · ⬜ cotejo de documentos · ⬜ programar examen y jurado · ⬜ oficios · ⬜ constancias
  históricas · ⬜ expedientes a Servicios Escolares · ⬜ accesos de egresados · ⬜ buscar constancias

## subdireccion · Subdirección Académica · direccion · Dirección
- ⬜ firmar oficios y constancias por lote · ⬜ emitir un oficio · ⬜ grupos de destinatarios · ⬜ seguimiento de
  asuntos · ⬜ publicar aviso oficial con adjuntos

## posgrado_alumno · posgrado_tutor · posgrado_coordinacion
- Modalidades: proyecto_terminal, tesis, trabajo_terminal, articulos. Alumno: ⬜ iniciar · ⬜ documentos · ⬜ estado ·
  ⬜ etapas. Tutor: ⬜ mis asesorados · ⬜ voto y firmas. Coordinación: ⬜ validar trámites · ⬜ firmas · ⬜ configuración.

## personal · administracion · consejos
- ⬜ cuentas y acceso · ⬜ permisos y coordinaciones · ⬜ accesos especiales · ⬜ puestos y relevos · ⬜ estructura
  académica · ⬜ registro de acciones · ⬜ Consejos: actas y comisiones · ⬜ ingesta de documentos · ⬜ concursos

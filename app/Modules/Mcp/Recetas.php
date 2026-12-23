<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

/**
 * Recetas del MCP (docs/MCP.md, «Recetas»): cómo se arma el envío de los formularios que en el navegador dependen de
 * JavaScript (selector de personas, tarjetas, tablas), cuyos campos no se ven al leer la página. Cada receta nombra la
 * ruta, los campos que espera el controlador y las reglas que valida. Si un controlador cambia sus campos, se actualiza
 * aquí; tools/prueba_e2e.py comprueba que cada ruta siga existiendo y que cada campo siga apareciendo en su controlador.
 */
final class Recetas
{
    /** @return array<string,array{titulo:string,ruta:string,controlador:string,campos:string[],texto:string}> */
    public static function todas(): array
    {
        return [
            'reunion' => [
                'titulo' => 'Convocar una reunión con personas concretas y varias horas posibles',
                'ruta' => 'POST /reuniones',
                'controlador' => 'app/Modules/Reuniones/ReunionesController.php',
                'campos' => ['invitados', 'invitados_externos', 'presidente_id', 'posgrado_id', 'reuniones_json', 'rango_inicio', 'rango_fin', 'horarios', 'asunto', 'descripcion'],
                'texto' => <<<'T'
1. Identifica a cada participante con trazafi_personas (nombre y, si hay homónimos, un dato más: rol, programa, nivel, área, contratación). Si hay varias coincidencias, pregunta cuál.
2. Convierte la fecha a AAAA-MM-DD y el intervalo en franjas de UNA hora exacta: «jueves de 9 a 14» son cinco franjas (09-10, 10-11, 11-12, 12-13, 13-14). Los invitados marcarán en cuáles pueden y quien preside fija la definitiva.
3. trazafi_enviar con ruta "reuniones" y campos:
   - invitados: lista de ids de las cuentas de Traza FI (sin quien convoca)
   - invitados_externos: correos de personas sin cuenta, separados por coma (opcional)
   - presidente_id: "0" para que presida quien convoca, o el id de uno de los invitados (solo coordinaciones y administración pueden designar a otra persona)
   - posgrado_id: "0"
   - reuniones_json: TEXTO con un arreglo JSON de 1 a 20 reuniones, cada una:
     {"asunto":"hasta 180 caracteres","descripcion":"opcional","rango_inicio":"AAAA-MM-DD","rango_fin":"AAAA-MM-DD",
      "horarios":[{"inicio":"AAAA-MM-DD HH:MM","fin":"AAAA-MM-DD HH:MM"}]}
     Cada horario dura exactamente 60 minutos y cae dentro del rango; de 1 a 120 por reunión.
4. Resultado: la reunión queda como BORRADOR (no se ha avisado a nadie) y el sitio redirige a reuniones/{id}.
5. Para avisar a los invitados: trazafi_abrir reuniones/{id}, revisa el borrador con la persona y envía el formulario de convocatoria que muestra esa página (POST reuniones/{id}/convocar). Ese envío sí manda correos: confírmalo aparte.
T,
            ],
            'mensaje' => [
                'titulo' => 'Escribir a una persona o a un área (solicitud de apoyo)',
                'ruta' => 'POST /tickets',
                'controlador' => 'app/Modules/Tickets/TicketsController.php',
                'campos' => ['para_type', 'para_id', 'cc_type', 'cc_id', 'asunto', 'descripcion', 'prioridad'],
                'texto' => <<<'T'
Traza FI no tiene mensajes privados: escribirle a alguien es abrir una solicitud («Pedir apoyo a un área»), que queda con folio, respuesta y seguimiento, y se canaliza al área de la persona destinataria.
1. Identifica al destinatario: una persona con trazafi_personas (p. ej. cargo="titular" y area="Ingeniería Mecánica" para «el coordinador de Ingeniería Mecánica»), o un área con trazafi_personas que="areas".
2. trazafi_enviar con ruta "tickets" y campos:
   - para_type: lista con "usuario" o "departamento", una entrada por destinatario
   - para_id: lista con el id de cada destinatario, en el mismo orden
   - cc_type y cc_id: lo mismo para quienes reciben copia (opcional)
   - asunto y descripcion: obligatorios
   - prioridad: "baja", "media" o "alta"
3. El ticket se dirige al área del primer destinatario. Los archivos adjuntos solo se agregan en el navegador.
4. Resultado: redirige al ticket creado; la respuesta llega a Notificaciones y a «Enviadas por mí».
T,
            ],
            'aviso' => [
                'titulo' => 'Publicar un aviso oficial para un público (alumnos o profesores, por nivel, programa y semestre)',
                'ruta' => 'POST /comunicados',
                'controlador' => 'app/Modules/Comunicados/ComunicadosController.php',
                'campos' => ['titulo', 'contenido', 'alcance', 'destinatarios', 'programas', 'vence_en', 'depto_id', 'clase', 'borrador', 'publico', 'semestre_min', 'semestre_max'],
                'texto' => <<<'T'
Solo cuentas que pueden emitir avisos (titulares y personal de un área, y la administración).
1. Si el aviso es para uno o varios programas, obtén sus ids con trazafi_personas que="programas".
2. trazafi_enviar con ruta "comunicados" y campos:
   - titulo y contenido (texto plano; una dirección completa http(s) se muestra como enlace)
   - destinatarios: "alumno" (solo alumnos), "profesor" (solo profesores) o "todos"
   - alcance: "todos", "licenciatura", "posgrado" o "programa"
   - programas: lista de ids de programa (obligatoria si alcance es "programa")
   - semestre_min y semestre_max: del 1 al 10, opcionales y solo para alumnado; para un solo semestre, el mismo número en ambos
   - clase: "aviso", "convocatoria" o "examenes"
   - vence_en: AAAA-MM-DD (opcional)
   - borrador: "1" para guardarlo sin publicar (recomendado: se revisa antes); sin este campo se publica y se notifica de inmediato
   - publico: "1" si puede consultarse sin sesión
3. Con borrador="1" el sitio redirige a la página del aviso. Para publicarlo: ábrela con trazafi_abrir y envía su formulario de estado (POST …/estado con accion="publicar"). Publicar manda notificaciones al público elegido: confírmalo aparte.
SEMESTRE: el aviso deja de mostrarse a los alumnos que declararon OTRO semestre en su perfil; quienes no han declarado su semestre sí lo reciben, porque no se sabe si les corresponde. Dilo al confirmar: «llegará a los alumnos de 6.° y a quienes no han indicado su semestre».
LÍMITES: los adjuntos en PDF se agregan en el navegador. Los eventos con cartel también se publican en el navegador.
T,
            ],
            'metas' => [
                'titulo' => 'Metas del Plan de Desarrollo: avance, evidencias por revisar y fechas',
                'ruta' => 'POST /metas/entrega/{id}/revisar',
                'controlador' => 'app/Modules/Metas/MetasController.php',
                'campos' => ['decision', 'observaciones'],
                'texto' => <<<'T'
CONSULTAR (trazafi_abrir):
- metas/tablero: avance general con semáforo (solo Planeación, Subdirección Académica y Dirección). Filtros: ?vista=areas, ?vista=metas, ?proyecto=2, ?color=rojo (verde, amarillo, rojo, gris), ?area=ICO. Detalle de una meta: metas/tablero/PD02-05.
- metas: lo que toca a los puestos de la persona, por trimestre (?ver=2027-T1). Cada entrega: metas/entrega/{id}.
REVISAR UNA EVIDENCIA (solo quien la valida):
1. Abre metas/entrega/{id} y muestra a la persona qué se programó, qué se logró y la nota de envío. El archivo .zip se descarga en el navegador: pregunta si ya lo revisó antes de aceptar.
2. trazafi_enviar con ruta "metas/entrega/{id}/revisar" y campos: decision ("aceptar" o "regresar") y observaciones (obligatorias al regresarla).
3. Aceptar cuenta para el avance del plan; regresarla avisa a quien la envió.
LÍMITES: la evidencia (.zip) se sube en el navegador, en metas/entrega/{id}.
T,
            ],
            'comision' => [
                'titulo' => 'Formar una comisión del Plan de Desarrollo: invitar integrantes y enviarla',
                'ruta' => 'POST /metas/tarea/{id}/comision',
                'controlador' => 'app/Modules/Metas/MetasController.php',
                'campos' => ['accion', 'integrantes', 'papel', 'usuario'],
                'texto' => <<<'T'
Lo hace la coordinación responsable de la tarea. {id} es el número de la tarea que aparece en metas.
1. Abre metas/tarea/{id}: qué pide, postulaciones, integrantes y si ya se envió.
2. Identifica a cada profesor con trazafi_personas (rol="profesor"); si hay varias coincidencias, pregunta.
3. trazafi_enviar con ruta "metas/tarea/{id}/comision" y accion:
   - "invitar": integrantes (lista de ids) y papel ("responsable" o "colaborador"). Manda la invitación: confírmalo.
   - "papel": usuario (id) y papel nuevo
   - "quitar": usuario (id)
   - "cerrar": cierra las postulaciones
   - "enviar": la manda a aprobación
   - "aprobar" y "constancia": solo la Subdirección Académica
POSTULARSE O RESPONDER (profesorado): abre la ficha metas/c/{codigo} y envía a esa misma ruta accion "proponer" (con papel), "retirar", "aceptar" o "rechazar".
T,
            ],
            'acreditacion' => [
                'titulo' => 'Acreditaciones: avance de las carreras, comisiones por criterio y postulaciones',
                'ruta' => 'POST /acreditaciones/c/{codigo}/decidir',
                'controlador' => 'app/Modules/Acreditaciones/CatalogoController.php',
                'campos' => ['accion', 'postulacion_id'],
                'texto' => <<<'T'
CONSULTAR (trazafi_abrir):
- acreditaciones/tablero: todas las carreras en el corte del semestre (Planeación, Subdirección Académica y Dirección); ?periodo=2026B.
- acreditaciones/mis: lo que la persona tiene a su cargo. acreditaciones/catalogo: fichas por criterio.
POSTULARSE (todo el profesorado): abre la ficha acreditaciones/c/{codigo} y envía su formulario a acreditaciones/c/{codigo}/postular con papel "colaborador" o "responsable"; para retirarse, accion "retirar".
INTEGRAR UNA COMISIÓN (coordinación de la carrera, Subdirección Académica o administración):
1. Abre la ficha acreditaciones/c/{codigo}: muestra las postulaciones con su postulacion_id.
2. trazafi_enviar a la ruta del formulario de esa página con accion: "responsable" o "colaborador" (acepta la postulación con ese papel) o "rechazar", y postulacion_id; "cerrar" o "reabrir" (sin postulacion_id) para la convocatoria.
VALIDAR evidencias y cortes: abre el criterio (acreditaciones/programa/{id}/{perfil}/{num}) y envía el formulario que muestre; nadie valida lo que subió.
LÍMITES: las evidencias se suben en el navegador.
T,
            ],
            'oficio' => [
                'titulo' => 'Redactar un oficio del área y mandarlo a firma',
                'ruta' => 'POST /oficios/subdireccion',
                'controlador' => 'app/Modules/Oficios/SubdireccionController.php',
                'campos' => ['serie', 'plantilla', 'asunto', 'cuerpo_html', 'dest_nombre', 'dest_cargo', 'dest_correo', 'ccp'],
                'texto' => <<<'T'
1. Abre oficios/subdireccion/nuevo: el formulario muestra las series (áreas) en las que la persona puede redactar.
2. Identifica al destinatario con trazafi_personas para no equivocar nombre, cargo ni correo.
3. trazafi_enviar con ruta "oficios/subdireccion" y campos:
   - serie: el área que emite, con el valor que muestra el formulario
   - plantilla: "libre"
   - asunto
   - cuerpo_html: el texto en párrafos <p>…</p> (admite <strong> y listas)
   - dest_nombre (con su grado), dest_cargo y dest_correo
   - ccp: lista de copias, cada una {"nombre":"…","cargo":"…"} (opcional)
4. Resultado: queda como BORRADOR sin número y redirige a oficios/subdireccion/{id}. Muéstralo completo a la persona.
5. Para mandarlo a firma: trazafi_enviar con ruta "oficios/subdireccion/{id}/enviar", sin campos. Ahí toma su número; confírmalo aparte.
LÍMITES: el justificante de faltas (lleva PDF anexos) y la firma se hacen en el navegador.
T,
            ],
            'justificante' => [
                'titulo' => 'Justificantes de inasistencia: negar una solicitud o emitir uno para alumnos',
                'ruta' => 'POST /oficios-justificantes/nuevo',
                'controlador' => 'app/Modules/Grupos/JustificantesController.php',
                'campos' => ['serie', 'alumnos', 'caso', 'evento', 'inicio', 'fin', 'descripcion'],
                'texto' => <<<'T'
Solo quien firma los oficios de una coordinación y el Subdirector Académico.
1. SOLICITUDES: trazafi_abrir oficios-justificantes y abre cada una. Los documentos probatorios los revisa la persona en el navegador: no decidas por ella.
2. APROBAR: trazafi_enviar con ruta "oficios-justificantes/{id}/aprobar". Justifica de inmediato las faltas en todas las materias del alumno, avisa a sus profesores y deja el oficio por firmar: confírmalo.
3. NEGAR: ruta "oficios-justificantes/{id}/negar" y motivo (obligatorio; lo lee el alumno). La primera vez puede corregir; la segunda es definitiva.
4. EMITIR sin solicitud: ruta "oficios-justificantes/nuevo" y campos:
   - alumnos: lista de ids (trazafi_personas); un oficio por alumno, hasta 60
   - caso: "institucional" (evento de la UAEMéx), "externo" (evento académico externo) o "salud"
   - evento: nombre del evento o, en salud, la institución que expidió los documentos. No escribas diagnósticos
   - inicio y fin: AAAA-MM-DD, menos de dos semanas y a más tardar 7 días después de terminar
   - serie: área que lo emite, si la persona firma en más de una (está en el formulario)
   - descripcion: nota interna, opcional
5. Los oficios se firman en el navegador, en «Por firmar».
T,
            ],
            'firma' => [
                'titulo' => 'Documentos por firmar: consultarlos y rechazar uno',
                'ruta' => 'POST /firmas/{id}/rechazar',
                'controlador' => 'app/Modules/Firmas/FirmasController.php',
                'campos' => ['motivo'],
                'texto' => <<<'T'
1. trazafi_abrir firmas: «Por firmar» reúne todo lo que espera la firma de la persona, de cualquier área.
2. Abre cada documento con su enlace y resume de qué trata, quién lo envía y qué se firma.
3. FIRMAR se hace en el navegador: la persona ve el PDF, coloca su firma y la dibuja o usa su garabato guardado. Dale la dirección de la página; no intentes firmar por ella.
4. RECHAZAR un documento de Firmas: trazafi_enviar con ruta "firmas/{id}/rechazar" y motivo (obligatorio). Avisa a quien lo envió: confírmalo.
T,
            ],
        ];
    }

    public static function responder(string $tarea): string
    {
        $r = self::todas();
        $tarea = strtolower(trim($tarea));
        if (!isset($r[$tarea])) {
            $t = "Recetas disponibles (pide una con trazafi_receta y su clave):\n";
            foreach ($r as $k => $v) {
                $t .= '- ' . $k . ': ' . $v['titulo'] . ' (' . $v['ruta'] . ")\n";
            }
            return $t . "\nPara cualquier otra acción, lee el formulario con trazafi_abrir y envíalo con trazafi_enviar.";
        }
        return $r[$tarea]['titulo'] . "\n" . $r[$tarea]['ruta'] . "\n\n" . $r[$tarea]['texto']
            . "\n\nComo toda acción, trazafi_enviar pedirá un código de confirmación: muestra a la persona destinatarios, fechas y texto antes de confirmar.";
    }
}

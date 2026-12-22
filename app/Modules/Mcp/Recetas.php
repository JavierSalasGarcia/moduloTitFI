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

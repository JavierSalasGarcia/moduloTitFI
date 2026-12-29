<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

/**
 * Borrador de correo a un grupo, dentro del chat (docs/MCP.md, «Correos a grupos»): destinatarios, asunto, saludo y mensaje se editan en la
 * pantalla y se copian para pegarlos en Outlook. No guarda ni envía nada. Los grupos y sus permisos son los de GruposCorreo.
 */
final class LienzoCorreo
{
    public const URI = 'ui://trazafi/correo-lienzo.html';
    public const HERRAMIENTAS = ['trazafi_grupos', 'trazafi_correo_lienzo'];

    /** @return array<int,array<string,mixed>> */
    public static function herramientas(): array
    {
        $lectura = ['readOnlyHint' => true, 'openWorldHint' => false];
        $contratacion = ['type' => 'string', 'enum' => ['ptc', 'asignatura', 'tecnico_academico'], 'description' => 'Solo en grupos de profesores: ptc = tiempo completo.'];
        $personas = static fn(string $d): array => ['type' => 'array', 'description' => $d, 'items' => ['type' => 'object', 'properties' => ['nombre' => ['type' => 'string'], 'correo' => ['type' => 'string']], 'required' => ['correo']]];
        return [
            ['name' => 'trazafi_grupos', 'title' => 'Nombres y correos de un grupo',
                'description' => 'Identifica un grupo de Traza FI y devuelve a TODOS sus integrantes, con sus correos listos para pegar en Outlook, o solo sus nombres. Grupos: profesores de un programa, de un nivel o de toda la Facultad; '
                    . 'Cuerpos Académicos; NAB, CAP y comités curriculares; coordinadores; personal de un área; grupos de destinatarios guardados y, si la cuenta puede, alumnos de un programa o de un grupo de clase. '
                    . 'Úsala siempre que la persona pida los nombres o correos de un grupo, o quiera escribirle («manda un correo a todos los profesores de la Maestría en Inteligencia Artificial»). '
                    . 'Si el nombre no coincide con un solo grupo devuelve los parecidos: muéstralos y pregunta. Sin "grupo" lista los disponibles.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'grupo' => ['type' => 'string', 'description' => 'El grupo como lo dijo la persona, o la clave que devolvió esta herramienta (por ejemplo "profesores:MIAA").'],
                    'tipo' => ['type' => 'string', 'enum' => GruposCorreo::TIPOS, 'description' => 'Tipo de grupo, si se sabe.'],
                    'contratacion' => $contratacion,
                    'formato' => ['type' => 'string', 'enum' => ['nombres_y_correos', 'nombres'], 'description' => 'Por omisión, nombres y correos para Outlook.']]],
                'annotations' => $lectura],
            ['name' => 'trazafi_correo_lienzo', 'title' => 'Borrador de correo a un grupo',
                'description' => 'Muestra el borrador de un correo a un grupo de Traza FI en una pantalla donde la persona lo edita y lo copia a Outlook. No envía ni guarda nada. '
                    . 'Pide antes la idea del mensaje si no la ha dado; con ella redacta el asunto y el mensaje completos y llama a esta herramienta, sin escribir el correo en el chat. '
                    . 'Para aplicar un cambio que pida en el chat, vuelve a llamarla con todos los campos, partiendo de la última versión que la pantalla te comparte.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'grupo' => ['type' => 'string', 'description' => 'Clave del grupo que devolvió trazafi_grupos.'],
                    'contratacion' => $contratacion,
                    'asunto' => ['type' => 'string'],
                    'saludo' => ['type' => 'string', 'description' => 'Por omisión, el que corresponde al grupo.'],
                    'mensaje' => ['type' => 'string', 'description' => 'Texto plano, con un renglón en blanco entre párrafos. Sin el saludo; con su despedida y el nombre de quien escribe. No inventes datos: si falta alguno, déjalo entre corchetes.'],
                    'campo' => ['type' => 'string', 'enum' => ['para', 'cco'], 'description' => 'Dónde pegar los destinatarios; por omisión, CCO si son más de diez.'],
                    'agregar' => $personas('Personas que la persona quiere sumar a las del grupo.'),
                    'quitar' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Correos del grupo que no deben ir.']], 'required' => ['grupo', 'mensaje']],
                'annotations' => $lectura,
                '_meta' => ['ui' => ['resourceUri' => self::URI, 'visibility' => ['model', 'app']], 'ui/resourceUri' => self::URI,
                    'com.google.antigravity/ui' => ['entrypoints' => [['type' => 'aux_pane', 'title' => 'Correo']]]]],
        ];
    }

    /** @return array<string,mixed> */
    public static function recurso(): array
    {
        return ['uri' => self::URI, 'name' => 'correo_lienzo', 'title' => 'Borrador de correo a un grupo', 'description' => 'Borrador editable para copiar a Outlook.', 'mimeType' => LienzoOficio::MIME];
    }

    /** @return array<string,mixed> */
    public static function contenido(): array
    {
        return ['uri' => self::URI, 'mimeType' => LienzoOficio::MIME, 'text' => (string) file_get_contents(__DIR__ . '/lienzo/correo.html'),
            '_meta' => ['ui' => ['prefersBorder' => true, 'permissions' => ['clipboardWrite' => new \stdClass()]]]];
    }

    /** @param array<string,mixed> $a @return array{resultado:array<string,mixed>,clave:string,total:int} */
    public static function abrir(array $a): array
    {
        $v = static fn(string $k, int $max): string => mb_substr(trim(str_replace("\r\n", "\n", is_string($a[$k] ?? null) ? $a[$k] : '')), 0, $max);
        if ($v('grupo', 200) === '') {
            return self::error('Indica el grupo: identifícalo antes con trazafi_grupos.');
        }
        $g = GruposCorreo::resolver($v('grupo', 200), '', $v('contratacion', 30));
        if (isset($g['error'])) {
            return self::error($g['error']);
        }
        $quitar = array_map(static fn($c): string => is_string($c) ? strtolower(trim($c)) : '', is_array($a['quitar'] ?? null) ? $a['quitar'] : []);
        $personas = $sin = [];
        foreach ($g['personas'] as $p) {
            if ($p['correo'] === '') {
                $sin[] = $p['nombre'];
            } elseif (!in_array($p['correo'], $quitar, true)) {
                $personas[$p['correo']] = ['nombre' => GruposCorreo::nombre($p['nombre']), 'correo' => $p['correo']];
            }
        }
        foreach (array_slice(is_array($a['agregar'] ?? null) ? $a['agregar'] : [], 0, 500) as $p) {
            $c = is_array($p) && is_string($p['correo'] ?? null) ? strtolower(trim($p['correo'])) : '';
            if (filter_var($c, FILTER_VALIDATE_EMAIL)) {
                $personas[$c] ??= ['nombre' => GruposCorreo::nombre(is_string($p['nombre'] ?? null) ? mb_substr($p['nombre'], 0, 160) : ''), 'correo' => $c];
            }
        }
        $personas = array_values($personas);
        $campo = in_array($a['campo'] ?? '', ['para', 'cco'], true) ? $a['campo'] : (count($personas) > 10 ? 'cco' : 'para');
        $d = ['grupo' => $g['clave'], 'contratacion' => $v('contratacion', 30), 'grupo_nombre' => $g['nombre'], 'del_grupo' => array_values(array_filter(array_column($g['personas'], 'correo'))), 'destinatarios' => $personas, 'sin_correo' => $sin,
            'campo' => $campo, 'asunto' => preg_replace('/\s+/u', ' ', $v('asunto', 250)), 'saludo' => $v('saludo', 400) ?: $g['saludo'], 'mensaje' => $v('mensaje', 20000),
            'aviso' => trim($g['nota'] . ' ' . GruposCorreo::vacaciones($g['alumnos']))];
        $t = ($campo === 'cco' ? 'CCO' : 'Para') . ' (' . count($personas) . '): ' . GruposCorreo::paraOutlook($personas) . ($sin ? "\nSin correo registrado: " . implode('; ', $sin) : '')
            . "\n\nAsunto: " . $d['asunto'] . "\n\n" . $d['saludo'] . "\n\n" . $d['mensaje'];
        return ['clave' => $g['clave'], 'total' => count($personas), 'resultado' => ['content' => [['type' => 'text', 'text' => 'Borrador abierto para ' . $g['nombre'] . '. No se ha enviado nada. La persona lo edita y lo copia ahí mismo a su Outlook: no repitas el correo en el chat. '
            . 'Si su programa no muestra esta pantalla, enséñale el texto completo, con los destinatarios en un bloque de código, y pregunta qué cambia. Si tienes una herramienta que guarde borradores en su correo, ofrécele dejarlo ahí.'
            . ($d['aviso'] !== '' ? ' Avísale: ' . $d['aviso'] : '') . "\n\n" . Servidor::ajeno($t)]], 'structuredContent' => $d, 'isError' => false]];
    }

    /** @return array{resultado:array<string,mixed>,clave:string,total:int} */
    private static function error(string $t): array
    {
        return ['clave' => '', 'total' => 0, 'resultado' => ['content' => [['type' => 'text', 'text' => $t]], 'isError' => true]];
    }
}

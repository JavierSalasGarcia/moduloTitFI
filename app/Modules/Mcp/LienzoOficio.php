<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Modules\Consejos\Services\Html;
use App\Modules\Oficios\Services\Areas;

/**
 * Lienzo de oficios del MCP (docs/MCP.md, «Lienzo de oficios»): una pantalla dentro del chat (extensión MCP Apps) donde el oficio se ve y se
 * edita antes de existir en Traza FI. Aquí solo se describen las herramientas y se da forma a la respuesta: los datos y las páginas del PDF
 * los da la ruta `POST /oficios/subdireccion/previa`, que no guarda nada, y el lienzo guarda con `trazafi_enviar`, con su confirmación
 * en dos pasos. Lo tiene quien redacta oficios de la Subdirección Académica: el titular y su asistente.
 */
final class LienzoOficio
{
    public const EXTENSION = 'io.modelcontextprotocol/ui';
    public const MIME = 'text/html;profile=mcp-app';
    public const URI = 'ui://trazafi/oficio-lienzo.html';

    public static function disponible(): bool
    {
        try {
            return Areas::puedeRedactarEn(Areas::SUBDIRECCION);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public static function herramientas(): array
    {
        $campos = [
            'oficio_id' => ['type' => 'integer', 'description' => 'Solo para abrir un borrador que ya está en Traza FI (el número de oficios/subdireccion/{id}). Los demás campos que mandes sustituyen a los del borrador.'],
            'serie' => ['type' => 'string', 'description' => 'Área que emite; por omisión, la Subdirección Académica.'],
            'asunto' => ['type' => 'string'],
            'cuerpo_html' => ['type' => 'string', 'description' => 'Texto en párrafos <p>…</p>; admite <b>, <i>, listas y <table>. Sin fecha, número, destinatario, «Atentamente» ni firma: el oficio los pone solo.'],
            'dest_nombre' => ['type' => 'string', 'description' => 'Nombre del destinatario con su grado.'],
            'dest_cargo' => ['type' => 'string', 'description' => 'Cargo y dependencia, un renglón por línea.'],
            'dest_correo' => ['type' => 'string'],
            'ccp' => ['type' => 'array', 'description' => 'Copias.', 'items' => ['type' => 'object', 'properties' => ['nombre' => ['type' => 'string'], 'cargo' => ['type' => 'string']]]],
        ];
        $lectura = ['readOnlyHint' => true, 'openWorldHint' => false];
        return [
            ['name' => 'trazafi_oficio_lienzo', 'title' => 'Lienzo de oficio',
                'description' => 'Muestra un oficio en un lienzo donde la persona lo ve como quedará impreso y lo edita ANTES de que exista en Traza FI. No guarda nada: la persona lo guarda como borrador desde el propio lienzo. '
                    . 'Llámala SIEMPRE y de inmediato cuando pida redactar, hacer, corregir o revisar un oficio, aunque no mencione el lienzo: no preguntes si la abres ni escribas el oficio en el chat. Si falta un dato, ábrela con lo que haya y deja el resto vacío. Identifica antes al destinatario con trazafi_personas. '
                    . 'Para aplicar un cambio que pida en el chat, vuelve a llamarla con el oficio completo, partiendo de la última versión editada que el lienzo te comparte; si ya tiene oficio_id, inclúyelo.',
                'inputSchema' => ['type' => 'object', 'properties' => $campos], 'annotations' => $lectura,
                '_meta' => ['ui' => ['resourceUri' => self::URI, 'visibility' => ['model', 'app']], 'ui/resourceUri' => self::URI,
                    'com.google.antigravity/ui' => ['entrypoints' => [['type' => 'aux_pane', 'title' => 'Oficio']]]]],
            ['name' => 'trazafi_oficio_vista', 'title' => 'Páginas del oficio (la usa el lienzo)',
                'description' => 'La usa el lienzo para mostrar las páginas del PDF. Para enseñar un oficio a la persona usa trazafi_oficio_lienzo.',
                'inputSchema' => ['type' => 'object', 'properties' => $campos + ['imagenes' => ['type' => 'boolean', 'description' => 'Incluir las páginas como imagen.']]],
                'annotations' => $lectura, '_meta' => ['ui' => ['visibility' => ['app']]]],
        ];
    }

    /** @return array<string,mixed> */
    public static function recurso(): array
    {
        return ['uri' => self::URI, 'name' => 'oficio_lienzo', 'title' => 'Lienzo de oficio', 'description' => 'Vista previa editable de un oficio.', 'mimeType' => self::MIME];
    }

    /** La página, con el membrete incrustado: no pide nada a la red. @return array<string,mixed> */
    public static function contenido(): array
    {
        $html = (string) file_get_contents(__DIR__ . '/lienzo/lienzo.html');
        foreach (['escudo', 'pie'] as $i) {
            $html = str_replace('{{' . $i . '}}', 'data:image/png;base64,' . base64_encode((string) file_get_contents(__DIR__ . '/lienzo/' . $i . '.png')), $html);
        }
        return ['uri' => self::URI, 'mimeType' => self::MIME, 'text' => $html, '_meta' => ['ui' => ['prefersBorder' => true]]];
    }

    /** Solo los campos del oficio llegan a la ruta. @param array<string,mixed> $a @return array<string,mixed> */
    public static function campos(array $a, string $herramienta): array
    {
        $r = array_intersect_key($a, array_flip(['oficio_id', 'serie', 'asunto', 'cuerpo_html', 'dest_nombre', 'dest_cargo', 'dest_correo', 'ccp']));
        $r = array_filter($r, static fn($v, $k): bool => $k === 'ccp' ? is_array($v) : is_string($v), ARRAY_FILTER_USE_BOTH);
        if (($r['oficio_id'] ?? '') === '0') {
            unset($r['oficio_id']);
        }
        return $r + ['imagenes' => $herramienta === 'trazafi_oficio_vista' && ($a['imagenes'] ?? '') === '1' ? '1' : '0'];
    }

    /** Respuesta de la ruta → resultado de la herramienta. @param callable(string):string $ajeno @return array<string,mixed> */
    public static function resultado(string $json, string $herramienta, callable $ajeno): array
    {
        $d = json_decode($json, true);
        if (!is_array($d) || empty($d['ok'])) {
            $e = is_array($d) && is_string($d['error'] ?? null) ? $d['error'] : 'No se pudo abrir ese oficio: no existe o la cuenta no puede redactarlo.';
            return ['content' => [['type' => 'text', 'text' => $e]], 'isError' => true];
        }
        $imagenes = (array) ($d['imagenes'] ?? []);
        unset($d['ok'], $d['imagenes']);
        if ($herramienta === 'trazafi_oficio_vista') {
            $c = [['type' => 'text', 'text' => $imagenes ? 'Páginas del oficio: ' . (int) $d['paginas'] : 'Datos del oficio.']];
            foreach ($imagenes as $i) {
                $c[] = ['type' => 'image', 'data' => (string) $i, 'mimeType' => 'image/png'];
            }
            return ['content' => $c, 'structuredContent' => $d, 'isError' => false];
        }
        $t = "Asunto: {$d['asunto']}\nPara: {$d['dest_nombre']}" . ($d['dest_cargo'] !== '' ? "\n" . $d['dest_cargo'] : '') . ($d['dest_correo'] !== '' ? "\nCorreo: " . $d['dest_correo'] : '')
            . "\n\n" . trim(Html::texto((string) $d['cuerpo_html']));
        foreach ($d['ccp'] as $c) {
            $t .= "\nc.c.p. " . $c['nombre'] . ($c['cargo'] !== '' ? ', ' . $c['cargo'] : '');
        }
        return ['content' => [['type' => 'text', 'text' => ($d['oficio_id'] ? 'Lienzo abierto con el borrador ' . $d['oficio_id'] . ' de Traza FI.' : 'Lienzo abierto. El oficio todavía NO está en Traza FI.')
            . ' La persona lo revisa, lo edita y lo guarda ahí mismo: no lo guardes tú con trazafi_enviar salvo que te lo pida. Si su programa no muestra lienzos, enséñale este texto completo y sigue la receta "oficio".'
            . "\n\n" . $ajeno($t)]], 'structuredContent' => $d, 'isError' => false];
    }
}

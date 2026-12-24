<?php
declare(strict_types=1);

namespace App\Core;

use App\Modules\Reuniones\Services\HostingerMailer;

/**
 * En vacaciones no se manda correo a nadie (docs/DIRECTIVAS_DEL_RESPONSABLE.md): los avisos de Titulación, Posgrado, Constancias y Consejos
 * se guardan cifrados y salen con las primeras visitas al sitio después del periodo (AvisoFirma::liberar). La notificación en Traza FI no
 * espera. Al salir se comprueba que lo pedido siga pendiente y que su enlace personal siga sirviendo.
 */
final class CorreoRetenido
{
    /** Enlaces personales: ruta => [tabla, columna del token, columna de vencimiento, estados en que el correo todavía hace falta]. */
    private const ENLACES = [
        'titulacion/firma' => ['tit_firmas_externas', 'token_hash', 'vence', ['pendiente']],
        'titulacion/jurado' => ['tit_asignaciones_jurado', 'token_hash', 'vence', ['solicitada']],
        'titulacion/sinodal' => ['tit_sinodales', 'token_hash', 'vence', ['pendiente']],
        'titulacion/revision' => ['tit_revision_asignaciones', 'token_hash', 'token_vence', ['pendiente', 'borrador']],
        'posgrado/firma' => ['pos_firmas', 'token_hash', 'vence', ['pendiente']],
    ];

    /** @return bool true si el correo quedó retenido y quien llama no debe enviarlo */
    public static function retener(string $modulo, string $para, string $asunto, string $texto, string $html): bool
    {
        if (!CalendarioEscolar::enVacaciones()) {
            return false;
        }
        try {
            $para = strtolower(trim($para));
            $contenido = json_encode(['para' => $para, 'asunto' => $asunto, 'texto' => $texto, 'html' => $html], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (!Cifrado::disponible() && !App::config('app.debug')) {
                throw new \RuntimeException('sin llave de cifrado no se guarda el mensaje');
            }
            Database::ejecutar('INSERT INTO correos_retenidos (modulo, clave, contenido) VALUES (?, ?, ?)',
                [$modulo, self::clave($para, $asunto, $texto), Cifrado::cifrar($contenido, 'correos_retenidos.contenido')]);
            if (PHP_SAPI !== 'cli' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_correo_retenido'] = 1;   // el layout lo dice una vez
            }
        } catch (\Throwable $e) {
            error_log('Correo retenido: no se guardó: ' . $e->getMessage());   // en vacaciones no se envía de todos modos
        }
        return true;
    }

    /** Mismo destinatario, asunto y enlace: es el mismo aviso repetido. El enlace personal cambia en cada recordatorio y no se cuenta. */
    private static function clave(string $para, string $asunto, string $texto): string
    {
        $enlace = preg_match_all('#https?://\S+#', $texto, $m) ? (string) preg_replace('#/t/[A-Za-z0-9_-]{20,64}#', '/t/', end($m[0])) : '';
        return hash('sha256', $para . '|' . preg_replace('/^Recordatorio( amable)? · /u', '', $asunto) . '|' . $enlace);
    }

    public static function hay(): bool
    {
        return (bool) Database::valor("SELECT 1 FROM correos_retenidos WHERE estado = 'retenido' LIMIT 1");
    }

    /** @return int correos enviados */
    public static function enviar(int $maximo = 60): int
    {
        if (CalendarioEscolar::enVacaciones()) {
            return 0;
        }
        $n = 0;
        foreach (Database::todas("SELECT id, modulo, clave FROM correos_retenidos WHERE estado = 'retenido' ORDER BY id LIMIT " . $maximo) as $c) {
            // Se aparta antes de enviar: dos visitas a la vez no mandan el mismo correo.
            $st = Database::pdo()->prepare("UPDATE correos_retenidos SET estado = 'enviando' WHERE id = ? AND estado = 'retenido'");
            $st->execute([(int) $c['id']]);
            if ($st->rowCount() !== 1) {
                continue;
            }
            $estado = 'fallido';
            try {
                $m = json_decode((string) Cifrado::descifrar((string) Database::valor('SELECT contenido FROM correos_retenidos WHERE id = ?', [(int) $c['id']]), 'correos_retenidos.contenido'), true, 8, JSON_THROW_ON_ERROR);
                $repetido = Database::valor("SELECT 1 FROM correos_retenidos WHERE clave = ? AND id > ? AND estado = 'retenido' LIMIT 1", [$c['clave'], (int) $c['id']]);
                $estado = $repetido || !self::vigente((string) $m['texto']) ? 'omitido' : (self::mandar((string) $c['modulo'], $m) ? 'enviado' : 'fallido');
            } catch (\Throwable $e) {
                error_log('Correo retenido ' . (int) $c['id'] . ': ' . $e->getMessage());
            }
            Database::ejecutar('UPDATE correos_retenidos SET estado = ?, resuelto_en = NOW(), contenido = NULL WHERE id = ?', [$estado, (int) $c['id']]);
            $n += $estado === 'enviado' ? 1 : 0;
        }
        return $n;
    }

    private static function vigente(string $texto): bool
    {
        if (preg_match('#/(titulacion/(?:firma|jurado|sinodal|revision)|posgrado/firma)/t/([A-Za-z0-9_-]{20,64})#', $texto, $m)) {
            [$tabla, $token, $vence, $estados] = self::ENLACES[$m[1]];
            $f = Database::una("SELECT estado, $vence AS vence FROM $tabla WHERE $token = ?", [hash('sha256', $m[2])]);
            return $f && in_array($f['estado'], $estados, true) && substr((string) $f['vence'], 0, 10) >= date('Y-m-d');
        }
        if (preg_match('#/constancias/firmar/(\d+)#', $texto, $m)) {
            return Database::valor('SELECT estado FROM cst_solicitudes WHERE id = ?', [(int) $m[1]]) === 'en_firma';
        }
        return true;
    }

    private static function mandar(string $modulo, array $m): bool
    {
        if ((string) App::config('correo.api_token', '') !== '') {
            return (new HostingerMailer())->enviar((string) $m['para'], (string) $m['asunto'], (string) $m['texto'], (string) $m['html']);
        }
        if (App::config('app.debug')) {   // pruebas locales: queda en storage/logs, no sale
            $dir = rtrim((string) App::config('archivos.storage'), '/\\') . '/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            return @file_put_contents($dir . '/' . $modulo . '-correos.log', '=== ' . date('c') . ' (retenido) a ' . $m['para'] . " ===\n" . $m['asunto'] . "\n" . $m['texto'] . "\n\n", FILE_APPEND) !== false;
        }
        return false;
    }
}

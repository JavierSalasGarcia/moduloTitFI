<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\App;
use App\Core\Audit;
use App\Core\Cifrado;
use App\Core\Database;

/**
 * «Ya lo hice»: el destinatario de un oficio por lote avisa, desde su enlace personal y sin cuenta, que ya hizo lo que se le pide.
 * El enlace no se guarda: se calcula con la llave del sitio, así que siempre es el mismo para cada oficio y no se puede adivinar.
 * Lo que queda es el historial del oficio (`confirmado` / `confirmado_quitado`; vale el último). Es su palabra: aquí no se comprueba el trámite.
 */
final class Confirmacion
{
    /** Enlace del PDF de ejemplo: abre la página como la verá el profesor, sin registrar nada. */
    public const MUESTRA = 'muestra';
    public const LEYENDA = 'Cuando haya concluido, confírmelo aquí: escanee el código o pulse este texto. El enlace es personal y no requiere cuenta.';

    private static function firma(int $id): string
    {
        return substr(Cifrado::indiceCiego((string) $id, 'ofs_oficios.confirmacion'), 0, 40);
    }

    /** Sin id (el ejemplo que se revisa antes de crear el lote) lleva a la página de muestra. */
    public static function enlace(int $id): string
    {
        return rtrim((string) App::config('app.url_publica', ''), '/') . '/oficios/confirmar/' . ($id > 0 ? $id . '-' . self::firma($id) : self::MUESTRA);
    }

    /** El oficio de ese enlace: de un lote, firmado y con su fecha ya cumplida; null si no vale. @return array<string,mixed>|null */
    public static function porToken(string $token): ?array
    {
        if (!preg_match('/^([1-9]\d{0,9})-([0-9a-f]{40})$/D', $token, $m) || !hash_equals(self::firma((int) $m[1]), $m[2])) {
            return null;
        }
        $o = Database::una("SELECT * FROM ofs_oficios WHERE id = ? AND plantilla = ? AND estado = 'firmado'", [(int) $m[1], Lote::PLANTILLA]);
        return $o && (string) $o['fecha'] <= date('Y-m-d') ? $o : null;
    }

    /** Solo iniciales del destinatario: basta para notar que el enlace es de otra persona sin decir de quién. */
    public static function iniciales(string $nombre): string
    {
        $r = [];
        foreach (preg_split('/\s+/u', trim($nombre)) ?: [] as $p) {
            if (!str_contains($p, '.') && !in_array(mb_strtolower($p), ['de', 'del', 'la', 'las', 'los', 'y', 'en'], true) && preg_match('/^\p{L}/u', $p)) {
                $r[] = mb_strtoupper(mb_substr($p, 0, 1)) . '.';
            }
        }
        return implode(' ', $r);
    }

    /** Cuándo confirmó cada uno: id => fecha y hora. @param int[] $ids @return array<int,string> */
    public static function de(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $r = [];
        foreach (Database::todas('SELECT oficio_id, accion, creado_en FROM ofs_historial WHERE oficio_id IN (' . implode(',', array_fill(0, count($ids), '?'))
            . ") AND accion IN ('confirmado', 'confirmado_quitado') ORDER BY id", array_values($ids)) as $h) {
            if ($h['accion'] === 'confirmado') {
                $r[(int) $h['oficio_id']] = (string) $h['creado_en'];
            } else {
                unset($r[(int) $h['oficio_id']]);
            }
        }
        return $r;
    }

    /** Registra o quita la confirmación. false si ya estaba así. */
    public static function poner(int $id, bool $hecho, string $nota): bool
    {
        if (isset(self::de([$id])[$id]) === $hecho) {
            return false;
        }
        OficiosSub::anotar($id, $hecho ? 'confirmado' : 'confirmado_quitado', $nota);
        Audit::record('oficios_sub', 'correcto', 'Oficio ' . $id . ': ' . ($hecho ? 'confirmación registrada' : 'confirmación retirada'));
        return true;
    }
}

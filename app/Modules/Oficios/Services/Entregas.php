<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Despues;
use App\Core\PorHacer;
use App\Modules\Oficios\OficiosAccess;
use RuntimeException;

/**
 * Personas implicadas a las que les falta correo (docs/OFICIOS.md, «Personas externas»): capturarlo antes o después de la última firma, marcar
 * que se les entregó por otro medio y avisar una sola vez a la Coordinación de Estudios Avanzados de lo que firmó con pendientes.
 */
final class Entregas
{
    /** Sin firmas nuevas durante estos minutos se da por terminada la tanda y sale el aviso. */
    private const ESPERA_MIN = 10;
    private const REVISAR_CADA = 300;
    private const AVANZADOS = 'coordinacion_de_estudios_avanzados';

    /** Identifica a la persona dentro de un oficio: su correo (índice ciego) o, sin él, su nombre. */
    public static function clave(array $d): string
    {
        $correo = strtolower(Destinatarios::correoDe($d));
        return $correo !== '' ? Destinatarios::huellaCorreo($correo) : 'n:' . hash('sha256', mb_strtolower((string) $d['nombre']));
    }

    /**
     * Personas sin correo de esos oficios, una vez cada una con todos sus oficios.
     * @param array<int,array> $oficios @return array<string,array{clave:string,nombre:string,oficios:array<int,array>}>
     */
    public static function personas(array $oficios): array
    {
        $r = [];
        foreach ($oficios as $o) {
            foreach (Implicados::de($o) as $d) {
                if (Destinatarios::correoDe($d) === '') {
                    $k = self::clave($d);
                    $r[$k] ??= ['clave' => $k, 'nombre' => (string) $d['nombre'], 'oficios' => []];
                    $r[$k]['oficios'][(int) $o['id']] = $o;
                }
            }
        }
        return $r;
    }

    /** Oficios firmados que la persona en sesión atiende y que tienen a alguien pendiente de recibirlo. @return array<int,array> */
    public static function pendientes(): array
    {
        $r = [];
        foreach (Database::todas("SELECT o.*, e.clave AS falta FROM ofs_entregas e JOIN ofs_oficios o ON o.id = e.oficio_id
              WHERE e.estado = 'sin_correo' AND o.estado = 'firmado' AND e.version = LEFT(o.sha256, 16) ORDER BY o.id") as $f) {
            $id = (int) $f['id'];
            if (isset($r[$id]) || OficiosAccess::puedeEntregar($f)) {
                $r[$id] ??= $f + ['faltan' => []];
                $r[$id]['faltan'][] = $f['falta'];
            }
        }
        return array_values($r);
    }

    /** Lo pendiente, por acta o asunto y por persona. @return array<string,array<string,array>> */
    public static function grupos(array $pendientes): array
    {
        $r = [];
        foreach ($pendientes as $o) {
            foreach (self::personas([$o]) as $k => $p) {
                if (in_array($k, $o['faltan'], true)) {
                    $g = Borradores::extras($o)['acta'] ?: 'Otros documentos';
                    $r[$g][$k] ??= ['clave' => $k, 'nombre' => $p['nombre'], 'oficios' => []];
                    $r[$g][$k]['oficios'][(int) $o['id']] = $o;
                }
            }
        }
        return $r;
    }

    /**
     * Pone el correo de una sola persona del oficio, sin tocar nada más. Si ya está firmado, se le entrega de una vez; a los demás no se les repite.
     * Solo se cambia un correo ya puesto si es de alguien sin cuenta: sus enlaces anteriores quedan anulados.
     * @return string '' si aún no se firma; si no, 'enviado' | 'fallo'
     */
    public static function ponerCorreo(int $id, string $clave, string $correo): string
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::una('SELECT id FROM ofs_oficios WHERE id = ? FOR UPDATE', [$id]);
            $o = OficiosSub::obtener($id);
            if (!$o || !in_array($o['estado'], ['en_firma', 'firmado'], true)) {
                throw new RuntimeException('Ese oficio ya no está en firma ni firmado.');
            }
            $lista = Implicados::de($o);
            $claves = array_map(self::clave(...), $lista);
            $i = array_search($clave, $claves, true);
            if ($i === false) {
                throw new RuntimeException('Esa persona ya no está en el oficio o alguien más acaba de poner su correo. Recarga la página.');
            }
            $antes = Destinatarios::correoDe($lista[$i]);
            if ($antes !== '' && Externos::tieneCuenta($antes)) {
                throw new RuntimeException('Esa persona tiene cuenta en Traza FI: su correo no se cambia aquí.');
            }
            if (trim($correo) === '') {
                throw new RuntimeException('Escribe el correo de ' . $lista[$i]['nombre'] . '.');
            }
            try {
                $nuevo = Destinatarios::desdeFormulario((string) $lista[$i]['nombre'], '', $correo);
            } catch (RuntimeException) {
                throw new RuntimeException('El correo de ' . $lista[$i]['nombre'] . ' no es válido.');
            }
            $k = self::clave($nuevo);
            if ($k === $clave) {
                throw new RuntimeException('Es el mismo correo. Para mandarlo otra vez usa «Reenviar».');
            }
            $otras = [...$claves, ...array_map(self::clave(...), (array) $o['dest'])];
            if (in_array($k, $otras, true)) {
                throw new RuntimeException('Ese correo ya es de otra persona en el oficio ' . $o['numero_texto'] . '.');
            }
            $lista[$i] = $nuevo;
            $d = json_decode((string) $o['datos'], true) ?: [];
            $d['implicados'] = $lista;
            Database::ejecutar('UPDATE ofs_oficios SET datos = ? WHERE id = ?', [json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $id]);
            Versiones::registrar($id);
            OficiosSub::anotar($id, 'correo_capturado', 'Correo de ' . $nuevo['nombre']);
            if ($o['estado'] === 'firmado') {
                Externos::anular($id, $clave);
                Database::ejecutar('DELETE FROM ofs_entregas WHERE oficio_id = ? AND version = ? AND clave = ?', [$id, substr((string) $o['sha256'], 0, 16), $clave]);
                Destinatarios::indexar($id, Destinatarios::conCopias(OficiosSub::obtener($id) ?? $o));
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        Externos::guardar((string) $nuevo['nombre'], Destinatarios::correoDe($nuevo));
        return $o['estado'] === 'firmado' ? self::resultado(Entrega::aUna(OficiosSub::obtener($id) ?? $o, $k)) : '';
    }

    /** Otra vez el correo, con un enlace nuevo, solo a esa persona. */
    public static function reenviar(array $o, string $clave): string
    {
        $v = substr((string) $o['sha256'], 0, 16);
        $n = Database::valor("SELECT 1 FROM ofs_entregas WHERE oficio_id = ? AND version = ? AND clave = ? AND estado IN ('enviado', 'fallo', 'enviando')", [(int) $o['id'], $v, $clave]);
        if ($o['estado'] !== 'firmado' || !$n) {
            throw new RuntimeException('Ese envío ya cambió. Recarga la página.');
        }
        Database::ejecutar("UPDATE ofs_entregas SET estado = 'pendiente', actualizado_en = NOW() WHERE oficio_id = ? AND version = ? AND clave = ?", [(int) $o['id'], $v, $clave]);
        return self::resultado(Entrega::aUna($o, $clave));
    }

    /** Marca que se le entregó por otro medio, o lo regresa a pendiente. */
    public static function otroMedio(array $o, string $clave, bool $entregado): void
    {
        $de = [(int) $o['id'], substr((string) $o['sha256'], 0, 16), $clave];
        $nombre = $o['estado'] !== 'firmado' ? null : Database::valor('SELECT nombre FROM ofs_entregas WHERE oficio_id = ? AND version = ? AND clave = ? AND estado = ?', [...$de, $entregado ? 'sin_correo' : 'otro_medio']);
        if (!$nombre) {
            throw new RuntimeException('Esa entrega ya cambió. Recarga la página.');
        }
        Database::ejecutar('UPDATE ofs_entregas SET estado = ?, actualizado_en = NOW() WHERE oficio_id = ? AND version = ? AND clave = ?', [$entregado ? 'otro_medio' : 'sin_correo', ...$de]);
        OficiosSub::anotar((int) $o['id'], $entregado ? 'otro_medio' : 'otro_medio_quitado', (string) $nombre);
    }

    private static function resultado(array $r): string
    {
        return $r['enviado'] ? 'enviado' : 'fallo';
    }

    // ------------------------------------------------------------------ aviso a la Coordinación de Estudios Avanzados

    /** Quien ocupa la Coordinación, si es la segunda firma de ese oficio. */
    public static function coordinacion(array $o): ?array
    {
        $a = Firmas::segunda($o) !== '' ? Areas::de(Firmas::segunda($o)) : null;
        return ($a['clave'] ?? '') === self::AVANZADOS ? ($a['firmante'] ?? null) : null;
    }

    public static function soyCoordinacion(): bool
    {
        return in_array(self::AVANZADOS, array_map(static fn(string $s): string => (string) (Areas::de($s)['clave'] ?? ''), Areas::queFirma()), true);
    }

    /** @return array<int,array> oficios con personas sin correo de las que aún no se avisa a la Coordinación */
    private static function porAvisar(bool $esperar): array
    {
        $f = Database::todas("SELECT o.*, e.clave AS falta, o.firmado_en > NOW() - INTERVAL " . self::ESPERA_MIN . " MINUTE AS reciente FROM ofs_entregas e JOIN ofs_oficios o ON o.id = e.oficio_id
              WHERE e.estado = 'sin_correo' AND e.aviso_area_en IS NULL AND o.estado = 'firmado' AND e.version = LEFT(o.sha256, 16) ORDER BY o.id");
        $f = array_values(array_filter($f, static fn(array $o): bool => self::coordinacion($o) !== null));
        if ($esperar && array_filter(array_column($f, 'reciente'))) {
            return [];      // todavía está firmando
        }
        $r = [];
        foreach ($f as $o) {
            $r[(int) $o['id']] ??= $o + ['faltan' => []];
            $r[(int) $o['id']]['faltan'][] = $o['falta'];
        }
        return array_values($r);
    }

    /** Un solo correo con todo lo pendiente. Devuelve cuántos oficios incluyó. */
    public static function avisar(bool $esperar = false): int
    {
        if ((int) Database::valor("SELECT GET_LOCK('ofs_aviso_coordinacion', 0)") !== 1) {
            return 0;
        }
        try {
            $l = self::porAvisar($esperar);
            $quien = $l ? self::coordinacion($l[0]) : null;
            if (!$quien || AccessControl::limited('ofs_aviso_coordinacion', 12, 3600)) {   // si el correo no sale, no se insiste sin fin
                return 0;
            }
            $texto = (count($l) === 1 ? 'Quedó firmado un documento' : 'Quedaron firmados ' . count($l) . ' documentos') . ', pero en Traza FI falta el correo de estas personas, así que no les han llegado:';
            foreach (self::grupos($l) as $acta => $personas) {
                $texto .= "\n\n" . $acta;
                foreach ($personas as $p) {
                    $texto .= "\n• " . $p['nombre'] . ' (' . implode(', ', array_map(static fn(array $o): string => (string) $o['numero_texto'], $p['oficios'])) . ')';
                }
            }
            $texto .= "\n\nEn la página de entregas puede escribir el correo de cada persona, y Traza FI le envía su documento, o descargar el PDF, mandarlo por otro medio y marcarlo como entregado.";
            if (!Entrega::aCoordinacion((string) $quien['email'], (string) $quien['nombre'], 'Falta el correo de algunas personas para entregarles su documento', $texto)) {
                return 0;
            }
            foreach ($l as $o) {
                Database::ejecutar("UPDATE ofs_entregas SET aviso_area_en = NOW() WHERE oficio_id = ? AND version = ? AND estado = 'sin_correo'", [(int) $o['id'], substr((string) $o['sha256'], 0, 16)]);
                OficiosSub::anotar((int) $o['id'], 'aviso_coordinacion', 'Aviso a Estudios Avanzados: faltan correos.');
            }
            PorHacer::avisar((int) $quien['id'], 'Faltan correos para entregar documentos firmados', 'Escribe los correos que faltan o marca lo que ya entregaste por otro medio.', 'oficios/subdireccion/entregas', 'oficios', false);
            Audit::record('oficios_sub', 'correcto', 'Aviso a Estudios Avanzados por ' . count($l) . ' oficio(s) con personas sin correo');
            return count($l);
        } finally {
            Database::valor("SELECT RELEASE_LOCK('ofs_aviso_coordinacion')");
        }
    }

    /** Sin cron: lo dispara el uso del sitio cuando ya pasó la espera (firmas de una en una, o un lote que se cerró antes de terminar). */
    public static function revisar(): void
    {
        if ((int) ($_SESSION['_oficios_entregas_en'] ?? 0) > time() - self::REVISAR_CADA) {
            return;
        }
        $_SESSION['_oficios_entregas_en'] = time();
        try {
            if (AccessControl::internal(static fn(): bool => self::porAvisar(true) !== [])) {
                Despues::agregar(static fn() => AccessControl::internal(static fn() => self::avisar(true)));
            }
        } catch (\Throwable $e) {
            error_log('Aviso de entregas pendientes: ' . $e->getMessage());
        }
    }
}

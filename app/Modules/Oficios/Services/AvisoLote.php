<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Despues;
use App\Modules\Notificaciones\Notificaciones;

/**
 * Notificación dentro de Traza FI de los oficios por lote que se mandan por fuera (`datos.avisar`): nunca correo. Sale cuando el oficio aparece en la
 * bandeja del destinatario: al firmarse o, si se firmó antes de su fecha, ese día (sin cron: lo dispara el uso del sitio). Queda en el historial
 * como `aviso`, así que nadie la recibe dos veces.
 */
final class AvisoLote
{
    private const REVISAR_CADA = 900;

    /** A qué dirección va la notificación: la de su cuenta activa o, si no tiene, su correo (la verá al registrarse). @return array{0:string,1:bool} [correo, tiene cuenta] */
    public static function direccion(array $d): array
    {
        $uid = (int) ($d['usuario_id'] ?? 0);
        $cuenta = (string) Database::valor('SELECT email FROM usuarios WHERE activo = 1 AND (id = ? OR id = (SELECT usuario_id FROM profesores WHERE id = ?)) ORDER BY id = ? DESC LIMIT 1', [$uid, (int) ($d['profesor_id'] ?? 0), $uid]);
        $correo = Destinatarios::correoDe($d);
        if ($cuenta === '' && $correo !== '') {
            $cuenta = (string) Database::valor('SELECT email FROM usuarios WHERE activo = 1 AND email = ?', [$correo]);
        }
        return $cuenta !== '' ? [$cuenta, true] : [$correo, false];
    }

    public static function avisado(int $id): bool
    {
        return (bool) Database::valor("SELECT 1 FROM ofs_historial WHERE oficio_id = ? AND accion = 'aviso' LIMIT 1", [$id]);
    }

    /** Deja la notificación si ya toca y no la tiene. */
    public static function avisar(array $o): bool
    {
        $id = (int) $o['id'];
        if (empty(Lote::datos($o)['avisar']) || $o['estado'] !== 'firmado' || (string) $o['fecha'] > date('Y-m-d') || self::avisado($id)) {
            return false;
        }
        [$a] = self::direccion((json_decode((string) $o['destinatarios'], true) ?: [])[0] ?? []);
        $texto = 'Tiene un oficio nuevo: «' . $o['asunto'] . '». Puede verlo y descargarlo en su bandeja de Oficios.'
            . (Cursos::de($o) ? "\n\nConfirme de recibido y elija sus cursos en su enlace personal: " . Confirmacion::enlace($id) : '');
        if ($a === '' || !Notificaciones::crear($a, 'Oficio ' . $o['numero_texto'] . ' de la ' . (Areas::de((string) $o['serie'])['nombre'] ?? 'Facultad de Ingeniería'), $texto, rtrim((string) App::config('app.url_publica', ''), '/') . '/eventos/oficios', 'oficios', null)) {
            return false;
        }
        OficiosSub::anotar($id, 'aviso', 'Notificación en Traza FI, sin correo.');
        return true;
    }

    /** Oficios firmados antes de su fecha que hoy ya la cumplieron. */
    public static function revisar(): void
    {
        if ((int) ($_SESSION['_oficios_aviso_en'] ?? 0) > time() - self::REVISAR_CADA) {
            return;
        }
        $_SESSION['_oficios_aviso_en'] = time();
        try {
            if (AccessControl::internal(static fn(): bool => self::pendientes(1) !== [])) {
                Despues::agregar(static fn() => AccessControl::internal(static fn() => self::enviar()));
            }
        } catch (\Throwable $e) {
            error_log('Aviso de oficios por lote: ' . $e->getMessage());
        }
    }

    /** Los que sigan pendientes al agotarse el tiempo salen con la siguiente visita. */
    public static function enviar(): int
    {
        if ((int) Database::valor("SELECT GET_LOCK('ofs_aviso_lote', 0)") !== 1) {
            return 0;
        }
        $n = 0;
        try {
            $limite = time() + 90;
            foreach (self::pendientes(600) as $o) {
                if (time() > $limite) {
                    break;
                }
                $n += (int) self::avisar($o);
            }
            if ($n) {
                Audit::record('oficios_sub', 'correcto', 'Notificación en Traza FI de ' . $n . ' oficio(s) por lote');
            }
        } finally {
            Database::valor("SELECT RELEASE_LOCK('ofs_aviso_lote')");
        }
        return $n;
    }

    /** @return array<int,array> */
    private static function pendientes(int $limite): array
    {
        return Database::todas("SELECT o.id, o.serie, o.estado, o.plantilla, o.datos, o.asunto, o.numero_texto, o.fecha, o.destinatarios FROM ofs_oficios o
            WHERE o.plantilla = ? AND o.estado = 'firmado' AND o.fecha <= CURDATE() AND o.datos LIKE '%\"avisar\":true%' AND o.destinatarios LIKE '%\"correo_cifrado\":\"%'
              AND NOT EXISTS (SELECT 1 FROM ofs_historial h WHERE h.oficio_id = o.id AND h.accion = 'aviso') ORDER BY o.id LIMIT " . $limite, [Lote::PLANTILLA]);
    }
}

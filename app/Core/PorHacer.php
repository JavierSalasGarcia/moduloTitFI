<?php
declare(strict_types=1);

namespace App\Core;

use App\Modules\Notificaciones\Notificaciones;

/**
 * Regla del sitio (docs/DIRECTIVAS_DEL_RESPONSABLE.md, sección 2): cuando a alguien le toca hacer algo (leer, revisar, firmar, aprobar,
 * responder, corregir), le llega una notificación en Traza FI. Esta es la forma de crearla para personas con cuenta: queda en su bandeja,
 * suma al círculo y sale al teléfono de quien activó las notificaciones. Además manda un
 * correo (CorreoAviso: tope diario y espera en vacaciones), salvo que vaya a más de MASIVO personas o quien llama ya mande el suyo.
 *
 * Se crea después de responder, nunca para quien hizo la acción ni para cuentas inactivas, y no se repite mientras la misma siga sin leer.
 * El texto es genérico: sin contenido privado, porque puede verse en la pantalla bloqueada de un teléfono.
 */
final class PorHacer
{
    /** Con más personas que estas es un envío masivo: solo notificación; el correo se manda desde otra cuenta. */
    private const MASIVO = 30;

    /** @param int|int[] $usuarios ids de cuenta de quienes tienen algo por hacer */
    public static function avisar(int|array $usuarios, string $titulo, string $cuerpo, string $ruta, string $origen, bool $correo = true): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $usuarios), static fn(int $i): bool => $i > 0 && $i !== (int) Auth::id())));
        if (!$ids) {
            return;
        }
        $correo = $correo && count($ids) <= self::MASIVO;
        Despues::agregar(static function () use ($ids, $titulo, $cuerpo, $ruta, $origen, $correo): void {
            AccessControl::internal(static function () use ($ids, $titulo, $cuerpo, $ruta, $origen, $correo): void {
                foreach (Database::todas('SELECT email FROM usuarios WHERE activo = 1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $u) {
                    $email = strtolower(trim((string) $u['email']));
                    if (Database::valor('SELECT 1 FROM notificaciones WHERE email = ? AND titulo = ? AND cuerpo = ? AND enlace = ? AND leida_en IS NULL LIMIT 1',
                        [$email, mb_substr($titulo, 0, 200), $cuerpo, $ruta])) {
                        continue;
                    }
                    Notificaciones::crear($email, $titulo, $cuerpo, $ruta, $origen, null, $correo);
                }
            });
        });
    }

    /** Quienes atienden un departamento: su personal y quien ocupa un puesto vigente en él. @return int[] */
    public static function departamento(int $departamentoId): array
    {
        $ids = array_column(Database::todas("SELECT id FROM usuarios WHERE activo = 1 AND departamento_id = ? AND rol IN ('admin', 'titular', 'operativo')", [$departamentoId]), 'id');
        $clave = (string) (Database::valor('SELECT clave FROM departamentos WHERE id = ?', [$departamentoId]) ?: '');
        return array_values(array_unique(array_map('intval', array_merge($ids, array_column(Puestos::cuentasDe([$clave]), 'id')))));
    }

    /** Quien ocupa hoy la Subdirección Académica. @return int[] */
    public static function subdireccion(): array
    {
        return array_filter([(int) (\App\Modules\Titulacion\Services\Autoridades::subdirector()['id'] ?? 0)]);
    }

    /** Cuentas activas con esos correos. @return int[] */
    public static function deCorreos(array $correos): array
    {
        $c = array_values(array_unique(array_filter(array_map(static fn($x): string => strtolower(trim((string) $x)), $correos))));
        return $c ? array_map('intval', array_column(Database::todas('SELECT id FROM usuarios WHERE activo = 1 AND LOWER(email) IN (' . implode(',', array_fill(0, count($c), '?')) . ')', $c), 'id')) : [];
    }
}

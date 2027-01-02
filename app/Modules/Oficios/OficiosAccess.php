<?php
declare(strict_types=1);

namespace App\Modules\Oficios;

use App\Core\Auth;
use App\Modules\Oficios\Services\Areas;
use App\Modules\Oficios\Services\Firmas;

/**
 * Quién hace qué en los oficios (docs/OFICIOS.md). Cada área (la Subdirección Académica, las Coordinaciones, los Departamentos con titular
 * vigente) emite sus oficios con su propia numeración:
 *  - Redactan y envían a firma: el titular del área y quienes tengan puesto en ella (la asistente). En la Subdirección, además, quien tenga la
 *    concesión `consejos.gestor`. Administración ayuda a cualquier área menos a la Subdirección.
 *  - Firma: solo el titular vigente del área (e.firma del SAT únicamente en la Subdirección; las demás, firma autógrafa). Lo que redacta la
 *    Subdirección puede llevar además una segunda firma o salir de la Dirección (Services/Firmas).
 *  - Configuración (RFC del titular de la Subdirección, sello y certificados del SAT): el titular de la Subdirección y la administración.
 */
final class OficiosAccess
{
    /** ¿Puede redactar en alguna área? (menú y bandejas). */
    public static function puedeRedactar(): bool
    {
        try {
            return Auth::id() !== null && Areas::disponibles() !== [];
        } catch (\Throwable) {
            return false;
        }
    }

    /** ¿Firma los oficios de alguna área? */
    public static function puedeFirmar(): bool
    {
        try {
            return Auth::id() !== null && Areas::queFirma() !== [];
        } catch (\Throwable) {
            return false;
        }
    }

    /** ¿Puede ver, editar o enviar a firma este oficio? */
    public static function puedeRedactarOficio(array $o): bool
    {
        try {
            return Areas::puedeRedactarEn((string) $o['serie']) || (Firmas::deSubdireccion($o) && Areas::puedeRedactarEn(Areas::SUBDIRECCION));
        } catch (\Throwable) {
            return false;
        }
    }

    /** ¿Es quien firma este oficio? Con dos firmas, a quien le toca ahora; ya firmado, cualquiera de las dos personas. */
    public static function puedeFirmarOficio(array $o): bool
    {
        try {
            return ($o['estado'] ?? '') === 'firmado' ? self::esFirmante($o) : Areas::firma(Firmas::serieEnTurno($o));
        } catch (\Throwable) {
            return false;
        }
    }

    /** Áreas cuyo titular firma oficios en lote (regla del responsable, 2027-01-02). */
    private const EN_LOTE = ['subdireccion_academica', 'direccion', 'coordinacion_de_estudios_avanzados'];

    /** ¿Firma oficios en lote? Solo los titulares vigentes de esas áreas. Con $o, además tiene que tocarle firmar ese oficio, en primer o segundo turno. */
    public static function puedeFirmarEnLote(?array $o = null): bool
    {
        try {
            foreach ($o !== null ? [Firmas::serieEnTurno($o)] : Areas::queFirma() as $serie) {
                if (in_array(Areas::de($serie)['clave'] ?? '', self::EN_LOTE, true) && Areas::firma($serie)) {
                    return true;
                }
            }
        } catch (\Throwable) {
        }
        return false;
    }

    private static function esFirmante(array $o): bool
    {
        return Areas::firma((string) $o['serie']) || (Firmas::segunda($o) !== '' && Areas::firma(Firmas::segunda($o)));
    }

    /** ¿Puede verlo? Quien puede redactarlo y quienes lo firman, desde que se envía a firma. */
    public static function puedeVerOficio(array $o): bool
    {
        try {
            return self::puedeRedactarOficio($o) || (in_array($o['estado'] ?? '', ['en_firma', 'firmado'], true) && self::esFirmante($o));
        } catch (\Throwable) {
            return false;
        }
    }

    /** ¿Atiende a quién le llega? Quien lo redacta y quienes lo firman: capturan el correo que falta, reenvían, anulan un enlace o marcan la entrega. */
    public static function puedeEntregar(array $o): bool
    {
        return in_array($o['estado'] ?? '', ['en_firma', 'firmado'], true) && self::puedeVerOficio($o);
    }

    public static function puedeConfigurar(): bool
    {
        try {
            return Auth::id() !== null && (Auth::tieneRol('admin') || Areas::firma(Areas::SUBDIRECCION));
        } catch (\Throwable) {
            return false;
        }
    }
}

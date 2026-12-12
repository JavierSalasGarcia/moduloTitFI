<?php
declare(strict_types=1);

namespace App\Modules\Oficios;

use App\Core\Auth;
use App\Modules\Oficios\Services\Areas;

/**
 * Quién hace qué en los oficios (docs/OFICIOS.md). Cada área (la Subdirección Académica, las Coordinaciones, los Departamentos con titular
 * vigente) emite sus oficios con su propia numeración:
 *  - Redactan y envían a firma: el titular del área y quienes tengan puesto en ella (la asistente). En la Subdirección, además, quien tenga la
 *    concesión `consejos.gestor`. Administración ayuda a cualquier área menos a la Subdirección.
 *  - Firma: solo el titular vigente del área (e.firma del SAT únicamente en la Subdirección; las demás, firma autógrafa).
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
            return Areas::puedeRedactarEn((string) $o['serie']);
        } catch (\Throwable) {
            return false;
        }
    }

    /** ¿Es quien firma este oficio? */
    public static function puedeFirmarOficio(array $o): bool
    {
        try {
            return Areas::firma((string) $o['serie']);
        } catch (\Throwable) {
            return false;
        }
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

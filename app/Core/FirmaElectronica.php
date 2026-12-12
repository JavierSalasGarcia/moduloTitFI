<?php
declare(strict_types=1);

namespace App\Core;

/**
 * ¿Está autorizada la firma electrónica (e.firma del SAT en Oficios, PAdES en Firmas)? Mientras el ajuste
 * `firma_electronica_autorizada` no valga 1, las pantallas de firma muestran la opción deshabilitada para que las personas
 * se familiaricen con la interfaz y solo se firma con garabato.
 */
final class FirmaElectronica
{
    public static function autorizada(): bool
    {
        static $v = null;
        if ($v === null) {
            try {
                $v = (string) Database::valor("SELECT valor FROM ajustes WHERE clave = 'firma_electronica_autorizada'") === '1';
            } catch (\Throwable) {
                $v = false;
            }
        }
        return $v;
    }

    public const AVISO = 'Aún no está autorizada por la Facultad. Por ahora firma con tu garabato; la opción se habilitará cuando se autorice.';
}

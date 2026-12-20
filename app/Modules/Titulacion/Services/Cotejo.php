<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use RuntimeException;

/**
 * Cotejo del original contra el PDF que subió el pasante: quién, cuándo y la huella SHA-256 del archivo cotejado.
 * No estampa sello ni firma en el documento.
 */
final class Cotejo
{
    /** Huella SHA-256 del PDF que se coteja. */
    public static function huella(array $doc): string
    {
        $origen = FirmaElectronica::almacen() . '/' . $doc['ruta'];
        $hash = is_file($origen) ? (hash_file('sha256', $origen) ?: '') : '';
        if ($hash === '') {
            throw new RuntimeException('No se encontró el PDF que se va a cotejar.');
        }
        return $hash;
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Database;
use App\Modules\Titulacion\TitulacionAccess;

/**
 * Doble ciego de la revisión de protocolos (docs/TITULACION_DOBLE_CIEGO.md): ni el pasante ni su asesoría saben quién revisó,
 * y el revisor no sabe de quién es el protocolo hasta que se aprueba y se emite su constancia.
 */
final class DobleCiego
{
    /** ¿El documento es la constancia de un revisor del protocolo que la sesión no debe ver? (cada revisor sí ve la suya) */
    public static function constanciaReservada(array $tramite, int $documentoId): bool
    {
        if ($documentoId <= 0) {
            return false;
        }
        $email = Database::valor("SELECT email FROM tit_constancias WHERE documento_id = ? AND tipo = 'revisor_protocolo' LIMIT 1", [$documentoId]);
        if ($email === null || $email === false) {
            return false;
        }
        return !TitulacionAccess::veRevisores($tramite) && !in_array(strtolower((string) $email), Asesorias::correos(), true);
    }

    /**
     * Quita el nombre de quien revisó de las propiedades del anexo: autor y última modificación (PDF, Word y OpenDocument) y
     * autores de comentarios y control de cambios (Word y OpenDocument). No toca el texto: el revisor cuida no firmar dentro.
     */
    public static function limpiarMetadatos(string $archivo): void
    {
        $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        try {
            if ($ext === 'pdf') {
                self::limpiarPdf($archivo);
            } elseif ($ext === 'docx' || $ext === 'odt') {
                self::limpiarZip($archivo, $ext);
            }
        } catch (\Throwable $e) {
            error_log('Titulación (doble ciego): no se pudieron limpiar los metadatos de un anexo: ' . $e->getMessage());
        }
    }

    private static function limpiarPdf(string $archivo): void
    {
        $b = file_get_contents($archivo);
        if ($b === false || $b === '') {
            return;
        }
        // Todo se reemplaza con el mismo largo: los desplazamientos de la tabla xref siguen siendo válidos.
        $n = self::blanquearClavesPdf($b, ['Author', 'LastModifiedBy', 'Company', 'Manager']);
        $n = preg_replace_callback(
            '~(<(dc:creator|pdf:Author|pdfx:Author|xmp:Author|xmpMM:Author|cp:lastModifiedBy)\b[^>]*>)(.*?)(</\2>)~s',
            static fn(array $m): string => $m[1] . self::blanquearTextoXml($m[3]) . $m[4],
            $n
        ) ?? $n;
        $n = preg_replace_callback(
            '~(\b(?:pdf|pdfx|xmp|dc):(?:Author|creator)=")([^"]*)(")~',
            static fn(array $m): string => $m[1] . str_repeat(' ', strlen($m[2])) . $m[3],
            $n
        ) ?? $n;
        if ($n !== $b && strlen($n) === strlen($b)) {
            file_put_contents($archivo, $n);
        }
    }

    /** Vacía el valor (cadena literal o hexadecimal) de las claves del diccionario de información del PDF. */
    private static function blanquearClavesPdf(string $b, array $claves): string
    {
        $largo = strlen($b);
        foreach ($claves as $k) {
            $pos = 0;
            while (($pos = strpos($b, '/' . $k, $pos)) !== false) {
                $i = $pos + strlen($k) + 1;
                if ($i < $largo && (ctype_alnum($b[$i]) || $b[$i] === '_')) {
                    $pos = $i;           // otra clave que empieza igual (por ejemplo /Authors)
                    continue;
                }
                while ($i < $largo && strpos(" \t\r\n\f\0", $b[$i]) !== false) {
                    $i++;
                }
                if ($i >= $largo) {
                    break;
                }
                if ($b[$i] === '(') {
                    $nivel = 0;
                    for ($j = $i; $j < $largo; $j++) {
                        $c = $b[$j];
                        if ($c === '\\') {
                            $b[$j] = ' ';
                            if ($j + 1 < $largo) {
                                $b[++$j] = ' ';
                            }
                            continue;
                        }
                        if ($c === '(') {
                            $nivel++;
                            if ($j > $i) {
                                $b[$j] = ' ';
                            }
                            continue;
                        }
                        if ($c === ')') {
                            $nivel--;
                            if ($nivel === 0) {
                                break;
                            }
                            $b[$j] = ' ';
                            continue;
                        }
                        $b[$j] = ' ';
                    }
                    $pos = $j;
                } elseif ($b[$i] === '<' && ($b[$i + 1] ?? '') !== '<') {
                    for ($j = $i + 1; $j < $largo && $b[$j] !== '>'; $j++) {
                        if (ctype_xdigit($b[$j])) {
                            $b[$j] = '0';
                        }
                    }
                    $pos = $j;
                } else {
                    $pos = $i;
                }
            }
        }
        return $b;
    }

    /** Reemplaza con espacios el texto entre etiquetas XML, conservando las etiquetas y el largo. */
    private static function blanquearTextoXml(string $xml): string
    {
        return preg_replace_callback('~(^|>)([^<]*)~', static fn(array $m): string => $m[1] . str_repeat(' ', strlen($m[2])), $xml) ?? $xml;
    }

    private static function limpiarZip(string $archivo, string $ext): void
    {
        if (!class_exists(\ZipArchive::class)) {
            return;
        }
        $zip = new \ZipArchive();
        if ($zip->open($archivo) !== true) {
            return;
        }
        $cambios = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = (string) $zip->getNameIndex($i);
            if (!preg_match('~\.xml$~i', $nombre)) {
                continue;
            }
            $xml = $zip->getFromIndex($i);
            if (!is_string($xml) || $xml === '') {
                continue;
            }
            $nuevo = $ext === 'docx' ? self::limpiarXmlWord($nombre, $xml) : self::limpiarXmlOdf($xml);
            if ($nuevo !== $xml) {
                $cambios[$nombre] = $nuevo;
            }
        }
        foreach ($cambios as $nombre => $xml) {
            $zip->addFromString($nombre, $xml);
        }
        $zip->close();
    }

    private static function limpiarXmlWord(string $nombre, string $xml): string
    {
        if (preg_match('~^docProps/(core|app)\.xml$~i', $nombre)) {
            $xml = preg_replace('~(<(dc:creator|cp:lastModifiedBy|Company|Manager)\b[^>]*>)[^<]*(</\2>)~', '$1$3', $xml) ?? $xml;
        }
        // Autores de comentarios, control de cambios y la lista de personas del documento.
        $xml = preg_replace('~\b(w:author|w15:author)="[^"]*"~', '$1="Revisor"', $xml) ?? $xml;
        $xml = preg_replace('~\bw:initials="[^"]*"~', 'w:initials="R"', $xml) ?? $xml;
        return preg_replace('~\b(w15:userId)="[^"]*"~', '$1="Revisor"', $xml) ?? $xml;
    }

    private static function limpiarXmlOdf(string $xml): string
    {
        $xml = preg_replace('~(<meta:initial-creator\b[^>]*>)[^<]*(</meta:initial-creator>)~', '$1$2', $xml) ?? $xml;
        // dc:creator: autor del documento (meta.xml) y de cada comentario o cambio (content.xml, styles.xml).
        return preg_replace('~(<dc:creator\b[^>]*>)[^<]*(</dc:creator>)~', '$1Revisor$2', $xml) ?? $xml;
    }
}

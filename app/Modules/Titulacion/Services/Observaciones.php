<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\App;
use App\Core\Database;
use Throwable;

/**
 * Observaciones sin atender: cuando el personal de Titulación (licenciatura) o la Auxiliar de Estudios Avanzados (posgrado) devuelve un documento,
 * la razón le llega al pasante o egresado por correo y como notificación de Traza FI, queda en sus pendientes y, mientras no
 * lo subsane, se le recuerda cada DIAS días (columna recordado_en). Corre como máximo una vez al día, con la primera visita.
 */
final class Observaciones
{
    public const DIAS = 7;
    private const LIMITE = 60;

    public static function siToca(): void
    {
        try {
            $dir = rtrim((string) App::config('archivos.storage'), '/\\');
            $sello = $dir . '/observaciones_recordatorios.sello';
            if ($dir === '' || (is_file($sello) && time() - (int) filemtime($sello) < 86400)) {
                return;
            }
            @touch($sello);
            self::procesar();
        } catch (Throwable $e) {
            error_log('Recordatorios de observaciones: ' . $e->getMessage());
        }
    }

    public static function procesar(): int
    {
        $n = 0;
        $dias = self::DIAS;
        foreach (Database::todas(
            "SELECT d.id, d.clave, d.etapa, d.comentario, t.id AS tramite_id FROM tit_documentos d JOIN tit_tramites t ON t.id = d.tramite_id
              WHERE d.estado = 'rechazado' AND d.origen = 'alumno' AND t.estado = 'abierto'
                AND COALESCE(d.recordado_en, d.revisado_en, d.creado_en) < DATE_SUB(NOW(), INTERVAL $dias DAY)
              ORDER BY d.id LIMIT " . self::LIMITE
        ) as $d) {
            Database::ejecutar('UPDATE tit_documentos SET recordado_en = NOW() WHERE id = ?', [(int) $d['id']]);
            $t = \App\Modules\Titulacion\TitulacionRepository::obtener((int) $d['tramite_id']);
            if (!$t) {
                continue;
            }
            $e = \App\Modules\Titulacion\Catalogo::etapa((string) $t['modalidad'], $t['variante'] ?: null, (string) $d['etapa']);
            $nombre = (string) (($e ? \App\Modules\Titulacion\Catalogo::documentoDeEtapa($e, (string) $d['clave']) : null)['nombre'] ?? $d['clave']);
            Correo::enviar((string) $t['alumno_email'], (string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre'] ?? ''), 'Recordatorio: falta corregir ' . $nombre . ' · ' . $t['folio'],
                'Sigue pendiente la observación del personal de Titulación sobre «' . $nombre . '»: «' . $d['comentario'] . '». Tu trámite no avanza en ese paso hasta que la atiendas.',
                'Atender la observación', Correo::enlace('titulacion/licenciatura/tramite/' . (int) $t['id'] . '?etapa=' . rawurlencode((string) $d['etapa']) . '#doc-' . rawurlencode((string) $d['clave'])),
                'recordatorio_observacion', (int) $t['id']);
            $n++;
        }
        if (class_exists(\App\Modules\Posgrado\Services\Aviso::class)) {
            foreach (Database::todas(
                "SELECT d.id, d.clave, d.comentario, t.id AS tramite_id FROM pos_documentos d JOIN pos_tramites t ON t.id = d.tramite_id
                  WHERE d.estado = 'devuelto' AND t.estado = 'abierto'
                    AND COALESCE(d.recordado_en, d.revisado_en, d.creado_en) < DATE_SUB(NOW(), INTERVAL $dias DAY)
                  ORDER BY d.id LIMIT " . self::LIMITE
            ) as $d) {
                Database::ejecutar('UPDATE pos_documentos SET recordado_en = NOW() WHERE id = ?', [(int) $d['id']]);
                $t = \App\Modules\Posgrado\PosgradoRepository::obtener((int) $d['tramite_id']);
                if (!$t) {
                    continue;
                }
                $nombre = \App\Modules\Posgrado\GestionController::nombreDocumento((string) $d['clave']);
                \App\Modules\Posgrado\Services\Aviso::egresado($t, 'Recordatorio: corrige tu documento ' . $nombre,
                    'Sigue pendiente la observación de la Auxiliar de Estudios Avanzados sobre «' . $nombre . "»:\n\n" . $d['comentario'] . "\n\nTu trámite " . $t['folio'] . ' no avanza en ese paso hasta que la atiendas.');
                $n++;
            }
        }
        return $n;
    }
}

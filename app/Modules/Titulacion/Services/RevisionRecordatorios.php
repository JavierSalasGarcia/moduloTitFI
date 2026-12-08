<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\App;
use App\Modules\Titulacion\RevisionRepository;
use DateTimeImmutable;

/**
 * Recordatorios automáticos a quienes no han terminado su revisión. A partir del día hábil siguiente al plazo (el día 4
 * en la primera ronda) cada revisor recibe un correo y un aviso en su bandeja; el responsable del comité recibe copia con
 * la lista. Se repiten cada 3 días hasta que firmen. Corre por cron (`tools/recordar_revisiones.php`, diario) y, como
 * respaldo si no hay cron, a lo más una vez por hora cuando alguien abre el módulo.
 */
final class RevisionRecordatorios
{
    private const INTERVALO_SEGUNDOS = 3600;

    /** @return int recordatorios enviados */
    public static function procesar(): int
    {
        if (!Calendario::esHabil(new DateTimeImmutable('today'))) {
            return 0;
        }
        $enviados = 0;
        $porRonda = [];
        foreach (RevisionRepository::vencidasSinFirmar() as $f) {
            $asig = RevisionRepository::asignacion((int) $f['id']);
            $ronda = $asig ? RevisionRepository::ronda((int) $asig['revision_id']) : null;
            if ($asig === null || $ronda === null || Calendario::semaforo((string) $asig['estado'], (string) $asig['fecha_limite']) !== 'rojo') {
                continue;
            }
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $gracia = max(1, (int) \ajuste('titulacion_token_gracia', '14'));
            RevisionRepository::rotarToken((int) $asig['id'], hash('sha256', $token), (new DateTimeImmutable((string) $asig['fecha_limite']))->modify('+' . $gracia . ' days')->format('Y-m-d'));
            RevisionProtocolo::enviarRecordatorio($ronda, $asig, $token);
            RevisionRepository::marcarAvisoAuto((int) $asig['id']);
            $enviados++;
            $porRonda[(int) $ronda['id']]['ronda'] = $ronda;
            $porRonda[(int) $ronda['id']]['nombres'][] = (string) $asig['miembro_nombre'];
        }
        foreach ($porRonda as $x) {
            $ronda = $x['ronda'];
            foreach (RevisionRepository::encargados((string) $ronda['carrera']) as $e) {
                Correo::enviar($e['email'], $e['nombre'], 'Recordatorio automático a revisores · ' . $ronda['folio'],
                    'El plazo de revisión del protocolo ' . $ronda['folio'] . ' (' . Mensajes::ordinal((int) $ronda['numero']) . ' vuelta) ya venció y faltan revisiones. Se envió un recordatorio, con copia para usted, a: ' . implode('; ', $x['nombres']) . '. Puede ver el estado de todas las revisiones en «Mi comité de revisión».',
                    'Ver el estado', Correo::enlace('titulacion/comision/' . (int) $ronda['id']), 'recordatorio_copia', (int) $ronda['tramite_id']);
            }
        }
        return $enviados;
    }

    /** Respaldo sin cron: se ejecuta como máximo una vez por hora, con la primera visita al módulo. */
    public static function siToca(): void
    {
        try {
            $dir = rtrim((string) App::config('archivos.storage'), '/\\');
            $sello = $dir . '/titulacion_recordatorios.sello';
            if ($dir === '' || (is_file($sello) && time() - (int) filemtime($sello) < self::INTERVALO_SEGUNDOS)) {
                return;
            }
            @touch($sello);
            self::procesar();
        } catch (\Throwable $e) {
            error_log('Titulación: recordatorios automáticos: ' . $e->getMessage());
        }
    }
}

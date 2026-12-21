<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Database;
use App\Modules\Titulacion\TitulacionRepository;

/**
 * Evaluación aplazada (licenciatura). Un «Aplazado» no concluye el trámite: queda el acta de aplazamiento y el registro en
 * el historial, y el trámite regresa a la etapa «fecha» para programar un nuevo examen definitivo (con trabajo escrito el
 * pasante elige fecha y propone sínodo; sin trabajo escrito Titulación captura la nueva toma de protesta). Se conservan
 * los documentos validados y los cotejos; el sínodo anterior queda como propuesta para el siguiente examen.
 */
final class Aplazamiento
{
    public static function registrar(array $tramite, array $datos, int $usuarioId): void
    {
        $tid = (int) $tramite['id'];
        $hitos = TitulacionRepository::hitos($tid);
        $fechaAnterior = $hitos['fecha']['datos'] ?? [];

        // El sínodo que ratificó el Coordinador (o, si no lo hay, el que propuso el pasante) queda como propuesta.
        $sinodo = [];
        $asig = Jurado::vigente($tid, 'fecha');
        if ($asig !== null) {
            foreach (Jurado::sinodales((int) $asig['id']) as $s) {
                $sinodo[] = ['nombre' => (string) $s['nombre'], 'grado' => (string) ($s['grado'] ?? ''), 'genero' => (string) ($s['genero'] ?? ''), 'email' => (string) $s['email']];
            }
        }
        if (!$sinodo && is_array($fechaAnterior['sinodo'] ?? null)) {
            $sinodo = array_values($fechaAnterior['sinodo']);
        }

        $t = TitulacionRepository::obtener($tid);
        $guardados = $t['datos'];
        $guardados['_aplazamientos'][] = [
            'fecha' => (string) ($datos['fecha'] ?? ''), 'acta' => (string) ($datos['acta'] ?? ''),
            'examen' => ['fecha' => $fechaAnterior['fecha'] ?? null, 'hora' => $fechaAnterior['hora'] ?? null, 'lugar' => $fechaAnterior['lugar'] ?? null],
            'registrado_por' => $usuarioId, 'registrado_en' => date('Y-m-d H:i:s'),
        ];
        if ($sinodo) {
            $guardados['_sinodo_propuesto'] = $sinodo;
        }
        TitulacionRepository::guardarDatos($tid, $guardados);

        // La asignación del examen aplazado ya cumplió: no cuenta como vigente para el siguiente.
        if ($asig !== null) {
            Database::ejecutar("UPDATE tit_asignaciones_jurado SET estado = 'cancelada' WHERE id = ?", [(int) $asig['id']]);
        }
        TitulacionRepository::borrarHito($tid, 'fecha');
        TitulacionRepository::borrarHito($tid, 'resultado');

        $conTrabajo = ($tramite['tipo'] ?? '') === 'con_trabajo';
        TitulacionRepository::evento($tid, $usuarioId, 'resultado',
            'Evaluación aplazada el ' . Oficios::fecha((string) ($datos['fecha'] ?? '')) . ' (acta de aplazamiento ' . ($datos['acta'] ?? '') . '). '
            . ($conTrabajo
                ? 'Elige la fecha de tu nuevo examen definitivo; tus documentos validados y cotejados se conservan y tu sínodo anterior aparece como propuesta.'
                : 'Titulación te citará de nuevo para la toma de protesta; tus documentos validados y cotejados se conservan.'),
            true);
    }

    /** Sínodo del examen aplazado, para precargar la nueva propuesta. */
    public static function sinodoPropuesto(array $tramite): array
    {
        $s = $tramite['datos']['_sinodo_propuesto'] ?? [];
        return is_array($s) ? array_values($s) : [];
    }
}

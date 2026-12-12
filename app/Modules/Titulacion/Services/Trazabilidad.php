<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Database;
use App\Modules\Titulacion\RevisionRepository;
use DateTimeImmutable;

/**
 * Trazabilidad conjunta de los trámites de titulación de licenciatura (al estilo de un sistema editorial como OJS): una fila por
 * trámite con su paso actual, quién tiene el asunto en sus manos, los días hábiles sin movimiento y un semáforo para ver quién
 * se «atoró». Es solo consulta; no cambia nada del trámite.
 *
 * Semáforo (días hábiles sin movimiento desde el último documento, evento o cambio del trámite):
 *   verde  hasta `titulacion_traza_ambar` − 1 días (10 por omisión)      ámbar  desde `titulacion_traza_ambar`
 *   rojo   desde `titulacion_traza_rojo` (20 por omisión)                 azul   concluido      gris  en pausa
 * Con el protocolo en manos de Titulación o del comité los umbrales son más cortos (3 y 6 días hábiles), y una revisión con
 * el plazo vencido es rojo de inmediato.
 */
final class Trazabilidad
{
    private const ORDEN = ['rojo' => 0, 'ambar' => 1, 'verde' => 2, 'cancelada' => 3, 'listo' => 4];

    /** Paso del proceso con un nombre legible (las claves son las de Catalogo::etapas). */
    private const PASOS = [
        'datos' => 'Captura de datos', 'solicitud' => 'Solicitud de la opción', 'protocolo' => 'Protocolo y aprobación del tema',
        'ceneval' => 'Registro y resultado del EGEL', 'estudios' => 'Estudios avanzados', 'trabajo' => 'Trabajo escrito',
        'examen_previo' => 'Examen previo', 'previo' => 'Examen previo', 'fecha' => 'Fecha y sínodo del examen', 'resultado' => 'Resultado de la evaluación',
        'protesta' => 'Documentación para la toma de protesta', 'expediente' => 'Cierre del expediente',
    ];

    public static function umbrales(): array
    {
        $a = max(1, (int) \ajuste('titulacion_traza_ambar', '10'));
        return ['ambar' => $a, 'rojo' => max($a + 1, (int) \ajuste('titulacion_traza_rojo', '20'))];
    }

    public static function paso(string $clave): string
    {
        return self::PASOS[$clave] ?? ucfirst(str_replace('_', ' ', $clave));
    }

    /**
     * @param string[]|null $carreras carreras visibles (null = todas)
     * @param string $ver curso | pausa | concluidos
     * @return array<int,array<string,mixed>> ordenadas: primero los rojos y, dentro, los de más días sin movimiento
     */
    public static function filas(?array $carreras, string $ver = 'curso'): array
    {
        $estados = match ($ver) { 'pausa' => ['abandonado'], 'concluidos' => ['concluido'], default => ['abierto'] };
        $trs = Database::todas(
            "SELECT t.id, t.folio, t.estado, t.etapa_actual, t.modalidad, t.titulo, t.creado_en, t.actualizado_en,
                    JSON_UNQUOTE(JSON_EXTRACT(t.datos, '$.datos.carrera')) AS carrera,
                    COALESCE(u.nombre, JSON_UNQUOTE(JSON_EXTRACT(t.datos, '$.datos.nombre'))) AS alumno_nombre,
                    GREATEST(t.actualizado_en,
                             COALESCE((SELECT MAX(d.creado_en) FROM tit_documentos d WHERE d.tramite_id = t.id), t.actualizado_en),
                             COALESCE((SELECT MAX(e.creado_en) FROM tit_eventos e WHERE e.tramite_id = t.id), t.actualizado_en)) AS ultimo,
                    (SELECT COUNT(*) FROM tit_documentos d WHERE d.tramite_id = t.id AND d.estado = 'en_revision' AND d.origen = 'alumno') AS por_validar
             FROM tit_tramites t LEFT JOIN usuarios u ON u.id = t.alumno_id
             WHERE t.nivel = 'licenciatura' AND t.historico = 0 AND t.estado IN (" . implode(',', array_fill(0, count($estados), '?')) . ')
             ORDER BY t.actualizado_en ASC LIMIT 600',
            $estados
        );
        if ($carreras !== null) {
            $trs = array_values(array_filter($trs, static fn(array $t): bool => in_array((string) $t['carrera'], $carreras, true)));
        }
        if (!$trs) {
            return [];
        }
        // Vuelta de revisión más reciente (no cancelada) de cada trámite y sus asignaciones.
        $rondas = [];
        foreach (RevisionRepository::rondas([]) as $r) {
            if ($r['estado'] === 'cancelada') {
                continue;
            }
            $tid = (int) $r['tramite_id'];
            if (!isset($rondas[$tid]) || (int) $r['numero'] > (int) $rondas[$tid]['numero']) {
                $rondas[$tid] = $r;
            }
        }
        $asigs = [];
        $abiertas = array_map(static fn(array $r): int => (int) $r['id'], array_filter($rondas, static fn(array $r): bool => in_array($r['estado'], ['en_evaluacion', 'por_dictaminar'], true)));
        if ($abiertas) {
            foreach (Database::todas(
                "SELECT revision_id, estado, fecha_limite FROM tit_revision_asignaciones WHERE estado <> 'cancelada' AND revision_id IN (" . implode(',', array_fill(0, count($abiertas), '?')) . ') ORDER BY id',
                array_values($abiertas)
            ) as $a) {
                $asigs[(int) $a['revision_id']][] = $a;
            }
        }
        $hoy = new DateTimeImmutable('today');
        $filas = [];
        foreach ($trs as $t) {
            $r = $rondas[(int) $t['id']] ?? null;
            $filas[] = $t + ['ronda' => $r] + self::evaluar($t, $r, $r ? ($asigs[(int) $r['id']] ?? []) : [], $hoy);
        }
        usort($filas, static fn(array $a, array $b): int => [self::ORDEN[$a['semaforo']], -$a['dias']] <=> [self::ORDEN[$b['semaforo']], -$b['dias']]);
        return $filas;
    }

    /** @return array{semaforo:string,razon:string,manos:string,dias:int,paso:string} */
    private static function evaluar(array $t, ?array $ronda, array $asigs, DateTimeImmutable $hoy): array
    {
        $dias = max(0, Calendario::restantes(new DateTimeImmutable((string) $t['ultimo']), $hoy));
        $paso = self::paso((string) $t['etapa_actual']);
        if ($t['estado'] === 'concluido') {
            return ['semaforo' => 'listo', 'razon' => 'Trámite concluido', 'manos' => '—', 'dias' => $dias, 'paso' => 'Concluido'];
        }
        if ($t['estado'] === 'abandonado') {
            return ['semaforo' => 'cancelada', 'razon' => 'El pasante lo dejó en pausa; solo él puede retomarlo', 'manos' => 'Pasante', 'dias' => $dias, 'paso' => $paso];
        }
        $u = self::umbrales();
        $ambar = $u['ambar'];
        $rojo = $u['rojo'];
        $manos = 'Pasante';
        $razon = '';
        $forzado = null;
        if ((int) $t['por_validar'] > 0) {
            $manos = 'Titulación (validar documentos)';
            $razon = (int) $t['por_validar'] . ' documento(s) esperan validación';
        }
        if ($ronda !== null) {
            $corto = false;
            switch ($ronda['estado']) {
                case 'recibida':
                    $manos = 'Titulación (turnar al comité)';
                    $razon = 'Protocolo recibido, sin turnar a la comisión';
                    $corto = true;
                    break;
                case 'en_comision':
                    $manos = 'Responsable del comité (elegir revisores)';
                    $razon = 'Protocolo con el responsable del comité, sin enviar a revisión';
                    $corto = true;
                    break;
                case 'en_evaluacion':
                    $manos = 'Revisores del protocolo';
                    $n = 0;
                    foreach ($asigs as $a) {
                        $n++;
                        $s = Calendario::semaforo((string) $a['estado'], (string) $a['fecha_limite'], $hoy);
                        if ($s === 'rojo') {
                            $forzado = 'rojo';
                            $razon = 'Revisión vencida (revisor ' . $n . ')';
                            break;
                        }
                    }
                    $razon = $razon !== '' ? $razon : 'En revisión, dentro del plazo';
                    $ambar = max($ambar, 1000);   // la espera de los revisores la mide su plazo, no los días sin movimiento
                    $rojo = max($rojo, 1000);
                    break;
                case 'por_dictaminar':
                    $manos = 'Responsable del comité (resolver)';
                    $razon = 'Revisiones completas, falta el resultado para el pasante';
                    $corto = true;
                    break;
                case 'dictaminada':
                    if ($ronda['dictamen'] !== 'aprobado') {
                        $manos = 'Pasante (corregir con las observaciones)';
                        $razon = 'Tiene observaciones del comité por atender';
                    }
                    break;
            }
            if ($corto) {
                $ambar = 3;
                $rojo = 6;
            }
        }
        if ($razon === '') {
            $razon = 'Esperando al pasante';
        }
        $sem = $dias >= $rojo ? 'rojo' : ($dias >= $ambar ? 'ambar' : 'verde');
        if ($forzado === 'rojo') {
            $sem = 'rojo';
        } elseif ($sem !== 'verde') {
            $razon .= ' · ' . $dias . ' día(s) hábil(es) sin movimiento';
        }
        return ['semaforo' => $sem, 'razon' => $razon, 'manos' => $manos, 'dias' => $dias, 'paso' => $paso];
    }

    /** @param array<int,array<string,mixed>> $filas @return array<string,int> */
    public static function resumen(array $filas): array
    {
        $c = ['rojo' => 0, 'ambar' => 0, 'verde' => 0, 'cancelada' => 0, 'listo' => 0];
        foreach ($filas as $f) {
            $c[$f['semaforo']]++;
        }
        return $c;
    }
}

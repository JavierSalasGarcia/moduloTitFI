<?php
declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Core\Database;
use App\Modules\Posgrado\Flujo;
use App\Modules\Posgrado\PosgradoRepository;
use App\Modules\Titulacion\Services\Calendario;
use DateTimeImmutable;

/**
 * Seguimiento de todos los trámites de grado con un semáforo de rezago, para la Auxiliar de Estudios Avanzados y la Coordinación de Estudios
 * Avanzados (y supervisión). Es solo consulta: no cambia nada del trámite.
 *
 * Días hábiles sin movimiento desde lo último que pasó (documento, evento, firma o cambio del trámite):
 *   verde  menos de `posgrado_traza_ambar` (10 por omisión)     ámbar  desde ese umbral     rojo  desde `posgrado_traza_rojo` (20)
 * Si el siguiente paso le toca a la Auxiliar de Estudios Avanzados o a la Coordinación, los umbrales son 3 y 6 días hábiles.
 */
final class Rezagos
{
    private const ORDEN = ['rojo' => 0, 'ambar' => 1, 'verde' => 2, 'cancelada' => 3, 'listo' => 4];
    private const MANOS = ['tuyo' => 'Egresado', 'personal' => 'Auxiliar de Estudios Avanzados / Coordinación', 'espera' => 'Firmas pendientes', 'nadie' => '—'];

    /** @return array{ambar:int,rojo:int} */
    public static function umbrales(): array
    {
        $a = max(1, (int) \ajuste('posgrado_traza_ambar', '10'));
        return ['ambar' => $a, 'rojo' => max($a + 1, (int) \ajuste('posgrado_traza_rojo', '20'))];
    }

    /**
     * @param string $estado abierto | abandonado | concluido
     * @return array<int,array<string,mixed>> los más atorados primero
     */
    public static function filas(string $estado): array
    {
        $ids = Database::todas(
            "SELECT t.id,
                    GREATEST(t.actualizado_en,
                             COALESCE((SELECT MAX(d.creado_en) FROM pos_documentos d WHERE d.tramite_id = t.id), t.actualizado_en),
                             COALESCE((SELECT MAX(e.creado_en) FROM pos_eventos e WHERE e.tramite_id = t.id), t.actualizado_en),
                             COALESCE((SELECT MAX(f.firmada_en) FROM pos_firmas f WHERE f.tramite_id = t.id), t.actualizado_en)) AS ultimo
             FROM pos_tramites t WHERE t.estado = ? ORDER BY t.actualizado_en ASC LIMIT 500",
            [$estado]
        );
        $u = self::umbrales();
        $hoy = new DateTimeImmutable('today');
        $filas = [];
        foreach ($ids as $f) {
            $t = PosgradoRepository::obtener((int) $f['id']);
            if ($t === null) {
                continue;
            }
            $ev = Flujo::evaluar($t, PosgradoRepository::documentosVigentes((int) $t['id']), PosgradoRepository::hitos((int) $t['id']),
                PosgradoRepository::generadosVigentes((int) $t['id']), Firmas::estado((int) $t['id']));
            $dias = max(0, Calendario::restantes(new DateTimeImmutable((string) $f['ultimo']), $hoy));
            $turno = (string) ($ev['paso']['turno'] ?? 'nadie');
            if ($estado === 'concluido') {
                $sem = 'listo';
            } elseif ($estado === 'abandonado') {
                $sem = 'cancelada';
            } else {
                [$ambar, $rojo] = $turno === 'personal' ? [3, 6] : [$u['ambar'], $u['rojo']];
                $sem = $dias >= $rojo ? 'rojo' : ($dias >= $ambar ? 'ambar' : 'verde');
            }
            $i = $t['datos']['interesado'] ?? [];
            $filas[] = [
                'id' => (int) $t['id'], 'folio' => (string) $t['folio'], 'nivel' => (string) $t['nivel'],
                'nombre' => trim((string) ($i['nombre'] ?? '')) !== '' ? (string) $i['nombre'] : (string) $t['alumno_nombre'],
                'programa' => (string) ($i['programa'] ?? ''), 'director' => \App\Core\Persona::conGrado((string) ($i['director_grado'] ?? ''), (string) ($i['director_nombre'] ?? '')),
                'momento' => (int) $ev['actual'], 'paso' => (string) ($ev['paso']['titulo'] ?? ''),
                'manos' => self::MANOS[$turno] ?? '—', 'turno' => $turno, 'dias' => $dias, 'semaforo' => $sem,
                'resultado' => (string) ($t['resultado'] ?? ''), 'ultimo' => (string) $f['ultimo'],
            ];
        }
        usort($filas, static fn(array $a, array $b): int => [self::ORDEN[$a['semaforo']], -$a['dias']] <=> [self::ORDEN[$b['semaforo']], -$b['dias']]);
        return $filas;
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

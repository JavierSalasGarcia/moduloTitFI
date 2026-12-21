<?php
declare(strict_types=1);

namespace App\Modules\Espacios;

use App\Core\CalendarioEscolar;
use App\Core\Database;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * Auditorios y salas: horarios de cada espacio y registro de su ocupación sin empalmes.
 * Otros módulos (Titulación) reservan a través de esta clase para que todo quede en un solo calendario.
 */
final class Agenda
{
    /** Tipos de ocupación: nombre y anticipación máxima (desde hoy) con que puede apartarse cada uno. Ver docs/ESPACIOS.md. */
    public const TIPOS = [
        'examen'   => ['nombre' => 'Examen profesional', 'hasta' => '+2 months', 'plazo' => 'hasta dos meses antes'],
        'evento'   => ['nombre' => 'Evento académico', 'hasta' => '+8 days', 'plazo' => 'de 0 a 8 días antes'],
        'coloquio' => ['nombre' => 'Coloquio, congreso o taller', 'hasta' => '+1 month', 'plazo' => 'hasta un mes antes'],
        'clase'    => ['nombre' => 'Clase', 'hasta' => '+2 days', 'plazo' => 'de 0 a 2 días antes'],
        // Plazo corto a propósito: que no sustituya a los demás tipos.
        'otro'     => ['nombre' => 'Otros', 'hasta' => '+2 days', 'plazo' => 'de 0 a 2 días antes'],
    ];

    /** Última fecha que hoy puede apartarse para un tipo. */
    public static function fechaLimite(string $tipo): string
    {
        return (new DateTimeImmutable('today'))->modify(self::TIPOS[$tipo]['hasta'] ?? '+0 days')->format('Y-m-d');
    }

    /** Motivo por el que esa fecha no se aparta (suspensión de labores o vacaciones del Calendario Escolar), o null si se puede. */
    public static function sinLabores(string $fecha): ?string
    {
        return CalendarioEscolar::sinLabores()[$fecha] ?? null;
    }

    /** «El 24/12/2026 no se puede apartar: vacaciones.» */
    public static function avisoSinLabores(string $fecha, string $motivo): string
    {
        return 'El ' . date('d/m/Y', strtotime($fecha)) . ' no se puede apartar: ' . mb_strtolower(mb_substr($motivo, 0, 1)) . mb_substr($motivo, 1) . '.';
    }

    public static function nombreTipo(?string $tipo): string
    {
        return self::TIPOS[$tipo ?? '']['nombre'] ?? 'Ocupado';
    }

    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    // ------------------------------------------------------------------ espacios

    public static function espacios(bool $soloActivos = true): array
    {
        return Database::todas('SELECT * FROM esp_espacios' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY orden, nombre');
    }

    public static function espacio(int $id): ?array
    {
        return Database::una('SELECT * FROM esp_espacios WHERE id = ?', [$id]);
    }

    /** @return array<int,array<int,array{inicio:string,fin:string}>> día => intervalos HH:MM */
    public static function horario(int $espacioId): array
    {
        $salida = [];
        foreach (Database::todas('SELECT dia, hora_inicio, hora_fin FROM esp_horarios WHERE espacio_id = ? ORDER BY dia, hora_inicio', [$espacioId]) as $h) {
            $salida[(int) $h['dia']][] = ['inicio' => substr((string) $h['hora_inicio'], 0, 5), 'fin' => substr((string) $h['hora_fin'], 0, 5)];
        }
        return $salida;
    }

    /**
     * Intervalos en que el espacio puede usarse en esa fecha. Ya no hay horario de servicio por espacio (la ocupación
     * es por evento): se usa la jornada completa de la Facultad para proponer horas libres.
     */
    public static function horarioDelDia(int $espacioId, string $fecha): array
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $fecha) ? [['inicio' => '07:00', 'fin' => '22:00']] : [];
    }

    // ------------------------------------------------------------------ ocupación

    public static function reservasDelDia(int $espacioId, string $fecha): array
    {
        return Database::todas(
            "SELECT * FROM esp_reservas WHERE espacio_id = ? AND fecha = ? AND estado = 'activa' ORDER BY hora_inicio",
            [$espacioId, $fecha]
        );
    }

    /** Ocupación con quién la registró, su programa (exámenes) y la publicación ligada; `suscrito` es de la persona indicada. */
    public static function reservasEntre(int $espacioId, string $desde, string $hasta, int $usuarioId = 0): array
    {
        return Database::todas(
            "SELECT r.*, u.nombre AS registro_nombre, p.nombre AS programa_nombre, ev.titulo AS evento_titulo,
                    EXISTS(SELECT 1 FROM evento_suscripciones s WHERE s.evento_id = ev.id AND s.usuario_id = ?) AS suscrito
               FROM esp_reservas r JOIN usuarios u ON u.id = r.registrado_por
               LEFT JOIN programas p ON p.id = r.programa_id
               LEFT JOIN eventos ev ON ev.id = r.evento_id
             WHERE r.espacio_id = ? AND r.fecha BETWEEN ? AND ? AND r.estado = 'activa' ORDER BY r.fecha, r.hora_inicio",
            [$usuarioId, $espacioId, $desde, $hasta]
        );
    }

    public static function reserva(int $id): ?array
    {
        return Database::una('SELECT r.*, e.nombre AS espacio_nombre FROM esp_reservas r JOIN esp_espacios e ON e.id = r.espacio_id WHERE r.id = ?', [$id]);
    }

    /** Reserva vigente de un examen de titulación (el pasante solo puede apartar una por examen). */
    public static function reservaExamen(int $tramiteId, string $examen): ?array
    {
        return Database::una(
            "SELECT r.*, e.nombre AS espacio_nombre FROM esp_reservas r JOIN esp_espacios e ON e.id = r.espacio_id
             WHERE r.tramite_id = ? AND r.examen = ? AND r.estado = 'activa' ORDER BY r.id DESC LIMIT 1",
            [$tramiteId, $examen]
        );
    }

    private static function minutos(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);
        return $h * 60 + $m;
    }

    public static function hhmm(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    /** ¿El intervalo cabe completo en alguno de los horarios del día? */
    public static function dentroDeHorario(int $espacioId, string $fecha, string $inicio, string $fin): bool
    {
        $a = self::minutos($inicio);
        $b = self::minutos($fin);
        foreach (self::horarioDelDia($espacioId, $fecha) as $h) {
            if ($a >= self::minutos($h['inicio']) && $b <= self::minutos($h['fin'])) {
                return true;
            }
        }
        return false;
    }

    public static function libre(int $espacioId, string $fecha, string $inicio, string $fin): bool
    {
        return (int) Database::valor(
            "SELECT COUNT(*) FROM esp_reservas WHERE espacio_id = ? AND fecha = ? AND estado = 'activa' AND hora_inicio < ? AND hora_fin > ?",
            [$espacioId, $fecha, $fin . ':00', $inicio . ':00']
        ) === 0;
    }

    /**
     * Horas de inicio disponibles en una fecha para una duración, opcionalmente acotadas a una ventana (p. ej. 9:00 a 15:00).
     * @return string[] HH:MM
     */
    public static function iniciosLibres(int $espacioId, string $fecha, int $duracion, ?string $desde = null, ?string $hasta = null, int $paso = 30): array
    {
        $ocupadas = array_map(static fn(array $r): array => [self::minutos(substr((string) $r['hora_inicio'], 0, 5)), self::minutos(substr((string) $r['hora_fin'], 0, 5))], self::reservasDelDia($espacioId, $fecha));
        $salida = [];
        foreach (self::horarioDelDia($espacioId, $fecha) as $h) {
            $ini = max(self::minutos($h['inicio']), $desde !== null ? self::minutos($desde) : 0);
            $fin = min(self::minutos($h['fin']), $hasta !== null ? self::minutos($hasta) : 24 * 60);
            for ($t = $ini; $t + $duracion <= $fin; $t += $paso) {
                $choca = false;
                foreach ($ocupadas as [$a, $b]) {
                    if ($t < $b && $t + $duracion > $a) {
                        $choca = true;
                        break;
                    }
                }
                if (!$choca) {
                    $salida[self::hhmm($t)] = self::hhmm($t);
                }
            }
        }
        ksort($salida);
        return array_values($salida);
    }

    /**
     * Registra la ocupación revisando horario y empalmes dentro de una transacción (bloquea el espacio).
     * @param array{fecha:string,inicio:string,fin:string,descripcion:string,responsable:string,responsable_email?:?string,origen?:string,tramite_id?:?int,examen?:?string} $r
     */
    public static function reservar(int $espacioId, array $r, int $usuarioId): int
    {
        $fecha = (string) $r['fecha'];
        $inicio = (string) $r['inicio'];
        $fin = (string) $r['fin'];
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) {
            throw new RuntimeException('La fecha no es válida.');
        }
        if ($fecha < date('Y-m-d')) {
            throw new RuntimeException('No se puede registrar una fecha pasada.');
        }
        // Días sin labores del Calendario Escolar: no se aparta ninguno, venga de la captura a mano, de una serie o de Titulación.
        if (($motivo = self::sinLabores($fecha)) !== null) {
            throw new RuntimeException(self::avisoSinLabores($fecha, $motivo));
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $inicio) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $fin) || $inicio >= $fin) {
            throw new RuntimeException('Revisa la hora de inicio y de término.');
        }
        $origen = ($r['origen'] ?? 'manual') === 'titulacion' ? 'titulacion' : 'manual';
        $tipo = $origen === 'titulacion' ? 'examen' : (string) ($r['tipo'] ?? '');
        $programa = (int) ($r['programa_id'] ?? 0);
        if ($origen === 'manual') {
            // Titulación aparta con sus propias reglas; la captura a mano exige tipo, programa en los exámenes y respetar la anticipación.
            if (!isset(self::TIPOS[$tipo])) {
                throw new RuntimeException('Elige el tipo de actividad.');
            }
            if ($fecha > self::fechaLimite($tipo)) {
                throw new RuntimeException(self::nombreTipo($tipo) . ' se puede reservar ' . self::TIPOS[$tipo]['plazo'] . ' (hoy, a más tardar para el ' . date('d/m/Y', strtotime(self::fechaLimite($tipo))) . ').');
            }
            if ($tipo === 'examen' && !Database::valor('SELECT 1 FROM programas WHERE id = ?', [$programa])) {
                throw new RuntimeException('Indica el programa de estudios al que corresponde el examen.');
            }
        }
        $descripcion = trim((string) $r['descripcion']);
        $responsable = trim((string) $r['responsable']);
        if (mb_strlen($descripcion) < 3 || mb_strlen($responsable) < 3) {
            throw new RuntimeException('Escribe el detalle del evento e indica a la persona responsable que lo solicitó.');
        }
        $email = strtolower(trim((string) ($r['responsable_email'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('El correo de la persona responsable no es válido.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $e = Database::una('SELECT * FROM esp_espacios WHERE id = ? FOR UPDATE', [$espacioId]);
            if (!$e || !(int) $e['activo']) {
                throw new RuntimeException('El espacio no está disponible.');
            }
            if (!self::libre($espacioId, $fecha, $inicio, $fin)) {
                throw new RuntimeException($e['nombre'] . ' ya está ocupado en ese horario.');
            }
            if (!empty($r['tramite_id']) && !empty($r['examen']) && self::reservaExamen((int) $r['tramite_id'], (string) $r['examen']) !== null) {
                throw new RuntimeException('Ya hay un espacio apartado para este examen.');
            }
            $id = Database::ejecutar(
                'INSERT INTO esp_reservas (espacio_id, serie_id, fecha, tipo, programa_id, evento_id, hora_inicio, hora_fin, descripcion, responsable, responsable_email, registrado_por, origen, tramite_id, examen) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$espacioId, $r['serie_id'] ?? null, $fecha, $tipo, $tipo === 'examen' && $programa > 0 ? $programa : null, ((int) ($r['evento_id'] ?? 0)) ?: null, $inicio . ':00', $fin . ':00', mb_substr($descripcion, 0, 500), mb_substr($responsable, 0, 160), $email !== '' ? mb_substr($email, 0, 120) : null,
                    $usuarioId, $origen, $r['tramite_id'] ?? null, $r['examen'] ?? null]
            );
            $pdo->commit();
            return $id;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Cancela una sesión, esa y las siguientes de su serie, o la serie completa (solo fechas de hoy en adelante). */
    public static function cancelarAlcance(array $reserva, string $alcance, int $usuarioId): int
    {
        if (empty($reserva['serie_id']) || $alcance === 'esta') {
            self::cancelar((int) $reserva['id'], $usuarioId);
            return 1;
        }
        $desde = $alcance === 'siguientes' ? (string) $reserva['fecha'] : date('Y-m-d');
        $params = [(int) $reserva['serie_id'], max($desde, date('Y-m-d'))];
        $n = (int) Database::valor("SELECT COUNT(*) FROM esp_reservas WHERE serie_id = ? AND estado = 'activa' AND fecha >= ?", $params);
        Database::ejecutar("UPDATE esp_reservas SET estado = 'cancelada', cancelada_por = ?, cancelada_en = NOW() WHERE serie_id = ? AND estado = 'activa' AND fecha >= ?",
            [$usuarioId, ...$params]);
        return $n;
    }

    public static function cancelar(int $reservaId, int $usuarioId): void
    {
        Database::ejecutar("UPDATE esp_reservas SET estado = 'cancelada', cancelada_por = ?, cancelada_en = NOW() WHERE id = ? AND estado = 'activa'", [$usuarioId, $reservaId]);
    }

    /**
     * Libera una parte de la ocupación (de `desde` a `hasta`): la recorta, la parte en dos o la cancela si se libera completa.
     */
    public static function liberar(int $reservaId, string $desde, string $hasta, int $usuarioId): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $r = Database::una("SELECT * FROM esp_reservas WHERE id = ? AND estado = 'activa' FOR UPDATE", [$reservaId]);
            if (!$r) {
                throw new RuntimeException('Ese horario ya estaba libre.');
            }
            $ini = substr((string) $r['hora_inicio'], 0, 5);
            $fin = substr((string) $r['hora_fin'], 0, 5);
            $desde = max($desde, $ini);
            $hasta = min($hasta, $fin);
            if (!preg_match('/^\d\d:\d\d$/D', $desde) || !preg_match('/^\d\d:\d\d$/D', $hasta) || $desde >= $hasta) {
                throw new RuntimeException('Elige las horas que quieres liberar.');
            }
            if ($desde === $ini && $hasta === $fin) {
                self::cancelar($reservaId, $usuarioId);
            } elseif ($desde === $ini) {
                Database::ejecutar('UPDATE esp_reservas SET hora_inicio = ? WHERE id = ?', [$hasta . ':00', $reservaId]);
            } else {
                Database::ejecutar('UPDATE esp_reservas SET hora_fin = ? WHERE id = ?', [$desde . ':00', $reservaId]);
                if ($hasta < $fin) {
                    Database::ejecutar(
                        'INSERT INTO esp_reservas (espacio_id, serie_id, fecha, tipo, programa_id, evento_id, hora_inicio, hora_fin, descripcion, responsable, responsable_email, registrado_por, origen)
                         SELECT espacio_id, serie_id, fecha, tipo, programa_id, evento_id, ?, ?, descripcion, responsable, responsable_email, registrado_por, origen FROM esp_reservas WHERE id = ?',
                        [$hasta . ':00', $fin . ':00', $reservaId]
                    );
                }
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Libera el espacio apartado para un examen (cuando Titulación reabre la etapa). */
    public static function cancelarExamen(int $tramiteId, string $examen, int $usuarioId): void
    {
        Database::ejecutar("UPDATE esp_reservas SET estado = 'cancelada', cancelada_por = ?, cancelada_en = NOW() WHERE tramite_id = ? AND examen = ? AND estado = 'activa'", [$usuarioId, $tramiteId, $examen]);
    }
}

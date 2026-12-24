<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Database;
use App\Modules\Espacios\Agenda;
use App\Modules\Titulacion\TitulacionRepository;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * El pasante elige fecha, lugar y hora de su examen (previo o definitivo) y propone su sínodo; el auditorio se aparta en
 * el módulo Auditorios/Salas y la solicitud llega al Coordinador de Docencia, que ratifica o modifica el sínodo.
 */
final class AgendaExamen
{
    /** @return array{dias:int,inicio:string,fin:string,duracion:int,espacios:int[],propietarios:int,suplentes:int} */
    public static function config(): array
    {
        $hora = static fn(string $v, string $def): string => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v) ? $v : $def;
        return [
            'dias' => max(0, (int) \ajuste('titulacion_examen_dias_min', '10')),
            'inicio' => $hora(\ajuste('titulacion_examen_hora_inicio', '09:00'), '09:00'),
            'fin' => $hora(\ajuste('titulacion_examen_hora_fin', '15:00'), '15:00'),
            'duracion' => max(30, min(480, (int) \ajuste('titulacion_examen_duracion', '120'))),
            // Uno o varios lugares: ids separados por comas.
            'espacios' => array_values(array_unique(array_filter(array_map('intval', explode(',', (string) \ajuste('titulacion_examen_espacio', '0')))))),
            'propietarios' => max(1, min(5, (int) \ajuste('titulacion_sinodales_propietarios', '3'))),
            'suplentes' => max(0, min(5, (int) \ajuste('titulacion_sinodales_suplentes', '2'))),
        ];
    }

    /** Lugares activos en los que Titulación permite los exámenes; el pasante elige uno. @return array<int,array<string,mixed>> por id */
    public static function espacios(): array
    {
        $permitidos = self::config()['espacios'];
        try {
            $salida = [];
            foreach ($permitidos ? Agenda::espacios() : [] as $e) {
                if (in_array((int) $e['id'], $permitidos, true)) {
                    $salida[(int) $e['id']] = $e;
                }
            }
            return $salida;
        } catch (Throwable) {
            return [];
        }
    }

    /** Primer día que puede elegirse: los días hábiles mínimos después de hoy. */
    public static function fechaMinima(): DateTimeImmutable
    {
        $d = Calendario::agregarHabiles(new DateTimeImmutable('today'), self::config()['dias']);
        while (!Calendario::esHabil($d)) {
            $d = $d->modify('+1 day');
        }
        return $d;
    }

    /** Valida la fecha (hábil y con la anticipación mínima). Devuelve el motivo si no sirve. */
    public static function errorFecha(string $fecha): ?string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) {
            return 'Elige una fecha válida.';
        }
        if ($d < self::fechaMinima()) {
            return 'La fecha debe ser al menos ' . self::config()['dias'] . ' días hábiles posterior a hoy (a partir del ' . self::fechaMinima()->format('d/m/Y') . ').';
        }
        if (!Calendario::esHabil($d)) {
            return 'Elige un día hábil (lunes a viernes, sin días festivos).';
        }
        return null;
    }

    /** Horas de inicio que pueden elegirse en línea: el horario de exámenes, cada 30 minutos. @return string[] */
    public static function horasEnLinea(): array
    {
        $c = self::config();
        $min = static fn(string $h): int => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
        $salida = [];
        for ($m = $min($c['inicio']); $m + $c['duracion'] <= $min($c['fin']); $m += 30) {
            $salida[] = Agenda::hhmm($m);
        }
        return $salida;
    }

    /** Horas de inicio libres (HH:MM) en cada lugar de exámenes. @return array<int,array{id:int,nombre:string,horas:string[]}> */
    public static function horarios(string $fecha): array
    {
        if (self::errorFecha($fecha) !== null) {
            return [];
        }
        $c = self::config();
        return array_map(static fn(array $e): array => ['id' => (int) $e['id'], 'nombre' => (string) $e['nombre'],
            'horas' => Agenda::iniciosLibres((int) $e['id'], $fecha, $c['duracion'], $c['inicio'], $c['fin'])], array_values(self::espacios()));
    }

    /**
     * @param array<int,array{nombre?:string,email?:string,grado?:string,genero?:string}> $entrada
     * @return array<int,array{calidad:string,orden:int,nombre:string,grado:?string,genero:string,email:string}>
     */
    public const FUNCIONES = ['presidente' => 'Presidente', 'secretario' => 'Secretario', 'vocal' => 'Vocal'];

    /** Función en el jurado según el lugar del propietario: 1.º presidente, 2.º secretario, los demás vocales. */
    public static function funcion(int $orden, int $propietarios): string
    {
        return $orden <= 1 ? 'presidente' : ($orden === 2 ? 'secretario' : 'vocal');
    }

    public static function sinodo(array $entrada, ?int $propietarios = null, ?int $suplentes = null): array
    {
        $c = self::config();
        $propietarios ??= $c['propietarios'];
        $suplentes ??= $c['suplentes'];
        $salida = [];
        $vistos = [];
        for ($i = 0; $i < $propietarios + $suplentes; $i++) {
            $x = is_array($entrada[$i] ?? null) ? $entrada[$i] : [];
            $n = trim((string) ($x['nombre'] ?? ''));
            $gr = mb_substr(trim((string) ($x['grado'] ?? '')), 0, 30);
            $ge = in_array(($x['genero'] ?? ''), ['masculino', 'femenino'], true) ? $x['genero'] : null;
            $e = strtolower(trim((string) ($x['email'] ?? '')));
            if (mb_strlen($n) < 3 || !filter_var($e, FILTER_VALIDATE_EMAIL) || strlen($e) > 120 || $ge === null) {
                throw new RuntimeException('Indica nombre, correo válido y género de los ' . $propietarios . ' propietarios y ' . $suplentes . ' suplente(s).');
            }
            if (isset($vistos[$e])) {
                throw new RuntimeException('Una misma persona no puede repetirse en el sínodo.');
            }
            $vistos[$e] = true;
            $salida[] = ['calidad' => $i < $propietarios ? 'propietario' : 'suplente', 'orden' => $i + 1,
                'funcion' => $i < $propietarios ? self::funcion($i + 1, $propietarios) : null, 'nombre' => mb_substr($n, 0, 160), 'grado' => $gr !== '' ? $gr : null, 'genero' => $ge, 'email' => $e];
        }
        return $salida;
    }

    /** El pasante envía fecha, hora, lugar y sínodo: se aparta ese espacio y se pide al Coordinador ratificar o modificar el sínodo. */
    public static function solicitar(array $tramite, string $etapa, string $tipo, string $fecha, string $hora, int $espacioId, array $sinodoEntrada, int $usuarioId, string $modalidad = 'presencial', string $plataforma = ''): void
    {
        if (($e = ReglasExamen::errorPeriodo('licenciatura', $tipo)) !== null) {
            throw new RuntimeException($e);
        }
        $enLinea = $modalidad === 'en_linea';
        if ($enLinea && !ReglasExamen::enLinea('licenciatura', $tipo, (int) $tramite['id'])) {
            throw new RuntimeException(ReglasExamen::errorEnLinea('licenciatura'));
        }
        $tid = (int) $tramite['id'];
        // Una vez por examen; tras un aplazamiento, la reserva del examen ya presentado (fecha pasada) no cuenta.
        $previa = Agenda::reservaExamen($tid, $tipo);
        if ($previa !== null && !($tipo === 'definitivo' && !empty($tramite['datos']['_aplazamientos']) && (string) $previa['fecha'] < date('Y-m-d'))) {
            throw new RuntimeException('Ya apartaste el espacio para tu ' . (Oficios::EXAMEN[$tipo] ?? 'examen') . '; solo se permite una vez. Si necesitas cambiarlo, pídelo al Departamento de Evaluación Profesional.');
        }
        if (($e = self::errorFecha($fecha)) !== null) {
            throw new RuntimeException($e);
        }
        $c = self::config();
        $plataforma = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $plataforma)), 0, 80);
        if ($enLinea && ($plataforma === '' || !in_array($hora, self::horasEnLinea(), true))) {
            throw new RuntimeException('Indica la hora y la plataforma de la reunión.');
        }
        $espacios = $enLinea ? [] : self::espacios();
        if (!$enLinea && !$espacios) {
            throw new RuntimeException('Titulación aún no tiene configurado el lugar de los exámenes. Avisa al Departamento de Evaluación Profesional.');
        }
        $espacio = $espacios[$espacioId] ?? null;
        if (!$enLinea && $espacio === null) {
            throw new RuntimeException('Elige el lugar de tu examen.');
        }
        if (!$enLinea && !in_array($hora, array_column(self::horarios($fecha), 'horas', 'id')[$espacioId] ?? [], true)) {
            throw new RuntimeException('Esa hora ya no está disponible en ' . $espacio['nombre'] . '. Elige otra.');
        }
        $sinodo = self::sinodo($sinodoEntrada);
        if (($co = \App\Modules\Titulacion\Flujo::coasesorEnSinodo($tramite, $sinodo)) !== null) {
            throw new RuntimeException('El coasesor (' . $co . ') no puede formar parte del sínodo: propón a otro profesor.');
        }
        $fin = Agenda::hhmm((int) substr($hora, 0, 2) * 60 + (int) substr($hora, 3, 2) + $c['duracion']);
        $alumno = (string) ($tramite['datos']['datos']['nombre'] ?? $tramite['alumno_nombre'] ?? '');
        // En línea no se aparta ningún espacio.
        $reservaId = $enLinea ? null : Agenda::reservar((int) $espacio['id'], [
            'fecha' => $fecha, 'inicio' => $hora, 'fin' => $fin,
            'descripcion' => ucfirst(Oficios::EXAMEN[$tipo] ?? 'examen') . ' de titulación · ' . $alumno . ' · ' . $tramite['folio'],
            'responsable' => $alumno, 'responsable_email' => (string) ($tramite['alumno_email'] ?? ''),
            'origen' => 'titulacion', 'tramite_id' => $tid, 'examen' => $tipo,
        ], $usuarioId);
        $datos = ['fecha' => $fecha, 'hora' => $hora, 'lugar' => $enLinea ? ReglasExamen::lugarEnLinea($plataforma) : (string) $espacio['nombre'], 'reserva_id' => $reservaId, 'modalidad' => $enLinea ? 'en_linea' : 'presencial'];
        try {
            Jurado::solicitar($tramite, $etapa, $tipo, $datos + ['propuesta' => $sinodo], $usuarioId);
            TitulacionRepository::guardarHito($tid, $etapa, $datos + ['sinodo' => $sinodo], $usuarioId);
        } catch (Throwable $ex) {
            if ($reservaId !== null) {
                Agenda::cancelar($reservaId, $usuarioId);
            }
            Database::ejecutar("UPDATE tit_asignaciones_jurado SET estado = 'cancelada' WHERE tramite_id = ? AND etapa = ? AND estado = 'solicitada'", [$tid, $etapa]);
            throw $ex;
        }
        TitulacionRepository::evento($tid, $usuarioId, 'jurado', 'Solicitaste tu ' . (Oficios::EXAMEN[$tipo] ?? 'examen') . ' para el ' . Oficios::fecha($fecha) . ' a las ' . $hora . ' horas ' . ReglasExamen::en($datos['lugar']) . '; el Coordinador de Docencia revisará tu sínodo.');
    }
}

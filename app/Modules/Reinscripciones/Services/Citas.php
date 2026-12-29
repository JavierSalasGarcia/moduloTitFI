<?php
declare(strict_types=1);

namespace App\Modules\Reinscripciones\Services;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\PadronAlumnos;
use App\Core\Profesores;
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Perfil\DatosRequeridos;
use InvalidArgumentException;
use Throwable;

/**
 * Fecha y hora de reinscripción de cada alumno (migración 108): banner de la parte superior, carga del archivo y solicitudes de
 * revisión de datos que el alumno manda a la Subdirección Académica. Ver docs/REINSCRIPCIONES.md.
 */
final class Citas
{
    public const DATOS = ['cuenta' => 'Número de cuenta', 'nombre' => 'Nombre', 'carrera' => 'Carrera o plan de estudios', 'otro' => 'Otro problema'];
    private const CTX_MENSAJE = 'reins_revisiones.mensaje#';
    private const CTX_RESPUESTA = 'reins_revisiones.respuesta#';
    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    private const DIAS = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

    /** «lunes 11 de enero de 2027, 10:30 h» */
    public static function texto(string $fechaHora): string
    {
        $d = new \DateTimeImmutable($fechaHora);
        return self::DIAS[(int) $d->format('N')] . ' ' . $d->format('j') . ' de ' . self::MESES[(int) $d->format('n')] . ' de ' . $d->format('Y, H:i') . ' h';
    }

    /**
     * Datos del banner para la sesión, o null si no es alumno, es de posgrado, no hay periodo o ya cerró. Ante un fallo no se muestra: nunca tumba la página.
     * @return ?array{estado:string,periodo:string,cuenta:string,nombre:string,plan:string,fecha:?string,verificado:bool,abierta:bool}
     */
    public static function banner(): ?array
    {
        try {
            if ((DatosRequeridos::tipo() !== 'alumno' && !self::alumnoSinVerificar()) || !($p = Reinscripciones::periodo()) || date('Y-m-d') > (string) $p['fin']
                || self::esDePosgrado((int) Auth::id())) {
                return null;
            }
            return self::deAlumno((int) Auth::id(), (string) (Auth::usuario()['nombre'] ?? ''), $p);
        } catch (Throwable $e) {
            error_log('Reinscripciones, banner: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * ¿Solo estudia un posgrado? Las fechas de reinscripción son de licenciatura. Manda el padrón, con el número de cuenta que tenga la
     * persona (los planes PME* son de movilidad, no de posgrado); si no dice nada, el programa de su perfil.
     */
    public static function esDePosgrado(int $usuarioId): bool
    {
        $filas = Database::todas(
            "SELECT SUBSTRING_INDEX(p.plan_version, '-', 1) AS siglas, (p.periodo_termino = '' AND p.periodo_baja = '' AND p.fecha_baja IS NULL) AS vigente
               FROM alumno_cuentas c JOIN alumnos_padron p ON p.cuenta_indice = c.cuenta_indice WHERE c.usuario_id = ? AND c.estado <> 'rechazada'", [$usuarioId]
        );
        $filas = array_filter($filas, static fn(array $f): bool => (bool) $f['vigente']) ?: $filas;
        if ($filas) {
            $licenciaturas = array_column(Database::todas("SELECT siglas FROM programas WHERE nivel = 'licenciatura'"), 'siglas');
            return !array_filter($filas, static fn(array $f): bool => in_array($f['siglas'], $licenciaturas, true) || str_starts_with((string) $f['siglas'], 'PME'));
        }
        return Database::valor('SELECT p.nivel FROM usuarios u JOIN programas p ON p.id = u.programa_id WHERE u.id = ?', [$usuarioId]) === 'posgrado';
    }

    /** Alumno que aún no verifica su correo: DatosRequeridos no lo cuenta, pero debe saber qué le falta para ver su fecha. */
    private static function alumnoSinVerificar(): bool
    {
        $u = Auth::usuario() ?? [];
        return AccessControl::pending() && Auth::rol() === 'alumno' && empty($u['egresado_externo'])
            && !Auth::tieneRol('admin', 'titular', 'operativo', 'profesor')
            && (Identidad::esCorreoDeAlumno((string) $u['email']) || (Profesores::declaracion((int) $u['id'])['estado'] ?? '') !== 'pendiente');
    }

    /**
     * estado del número de cuenta: 'sin_cuenta' (no lo ha dado o se rechazó), 'en_revision' o 'validada'. La fecha solo se entrega a quien
     * cumple los dos requisitos: correo verificado y número de cuenta validado.
     */
    public static function deAlumno(int $usuarioId, string $nombre, array $periodo): array
    {
        $c = PadronAlumnos::deUsuario($usuarioId);
        $r = ['estado' => ['validada' => 'validada', 'pendiente' => 'en_revision'][$c['estado'] ?? ''] ?? 'sin_cuenta', 'periodo' => (string) $periodo['clave'],
            'cuenta' => (string) ($c['cuenta'] ?? ''), 'nombre' => $nombre, 'plan' => (string) ($c['plan_version'] ?? ''), 'fecha' => null, 'verificado' => Identidad::verificado($usuarioId), 'abierta' => self::abierta($usuarioId) !== null];
        if ($r['estado'] === 'validada' && $r['verificado']) {
            // Nombre y plan como están en el padrón: son los que el alumno debe confirmar.
            $fila = PadronAlumnos::porCuenta($r['cuenta'])[0] ?? null;
            if ($fila) {
                $r['nombre'] = (string) $fila['nombre'];
                $r['plan'] = $r['plan'] ?: (string) $fila['plan_version'];
            }
            $r['fecha'] = Database::valor('SELECT fecha_hora FROM reins_citas WHERE periodo_id = ? AND cuenta_indice = ?', [(int) $periodo['id'], $c['cuenta_indice']]) ?: null;
        }
        return $r;
    }

    // ------------------------------------------------------------------ carga de fechas y horas

    /**
     * Carga el CSV (columnas cuenta, fecha y hora). Idempotente: se guarda un valor por número de cuenta y periodo; volver a subir el
     * mismo archivo no cambia nada y un valor distinto sobreescribe al anterior (si un número se repite en el archivo, vale el último
     * renglón). No borra a quien no viene en el archivo. Solo se notifica a quien tiene fecha nueva o distinta.
     * @return array{leidos:int,nuevos:int,cambiados:int,iguales:int,fuera_padron:int,notificados:int,errores:string[]}
     * @throws InvalidArgumentException
     */
    public static function cargarCsv(string $contenido, array $periodo): array
    {
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        $lineas = preg_split('/\r\n|\n|\r/', rtrim($contenido)) ?: [];
        $cabecera = (string) ($lineas[0] ?? '');
        $sep = substr_count($cabecera, ';') > substr_count($cabecera, ',') ? ';' : ',';
        $pos = array_flip(array_map(static fn($c) => strtolower(trim((string) $c)), str_getcsv($cabecera, $sep, '"', '')));
        foreach (['cuenta', 'fecha', 'hora'] as $c) {
            if (!isset($pos[$c])) {
                throw new InvalidArgumentException('El archivo no tiene la columna «' . $c . '». La primera línea debe ser: cuenta,fecha,hora.');
            }
        }
        $r = ['leidos' => 0, 'nuevos' => 0, 'cambiados' => 0, 'iguales' => 0, 'fuera_padron' => 0, 'notificados' => 0, 'errores' => []];
        $valores = [];
        foreach ($lineas as $i => $linea) {
            if ($i === 0 || trim($linea, " \t,;") === '') {
                continue;
            }
            $v = str_getcsv($linea, $sep, '"', '');
            $g = static fn(string $c): string => trim((string) ($v[$pos[$c]] ?? ''));
            $fechaHora = self::fechaHora($g('fecha'), $g('hora'));
            if (!PadronAlumnos::cuentaValida($g('cuenta')) || $fechaHora === null) {
                $r['errores'][] = 'línea ' . ($i + 1) . ': ' . ($fechaHora === null ? 'fecha u hora no válida' : 'número de cuenta no válido');
                continue;
            }
            $r['leidos']++;
            $valores[PadronAlumnos::indice($g('cuenta'))] = $fechaHora;
        }
        if (!$valores) {
            throw new InvalidArgumentException('El archivo no tiene ningún renglón válido; no se cambió nada.');
        }
        $pid = (int) $periodo['id'];
        $avisar = [];
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $antes = array_column(Database::todas('SELECT cuenta_indice, fecha_hora FROM reins_citas WHERE periodo_id = ? FOR UPDATE', [$pid]), 'fecha_hora', 'cuenta_indice');
            $padron = array_flip(array_column(Database::todas('SELECT DISTINCT cuenta_indice FROM alumnos_padron'), 'cuenta_indice'));
            $q = $pdo->prepare('INSERT INTO reins_citas (periodo_id, cuenta_indice, fecha_hora) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE fecha_hora = VALUES(fecha_hora)');
            foreach ($valores as $indice => $fechaHora) {
                $indice = (string) $indice;
                $r['fuera_padron'] += isset($padron[$indice]) ? 0 : 1;
                if (($antes[$indice] ?? null) === $fechaHora) {
                    $r['iguales']++;
                    continue;
                }
                $r[isset($antes[$indice]) ? 'cambiados' : 'nuevos']++;
                $q->execute([$pid, $indice, $fechaHora]);
                $avisar[$indice] = isset($antes[$indice]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $r['notificados'] = self::notificar($avisar, $valores, (string) $periodo['clave']);
        Audit::record('reinscripciones::citas', 'correcto', "Nuevas {$r['nuevos']}, cambiadas {$r['cambiados']}, iguales {$r['iguales']}");
        return $r;
    }

    /** Admite 2027-01-11 o 11/01/2027, y 9:30, 09:30 o 09:30:00. Devuelve «Y-m-d H:i:s» o null si no existe esa fecha u hora. */
    private static function fechaHora(string $fecha, string $hora): ?string
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#D', $fecha, $m)) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#D', $fecha, $m)) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }
        if (!checkdate($mes, $d, $a) || abs($a - (int) date('Y')) > 1 || !preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/D', $hora, $h) || (int) $h[1] > 23 || (int) $h[2] > 59) {
            return null;
        }
        return sprintf('%04d-%02d-%02d %02d:%02d:00', $a, $mes, $d, (int) $h[1], (int) $h[2]);
    }

    /** @param array<string,bool> $avisar índice ciego => ¿ya tenía otra fecha? */
    private static function notificar(array $avisar, array $valores, string $periodo): int
    {
        $destinos = [];
        foreach (array_chunk(array_map('strval', array_keys($avisar)), 500) as $grupo) {
            foreach (Database::todas(
                "SELECT c.cuenta_indice, u.email FROM alumno_cuentas c JOIN usuarios u ON u.id = c.usuario_id AND u.activo = 1
                  WHERE c.estado = 'validada' AND NOT EXISTS (SELECT 1 FROM cuenta_verificacion v WHERE v.usuario_id = u.id AND v.verificado_en IS NULL) AND c.cuenta_indice IN (" . implode(',', array_fill(0, count($grupo), '?')) . ')', $grupo
            ) as $a) {
                $i = (string) $a['cuenta_indice'];
                $destinos[] = [(string) $a['email'], $avisar[$i] ? 'Cambió tu fecha y hora de reinscripción' : 'Tu fecha y hora de reinscripción',
                    'Tu reinscripción ' . $periodo . ' es el ' . self::texto($valores[$i]) . '.'];
            }
        }
        // La carga del archivo responde enseguida: las notificaciones (y su push, por la cola) se crean después.
        \App\Core\Despues::agregar(static function () use ($destinos): void {
            foreach ($destinos as [$email, $titulo, $cuerpo]) {
                Notificaciones::crear($email, $titulo, $cuerpo, 'reinscripciones', 'reinscripciones');
            }
        });
        return count($destinos);
    }

    /** @return array{total:int,ultima:?string} */
    public static function resumen(int $periodoId): array
    {
        try {
            $f = Database::una('SELECT COUNT(*) AS total, MAX(actualizado_en) AS ultima FROM reins_citas WHERE periodo_id = ?', [$periodoId]);
        } catch (Throwable) {
            $f = null;
        }
        return ['total' => (int) ($f['total'] ?? 0), 'ultima' => $f['ultima'] ?? null];
    }

    // ------------------------------------------------------------------ revisión de datos

    /** La solicitud de revisión que el alumno tiene sin atender. */
    public static function abierta(int $usuarioId): ?array
    {
        $f = Database::una('SELECT * FROM reins_revisiones WHERE usuario_id = ? AND abierta = 1', [$usuarioId]);
        return $f ? self::descifrar($f) : null;
    }

    public static function ultimaAtendida(int $usuarioId): ?array
    {
        $f = Database::una('SELECT * FROM reins_revisiones WHERE usuario_id = ? AND abierta IS NULL ORDER BY id DESC LIMIT 1', [$usuarioId]);
        return $f ? self::descifrar($f) : null;
    }

    private static function descifrar(array $f): array
    {
        $f['mensaje'] = (string) Cifrado::descifrar($f['mensaje'], self::CTX_MENSAJE . $f['usuario_id']);
        $f['respuesta'] = (string) Cifrado::descifrar($f['respuesta'], self::CTX_RESPUESTA . $f['usuario_id']);
        $f['etiquetas'] = array_values(array_intersect_key(self::DATOS, array_flip(explode(',', (string) $f['datos']))));
        return $f;
    }

    /** @param array $datos claves de DATOS @throws InvalidArgumentException */
    public static function solicitar(int $usuarioId, array $datos, string $mensaje): void
    {
        $datos = array_values(array_intersect(array_keys(self::DATOS), array_map('strval', array_filter($datos, 'is_scalar'))));
        $mensaje = mb_substr(trim($mensaje), 0, 1000);
        if (!$datos) {
            throw new InvalidArgumentException('Marca qué dato está mal.');
        }
        if (mb_strlen($mensaje) < 5) {
            throw new InvalidArgumentException('Explica el problema y, si lo sabes, cuál es el dato correcto.');
        }
        if (!Cifrado::disponible()) {
            throw new InvalidArgumentException('No se pudo guardar tu solicitud. Inténtalo más tarde.');
        }
        if (self::abierta($usuarioId)) {
            throw new InvalidArgumentException('Ya tienes una revisión en curso; te avisaremos cuando se atienda.');
        }
        Database::ejecutar('INSERT INTO reins_revisiones (usuario_id, datos, mensaje) VALUES (?, ?, ?)',
            [$usuarioId, implode(',', $datos), Cifrado::cifrar($mensaje, self::CTX_MENSAJE . $usuarioId)]);
        Audit::record('reinscripciones::revision_datos', 'correcto', implode(', ', $datos));
    }

    /** Solicitudes sin atender, con los datos actuales de cada alumno, para «Validar registros». */
    public static function porAtender(): array
    {
        try {
            $filas = Database::todas('SELECT r.*, u.nombre, u.email, u.programa_id FROM reins_revisiones r JOIN usuarios u ON u.id = r.usuario_id AND u.activo = 1 WHERE r.abierta = 1 ORDER BY r.creado_en');
        } catch (Throwable) {
            return [];
        }
        foreach ($filas as &$f) {
            $f = self::descifrar($f);
            $c = PadronAlumnos::deUsuario((int) $f['usuario_id']);
            $f['cuenta'] = (string) ($c['cuenta'] ?? '');
            $f['estado_cuenta'] = (string) ($c['estado'] ?? '');
            $f['padron'] = $f['cuenta'] !== '' ? PadronAlumnos::porCuenta($f['cuenta']) : [];
        }
        unset($f);
        return $filas;
    }

    /** Marca la solicitud como atendida y avisa al alumno. @throws InvalidArgumentException */
    public static function atender(int $id, string $respuesta, int $porUsuario): void
    {
        $f = Database::una('SELECT r.usuario_id, u.email FROM reins_revisiones r JOIN usuarios u ON u.id = r.usuario_id WHERE r.id = ? AND r.abierta = 1', [$id]);
        if (!$f) {
            throw new InvalidArgumentException('Esa solicitud ya se atendió.');
        }
        $respuesta = mb_substr(trim($respuesta), 0, 1000);
        Database::ejecutar('UPDATE reins_revisiones SET abierta = NULL, respuesta = ?, atendida_por = ?, atendida_en = NOW() WHERE id = ? AND abierta = 1',
            [$respuesta !== '' ? Cifrado::cifrar($respuesta, self::CTX_RESPUESTA . $f['usuario_id']) : null, $porUsuario, $id]);
        // La respuesta puede traer datos personales: se lee en la página, no viaja en la notificación.
        Notificaciones::crear((string) $f['email'], 'Se atendió tu revisión de datos',
            'La Subdirección Académica atendió tu solicitud. Revisa tus datos' . ($respuesta !== '' ? ' y su respuesta' : '') . '.', 'reinscripciones/datos', 'reinscripciones');
        Audit::record('reinscripciones::revision_atendida', 'correcto', 'Solicitud #' . $id);
    }
}

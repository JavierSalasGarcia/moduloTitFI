<?php
declare(strict_types=1);

namespace App\Modules\Reinscripciones\Services;

use App\Core\Cifrado;
use App\Core\Database;
use App\Core\PadronAlumnos;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Movimientos de reinscripción (docs/REINSCRIPCIONES.md): el alumno propone altas y bajas de unidades de aprendizaje de su plan
 * (o una baja temporal); los revisa el Coordinador de Docencia de su licenciatura, o quien designe la Subdirección Académica para
 * Inglés y Propedéuticas. Una sola vez por semestre el revisor puede devolver la solicitud con observaciones; el alumno la reedita
 * completa y la reenvía, y la decisión final se firma. Solo con algún movimiento procedente se genera el formato (dos mitades:
 * copia para Servicios Escolares y copia para el alumno) con consecutivo por ámbito y periodo, firma con trama y QR de verificación.
 */
final class Reinscripciones
{
    public const MAX = 7;
    /** Ámbitos que no son una licenciatura: su revisor lo designa la Subdirección Académica. */
    public const ESPECIALES = ['INGLES' => 'Inglés', 'PROPE' => 'Propedéuticas'];
    public const ESTADOS = [
        'borrador' => 'Borrador', 'enviada' => 'En revisión', 'devuelta' => 'Devuelta con observaciones', 'reenviada' => 'En revisión final',
        'autorizada' => 'Autorizada', 'no_autorizada' => 'No autorizada', 'cancelada' => 'Cancelada',
    ];
    private const CTX_CUENTA = 'reins_solicitudes.cuenta';

    // ------------------------------------------------------------------ periodo

    /** Periodo activo más reciente (el que se muestra), con `abierto` = hoy está dentro de las fechas de captura. */
    public static function periodo(): ?array
    {
        try {
            $p = Database::una('SELECT * FROM reins_periodos WHERE activo = 1 ORDER BY inicio DESC, id DESC LIMIT 1');
        } catch (Throwable) {
            return null;
        }
        if (!$p) {
            return null;
        }
        $hoy = date('Y-m-d');
        $p['abierto'] = $hoy >= (string) $p['inicio'] && $hoy <= (string) $p['fin'];
        $p['antes'] = $hoy < (string) $p['inicio'];
        return $p;
    }

    public static function guardarPeriodo(string $clave, string $inicio, string $fin): void
    {
        $clave = strtoupper(trim($clave));
        if (!preg_match('/^\d{4}[AB]$/', $clave)) {
            throw new InvalidArgumentException('El periodo se escribe como 2027A o 2027B.');
        }
        foreach ([$inicio, $fin] as $f) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $f);
            if (!$d || $d->format('Y-m-d') !== $f) {
                throw new InvalidArgumentException('Revisa las fechas del periodo.');
            }
        }
        if ($fin < $inicio) {
            throw new InvalidArgumentException('La fecha de cierre no puede ser anterior a la de apertura.');
        }
        Database::ejecutar(
            'INSERT INTO reins_periodos (clave, inicio, fin, activo) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE inicio = VALUES(inicio), fin = VALUES(fin), activo = 1',
            [$clave, $inicio, $fin]
        );
    }

    // ------------------------------------------------------------------ alumno y catálogo

    /**
     * Datos del alumno para su solicitud: número de cuenta validado y el plan que cursa según el padrón de SICDE.
     * @return array{ok:bool,motivo:string,cuenta?:string,plan_version?:string,siglas?:string,programa_id?:?int}
     */
    public static function alumno(int $usuarioId): array
    {
        $c = PadronAlumnos::deUsuario($usuarioId);
        if (!$c || $c['cuenta'] === '') {
            return ['ok' => false, 'motivo' => 'sin_cuenta'];
        }
        if ($c['estado'] !== 'validada') {
            return ['ok' => false, 'motivo' => $c['estado'] === 'pendiente' ? 'cuenta_pendiente' : 'sin_cuenta'];
        }
        // Un solo plan: el que cursa según SICDE (registro vigente de ingreso más reciente). Nunca se cae a otro registro que sí tenga catálogo.
        $f = PadronAlumnos::porCuenta($c['cuenta'])[0] ?? null;
        if ($f && self::tieneCatalogo((string) $f['plan_version'])) {
            $siglas = (string) preg_replace('/^PME(?=[A-Z])/', '', strtoupper((string) $f['programa_sicde']));
            $programaId = $f['programa_id'] ?? Database::valor('SELECT id FROM programas WHERE siglas = ?', [$siglas]);
            return ['ok' => true, 'motivo' => '', 'cuenta' => $c['cuenta'], 'plan_version' => (string) $f['plan_version'],
                'siglas' => $siglas, 'programa_id' => $programaId ? (int) $programaId : null];
        }
        return ['ok' => false, 'motivo' => 'sin_plan'];
    }

    /** Plan-Versión con el que se guardan las UA: movilidad estudiantil (PMEICI-F3) lleva las mismas claves que su carrera (ICI-F3). */
    private static function planDeCatalogo(string $planVersion): string
    {
        return (string) preg_replace('/^PME(?=[A-Z]+-)/', '', $planVersion);
    }

    public static function tieneCatalogo(string $planVersion): bool
    {
        return (bool) Database::valor('SELECT 1 FROM reins_ua WHERE plan_version = ? AND activo = 1 LIMIT 1', [self::planDeCatalogo($planVersion)]);
    }

    /**
     * Ámbitos a los que el alumno puede enviar solicitud: su licenciatura y, si su plan tiene UA de ahí, Inglés y Propedéuticas.
     * @return array<string,array{nombre:string,plan:string}>
     */
    public static function ambitos(array $alumno): array
    {
        $nombre = (string) (Database::valor('SELECT nombre FROM programas WHERE siglas = ?', [$alumno['siglas']]) ?: $alumno['siglas']);
        $r = [$alumno['siglas'] => ['nombre' => $nombre, 'plan' => $alumno['plan_version']]];
        foreach (self::ESPECIALES as $ambito => $titulo) {
            if (self::catalogoDeAmbito($alumno, $ambito)) {
                $r[$ambito] = ['nombre' => $titulo, 'plan' => $alumno['plan_version']];
            }
        }
        return $r;
    }

    /** UA que el alumno puede pedir en un ámbito: siempre las de su plan; en Inglés y Propedéuticas, solo las que además son de ahí. */
    public static function catalogoDeAmbito(array $alumno, string $ambito): array
    {
        $propias = self::catalogo($alumno['plan_version']);
        return isset(self::ESPECIALES[$ambito]) ? array_intersect_key($propias, self::catalogo($ambito)) : $propias;
    }

    public static function nombreAmbito(string $ambito): string
    {
        if (isset(self::ESPECIALES[$ambito])) {
            return self::ESPECIALES[$ambito];
        }
        return (string) (Database::valor('SELECT nombre FROM programas WHERE siglas = ?', [$ambito]) ?: $ambito);
    }

    /** @return array<string,array{clave:string,nombre:string,nucleo:string,caracter:string,periodo_ideal:string,seriacion:string}> por clave */
    public static function catalogo(string $planVersion): array
    {
        $r = [];
        foreach (Database::todas(
            'SELECT clave, nombre, nucleo, caracter, periodo_ideal, seriacion FROM reins_ua WHERE plan_version = ? AND activo = 1
              ORDER BY CAST(periodo_ideal AS UNSIGNED), nombre',
            [self::planDeCatalogo($planVersion)]
        ) as $f) {
            $r[(string) $f['clave']] = $f;
        }
        return $r;
    }

    // ------------------------------------------------------------------ revisores

    /** Quien revisa el ámbito: el designado en Configuración o, en una licenciatura, su Coordinador de Docencia vigente. */
    public static function revisor(string $ambito): ?array
    {
        static $cache = [];
        if (array_key_exists($ambito, $cache)) {
            return $cache[$ambito];
        }
        $u = Database::una(
            'SELECT u.id, u.nombre, u.grado, u.email FROM reins_revisores r JOIN usuarios u ON u.id = r.usuario_id AND u.activo = 1 WHERE r.ambito = ?',
            [$ambito]
        );
        if (!$u && !isset(self::ESPECIALES[$ambito])) {
            $u = Database::una(
                "SELECT u.id, u.nombre, u.grado, u.email
                   FROM programa_responsables r
                   JOIN programas p ON p.id = r.programa_id
                   JOIN usuarios u ON u.id = r.usuario_id AND u.activo = 1
                  WHERE p.siglas = ? AND p.nivel = 'licenciatura' AND r.cargo = 'coordinador' AND r.activo = 1
                    AND r.fecha_inicio <= CURDATE() AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE())
                  ORDER BY r.fecha_inicio DESC, r.id DESC LIMIT 1",
                [$ambito]
            );
        }
        if (!$u && !isset(self::ESPECIALES[$ambito])) {
            try {
                $u = Database::una(
                    "SELECT u.id, u.nombre, u.grado, u.email
                       FROM programas p
                       JOIN departamento_responsables r ON r.departamento_id = p.depto_id AND r.cargo = 'titular' AND r.activo = 1
                            AND r.fecha_inicio <= CURDATE() AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE())
                       JOIN usuarios u ON u.id = r.usuario_id AND u.activo = 1
                      WHERE p.siglas = ? AND p.nivel = 'licenciatura'
                      ORDER BY r.fecha_inicio DESC, r.id DESC LIMIT 1",
                    [$ambito]
                );
            } catch (Throwable) {
                $u = null;
            }
        }
        return $cache[$ambito] = $u ? ['id' => (int) $u['id'], 'nombre' => (string) $u['nombre'], 'grado' => (string) ($u['grado'] ?? ''), 'email' => (string) $u['email']] : null;
    }

    /** Ámbitos que revisa la persona. @return string[] */
    public static function ambitosQueRevisa(int $usuarioId): array
    {
        static $cache = [];
        if (isset($cache[$usuarioId])) {
            return $cache[$usuarioId];
        }
        $r = [];
        try {
            $claves = array_merge(array_keys(self::ESPECIALES), array_map('strval', array_column(
                Database::todas("SELECT siglas FROM programas WHERE nivel = 'licenciatura' ORDER BY siglas"), 'siglas'
            )));
            foreach ($claves as $a) {
                if ((self::revisor($a)['id'] ?? 0) === $usuarioId) {
                    $r[] = $a;
                }
            }
        } catch (Throwable) {
        }
        return $cache[$usuarioId] = $r;
    }

    /** @return array<int,array{ambito:string,usuario_id:int,nombre:string,email:string}> */
    public static function designados(): array
    {
        return Database::todas('SELECT r.ambito, r.usuario_id, u.nombre, u.email FROM reins_revisores r JOIN usuarios u ON u.id = r.usuario_id ORDER BY r.ambito');
    }

    public static function designar(string $ambito, ?int $usuarioId, int $porId): void
    {
        $esLic = (bool) Database::valor("SELECT 1 FROM programas WHERE siglas = ? AND nivel = 'licenciatura'", [$ambito]);
        if (!isset(self::ESPECIALES[$ambito]) && !$esLic) {
            throw new InvalidArgumentException('Ámbito no válido.');
        }
        if ($usuarioId === null) {
            Database::ejecutar('DELETE FROM reins_revisores WHERE ambito = ?', [$ambito]);
            return;
        }
        if (!Database::valor('SELECT 1 FROM usuarios WHERE id = ? AND activo = 1', [$usuarioId])) {
            throw new InvalidArgumentException('Elige a una persona activa de Traza FI.');
        }
        Database::ejecutar(
            'INSERT INTO reins_revisores (ambito, usuario_id, asignado_por) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE usuario_id = VALUES(usuario_id), asignado_por = VALUES(asignado_por)',
            [$ambito, $usuarioId, $porId]
        );
    }

    // ------------------------------------------------------------------ solicitudes

    public static function solicitud(int $id): ?array
    {
        $s = Database::una(
            'SELECT s.*, p.clave AS periodo, u.nombre AS alumno, u.email AS alumno_email
               FROM reins_solicitudes s JOIN reins_periodos p ON p.id = s.periodo_id JOIN usuarios u ON u.id = s.usuario_id WHERE s.id = ?',
            [$id]
        );
        return $s ? self::completar($s) : null;
    }

    public static function porCodigo(string $codigo): ?array
    {
        $s = Database::una(
            "SELECT s.*, p.clave AS periodo, u.nombre AS alumno, u.email AS alumno_email
               FROM reins_solicitudes s JOIN reins_periodos p ON p.id = s.periodo_id JOIN usuarios u ON u.id = s.usuario_id
              WHERE s.codigo = ? AND s.estado = 'autorizada'",
            [$codigo]
        );
        return $s ? self::completar($s) : null;
    }

    private static function completar(array $s): array
    {
        $s['cuenta'] = (string) Cifrado::descifrar((string) $s['cuenta'], self::CTX_CUENTA . '#' . $s['usuario_id']);
        $s['altas'] = $s['bajas'] = [];
        foreach (Database::todas('SELECT * FROM reins_movimientos WHERE solicitud_id = ? ORDER BY tipo, orden, id', [(int) $s['id']]) as $m) {
            $s[$m['tipo'] === 'alta' ? 'altas' : 'bajas'][] = $m;
        }
        $s['ambito_nombre'] = self::nombreAmbito((string) $s['ambito']);
        $s['revisor'] = $s['revisor_id'] ? Database::una('SELECT id, nombre, grado FROM usuarios WHERE id = ?', [(int) $s['revisor_id']]) : null;
        return $s;
    }

    /** Solicitudes del alumno en el periodo, por ámbito. @return array<string,array> */
    public static function delAlumno(int $periodoId, int $usuarioId): array
    {
        $r = [];
        foreach (Database::todas('SELECT id, ambito FROM reins_solicitudes WHERE periodo_id = ? AND usuario_id = ?', [$periodoId, $usuarioId]) as $f) {
            $r[(string) $f['ambito']] = self::solicitud((int) $f['id']);
        }
        return $r;
    }

    /** El alumno puede editar: borrador dentro del periodo, o devuelta (la corrección se admite aunque ya haya cerrado la captura). */
    public static function editable(?array $s, array $periodo): bool
    {
        if ($s === null) {
            return (bool) $periodo['abierto'];
        }
        return ($s['estado'] === 'borrador' && $periodo['abierto']) || $s['estado'] === 'devuelta';
    }

    /**
     * Guarda (y opcionalmente envía) la solicitud del alumno en un ámbito. Los nombres de las UA salen del catálogo, nunca del formulario.
     * @param array<int,array{clave:string,grupo:string}> $altas
     * @param array<int,array{clave:string,grupo:string}> $bajas
     * @return int id de la solicitud
     */
    public static function guardar(int $usuarioId, array $alumno, array $periodo, string $ambito, string $tipo, string $motivo, array $altas, array $bajas, bool $enviar): int
    {
        $ambitos = self::ambitos($alumno);
        if (!isset($ambitos[$ambito])) {
            throw new InvalidArgumentException('Elige una solicitud válida.');
        }
        $tipo = $tipo === 'baja_temporal' && $ambito === $alumno['siglas'] ? 'baja_temporal' : 'movimientos';
        $plan = $ambitos[$ambito]['plan'];
        $catalogo = self::catalogoDeAmbito($alumno, $ambito);
        $limpiar = static function (array $filas, string $que) use ($catalogo): array {
            $r = [];
            foreach ($filas as $f) {
                $clave = strtoupper(trim((string) ($f['clave'] ?? '')));
                if ($clave === '') {
                    continue;
                }
                if (!isset($catalogo[$clave])) {
                    throw new InvalidArgumentException("La clave $clave no pertenece a tu plan de estudios.");
                }
                if (isset($r[$clave])) {
                    throw new InvalidArgumentException("La unidad de aprendizaje $clave está repetida en las $que.");
                }
                $grupo = mb_substr(trim(preg_replace('/[^\p{L}\p{N} \-\/]/u', '', (string) ($f['grupo'] ?? '')) ?? ''), 0, 12);
                $r[$clave] = ['clave' => $clave, 'nombre' => (string) $catalogo[$clave]['nombre'], 'grupo' => $grupo];
            }
            if (count($r) > self::MAX) {
                throw new InvalidArgumentException('Puedes registrar hasta ' . self::MAX . " $que.");
            }
            return array_values($r);
        };
        $altas = $tipo === 'baja_temporal' ? [] : $limpiar($altas, 'altas');
        $bajas = $limpiar($bajas, 'bajas');
        $comunes = array_intersect(array_column($altas, 'clave'), array_column($bajas, 'clave'));
        if ($comunes) {
            throw new InvalidArgumentException('Una misma unidad de aprendizaje no puede ser alta y baja a la vez: ' . implode(', ', $comunes) . '.');
        }
        $motivo = mb_substr(trim($motivo), 0, 600);
        if ($enviar && $tipo === 'movimientos' && !$altas && !$bajas) {
            throw new InvalidArgumentException('Registra al menos un alta o una baja antes de enviar.');
        }
        if ($enviar && $tipo === 'baja_temporal' && mb_strlen($motivo) < 10) {
            throw new InvalidArgumentException('Explica el motivo de la baja temporal.');
        }
        // Lo que impide enviar sin que el alumno pierda lo que capturó: se guarda sin enviar y se le dice por qué.
        $impide = '';
        if ($enviar && self::revisor($ambito) === null) {
            $impide = 'Aún no hay revisor designado para ' . $ambitos[$ambito]['nombre'] . '. Avisa a tu coordinación; tu solicitud quedó guardada sin enviarse.';
        } elseif ($enviar) {
            $impide = Traslapes::impedimento(Traslapes::semana((int) $periodo['id'], $plan, $alumno['cuenta'], ['tipo' => $tipo, 'altas' => $altas, 'bajas' => $bajas],
                Traslapes::otras((int) $periodo['id'], $usuarioId, $ambito)));
        }
        $enviar = $enviar && $impide === '';

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $s = Database::una('SELECT id, estado, devuelta FROM reins_solicitudes WHERE periodo_id = ? AND usuario_id = ? AND ambito = ? FOR UPDATE',
                [(int) $periodo['id'], $usuarioId, $ambito]);
            if ($s && !in_array($s['estado'], ['borrador', 'devuelta'], true)) {
                throw new InvalidArgumentException('Esta solicitud ya se envió y no se puede modificar.');
            }
            if ((!$s || $s['estado'] === 'borrador') && !$periodo['abierto']) {
                throw new InvalidArgumentException('El periodo de captura no está abierto.');
            }
            $estado = !$enviar ? ($s['estado'] ?? 'borrador') : (($s['estado'] ?? '') === 'devuelta' ? 'reenviada' : 'enviada');
            if ($s) {
                $id = (int) $s['id'];
                Database::ejecutar(
                    'UPDATE reins_solicitudes SET tipo = ?, plan_version = ?, programa_id = ?, motivo = ?, estado = ?, enviada_en = IF(?, NOW(), enviada_en) WHERE id = ?',
                    [$tipo, $plan, $alumno['programa_id'], $motivo, $estado, $enviar ? 1 : 0, $id]
                );
            } else {
                Database::ejecutar(
                    'INSERT INTO reins_solicitudes (periodo_id, usuario_id, ambito, tipo, plan_version, programa_id, cuenta, motivo, estado, enviada_en)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ' . ($enviar ? 'NOW()' : 'NULL') . ')',
                    [(int) $periodo['id'], $usuarioId, $ambito, $tipo, $plan, $alumno['programa_id'], '', $motivo, $estado]
                );
                $id = (int) $pdo->lastInsertId();
            }
            Database::ejecutar('UPDATE reins_solicitudes SET cuenta = ? WHERE id = ?', [Cifrado::cifrar($alumno['cuenta'], self::CTX_CUENTA . '#' . $usuarioId), $id]);
            Database::ejecutar('DELETE FROM reins_movimientos WHERE solicitud_id = ?', [$id]);
            $ins = $pdo->prepare('INSERT INTO reins_movimientos (solicitud_id, tipo, orden, clave, nombre, grupo) VALUES (?, ?, ?, ?, ?, ?)');
            foreach (['alta' => $altas, 'baja' => $bajas] as $t => $filas) {
                foreach ($filas as $i => $f) {
                    $ins->execute([$id, $t, $i + 1, $f['clave'], $f['nombre'], $f['grupo']]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        if ($impide !== '') {
            throw new InvalidArgumentException($impide);
        }
        return $id;
    }

    /** El alumno descarta su borrador. */
    public static function descartar(int $id, int $usuarioId): void
    {
        Database::ejecutar("DELETE FROM reins_solicitudes WHERE id = ? AND usuario_id = ? AND estado = 'borrador'", [$id, $usuarioId]);
    }

    // ------------------------------------------------------------------ revisión

    /** Solicitudes por revisar de los ámbitos de la persona (de cualquier periodo). */
    public static function porRevisar(int $usuarioId): array
    {
        $ambitos = self::ambitosQueRevisa($usuarioId);
        if (!$ambitos) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ambitos), '?'));
        return Database::todas(
            "SELECT s.id, s.ambito, s.tipo, s.estado, s.enviada_en, s.plan_version, p.clave AS periodo, u.nombre AS alumno
               FROM reins_solicitudes s JOIN reins_periodos p ON p.id = s.periodo_id JOIN usuarios u ON u.id = s.usuario_id
              WHERE s.ambito IN ($marcas) AND s.estado IN ('enviada','reenviada') ORDER BY s.enviada_en, s.id",
            $ambitos
        );
    }

    /** Bandeja completa del revisor en el periodo, con filtro de estado opcional. */
    public static function bandeja(int $usuarioId, int $periodoId, string $estado = ''): array
    {
        $ambitos = self::ambitosQueRevisa($usuarioId);
        if (!$ambitos) {
            return [];
        }
        $params = array_merge([$periodoId], $ambitos);
        $filtro = '';
        if (isset(self::ESTADOS[$estado])) {
            $filtro = ' AND s.estado = ?';
            $params[] = $estado;
        }
        $marcas = implode(',', array_fill(0, count($ambitos), '?'));
        return Database::todas(
            "SELECT s.id, s.ambito, s.tipo, s.estado, s.enviada_en, s.resuelta_en, s.consecutivo, s.plan_version, s.devuelta, u.nombre AS alumno,
                    (SELECT COUNT(*) FROM reins_movimientos m WHERE m.solicitud_id = s.id AND m.tipo = 'alta') AS altas,
                    (SELECT COUNT(*) FROM reins_movimientos m WHERE m.solicitud_id = s.id AND m.tipo = 'baja') AS bajas
               FROM reins_solicitudes s JOIN usuarios u ON u.id = s.usuario_id
              WHERE s.periodo_id = ? AND s.ambito IN ($marcas) AND s.estado <> 'borrador'$filtro
              ORDER BY FIELD(s.estado, 'enviada','reenviada','devuelta','autorizada','no_autorizada','cancelada'), s.enviada_en, s.id",
            $params
        );
    }

    public static function puedeRevisar(array $s, int $usuarioId): bool
    {
        return in_array((string) $s['ambito'], self::ambitosQueRevisa($usuarioId), true);
    }

    /**
     * Normaliza los dictámenes del formulario: [movimiento_id => ['dictamen' => procede|no_procede, 'nota' => '…']].
     * En la baja temporal la decisión es una sola y se aplica a todas las bajas listadas.
     */
    private static function dictamenes(array $s, array $entrada, string $global, bool $exigir): array
    {
        $r = [];
        foreach (array_merge($s['altas'], $s['bajas']) as $m) {
            $e = $entrada[(int) $m['id']] ?? [];
            $d = $s['tipo'] === 'baja_temporal' ? $global : (string) ($e['dictamen'] ?? '');
            if (!in_array($d, ['procede', 'no_procede'], true)) {
                if ($exigir) {
                    throw new InvalidArgumentException('Indica si procede o no cada movimiento (' . $m['clave'] . ').');
                }
                $d = 'pendiente';
            }
            $r[(int) $m['id']] = ['dictamen' => $d, 'nota' => mb_substr(trim((string) ($e['nota'] ?? '')), 0, 255)];
        }
        return $r;
    }

    private static function anotar(array $dict): void
    {
        foreach ($dict as $id => $d) {
            Database::ejecutar('UPDATE reins_movimientos SET dictamen = ?, nota = ? WHERE id = ?', [$d['dictamen'], $d['nota'], $id]);
        }
    }

    /** Devuelve la solicitud al alumno con observaciones (solo una vez por semestre). */
    public static function devolver(array $s, int $revisorId, string $observaciones, array $entrada): void
    {
        if ($s['estado'] !== 'enviada' || (int) $s['devuelta'] === 1) {
            throw new InvalidArgumentException('Esta solicitud ya se devolvió una vez: ahora corresponde la decisión final.');
        }
        $observaciones = mb_substr(trim($observaciones), 0, 1000);
        if (mb_strlen($observaciones) < 5) {
            throw new InvalidArgumentException('Escribe las observaciones para el alumno.');
        }
        self::anotar(self::dictamenes($s, $entrada, '', false));
        Database::ejecutar(
            "UPDATE reins_solicitudes SET estado = 'devuelta', devuelta = 1, observaciones = ?, revisor_id = ?, devuelta_en = NOW() WHERE id = ? AND estado = 'enviada'",
            [$observaciones, $revisorId, (int) $s['id']]
        );
        self::avisar($s, 'devuelta');
    }

    /**
     * Decisión final. Si algún movimiento procede (o procede la baja temporal), exige la firma y genera el formato.
     * @return bool true si quedó autorizada (con formato), false si no procede nada
     */
    public static function resolver(array $s, int $revisorId, string $observaciones, array $entrada, string $global, ?string $firmaPng): bool
    {
        if (!in_array($s['estado'], ['enviada', 'reenviada'], true)) {
            throw new InvalidArgumentException('Esta solicitud no está esperando decisión.');
        }
        if ($s['tipo'] === 'baja_temporal' && !in_array($global, ['procede', 'no_procede'], true)) {
            throw new InvalidArgumentException('Indica si procede la baja temporal.');
        }
        $dict = self::dictamenes($s, $entrada, $global, true);
        $autoriza = $s['tipo'] === 'baja_temporal' ? $global === 'procede' : in_array('procede', array_column($dict, 'dictamen'), true);
        $observaciones = mb_substr(trim($observaciones), 0, 1000);
        if (!$autoriza) {
            self::anotar($dict);
            Database::ejecutar(
                "UPDATE reins_solicitudes SET estado = 'no_autorizada', observaciones = ?, revisor_id = ?, resuelta_en = NOW() WHERE id = ? AND estado IN ('enviada','reenviada')",
                [$observaciones, $revisorId, (int) $s['id']]
            );
            self::avisar($s, 'no_autorizada');
            return false;
        }
        if ($firmaPng === null || $firmaPng === '') {
            throw new InvalidArgumentException('Dibuja tu firma para autorizar.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $actual = Database::valor('SELECT estado FROM reins_solicitudes WHERE id = ? FOR UPDATE', [(int) $s['id']]);
            if (!in_array($actual, ['enviada', 'reenviada'], true)) {
                throw new InvalidArgumentException('Esta solicitud ya se resolvió.');
            }
            self::anotar($dict);
            Database::ejecutar(
                'INSERT INTO reins_consecutivos (periodo_id, ambito, ultimo) VALUES (?, ?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE ultimo = LAST_INSERT_ID(ultimo + 1)',
                [(int) $s['periodo_id'], (string) $s['ambito']]
            );
            $consecutivo = (int) Database::valor('SELECT LAST_INSERT_ID()');
            $codigo = self::nuevoCodigo();
            Database::ejecutar(
                'UPDATE reins_solicitudes SET observaciones = ?, revisor_id = ?, consecutivo = ?, codigo = ?, resuelta_en = NOW() WHERE id = ?',
                [$observaciones, $revisorId, $consecutivo, $codigo, (int) $s['id']]
            );
            $s = self::solicitud((int) $s['id']);
            $pdf = Formato::firmado($s, $firmaPng);
            $nombre = $codigo . '.pdf';
            if (file_put_contents(self::carpeta() . '/' . $nombre, $pdf) === false) {
                throw new RuntimeException('No se pudo guardar el formato.');
            }
            Database::ejecutar("UPDATE reins_solicitudes SET estado = 'autorizada', pdf = ?, sha256 = ? WHERE id = ?", [$nombre, hash('sha256', $pdf), (int) $s['id']]);
            \App\Core\FirmaAusencia::registrar('reinscripcion', (int) $s['id'], $revisorId, hash('sha256', $pdf));
            $pdo->commit();
            self::avisar($s, 'autorizada');
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Notificación en Traza FI y correo al alumno. Las observaciones se leen en la solicitud, no viajan en la notificación. */
    private static function avisar(array $s, string $estado): void
    {
        $de = $s['tipo'] === 'baja_temporal' ? 'baja temporal' : 'altas y bajas (' . $s['ambito_nombre'] . ')';
        [$titulo, $texto] = match ($estado) {
            'devuelta' => ['Tu solicitud de reinscripción volvió con observaciones', 'Tu solicitud de ' . $de . ' tiene observaciones. Léelas, corrígela y vuelve a enviarla.'],
            'autorizada' => ['Tu solicitud de reinscripción ya está firmada', 'Se autorizó y firmó tu solicitud de ' . $de . '. Revisa qué procede y descarga tu formato.'],
            default => ['Tu solicitud de reinscripción no se autorizó', 'Se revisó tu solicitud de ' . $de . ' y no se autorizó. Puedes ver el detalle en la solicitud.'],
        };
        $id = (int) $s['id'];
        $correo = (string) $s['alumno_email'];
        \App\Core\Despues::agregar(static fn() => \App\Modules\Notificaciones\Notificaciones::crear($correo, $titulo, $texto, 'reinscripciones/solicitudes/' . $id, 'reinscripciones', null, true));
    }

    private static function nuevoCodigo(): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $c = '';
            for ($i = 0; $i < 12; $i++) {
                $c .= $abc[random_int(0, strlen($abc) - 1)];
            }
        } while (Database::valor('SELECT 1 FROM reins_solicitudes WHERE codigo = ?', [$c]));
        return $c;
    }

    public static function carpeta(): string
    {
        $d = rtrim((string) \App\Core\App::config('archivos')['storage'], '/\\') . '/reinscripciones';
        if (!is_dir($d) && !mkdir($d, 0750, true) && !is_dir($d)) {
            throw new RuntimeException('No se pudo crear la carpeta de formatos de reinscripción.');
        }
        return $d;
    }

    public static function urlVerificacion(string $codigo): string
    {
        return rtrim((string) \App\Core\App::config('app.url_publica', 'https://fingenieria.mx'), '/') . '/reinscripciones/verificar/' . $codigo;
    }
}

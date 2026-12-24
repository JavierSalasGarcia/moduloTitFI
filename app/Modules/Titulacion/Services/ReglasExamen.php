<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Modules\Posgrado\PosgradoAccess;
use App\Modules\Titulacion\TitulacionAccess;
use RuntimeException;
use Throwable;

/**
 * Periodo para recibir solicitudes de examen y examen en línea, para el previo y el definitivo de licenciatura y de posgrado
 * (docs/EXAMENES_PERIODO_Y_MODALIDAD.md).
 *
 * El examen es presencial. En línea procede solo en circunstancias especiales y viene deshabilitado: se habilita para un trámite, con su
 * motivo, o para todos (p. ej. una contingencia sanitaria). Sin fechas guardadas, las solicitudes se reciben todo el año.
 */
final class ReglasExamen
{
    public const EXAMENES = ['previo' => 'Examen previo', 'definitivo' => 'Examen definitivo'];
    public const NIVELES = ['licenciatura' => 'Titulación de licenciatura', 'posgrado' => 'Obtención de grado (posgrado)'];
    private const SUBDIRECCION = ['subdireccion_academica', 'titular_de_la_subdireccion_academica'];
    private const CONTEXTO = 'exa_en_linea.motivo';

    // ------------------------------------------------------------------ quién configura

    /** La Subdirección Académica y la administración (los dos niveles). */
    public static function esSubdireccion(): bool
    {
        return TitulacionAccess::esSupervision() || (Auth::usuario() !== null && array_intersect(Auth::deptoClaves(), self::SUBDIRECCION) !== []);
    }

    /** Ve y cambia el periodo y la modalidad: Subdirección Académica y, de su nivel, Evaluación Profesional o Estudios Avanzados. */
    public static function puede(string $nivel): bool
    {
        if (Auth::usuario() === null) {
            return false;
        }
        if (self::esSubdireccion()) {
            return true;
        }
        return $nivel === 'posgrado' ? PosgradoAccess::esPersonalOperativo() || PosgradoAccess::puedeFirmarCoordinacion() : TitulacionAccess::esPersonal();
    }

    /** Condición de menú, licenciatura. */
    public static function menuLicenciatura(): bool
    {
        return self::puede('licenciatura');
    }

    /** Condición de menú, posgrado. */
    public static function menuPosgrado(): bool
    {
        return PosgradoAccess::publicado() && self::puede('posgrado');
    }

    /** Área a la que se le explica la situación para pedir el examen en línea. */
    public static function area(string $nivel): string
    {
        return $nivel === 'posgrado' ? 'la Coordinación de Estudios Avanzados' : 'el Departamento de Evaluación Profesional';
    }

    // ------------------------------------------------------------------ periodo

    private static function clave(string $nivel, string $examen, string $dato): string
    {
        return 'examenes_' . $nivel . '_' . $examen . '_' . $dato;
    }

    /** @return array{desde:string,hasta:string} vacíos si no hay periodo */
    public static function periodo(string $nivel, string $examen): array
    {
        return ['desde' => \ajuste(self::clave($nivel, $examen, 'desde')), 'hasta' => \ajuste(self::clave($nivel, $examen, 'hasta'))];
    }

    public static function abierto(string $nivel, string $examen, ?string $hoy = null): bool
    {
        $p = self::periodo($nivel, $examen);
        $hoy ??= date('Y-m-d');
        return $p['desde'] === '' || $p['hasta'] === '' || ($hoy >= $p['desde'] && $hoy <= $p['hasta']);
    }

    /** «Las solicitudes de examen previo se reciben del … al ….» o vacío si se reciben todo el año. */
    public static function textoPeriodo(string $nivel, string $examen): string
    {
        $p = self::periodo($nivel, $examen);
        if ($p['desde'] === '' || $p['hasta'] === '') {
            return '';
        }
        return 'Las solicitudes de ' . mb_strtolower(self::EXAMENES[$examen]) . ' se ' . (date('Y-m-d') > $p['hasta'] ? 'recibieron' : 'reciben')
            . ' del ' . Oficios::fecha($p['desde']) . ' al ' . Oficios::fecha($p['hasta']) . '.';
    }

    /** Motivo por el que hoy no puede enviarse la solicitud, o null si el periodo está abierto. */
    public static function errorPeriodo(string $nivel, string $examen): ?string
    {
        return self::abierto($nivel, $examen) ? null : self::textoPeriodo($nivel, $examen) . ' Fuera de esas fechas no puede enviarse la solicitud.';
    }

    /** Guarda el periodo; las dos fechas vacías lo quitan. */
    public static function guardarPeriodo(string $nivel, string $examen, string $desde, string $hasta): void
    {
        foreach ([$desde, $hasta] as $f) {
            $d = $f === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $f);
            if ($f !== '' && (!$d || $d->format('Y-m-d') !== $f)) {
                throw new RuntimeException(self::EXAMENES[$examen] . ': escribe fechas válidas.');
            }
        }
        if (($desde === '') !== ($hasta === '')) {
            throw new RuntimeException(self::EXAMENES[$examen] . ': indica las dos fechas del periodo, o deja las dos vacías para recibir solicitudes todo el año.');
        }
        if ($desde > $hasta) {
            throw new RuntimeException(self::EXAMENES[$examen] . ': la fecha de cierre debe ser igual o posterior a la de apertura.');
        }
        self::ajustar(self::clave($nivel, $examen, 'desde'), $desde, 'primer día para recibir solicitudes');
        self::ajustar(self::clave($nivel, $examen, 'hasta'), $hasta, 'último día para recibir solicitudes');
    }

    private static function ajustar(string $clave, string $valor, string $que): void
    {
        Database::ejecutar('INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$clave, $valor, 'Exámenes de titulación y de grado: ' . $que . '.']);
    }

    // ------------------------------------------------------------------ examen en línea

    /** ¿Está habilitado en línea para todos los trámites del nivel? */
    public static function general(string $nivel, string $examen): bool
    {
        return \ajuste(self::clave($nivel, $examen, 'en_linea'), '0') === '1';
    }

    public static function guardarGeneral(string $nivel, string $examen, bool $si): void
    {
        self::ajustar(self::clave($nivel, $examen, 'en_linea'), $si ? '1' : '0', 'examen en línea habilitado para todos');
    }

    /** ¿Puede elegirse en línea en este trámite? */
    public static function enLinea(string $nivel, string $examen, int $tramiteId): bool
    {
        if (self::general($nivel, $examen)) {
            return true;
        }
        try {
            return Database::valor('SELECT id FROM exa_en_linea WHERE nivel = ? AND tramite_id = ? AND examen = ? AND vocal_correo IS NULL AND retirado_en IS NULL LIMIT 1', [$nivel, $tramiteId, $examen]) !== false;
        } catch (Throwable) {
            return false;   // sin las migraciones 139 y 140, solo presencial
        }
    }

    public static function textoEnLinea(string $nivel): string
    {
        return 'El examen es presencial. En línea procede solo en circunstancias especiales, por ejemplo una pandemia, un paro o que alguien no pueda trasladarse: antes de solicitarlo, explica la situación en '
            . self::area($nivel) . ' para que habilite esa opción en tu trámite.';
    }

    public static function errorEnLinea(string $nivel): string
    {
        return 'El examen en línea no está habilitado en este trámite: primero hay que explicar la situación en ' . self::area($nivel) . '.';
    }

    /** Qué dice el reglamento, para quien habilita la opción. */
    public static function fundamento(string $nivel, string $examen): string
    {
        if ($examen === 'previo') {
            return 'El reglamento no menciona el examen previo: decide ' . self::area($nivel) . '.';
        }
        return $nivel === 'posgrado'
            ? 'Art. 67 Bis del Reglamento de los Estudios Avanzados: el examen de grado se realiza con la presencia física de los sinodales. Solo uno de los vocales puede participar por videoconferencia; lo pide por escrito y justificado al menos 10 días hábiles antes, lo aprueba la coordinación del programa y el presidente firma en su lugar.'
            : 'Art. 4 del Reglamento de Evaluación Profesional: puede sustentarse por videoconferencia, con interacción en tiempo real, cuando el jurado o el pasante no estén físicamente en el recinto.';
    }

    /** Trámites abiertos del nivel. @return array<int,array{id:int,folio:string,nombre:string}> */
    public static function tramites(string $nivel): array
    {
        $tabla = $nivel === 'posgrado' ? 'pos_tramites' : 'tit_tramites';
        return Database::todas("SELECT t.id, t.folio, u.nombre FROM $tabla t JOIN usuarios u ON u.id = t.alumno_id WHERE t.estado = 'abierto' ORDER BY u.nombre, t.folio");
    }

    /** Autorizaciones vigentes del nivel, con el motivo descifrado. */
    public static function autorizaciones(string $nivel): array
    {
        $tabla = $nivel === 'posgrado' ? 'pos_tramites' : 'tit_tramites';
        $filas = Database::todas("SELECT a.*, t.folio, t.estado, u.nombre, q.nombre AS autorizo FROM exa_en_linea a JOIN $tabla t ON t.id = a.tramite_id
            JOIN usuarios u ON u.id = t.alumno_id LEFT JOIN usuarios q ON q.id = a.autorizado_por WHERE a.nivel = ? AND a.retirado_en IS NULL ORDER BY a.id DESC", [$nivel]);
        foreach ($filas as &$f) {
            $f['motivo'] = (string) Cifrado::descifrar($f['motivo'], self::CONTEXTO);
        }
        return $filas;
    }

    /** Habilita en línea un examen de un trámite abierto; con $vocal (correo, nombre, plataforma, fecha de solicitud), solo a ese vocal. @return array{id:int,folio:string,nombre:string} */
    public static function autorizar(string $nivel, string $folio, string $examen, string $motivo, int $usuarioId, array $vocal = [null, null, null, null]): array
    {
        if (!isset(self::EXAMENES[$examen])) {
            throw new RuntimeException('Elige el examen: previo o definitivo.');
        }
        $motivo = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $motivo)), 0, 500);
        if (mb_strlen($motivo) < 10) {
            throw new RuntimeException('Escribe el motivo.');
        }
        $t = null;
        foreach (self::tramites($nivel) as $x) {
            if (strcasecmp((string) $x['folio'], $folio) === 0) {
                $t = $x;
            }
        }
        if ($t === null) {
            throw new RuntimeException('Elige un trámite abierto.');
        }
        if (Database::valor('SELECT id FROM exa_en_linea WHERE nivel = ? AND tramite_id = ? AND examen = ? AND retirado_en IS NULL', [$nivel, (int) $t['id'], $examen]) !== false) {
            throw new RuntimeException('Ese examen ya está habilitado en línea o con un vocal a distancia: retira primero esa autorización.');
        }
        Database::ejecutar('INSERT INTO exa_en_linea (nivel, tramite_id, examen, motivo, autorizado_por, vocal_correo, vocal_nombre, plataforma, solicitado_el) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$nivel, (int) $t['id'], $examen, Cifrado::cifrar($motivo, self::CONTEXTO), $usuarioId, ...array_values($vocal)]);
        return $t;
    }

    // ------------------------------------------------------------------ un vocal a distancia (examen de grado, Art. 67 Bis del REA)

    /** Vocales que pueden participar a distancia: propietarios de los sínodos ya propuestos, sin presidente ni secretario si ya se conocen.
     * @return array<int,array{clave:string,folio:string,egresado:string,nombre:string,correo:string,fecha:string,tramite:int}> */
    public static function vocales(): array
    {
        $r = [];
        foreach (self::tramites('posgrado') as $f) {
            if (Database::valor("SELECT id FROM pos_firmas WHERE tramite_id = ? AND documento = 'visto_bueno' AND estado <> 'cancelada' LIMIT 1", [(int) $f['id']]) === false) {
                continue;
            }
            $t = \App\Modules\Posgrado\PosgradoRepository::obtener((int) $f['id']);
            $hitos = \App\Modules\Posgrado\PosgradoRepository::hitos((int) $f['id']);
            if (!$t || isset($hitos['resultado'])) {
                continue;
            }
            $prog = $hitos['programacion']['datos'] ?? [];
            $sinodo = $t['datos']['sinodo'] ?? [];
            foreach (array_slice($sinodo['miembros'] ?? [], 0, 5, true) as $n => $m) {
                $correo = strtolower(trim((string) ($m['correo'] ?? '')));
                if ($correo === '' || trim((string) ($m['nombre'] ?? '')) === '' || (isset($prog['presidente']) && (int) $prog['presidente'] === $n) || (isset($prog['secretario']) && (int) $prog['secretario'] === $n)) {
                    continue;
                }
                $r[] = ['clave' => $f['folio'] . '|' . $correo, 'folio' => (string) $f['folio'], 'egresado' => (string) $f['nombre'], 'nombre' => trim((string) $m['nombre']), 'correo' => $correo,
                    'fecha' => (string) ($prog['fecha'] ?? $sinodo['fecha'] ?? ''), 'tramite' => (int) $f['id']];
            }
        }
        return $r;
    }

    /** Vocal autorizado a distancia en el examen de grado de un trámite, o null. */
    public static function vocal(int $tramiteId): ?array
    {
        try {
            return Database::una("SELECT vocal_correo AS correo, vocal_nombre AS nombre, plataforma, solicitado_el FROM exa_en_linea WHERE nivel = 'posgrado' AND tramite_id = ? AND examen = 'definitivo' AND vocal_correo IS NOT NULL AND retirado_en IS NULL LIMIT 1", [$tramiteId]) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /** ¿Caben los 10 días hábiles entre la solicitud escrita y el examen? */
    public static function vocalATiempo(string $solicitado, string $fechaExamen): bool
    {
        return $fechaExamen >= Calendario::agregarHabiles(new \DateTimeImmutable($solicitado), 10)->format('Y-m-d');
    }

    /** Lo que impide programar con el vocal a distancia autorizado. @return string[] */
    public static function problemasVocal(int $tramiteId, array $miembros, array $cargos, string $fecha): array
    {
        $v = self::vocal($tramiteId);
        if (!$v) {
            return [];
        }
        $n = null;
        foreach (array_slice($miembros, 0, 5, true) as $k => $m) {
            $n = strtolower(trim((string) ($m['correo'] ?? ''))) === $v['correo'] ? (int) $k : $n;
        }
        $retira = '; retira o cambia su autorización en «Periodo y modalidad de exámenes»';
        if ($n === null) {
            return [$v['nombre'] . ' está autorizado a distancia y ya no es propietario del sínodo' . $retira];
        }
        if (in_array($n, array_map('intval', array_intersect_key($cargos, ['presidente' => 1, 'secretario' => 1])), true)) {
            return [$v['nombre'] . ' está autorizado a distancia y le corresponde ser presidente o secretario: solo un vocal puede participar así (Art. 67 Bis del REA)' . $retira];
        }
        return self::vocalATiempo((string) $v['solicitado_el'], $fecha) ? []
            : ['entre la solicitud de ' . $v['nombre'] . ' para participar a distancia y el examen deben quedar 10 días hábiles (Art. 67 Bis del REA)'];
    }

    /** Autoriza a un vocal a participar a distancia. $clave es «folio|correo». @return array<string,mixed> el vocal elegido */
    public static function autorizarVocal(string $clave, string $plataforma, string $solicitado, string $motivo, int $usuarioId): array
    {
        $v = null;
        foreach (self::vocales() as $x) {
            $v = strcasecmp($x['clave'], trim($clave)) === 0 ? $x : $v;
        }
        if ($v === null) {
            throw new RuntimeException('Elige al vocal. Aparecen los propietarios de los sínodos ya propuestos; el presidente y el secretario no pueden participar a distancia.');
        }
        $plataforma = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $plataforma)), 0, 80);
        if ($plataforma === '') {
            throw new RuntimeException('Indica la plataforma de la videoconferencia.');
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $solicitado);
        if (!$d || $d->format('Y-m-d') !== $solicitado || $solicitado > date('Y-m-d')) {
            throw new RuntimeException('Indica la fecha en que el vocal entregó su solicitud por escrito.');
        }
        if ($v['fecha'] !== '' && !self::vocalATiempo($solicitado, $v['fecha'])) {
            throw new RuntimeException('El examen es el ' . Oficios::fecha($v['fecha']) . ': el vocal debía entregar su solicitud al menos 10 días hábiles antes (Art. 67 Bis del Reglamento de los Estudios Avanzados).');
        }
        self::autorizar('posgrado', $v['folio'], 'definitivo', $motivo, $usuarioId, [$v['correo'], mb_substr($v['nombre'], 0, 160), $plataforma, $solicitado]);
        return $v + ['plataforma' => $plataforma];
    }

    /** Retira la autorización. Una solicitud que ya se envió en línea no cambia. @return array<string,mixed>|null */
    public static function retirar(string $nivel, int $id, int $usuarioId): ?array
    {
        $a = Database::una('SELECT * FROM exa_en_linea WHERE id = ? AND nivel = ? AND retirado_en IS NULL', [$id, $nivel]);
        if ($a) {
            Database::ejecutar('UPDATE exa_en_linea SET retirado_por = ?, retirado_en = NOW() WHERE id = ?', [$usuarioId, $id]);
        }
        return $a ?: null;
    }

    // ------------------------------------------------------------------ redacción del lugar

    /** Lugar de un examen en línea, como se guarda y se muestra. */
    public static function lugarEnLinea(string $plataforma): string
    {
        return 'En línea (' . $plataforma . ')';
    }

    /** «en el Auditorio…» o «en línea (Microsoft Teams)», para usarlo dentro de una frase. */
    public static function en(string $lugar): string
    {
        return str_starts_with($lugar, 'En línea') ? 'en' . mb_substr($lugar, 2) : 'en ' . $lugar;
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\PlanHorario\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Titulacion\Catalogo;
use App\Modules\Titulacion\Services\Autoridades;
use App\Modules\Titulacion\Services\SubdireccionFirma;

/**
 * Plan horario (distribución horaria de actividades académicas) de los profesores con plaza PTC, TA, MT o IxM
 * (docs/PLAN_HORARIO.md). Cada profesor marca, por medias horas de lunes a sábado, a qué categoría dedica cada franja; el formato se imprime en PDF y se
 * firma en papel (profesor, la coordinación que él elige y la Subdirección Académica). No se envía a nadie para su aval.
 */
final class Horario
{
    public const PERIODO = '2027A';

    /** Categorías del formato de la Secretaría de Docencia, en su orden. */
    public const CATEGORIAS = [
        'DOC' => 'I. Docencia',
        'GAC' => 'II. Generación y aplicación del conocimiento',
        'TUT' => 'III. Tutoría de alumnos',
        'GA' => 'IV. Gestión académica',
        'FDP' => 'V. Formación profesional disciplinaria',
        'OA' => 'VI. Otras actividades',
    ];

    public const DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    public const INICIO = 7 * 60;      // 7:00
    public const FIN = 21 * 60;        // 21:00
    public const PASO = 30;

    /** Plazas (`profesores.categoria`) que llenan el plan horario; Asignatura y plaza vacía, no. */
    public const PLAZAS = ['ptc', 'tecnico_academico', 'medio_tiempo', 'ixm'];

    public static function franjas(): int
    {
        return intdiv(self::FIN - self::INICIO, self::PASO);
    }

    public static function hora(int $franja): string
    {
        $m = self::INICIO + $franja * self::PASO;
        return intdiv($m, 60) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Plaza de la cuenta (clave de `Profesores::CATEGORIAS`) según su ficha del directorio, o '' si no tiene. */
    public static function plaza(?int $usuarioId = null): string
    {
        $usuarioId ??= Auth::id();
        if (!$usuarioId) {
            return '';
        }
        try {
            return (string) (Database::valor('SELECT categoria FROM profesores WHERE usuario_id = ? AND categoria IS NOT NULL ORDER BY id LIMIT 1', [$usuarioId]) ?: '');
        } catch (\Throwable) {
            return '';
        }
    }

    /** ¿La cuenta llena plan horario? Plaza PTC, TA, MT o IxM (no Asignatura ni plaza vacía). */
    public static function disponible(?int $usuarioId = null): bool
    {
        return in_array(self::plaza($usuarioId), self::PLAZAS, true);
    }

    /** ¿La Subdirección Académica ya cerró el periodo? Cerrado, el profesor ya no puede cambiar su plan (sí descargarlo). */
    public static function cerrado(string $periodo = self::PERIODO): bool
    {
        try {
            return (bool) Database::valor('SELECT cerrado FROM plan_horario_periodos WHERE periodo = ?', [$periodo]);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function cerrar(bool $cerrar, string $periodo = self::PERIODO): void
    {
        Database::ejecutar(
            'INSERT INTO plan_horario_periodos (periodo, cerrado, cambiado_por) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE cerrado = VALUES(cerrado), cambiado_por = VALUES(cambiado_por)',
            [$periodo, $cerrar ? 1 : 0, Auth::id() ?: null]
        );
    }

    /** La Subdirección Académica (titular y su asistente) y Administración ven la distribución de todos los PTC. */
    public static function veTodos(): bool
    {
        if (!Auth::id()) {
            return false;
        }
        if (Auth::tieneRol('admin')) {
            return true;
        }
        try {
            return SubdireccionFirma::esSubdirector() || SubdireccionFirma::esAsistente();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Quién puede firmar como jefe del área académica: las coordinaciones de docencia de cada licenciatura y la Coordinación de
     * Estudios Avanzados, con la persona que hoy ocupa el cargo (Organización), si la hay.
     * @return array<string,array{cargo:string,persona:?array}>
     */
    public static function firmantes(): array
    {
        $lista = [];
        foreach (Catalogo::carreras() as $clave => $c) {
            $lista[$clave] = ['cargo' => 'Coordinación de Docencia de ' . $c['nombre'], 'persona' => Autoridades::coordinadorDocencia($clave)];
        }
        $lista['posgrado'] = ['cargo' => 'Coordinación de Estudios Avanzados',
            'persona' => Autoridades::titularDe((array) App::config('posgrado.departamentos', ['coordinacion_de_estudios_avanzados']))];
        return $lista;
    }

    public static function nombreConGrado(?array $p): string
    {
        if (!$p) {
            return '';
        }
        $g = trim((string) ($p['grado'] ?? ''));
        $n = trim((string) $p['nombre']);
        return $g !== '' && !str_starts_with(mb_strtolower($n), mb_strtolower($g)) ? $g . ' ' . $n : $n;
    }

    /** @return array{edificio:string,cubiculo:string,firmante:string,celdas:array<string,string>,nota:string,actualizado_en:?string} */
    public static function obtener(int $usuarioId, string $periodo = self::PERIODO): array
    {
        $f = Database::una('SELECT * FROM plan_horario WHERE usuario_id = ? AND periodo = ?', [$usuarioId, $periodo]);
        return [
            'edificio' => (string) ($f['edificio'] ?? ''),
            'cubiculo' => (string) ($f['cubiculo'] ?? ''),
            'firmante' => (string) ($f['firmante'] ?? ''),
            'celdas' => $f ? self::limpiarCeldas(json_decode((string) $f['celdas'], true) ?: []) : [],
            'nota' => (string) ($f['nota'] ?? ''),
            'actualizado_en' => $f['actualizado_en'] ?? null,
        ];
    }

    /** Solo claves «día-franja» válidas con una categoría conocida. @return array<string,string> */
    public static function limpiarCeldas(array $celdas): array
    {
        $limpio = [];
        $franjas = self::franjas();
        foreach ($celdas as $k => $v) {
            if (!is_string($v) || !isset(self::CATEGORIAS[$v]) || !preg_match('/^([0-5])-(\d{1,2})$/', (string) $k, $m) || (int) $m[2] >= $franjas) {
                continue;
            }
            $limpio[(int) $m[1] . '-' . (int) $m[2]] = $v;
        }
        return $limpio;
    }

    /** @throws \InvalidArgumentException */
    public static function guardar(int $usuarioId, string $edificio, string $cubiculo, string $firmante, array $celdas, string $nota): void
    {
        $edificio = mb_substr(trim(preg_replace('/\s+/u', ' ', $edificio) ?? ''), 0, 60);
        $cubiculo = mb_substr(trim(preg_replace('/\s+/u', ' ', $cubiculo) ?? ''), 0, 20);
        $nota = mb_substr(trim($nota), 0, 500);
        if ($firmante !== '' && !isset(self::firmantes()[$firmante])) {
            throw new \InvalidArgumentException('Elige quién firma tu plan horario.');
        }
        $celdas = self::limpiarCeldas($celdas);
        Database::ejecutar(
            'INSERT INTO plan_horario (usuario_id, periodo, edificio, cubiculo, firmante, celdas, nota) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE edificio = VALUES(edificio), cubiculo = VALUES(cubiculo), firmante = VALUES(firmante),
               celdas = VALUES(celdas), nota = VALUES(nota)',
            [$usuarioId, self::PERIODO, $edificio, $cubiculo, $firmante, json_encode($celdas, JSON_UNESCAPED_UNICODE), $nota]
        );
    }

    /** Horas por categoría, por día y en total. @return array{categorias:array<string,float>,dias:array<int,float>,total:float} */
    public static function totales(array $celdas): array
    {
        $cat = array_fill_keys(array_keys(self::CATEGORIAS), 0.0);
        $dias = array_fill(0, count(self::DIAS), 0.0);
        foreach ($celdas as $k => $v) {
            $d = (int) explode('-', (string) $k)[0];
            $cat[$v] += self::PASO / 60;
            $dias[$d] += self::PASO / 60;
        }
        return ['categorias' => $cat, 'dias' => $dias, 'total' => array_sum($dias)];
    }

    public static function horas(float $h): string
    {
        return rtrim(rtrim(number_format($h, 1, '.', ''), '0'), '.');
    }

    /** Todos los profesores con plaza PTC, TA, MT o IxM y cuenta y, si ya lo capturaron, su plan del periodo. */
    public static function lista(string $periodo = self::PERIODO): array
    {
        $filas = Database::todas(
            "SELECT u.id, u.nombre, u.grado, u.email, (SELECT categoria FROM profesores WHERE usuario_id = u.id AND categoria IS NOT NULL ORDER BY id LIMIT 1) AS plaza, h.edificio, h.cubiculo, h.firmante, h.celdas, h.actualizado_en
               FROM usuarios u
               LEFT JOIN plan_horario h ON h.usuario_id = u.id AND h.periodo = ?
              WHERE u.activo = 1 AND u.id IN (SELECT usuario_id FROM profesores WHERE categoria IN ('ptc', 'tecnico_academico', 'medio_tiempo', 'ixm') AND usuario_id IS NOT NULL)
              ORDER BY u.nombre",
            [$periodo]
        );
        foreach ($filas as &$f) {
            $f['celdas'] = $f['celdas'] !== null ? self::limpiarCeldas(json_decode((string) $f['celdas'], true) ?: []) : null;
            $f['totales'] = self::totales($f['celdas'] ?? []);
        }
        unset($f);
        return $filas;
    }
}

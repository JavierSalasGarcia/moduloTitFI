<?php
declare(strict_types=1);

namespace App\Modules\Metas\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;

/**
 * Metas del Plan de Desarrollo y su programación trimestral (docs/METAS_PLAN_DESARROLLO.md). Cada entrega programada se
 * ejecuta y registra a más tardar el día 19 del mes en que termina el trimestre (el 4.º, el 1 de diciembre), con un .zip de
 * evidencias que revisa el superior del puesto: pendiente → enviada → aceptada o con observaciones (que se vuelve a enviar).
 */
final class Metas
{
    public const ESTADOS = ['pendiente' => 'Pendiente', 'enviada' => 'Enviada, por revisar', 'aceptada' => 'Aceptada', 'observaciones' => 'Con observaciones'];
    public const MAX_ZIP = 50 * 1024 * 1024;
    public const INICIO = 2027;
    public const FIN = 2030;

    /** Trimestre (1-4) de una fecha. */
    public static function trimestre(?string $fecha = null): int
    {
        return intdiv((int) date('n', $fecha ? strtotime($fecha) : time()) - 1, 3) + 1;
    }

    /** Semestre en curso con la convención del desglose: A = T1-T2, B = T3-T4 (p. ej. «2027A»). */
    public static function semestreActual(): string
    {
        return date('Y') . (self::trimestre() <= 2 ? 'A' : 'B');
    }

    /** Semestres de la administración, para el filtro. @return string[] */
    public static function semestres(): array
    {
        $r = [];
        for ($a = self::INICIO; $a <= self::FIN; $a++) {
            $r[] = $a . 'A';
            $r[] = $a . 'B';
        }
        return $r;
    }

    public const TRIMESTRES = [1 => 'enero-marzo', 2 => 'abril-junio', 3 => 'julio-septiembre', 4 => 'octubre-diciembre'];

    /** «1.er trimestre de 2027 (enero-marzo)». */
    public static function nombreTrimestre(int $anio, int $t): string
    {
        return [1 => '1.er', 2 => '2.º', 3 => '3.er', 4 => '4.º'][$t] . ' trimestre de ' . $anio . ' (' . self::TRIMESTRES[$t] . ')';
    }

    /**
     * Qué ver, en un solo valor (`?ver=`): un trimestre «2027-T1», un semestre «2027A» (trimestres 1 y 2) o «2027B»
     * (3 y 4), un año «2027» o «todo». Sin valor: el trimestre en curso (o 2027-T1 si la administración aún no empieza).
     * @return array{tipo:string,valor:string}
     */
    public static function periodo(array $get): array
    {
        $v = (string) ($get['ver'] ?? '');
        if ($v === 'todo') {
            return ['tipo' => 'todo', 'valor' => ''];
        }
        if (preg_match('/^(\d{4})-T([1-4])$/', $v, $m) && (int) $m[1] >= self::INICIO && (int) $m[1] <= self::FIN) {
            return ['tipo' => 'trimestre', 'valor' => $v];
        }
        if (in_array($v, self::semestres(), true)) {
            return ['tipo' => 'semestre', 'valor' => $v];
        }
        if (preg_match('/^\d{4}$/', $v) && (int) $v >= self::INICIO && (int) $v <= self::FIN) {
            return ['tipo' => 'anio', 'valor' => $v];
        }
        $actual = date('Y') . '-T' . self::trimestre();
        if (strcmp($actual, self::INICIO . '-T1') < 0) {
            $actual = self::INICIO . '-T1';
        } elseif (strcmp($actual, self::FIN . '-T3') > 0) {
            $actual = self::FIN . '-T3';
        }
        return ['tipo' => 'trimestre', 'valor' => $actual];
    }

    /** Opciones del selector «Ver», agrupadas. @return array<string,array<string,string>> */
    public static function opcionesVer(): array
    {
        $tri = $sem = $anios = [];
        for ($a = self::INICIO; $a <= self::FIN; $a++) {
            foreach ([1, 2, 3, 4] as $t) {
                if ($a === self::FIN && $t === 4) {
                    break;
                }
                $tri[$a . '-T' . $t] = self::nombreTrimestre($a, $t);
            }
            $sem[$a . 'A'] = 'Primer semestre de ' . $a . ' (trimestres 1 y 2)';
            $sem[$a . 'B'] = 'Segundo semestre de ' . $a . ' (trimestres 3 y 4)';
            $anios[(string) $a] = 'Todo ' . $a;
        }
        return ['Por trimestre' => $tri, 'Por semestre' => $sem, 'Por año' => $anios, 'Completo' => ['todo' => 'Toda la administración 2027-2030']];
    }

    /** Texto del periodo elegido. */
    public static function nombrePeriodo(array $periodo): string
    {
        foreach (self::opcionesVer() as $grupo) {
            if (isset($grupo[$periodo['valor'] === '' ? 'todo' : $periodo['valor']])) {
                return $grupo[$periodo['valor'] === '' ? 'todo' : $periodo['valor']];
            }
        }
        return '';
    }

    private static function condicionPeriodo(array $periodo, array &$params): string
    {
        if ($periodo['tipo'] === 'trimestre') {
            $params[] = (int) substr($periodo['valor'], 0, 4);
            $params[] = (int) substr($periodo['valor'], -1);
            return ' AND p.anio = ? AND p.trimestre = ?';
        }
        if ($periodo['tipo'] === 'anio') {
            $params[] = (int) $periodo['valor'];
            return ' AND p.anio = ?';
        }
        if ($periodo['tipo'] === 'semestre') {
            $a = (int) substr($periodo['valor'], 0, 4);
            $params[] = $a;
            return substr($periodo['valor'], 4) === 'A' ? ' AND p.anio = ? AND p.trimestre IN (1, 2)' : ' AND p.anio = ? AND p.trimestre IN (3, 4)';
        }
        return '';
    }

    /**
     * Entregas programadas de esos puestos en el periodo, con su meta. `$soloArea` limita a las metas de un área del plan.
     * @param string[] $puestos
     */
    public static function entregas(array $puestos, array $periodo, ?string $soloArea = null): array
    {
        if (!$puestos) {
            return [];
        }
        $params = $puestos;
        $sql = 'SELECT p.*, a.puesto, a.rol, a.meta_id, a.actividades, a.meta_asignada, m.texto, m.objetivo, m.proyecto, m.revisar, m.nota,
                       m.area_plan, m.tipo AS tipo_meta, m.numero
                  FROM pdm_programacion p
                  JOIN pdm_asignaciones a ON a.id = p.asignacion_id
                  JOIN pdm_metas m ON m.id = a.meta_id
                 WHERE a.puesto IN (' . implode(',', array_fill(0, count($puestos), '?')) . ')';
        $sql .= self::condicionPeriodo($periodo, $params);
        if ($soloArea !== null) {
            $sql .= ' AND m.area_plan = ?';
            $params[] = $soloArea;
        }
        try {
            return Database::todas($sql . ' ORDER BY p.anio, p.trimestre, a.meta_id, a.puesto', $params);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Resumen por puesto: total de entregas del periodo, vencidas (fecha límite pasada), aceptadas, por revisar y con
     * observaciones. Avance = aceptadas / vencidas (lo que ya debía estar).
     * @param string[] $puestos
     */
    public static function tablero(array $puestos, array $periodo, ?string $soloArea = null): array
    {
        $hoy = date('Y-m-d');
        $r = [];
        foreach ($puestos as $p) {
            $r[$p] = ['puesto' => $p, 'total' => 0, 'vencidas' => 0, 'aceptada' => 0, 'enviada' => 0, 'observaciones' => 0, 'pendiente' => 0, 'atrasadas' => 0];
        }
        $vistas = [];
        foreach (self::entregas($puestos, $periodo, $soloArea) as $e) {
            $k = self::claveTarea($e);
            if (isset($vistas[$k])) {
                continue;   // misma tarea para varias metas: cuenta una vez
            }
            $vistas[$k] = true;
            $f = &$r[$e['puesto']];
            $f['total']++;
            $f[$e['estado']]++;
            if ($e['fecha_limite'] < $hoy) {
                $f['vencidas']++;
                if (in_array($e['estado'], ['pendiente', 'observaciones'], true)) {
                    $f['atrasadas']++;
                }
            }
            unset($f);
        }
        return array_values(array_filter($r, static fn(array $f): bool => $f['total'] > 0));
    }

    /** Avance de un puesto desglosado por meta (mismas columnas que el tablero; `meta` y `texto` en lugar de `puesto`). */
    public static function porMeta(string $puesto, array $periodo): array
    {
        $hoy = date('Y-m-d');
        $r = [];
        foreach (self::entregas([$puesto], $periodo) as $e) {
            $f = &$r[$e['meta_id']];
            $f ??= ['meta' => $e['meta_id'], 'texto' => (string) $e['texto'], 'total' => 0, 'vencidas' => 0, 'aceptada' => 0, 'enviada' => 0, 'observaciones' => 0, 'pendiente' => 0, 'atrasadas' => 0];
            $f['total']++;
            $f[$e['estado']]++;
            if ($e['fecha_limite'] < $hoy) {
                $f['vencidas']++;
                if (in_array($e['estado'], ['pendiente', 'observaciones'], true)) {
                    $f['atrasadas']++;
                }
            }
            unset($f);
        }
        return array_values($r);
    }

    public static function entrega(int $id): ?array
    {
        try {
            return Database::una(
                'SELECT p.*, a.puesto, a.rol, a.meta_id, a.actividades, a.meta_asignada, a.cantidad_total, m.texto, m.objetivo, m.eje, m.proyecto,
                        m.revisar, m.nota, m.area_plan, m.tipo AS tipo_meta, m.valores, m.holgura, m.medicion, m.numero
                   FROM pdm_programacion p JOIN pdm_asignaciones a ON a.id = p.asignacion_id JOIN pdm_metas m ON m.id = a.meta_id
                  WHERE p.id = ?',
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }
    }

    /** Texto en minúsculas, sin acentos ni signos, para comparar actividades. */
    public static function normal(string $t): string
    {
        $t = mb_strtolower($t);
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    /**
     * Clave de la tarea concreta de una entrega: mismo puesto, mismo trimestre y mismas actividades con la misma evidencia.
     * Dos metas con la misma clave (p. ej. PD02-03 y PD02-04) son una sola tarea: se muestran juntas y la evidencia se
     * sube y se revisa una vez para todas.
     */
    public static function claveTarea(array $e): string
    {
        $acts = json_decode((string) $e['actividades'], true) ?: [];
        $a = $acts ? implode('|', array_map(static fn($x) => self::normal((string) ($x['descripcion'] ?? '')) . '#' . self::normal((string) ($x['evidencia'] ?? '')), $acts)) : 'meta:' . $e['meta_id'];
        return $e['puesto'] . '|' . $e['anio'] . '-' . $e['trimestre'] . '|' . $a;
    }

    /** Clave de la tarea en el año (todos sus trimestres): puesto, año y actividades con su evidencia. */
    public static function claveAnual(array $e): string
    {
        $k = explode('|', self::claveTarea($e), 3);
        return $k[0] . '|' . (int) $e['anio'] . '|' . $k[2];
    }

    /** Entregas de la tarea en todo el año, ordenadas por trimestre y meta. */
    public static function delAnio(array $e): array
    {
        $r = [];
        foreach (Database::todas(
            'SELECT p.*, a.puesto, a.actividades, a.meta_id, a.rol, m.texto, m.revisar, m.nota FROM pdm_programacion p JOIN pdm_asignaciones a ON a.id = p.asignacion_id
               JOIN pdm_metas m ON m.id = a.meta_id WHERE a.puesto = ? AND p.anio = ? ORDER BY p.trimestre, a.meta_id',
            [$e['puesto'], (int) $e['anio']]) as $h) {
            if (self::claveAnual($h) === self::claveAnual($e)) {
                $r[] = $h;
            }
        }
        return $r;
    }

    /** Entregas de la misma tarea (incluida esta). */
    public static function hermanas(array $e): array
    {
        $r = [];
        foreach (Database::todas(
            'SELECT p.*, a.puesto, a.actividades, a.meta_id, m.texto FROM pdm_programacion p JOIN pdm_asignaciones a ON a.id = p.asignacion_id
               JOIN pdm_metas m ON m.id = a.meta_id WHERE a.puesto = ? AND p.anio = ? AND p.trimestre = ? ORDER BY a.meta_id',
            [$e['puesto'], (int) $e['anio'], (int) $e['trimestre']]) as $h) {
            if (self::claveTarea($h) === self::claveTarea($e)) {
                $r[] = $h;
            }
        }
        return $r ?: [$e];
    }

    /** Las demás asignaciones de la meta (para ver quién más participa). */
    public static function participantes(string $metaId): array
    {
        return Database::todas('SELECT id, puesto, rol FROM pdm_asignaciones WHERE meta_id = ? ORDER BY rol DESC, puesto', [$metaId]);
    }

    public static function asignacion(int $id): ?array
    {
        return Database::una(
            'SELECT a.*, m.texto, m.objetivo, m.revisar, m.nota, m.area_plan, m.tipo AS tipo_meta, m.valores FROM pdm_asignaciones a
               JOIN pdm_metas m ON m.id = a.meta_id WHERE a.id = ?',
            [$id]
        );
    }

    public static function programacionDe(int $asignacionId): array
    {
        return Database::todas('SELECT * FROM pdm_programacion WHERE asignacion_id = ? ORDER BY anio, trimestre', [$asignacionId]);
    }

    public static function bitacora(?int $asignacionId, ?int $programacionId = null): array
    {
        $ids = $asignacionId !== null
            ? array_map('intval', array_column(Database::todas('SELECT id FROM pdm_programacion WHERE asignacion_id = ?', [$asignacionId]), 'id'))
            : [(int) $programacionId];
        $sql = 'SELECT b.*, u.nombre FROM pdm_bitacora b LEFT JOIN usuarios u ON u.id = b.usuario_id WHERE ';
        $params = [];
        $cond = [];
        if ($asignacionId !== null) {
            $cond[] = 'b.asignacion_id = ?';
            $params[] = $asignacionId;
        }
        if ($ids) {
            $cond[] = 'b.programacion_id IN (' . implode(',', $ids) . ')';
        }
        return Database::todas($sql . implode(' OR ', $cond) . ' ORDER BY b.id DESC LIMIT 200', $params);
    }

    public static function registrar(?int $asignacionId, ?int $programacionId, string $accion, string $detalle): void
    {
        Database::ejecutar('INSERT INTO pdm_bitacora (asignacion_id, programacion_id, usuario_id, accion, detalle) VALUES (?, ?, ?, ?, ?)',
            [$asignacionId, $programacionId, Auth::id() ?: null, $accion, mb_substr($detalle, 0, 1000)]);
    }

    private static function carpeta(): string
    {
        return rtrim((string) App::config('archivos.storage'), '/\\') . DIRECTORY_SEPARATOR . 'metas';
    }

    /** Ruta absoluta del .zip guardado, solo si sigue dentro de storage/metas. */
    public static function rutaEvidencia(array $e): ?string
    {
        if (empty($e['evidencia_archivo'])) {
            return null;
        }
        $base = realpath(self::carpeta());
        $ruta = $base === false ? false : realpath($base . DIRECTORY_SEPARATOR . $e['evidencia_archivo']);
        return $ruta !== false && is_file($ruta) && str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) ? $ruta : null;
    }

    /**
     * Envía (o reenvía) la evidencia de una entrega. @param array $archivo entrada de $_FILES
     * @throws \InvalidArgumentException
     */
    public static function enviar(array $e, array $archivo, ?string $logrado, string $nota): void
    {
        if (!in_array($e['estado'], ['pendiente', 'observaciones', 'enviada'], true)) {
            throw new \InvalidArgumentException('Esta entrega ya fue aceptada.');
        }
        if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException(($archivo['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($archivo['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE
                ? 'El archivo pasa de 50 MB.' : 'Adjunta las evidencias en un solo archivo .zip.');
        }
        $tam = (int) $archivo['size'];
        if ($tam <= 0 || $tam > self::MAX_ZIP) {
            throw new \InvalidArgumentException('El archivo .zip debe pesar hasta 50 MB.');
        }
        $nombre = basename((string) $archivo['name']);
        $fh = fopen((string) $archivo['tmp_name'], 'rb');
        $firma = $fh ? fread($fh, 4) : '';
        if ($fh) {
            fclose($fh);
        }
        if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== 'zip' || !in_array($firma, ["PK\x03\x04", "PK\x05\x06"], true)) {
            throw new \InvalidArgumentException('Las evidencias van en un archivo .zip (comprime la carpeta antes de subirla).');
        }
        $valor = null;
        if ($logrado !== null && trim($logrado) !== '') {
            if (!is_numeric(str_replace(',', '.', trim($logrado)))) {
                throw new \InvalidArgumentException('Lo logrado debe ser un número.');
            }
            $valor = round((float) str_replace(',', '.', trim($logrado)), 2);
        }
        $dir = self::carpeta() . DIRECTORY_SEPARATOR . (int) $e['id'];
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo preparar la carpeta de evidencias.');
        }
        $relativo = (int) $e['id'] . '/' . bin2hex(random_bytes(12)) . '.zip';
        if (!move_uploaded_file((string) $archivo['tmp_name'], self::carpeta() . DIRECTORY_SEPARATOR . $relativo)) {
            throw new \RuntimeException('No se pudo guardar el archivo.');
        }
        // La misma evidencia cuenta para todas las metas de la tarea que aún no están aceptadas.
        $anteriores = [];
        foreach (self::hermanas($e) as $h) {
            if ($h['estado'] === 'aceptada') {
                continue;
            }
            if (!empty($h['evidencia_archivo'])) {
                $anteriores[$h['evidencia_archivo']] = $h;
            }
            Database::ejecutar(
                "UPDATE pdm_programacion SET estado = 'enviada', logrado = ?, nota_envio = ?, evidencia_archivo = ?, evidencia_nombre = ?, evidencia_tamano = ?,
                        enviada_por = ?, enviada_en = NOW() WHERE id = ?",
                [$valor, mb_substr(trim($nota), 0, 1000), $relativo, mb_substr($nombre, 0, 255), $tam, Auth::id(), (int) $h['id']]
            );
            self::registrar(null, (int) $h['id'], 'envio', 'Evidencia ' . $nombre . ' (' . round($tam / 1048576, 1) . ' MB)' . ($valor !== null ? '; logrado ' . $valor : '')
                . ((int) $h['id'] !== (int) $e['id'] ? ' (misma tarea que ' . $e['meta_id'] . ')' : ''));
        }
        foreach ($anteriores as $archivo => $h) {
            $ruta = self::rutaEvidencia($h);
            if ($ruta !== null && !Database::valor('SELECT 1 FROM pdm_programacion WHERE evidencia_archivo = ? LIMIT 1', [$archivo])) {
                @unlink($ruta);   // ya nadie la usa
            }
        }
    }

    /** Acepta o regresa con observaciones. @throws \InvalidArgumentException */
    public static function revisar(array $e, bool $acepta, string $observaciones): void
    {
        if ($e['estado'] !== 'enviada') {
            throw new \InvalidArgumentException('Solo se revisa una entrega enviada.');
        }
        $observaciones = trim($observaciones);
        if (!$acepta && $observaciones === '') {
            throw new \InvalidArgumentException('Escribe las observaciones para que sepan qué corregir.');
        }
        // Se revisa una vez para todas las metas de la tarea que comparten esta evidencia.
        foreach (self::hermanas($e) as $h) {
            if ($h['estado'] !== 'enviada' || (string) $h['evidencia_archivo'] !== (string) $e['evidencia_archivo']) {
                continue;
            }
            Database::ejecutar('UPDATE pdm_programacion SET estado = ?, revisada_por = ?, revisada_en = NOW(), observaciones = ? WHERE id = ?',
                [$acepta ? 'aceptada' : 'observaciones', Auth::id(), mb_substr($observaciones, 0, 2000), (int) $h['id']]);
            self::registrar(null, (int) $h['id'], $acepta ? 'aceptada' : 'observaciones', $observaciones);
        }
    }

    /**
     * Cambia la programación de una asignación: puesto responsable y, por trimestre, cantidad y fecha límite. Cada cambio
     * queda en la bitácora. @param array<int,array{cantidad:string,fecha_limite:string}> $filas por id de programación
     * @throws \InvalidArgumentException
     */
    public static function reprogramar(array $asig, string $puesto, array $filas): int
    {
        if (!isset(Puestos::PUESTOS[$puesto])) {
            throw new \InvalidArgumentException('Elige un puesto de la lista.');
        }
        $cambios = 0;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if ($puesto !== $asig['puesto']) {
                Database::ejecutar('UPDATE pdm_asignaciones SET puesto = ? WHERE id = ?', [$puesto, (int) $asig['id']]);
                self::registrar((int) $asig['id'], null, 'responsable', Puestos::nombre($asig['puesto']) . ' → ' . Puestos::nombre($puesto));
                $cambios++;
            }
            foreach (self::programacionDe((int) $asig['id']) as $p) {
                $f = $filas[(int) $p['id']] ?? null;
                if (!$f) {
                    continue;
                }
                $cant = trim((string) ($f['cantidad'] ?? ''));
                $cant = $cant === '' ? null : str_replace(',', '.', $cant);
                if ($cant !== null && !is_numeric($cant)) {
                    throw new \InvalidArgumentException('Las cantidades deben ser números.');
                }
                $fecha = (string) ($f['fecha_limite'] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !strtotime($fecha)) {
                    throw new \InvalidArgumentException('Revisa las fechas límite.');
                }
                $antes = [$p['cantidad'] === null ? null : (float) $p['cantidad'], $p['fecha_limite']];
                $despues = [$cant === null ? null : round((float) $cant, 2), $fecha];
                if ($antes !== $despues) {
                    Database::ejecutar('UPDATE pdm_programacion SET cantidad = ?, fecha_limite = ? WHERE id = ?', [$despues[0], $fecha, (int) $p['id']]);
                    self::registrar((int) $asig['id'], (int) $p['id'], 'programacion',
                        $p['anio'] . '-T' . $p['trimestre'] . ': cantidad ' . ($antes[0] ?? '—') . ' → ' . ($despues[0] ?? '—') . ', fecha límite ' . $antes[1] . ' → ' . $fecha);
                    $cambios++;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $cambios;
    }

    /** Cantidad con su unidad, legible. */
    public static function cantidad(array $p): string
    {
        if ($p['cantidad'] === null) {
            return '—';
        }
        $n = rtrim(rtrim(number_format((float) $p['cantidad'], 2, '.', ','), '0'), '.');
        return str_starts_with((string) $p['unidad'], '%') ? $n . ' %' : $n . ' ' . $p['unidad'];
    }
}

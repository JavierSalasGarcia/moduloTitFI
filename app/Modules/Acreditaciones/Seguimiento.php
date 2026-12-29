<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\{App, Auth, Database};
use App\Modules\Metas\Services\{Puestos, Tablero};

/**
 * Seguimiento continuo de cada criterio: encargados, evidencias y cortes semestrales.
 *
 * Periodos: «2027A» (febrero a julio) y «2027B» (agosto a enero). El corte de cada periodo vence dos meses
 * después de terminar las clases (acaban en junio y en diciembre): el 1 de agosto y el 1 de febrero. Un mes para
 * el cierre de calificaciones y otro para procesar los datos. La comisión del año N corre de febrero de N a enero de N+1 y cubre NA y NB.
 * Nadie valida lo suyo: valida quien tiene un papel superior y es otra persona.
 */
final class Seguimiento
{
    public const EXTENSIONES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip'];
    public const PAPELES = ['colaborador' => 'Colaborador', 'responsable' => 'Responsable', 'coordinador' => 'Coordinación', 'subdireccion' => 'Subdirección Académica', 'admin' => 'Administración', 'consulta' => 'Consulta'];
    private const RANGO = ['' => 0, 'colaborador' => 1, 'responsable' => 2, 'coordinador' => 3, 'subdireccion' => 4, 'admin' => 5];

    // ------------------------------------------------------------------ periodos
    public static function periodo(?string $fecha = null): string
    {
        $t = strtotime($fecha ?? date('Y-m-d'));
        $a = (int) date('Y', $t);
        $m = (int) date('n', $t);
        return $m === 1 ? ($a - 1) . 'B' : ($m <= 7 ? $a . 'A' : $a . 'B');
    }

    public static function valido(string $periodo): bool
    {
        return (bool) preg_match('/^20\d{2}[AB]$/D', $periodo);
    }

    public static function anterior(string $periodo): string
    {
        $a = (int) substr($periodo, 0, 4);
        return $periodo[4] === 'A' ? ($a - 1) . 'B' : $a . 'A';
    }

    /** Fecha límite del corte del periodo. */
    public static function vence(string $periodo): string
    {
        $a = (int) substr($periodo, 0, 4);
        return $periodo[4] === 'A' ? $a . '-08-01' : ($a + 1) . '-02-01';
    }

    public static function vencido(string $periodo): bool
    {
        return date('Y-m-d') > self::vence($periodo);
    }

    public static function anioDe(string $periodo): int
    {
        return (int) substr($periodo, 0, 4);
    }

    public static function nombrePeriodo(string $periodo): string
    {
        $a = self::anioDe($periodo);
        return $periodo[4] === 'A' ? "febrero a julio de $a" : "agosto de $a a enero de " . ($a + 1);
    }

    /** Año de comisión que corre hoy y el siguiente. @return int[] */
    public static function anios(): array
    {
        $a = self::anioDe(self::periodo());
        return [$a, $a + 1];
    }

    // ------------------------------------------------------------------ carreras y papeles
    public static function programa(int $id): ?array
    {
        foreach (Perfiles::programas() as $p) {
            if ($p['id'] === $id) {
                return $p;
            }
        }
        return null;
    }

    /** Perfiles de la carrera: el vigente y los que tiene en preparación. @return string[] */
    public static function perfilesDe(int $programaId): array
    {
        $a = Perfiles::asignaciones()[$programaId] ?? null;
        return $a ? array_values(array_filter(array_merge([$a['vigente']], $a['preparacion']))) : [];
    }

    public static function criterio(array $perfil, string $num): ?array
    {
        foreach ($perfil['estructura'] as $c) {
            foreach ($c['hijos'] as $h) {
                if ($h['num'] === $num) {
                    return $h + ['categoria' => $c['num'] . '. ' . $c['nombre']];
                }
            }
        }
        return null;
    }

    public static function esCoordinador(array $programa): bool
    {
        return (int) (Puestos::titular($programa['siglas'])['id'] ?? 0) === (int) Auth::id();
    }

    public static function esSubdireccion(): bool
    {
        return in_array('SA', Puestos::mios(), true);
    }

    /** Papel más alto de la sesión en el criterio: admin, subdireccion, coordinador, responsable, colaborador, consulta (Planeación y Dirección: ve, no actúa) o ''. */
    public static function papel(array $programa, string $perfil = '', string $criterio = '', int $anio = 0): string
    {
        if (Auth::tieneRol('admin')) {
            return 'admin';
        }
        if (self::esSubdireccion()) {
            return 'subdireccion';
        }
        if (self::esCoordinador($programa)) {
            return 'coordinador';
        }
        $sql = 'SELECT MAX(papel = "responsable") r, COUNT(*) n FROM acr_encargos WHERE programa_id = ? AND usuario_id = ?';
        $p = [$programa['id'], Auth::id()];
        if ($perfil !== '') {
            $sql .= ' AND perfil = ? AND criterio = ?';
            array_push($p, $perfil, $criterio);
        }
        if ($anio > 0) {
            $sql .= ' AND anio = ?';
            $p[] = $anio;
        }
        $f = Database::una($sql, $p);
        return !$f || (int) $f['n'] === 0 ? (Puestos::veTablero() ? 'consulta' : '') : ((int) $f['r'] === 1 ? 'responsable' : 'colaborador');
    }

    public static function rango(string $papel): int
    {
        return self::RANGO[$papel] ?? 0;
    }

    /** Puede revisar lo que hizo otra persona con el papel dado: papel superior (o Subdirección y administración entre sí) y nunca lo propio. */
    public static function puedeRevisar(string $miPapel, string $papelAutor, int $autorId): bool
    {
        if ($autorId === (int) Auth::id()) {
            return false;
        }
        $r = self::rango($miPapel);
        $e = self::rango($papelAutor);
        return $r > $e || ($e >= 4 && $r >= 4);
    }

    /**
     * Quién debe revisar lo que entregó una persona con ese papel, según puedeRevisar(): lo de un colaborador, el responsable del criterio
     * o, si no hay, la coordinación; lo del responsable, la coordinación; lo de la coordinación, la Subdirección Académica. @return int[]
     */
    public static function quienesRevisan(array $programa, string $perfil, string $criterio, int $anio, string $papelAutor, int $autorId): array
    {
        $e = self::rango($papelAutor);
        $niveles = [];
        if ($e < 2) {
            $niveles[] = array_map('intval', array_column(Database::todas('SELECT usuario_id FROM acr_encargos WHERE programa_id = ? AND perfil = ? AND criterio = ? AND anio = ? AND papel = "responsable"', [$programa['id'], $perfil, $criterio, $anio]), 'usuario_id'));
        }
        if ($e < 3) {
            $niveles[] = [(int) (Puestos::titular($programa['siglas'])['id'] ?? 0)];
        }
        $niveles[] = [(int) (Puestos::titular('SA')['id'] ?? 0)];
        foreach ($niveles as $ids) {
            if ($ids = array_values(array_diff(array_filter($ids), [$autorId]))) {
                return $ids;
            }
        }
        return [];
    }

    // ------------------------------------------------------------------ encargos
    /** @return array<string,list<array>> por criterio */
    public static function encargos(int $programaId, string $perfil, int $anio): array
    {
        $r = [];
        foreach (Database::todas('SELECT e.*, u.nombre, u.email FROM acr_encargos e JOIN usuarios u ON u.id = e.usuario_id WHERE e.programa_id = ? AND e.perfil = ? AND e.anio = ? ORDER BY e.papel = "responsable" DESC, u.nombre', [$programaId, $perfil, $anio]) as $f) {
            $r[(string) $f['criterio']][] = $f;
        }
        return $r;
    }

    public static function encargar(int $programaId, string $perfil, string $criterio, string $aspecto, int $usuarioId, string $papel, int $anio): void
    {
        if (!Database::valor('SELECT 1 FROM usuarios WHERE id = ? AND activo = 1', [$usuarioId])) {
            throw new \InvalidArgumentException('Elige a una persona de la lista.');
        }
        if ($papel === 'responsable') {
            $aspecto = '';
            $otro = Database::valor('SELECT usuario_id FROM acr_encargos WHERE programa_id = ? AND perfil = ? AND criterio = ? AND anio = ? AND papel = "responsable"', [$programaId, $perfil, $criterio, $anio]);
            if ($otro && (int) $otro !== $usuarioId) {
                throw new \InvalidArgumentException('El criterio ya tiene responsable. Retíralo antes de asignar a otra persona.');
            }
        }
        Database::ejecutar(
            'INSERT INTO acr_encargos (programa_id, perfil, criterio, aspecto, usuario_id, papel, anio, asignado_por) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE papel = VALUES(papel)',
            [$programaId, $perfil, $criterio, $aspecto, $usuarioId, $papel === 'responsable' ? 'responsable' : 'colaborador', $anio, Auth::id()]
        );
    }

    // ------------------------------------------------------------------ evidencias
    public static function carpeta(): string
    {
        return rtrim((string) App::config('archivos.storage'), '/\\') . DIRECTORY_SEPARATOR . 'acreditaciones';
    }

    /** @return list<array> */
    public static function evidencias(int $programaId, string $perfil, string $criterio, string $periodo): array
    {
        return Database::todas('SELECT v.*, u.nombre AS autor, r.nombre AS revisor FROM acr_evidencias v JOIN usuarios u ON u.id = v.subida_por LEFT JOIN usuarios r ON r.id = v.revisada_por WHERE v.programa_id = ? AND v.perfil = ? AND v.criterio = ? AND v.periodo = ? ORDER BY v.subida_en DESC, v.id DESC', [$programaId, $perfil, $criterio, $periodo]);
    }

    public static function subir(array $programa, array $perfil, string $criterio, string $aspecto, string $periodo, string $titulo, array $archivo, string $papel): void
    {
        $lim = $perfil['portal']['limites'] ?? [];
        $maxMb = (int) ($lim['evidencia_mb'] ?? 50);
        $maxNombre = (int) ($lim['nombre_archivo'] ?? 0);
        $titulo = trim($titulo);
        if (mb_strlen($titulo) < 5 || mb_strlen($titulo) > 160) {
            throw new \InvalidArgumentException('Describe la evidencia en una frase (de 5 a 160 caracteres).');
        }
        if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException(in_array($archivo['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? "El archivo pasa de $maxMb MB." : 'Adjunta el archivo de la evidencia.');
        }
        $tam = (int) $archivo['size'];
        if ($tam <= 0 || $tam > $maxMb * 1048576) {
            throw new \InvalidArgumentException("El archivo debe pesar hasta $maxMb MB, que es el límite del portal del organismo.");
        }
        $nombre = basename(str_replace('\\', '/', (string) $archivo['name']));
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSIONES, true)) {
            throw new \InvalidArgumentException('Tipos admitidos: ' . implode(', ', self::EXTENSIONES) . '.');
        }
        if ($maxNombre > 0 && mb_strlen($nombre) > $maxNombre) {
            throw new \InvalidArgumentException("El nombre del archivo tiene más de $maxNombre caracteres, y el portal del organismo no lo acepta. Acórtalo y vuelve a subirlo.");
        }
        $dir = self::carpeta() . DIRECTORY_SEPARATOR . (int) $programa['id'];
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo preparar la carpeta de evidencias.');
        }
        $relativo = (int) $programa['id'] . '/' . bin2hex(random_bytes(14)) . '.' . $ext;
        if (!move_uploaded_file((string) $archivo['tmp_name'], self::carpeta() . DIRECTORY_SEPARATOR . $relativo)) {
            throw new \RuntimeException('No se pudo guardar el archivo.');
        }
        Database::ejecutar(
            'INSERT INTO acr_evidencias (programa_id, perfil, criterio, aspecto, periodo, titulo, archivo, nombre_original, bytes, subida_por, papel, subida_en, extemporanea) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?)',
            [$programa['id'], $perfil['clave'], $criterio, $aspecto, $periodo, $titulo, $relativo, mb_substr($nombre, 0, 200), $tam, Auth::id(), $papel, self::vencido($periodo) ? 1 : 0]
        );
    }

    public static function evidencia(int $id): ?array
    {
        return Database::una('SELECT * FROM acr_evidencias WHERE id = ?', [$id]);
    }

    /** Ruta absoluta del archivo, solo si sigue dentro de la carpeta de evidencias. */
    public static function ruta(array $ev): ?string
    {
        $base = realpath(self::carpeta());
        $ruta = realpath(self::carpeta() . DIRECTORY_SEPARATOR . $ev['archivo']);
        return $base && $ruta && str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) && is_file($ruta) ? $ruta : null;
    }

    public static function revisar(array $ev, bool $aceptar, string $observacion): void
    {
        $observacion = trim($observacion);
        if (!$aceptar && mb_strlen($observacion) < 5) {
            throw new \InvalidArgumentException('Escribe qué debe corregirse.');
        }
        Database::ejecutar('UPDATE acr_evidencias SET estado = ?, revisada_por = ?, revisada_en = NOW(), observacion = ? WHERE id = ?', [$aceptar ? 'validada' : 'observada', Auth::id(), mb_substr($observacion, 0, 500), $ev['id']]);
    }

    // ------------------------------------------------------------------ cortes
    public static function corte(int $programaId, string $perfil, string $criterio, string $periodo): ?array
    {
        return Database::una('SELECT c.*, u.nombre AS autor, r.nombre AS revisor FROM acr_cortes c JOIN usuarios u ON u.id = c.cerrado_por LEFT JOIN usuarios r ON r.id = c.revisado_por WHERE c.programa_id = ? AND c.perfil = ? AND c.criterio = ? AND c.periodo = ?', [$programaId, $perfil, $criterio, $periodo]);
    }

    public static function cerrarCorte(int $programaId, string $perfil, string $criterio, string $periodo, string $nota, string $papel): void
    {
        $nota = trim($nota);
        if (mb_strlen($nota) < 20) {
            throw new \InvalidArgumentException('La nota del corte dice qué cambió y qué se encontró en el periodo (al menos 20 caracteres).');
        }
        $c = self::corte($programaId, $perfil, $criterio, $periodo);
        if ($c && $c['estado'] === 'validado') {
            throw new \InvalidArgumentException('Este corte ya fue validado.');
        }
        Database::ejecutar(
            'INSERT INTO acr_cortes (programa_id, perfil, criterio, periodo, nota, estado, cerrado_por, cerrado_papel, cerrado_en, extemporaneo) VALUES (?,?,?,?,?,"cerrado",?,?,NOW(),?)
             ON DUPLICATE KEY UPDATE nota = VALUES(nota), estado = "cerrado", cerrado_por = VALUES(cerrado_por), cerrado_papel = VALUES(cerrado_papel), cerrado_en = NOW(), extemporaneo = VALUES(extemporaneo), revisado_por = NULL, revisado_en = NULL, observacion = ""',
            [$programaId, $perfil, $criterio, $periodo, $nota, Auth::id(), $papel, self::vencido($periodo) ? 1 : 0]
        );
    }

    public static function revisarCorte(array $corte, bool $aceptar, string $observacion): void
    {
        $observacion = trim($observacion);
        if (!$aceptar && mb_strlen($observacion) < 5) {
            throw new \InvalidArgumentException('Escribe qué debe corregirse.');
        }
        if ($aceptar && Database::valor('SELECT 1 FROM acr_evidencias WHERE programa_id = ? AND perfil = ? AND criterio = ? AND periodo = ? AND estado = "subida" LIMIT 1', [$corte['programa_id'], $corte['perfil'], $corte['criterio'], $corte['periodo']])) {
            throw new \InvalidArgumentException('Hay evidencias del periodo sin revisar. Revísalas antes de validar el corte.');
        }
        Database::ejecutar('UPDATE acr_cortes SET estado = ?, revisado_por = ?, revisado_en = NOW(), observacion = ? WHERE id = ?', [$aceptar ? 'validado' : 'observado', Auth::id(), mb_substr($observacion, 0, 500), $corte['id']]);
    }

    // ------------------------------------------------------------------ tablero
    /**
     * Estado de cada criterio del perfil en el periodo. Semáforo: verde (corte validado), azul (cerrado, por validar),
     * ámbar (en plazo), rojo (vencido sin cerrar u observado) y gris (sin responsable).
     * @return array<string,array{encargados:list<array>,total:int,validadas:int,pendientes:int,corte:string,extemporaneo:bool,semaforo:string}>
     */
    public static function tablero(int $programaId, array $perfil, string $periodo): array
    {
        $enc = self::encargos($programaId, $perfil['clave'], self::anioDe($periodo));
        $ev = [];
        foreach (Database::todas('SELECT criterio, COUNT(*) n, SUM(estado = "validada") v, SUM(estado = "subida") p FROM acr_evidencias WHERE programa_id = ? AND perfil = ? AND periodo = ? GROUP BY criterio', [$programaId, $perfil['clave'], $periodo]) as $f) {
            $ev[(string) $f['criterio']] = $f;
        }
        $co = [];
        foreach (Database::todas('SELECT criterio, estado, extemporaneo FROM acr_cortes WHERE programa_id = ? AND perfil = ? AND periodo = ?', [$programaId, $perfil['clave'], $periodo]) as $f) {
            $co[(string) $f['criterio']] = $f;
        }
        $r = [];
        foreach ($perfil['estructura'] as $c) {
            foreach ($c['hijos'] as $h) {
                $k = $h['num'];
                $corte = (string) ($co[$k]['estado'] ?? '');
                $tieneResp = (bool) array_filter($enc[$k] ?? [], static fn(array $e): bool => $e['papel'] === 'responsable');
                $sem = $corte === 'validado' ? 'verde' : ($corte === 'cerrado' ? 'azul' : ($corte === 'observado' || self::vencido($periodo) ? 'rojo' : ($tieneResp ? 'ambar' : 'gris')));
                $r[$k] = ['encargados' => $enc[$k] ?? [], 'total' => (int) ($ev[$k]['n'] ?? 0), 'validadas' => (int) ($ev[$k]['v'] ?? 0), 'pendientes' => (int) ($ev[$k]['p'] ?? 0), 'corte' => $corte, 'extemporaneo' => !empty($co[$k]['extemporaneo']), 'semaforo' => $sem];
            }
        }
        return $r;
    }

    /**
     * Avance de cada carrera y organismo en el periodo, para el tablero general. El avance son los cortes validados entre los
     * criterios del organismo. El semáforo (90 / 70) se aplica cuando el corte ya venció; antes, el avance se muestra «en plazo».
     * @return list<array<string,mixed>>
     */
    public static function general(string $periodo): array
    {
        $asig = Perfiles::asignaciones();
        $r = [];
        foreach (Perfiles::programas() as $p) {
            $claves = self::perfilesDe($p['id']);
            $r[$p['id']] = ['programa' => $p, 'vence' => (string) ($asig[$p['id']]['vence'] ?? ''), 'perfiles' => []];
            foreach ($claves as $clave) {
                $perfil = Perfiles::uno($clave);
                if (!$perfil) {
                    continue;
                }
                $t = self::tablero($p['id'], $perfil, $periodo);
                $n = count($t);
                $f = ['perfil' => $perfil, 'preparacion' => $clave !== ($asig[$p['id']]['vigente'] ?? ''), 'criterios' => $n, 'responsable' => 0, 'validados' => 0, 'cerrados' => 0,
                    'evidencias' => 0, 'validadas' => 0, 'colores' => array_fill_keys(['verde', 'azul', 'ambar', 'rojo', 'gris'], 0)];
                foreach ($t as $c) {
                    $f['responsable'] += array_filter($c['encargados'], static fn(array $e): bool => $e['papel'] === 'responsable') ? 1 : 0;
                    $f['validados'] += $c['corte'] === 'validado' ? 1 : 0;
                    $f['cerrados'] += $c['corte'] === 'cerrado' ? 1 : 0;
                    $f['evidencias'] += $c['total'];
                    $f['validadas'] += $c['validadas'];
                    $f['colores'][$c['semaforo']]++;
                }
                $f['pct'] = $n ? (int) round(100 * $f['validados'] / $n) : 0;
                $f['pct_responsable'] = $n ? (int) round(100 * $f['responsable'] / $n) : 0;
                $f['color'] = self::vencido($periodo) ? Tablero::color($f['pct']) : 'gris';
                $r[$p['id']]['perfiles'][] = $f;
            }
        }
        return array_values($r);
    }

    /** Encargos de la sesión en el año de comisión que corre y en el siguiente. @return list<array> */
    public static function mios(): array
    {
        [$a, $b] = self::anios();
        return Database::todas('SELECT e.*, p.nombre AS programa, p.siglas FROM acr_encargos e JOIN programas p ON p.id = e.programa_id WHERE e.usuario_id = ? AND e.anio IN (?, ?) ORDER BY e.anio, p.nombre, e.perfil, e.criterio', [Auth::id(), $a, $b]);
    }

    /** Carreras cuyo tablero puede ver la sesión. @return list<array> */
    /**
     * Quién entra al módulo: todo el profesorado (decisión del Subdirector Académico, 2026-12-23), para que consulte el
     * catálogo y se postule, además del personal con otro papel. El alumnado no lo ve. El tablero de cada carrera, sus
     * evidencias y sus cortes siguen siendo solo de quien participa (programasVisibles y papel).
     */
    public static function puedeEntrar(): bool
    {
        if (Puestos::veTablero()) {   // administración, Subdirección Académica, Planeación y Dirección
            return true;
        }
        if (array_diff(Auth::roles(), ['alumno', ''])) {
            return true;
        }
        foreach (Perfiles::programas() as $p) {
            if (self::esCoordinador($p)) {
                return true;
            }
        }
        return (bool) Database::valor('SELECT 1 FROM acr_encargos WHERE usuario_id = ? LIMIT 1', [Auth::id()]);
    }

    public static function programasVisibles(): array
    {
        $todo = Puestos::veTablero();   // Planeación y Dirección entran solo de consulta
        $con = array_map('intval', array_column(Database::todas('SELECT DISTINCT programa_id FROM acr_encargos WHERE usuario_id = ?', [Auth::id()]), 'programa_id'));
        return array_values(array_filter(Perfiles::programas(), static fn(array $p): bool => $todo || in_array($p['id'], $con, true) || self::esCoordinador($p)));
    }
}

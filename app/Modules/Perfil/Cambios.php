<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Profesores;
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Titulacion\Services\SubdireccionFirma;
use InvalidArgumentException;

/**
 * Cambios a datos de perfil ya capturados. El alumnado y el profesorado los capturan una sola vez; después piden el cambio
 * y lo valida la Administración o la Subdirección Académica (basta una de las dos). El semestre no pasa por aquí: cada
 * estudiante lo actualiza. Lo solicitado y su motivo se guardan cifrados.
 */
final class Cambios
{
    public const CAMPOS = ['grado' => 'Grado académico', 'genero' => 'Género', 'programa_id' => 'Carrera o programa',
        'categoria' => 'Categoría', 'num_empleado' => 'Número de empleado', 'programas' => 'Programas donde imparte',
        'snii_tiene' => 'SNII', 'snii_nivel' => 'Nivel del SNII', 'snii_inicio' => 'SNII: inicio de vigencia', 'snii_fin' => 'SNII: fin de vigencia',
        'prodep_tiene' => 'Perfil deseable PRODEP', 'prodep_inicio' => 'PRODEP: inicio de vigencia', 'prodep_fin' => 'PRODEP: fin de vigencia'];

    private const GENEROS = ['masculino' => 'Masculino', 'femenino' => 'Femenino', 'no_binario' => 'No binario'];

    public static function puedeValidar(): bool
    {
        return Auth::usuario() !== null && !isset($_SESSION['impersonador']) && (Auth::rol() === 'admin' || SubdireccionFirma::esSubdirector());
    }

    /** Valores vigentes de los datos de una cuenta (los que esa persona captura según sea alumno o profesor). */
    public static function actuales(int $usuarioId, string $tipo): array
    {
        $u = Database::una('SELECT grado, genero, programa_id FROM usuarios WHERE id = ?', [$usuarioId]) ?? [];
        $ficha = $tipo === 'profesor' ? Profesores::deUsuario($usuarioId) : null;
        $r = [
            'grado' => (string) (($u['grado'] ?? '') ?: ($ficha['grado'] ?? '')),
            'genero' => (string) ($u['genero'] ?? ''),
        ];
        if ($tipo === 'alumno') {
            $r['programa_id'] = (string) ($u['programa_id'] ?? '');
        } else {
            if ($ficha !== null) {
                $r['categoria'] = (string) ($ficha['categoria'] ?? '');
                $r['num_empleado'] = (string) ($ficha['num_empleado'] ?? '');
            }
            $r['programas'] = array_map('intval', array_column(Database::todas(
                'SELECT DISTINCT programa_id FROM programa_profesores WHERE usuario_id = ? AND activo = 1 AND (fecha_fin IS NULL OR fecha_fin >= CURDATE()) ORDER BY programa_id',
                [$usuarioId]
            ), 'programa_id'));
            $r += Reconocimientos::planos($usuarioId);
        }
        return $r;
    }

    public static function pendienteDe(int $usuarioId): ?array
    {
        try {
            $f = Database::una("SELECT * FROM perfil_cambios WHERE usuario_id = ? AND estado = 'pendiente' ORDER BY id DESC LIMIT 1", [$usuarioId]);
        } catch (\Throwable) {
            return null;
        }
        return $f ? self::abrir($f) : null;
    }

    /** Registra la solicitud de la persona en sesión con lo que difiere de lo vigente y avisa a quienes validan. */
    public static function solicitar(array $in): void
    {
        $tipo = DatosRequeridos::tipo() ?? throw new InvalidArgumentException('Tu cuenta no necesita solicitar cambios.');
        $id = Auth::id();
        if (self::pendienteDe($id)) {
            throw new InvalidArgumentException('Ya tienes un cambio esperando validación.');
        }
        $texto = static fn(string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $motivo = mb_substr($texto('motivo'), 0, 500);
        if ($motivo === '') {
            throw new InvalidArgumentException('Explica el motivo del cambio.');
        }
        $actual = self::actuales($id, $tipo);
        $nuevo = [];
        foreach ($actual as $k => $v) {
            if ($k === 'programas') {
                $validos = array_map('intval', array_column(Database::todas('SELECT id FROM programas'), 'id'));
                $p = array_values(array_intersect($validos, array_map('intval', (array) ($in['programas'] ?? []))));
                sort($p);
                if ($p && $p !== $v) {
                    $nuevo[$k] = $p;
                }
                continue;
            }
            $x = $texto($k);
            if ($x !== '' && $x !== $v) {
                self::validar($k, $x);
                $nuevo[$k] = $x;
            }
        }
        if (!$nuevo) {
            throw new InvalidArgumentException('No cambiaste ningún dato.');
        }
        Database::ejecutar(
            'INSERT INTO perfil_cambios (usuario_id, datos, motivo, creado_en) VALUES (?, ?, ?, NOW())',
            [$id, Cifrado::cifrar((string) json_encode($nuevo), 'perfil_cambios.datos#' . $id), Cifrado::cifrar($motivo, 'perfil_cambios.motivo#' . $id)]
        );
        Audit::record('perfil::cambio_solicitado', 'correcto', implode(', ', array_keys($nuevo)));
        $nombre = (string) (Auth::usuario()['nombre'] ?? '');
        foreach (self::correosValidadores() as $correo) {
            Notificaciones::crear($correo, 'Cambio de perfil por validar', $nombre . ' pidió cambiar datos de su perfil. Revísalo en Mi perfil → Cambios por validar.', 'perfil/cambios', 'perfil');
        }
    }

    private static function validar(string $campo, string $valor): void
    {
        $ok = match ($campo) {
            'grado' => mb_strlen($valor) <= 30,
            'genero' => isset(self::GENEROS[$valor]),
            'programa_id' => ctype_digit($valor) && (bool) Database::valor('SELECT 1 FROM programas WHERE id = ?', [(int) $valor]),
            'categoria' => isset(Profesores::CATEGORIAS[$valor]),
            'num_empleado' => (bool) preg_match('/^\d{1,12}$/D', $valor),
            default => (str_starts_with($campo, 'snii_') || str_starts_with($campo, 'prodep_')) && Reconocimientos::validarCampo($campo, $valor),
        };
        if (!$ok) {
            throw new InvalidArgumentException('Revisa «' . self::CAMPOS[$campo] . '».');
        }
    }

    /** Aprueba (y aplica) o rechaza una solicitud pendiente. */
    public static function resolver(int $cambioId, bool $aprobar, string $nota): void
    {
        if (!self::puedeValidar()) {
            throw new InvalidArgumentException('No puedes validar cambios de perfil.');
        }
        $f = Database::una("SELECT * FROM perfil_cambios WHERE id = ? AND estado = 'pendiente'", [$cambioId]);
        if (!$f) {
            throw new InvalidArgumentException('Esa solicitud ya se atendió.');
        }
        $uid = (int) $f['usuario_id'];
        if ($uid === Auth::id()) {
            throw new InvalidArgumentException('No puedes validar tu propio cambio.');
        }
        $nota = mb_substr(trim($nota), 0, 500);
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) {
            $pdo->beginTransaction();
        }
        try {
            if ($aprobar) {
                self::aplicar($uid, self::abrir($f)['datos']);
            }
            Database::ejecutar(
                "UPDATE perfil_cambios SET estado = ?, resuelto_por = ?, resuelto_en = NOW(), nota = ? WHERE id = ? AND estado = 'pendiente'",
                [$aprobar ? 'aprobado' : 'rechazado', Auth::id(), $nota !== '' ? $nota : null, $cambioId]
            );
            if ($propia) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        Audit::record('perfil::cambio_resuelto', 'correcto', ($aprobar ? 'aprobado ' : 'rechazado ') . $cambioId);
        $correo = (string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$uid]);
        Notificaciones::crear($correo, $aprobar ? 'Se aprobó tu cambio de perfil' : 'No se aprobó tu cambio de perfil',
            ($aprobar ? 'Tus datos ya están actualizados.' : 'Tus datos siguen como estaban.') . ($nota !== '' ? ' Comentario: ' . $nota : ''), 'perfil', 'perfil');
    }

    private static function aplicar(int $uid, array $nuevo): void
    {
        if (!$nuevo) {
            throw new InvalidArgumentException('No se pudo leer lo solicitado.');
        }
        $tipo = self::tipoDe($uid, $nuevo);
        $actual = self::actuales($uid, $tipo);
        $recon = [];
        foreach (Reconocimientos::de($uid) as $r => $d) {
            $pedido = [];
            foreach (Reconocimientos::campos($r) as $c) {
                if (isset($nuevo[$r . '_' . $c])) {
                    $pedido[$c] = (string) $nuevo[$r . '_' . $c];
                }
            }
            if (!$pedido) {
                continue;
            }
            $d = $pedido + $d;
            // Lo que quede a medias (p. ej. «sí» sin fechas) se le pide completar a la persona.
            $recon[$r] = $d['tiene'] === 'no' ? ['tiene' => 'no'] : $d;
        }
        Reconocimientos::guardar($uid, $recon);
        if (array_intersect_key($nuevo, array_flip(['grado', 'genero', 'categoria', 'num_empleado']))) {
            Profesores::guardarDatos($uid, $nuevo['grado'] ?? $actual['grado'], $nuevo['genero'] ?? $actual['genero'],
                $nuevo['num_empleado'] ?? $actual['num_empleado'] ?? '', $nuevo['categoria'] ?? $actual['categoria'] ?? '');
        }
        if (isset($nuevo['programa_id'])) {
            Database::ejecutar('UPDATE usuarios SET programa_id = ? WHERE id = ?', [(int) $nuevo['programa_id'], $uid]);
        }
        if (!empty($nuevo['programas'])) {
            $p = array_map('intval', $nuevo['programas']);
            $marcas = implode(',', array_fill(0, count($p), '?'));
            Database::ejecutar("UPDATE programa_profesores SET activo = 0, fecha_fin = CURDATE() WHERE usuario_id = ? AND activo = 1 AND programa_id NOT IN ($marcas)", [$uid, ...$p]);
            foreach ($p as $pid) {
                if (!Database::valor('SELECT 1 FROM programa_profesores WHERE usuario_id = ? AND programa_id = ? AND activo = 1', [$uid, $pid])) {
                    Database::ejecutar(
                        "INSERT INTO programa_profesores (programa_id, usuario_id, tipo_vinculo, fecha_inicio, activo, observaciones)
                         VALUES (?, ?, 'docente', CURDATE(), 1, 'Cambio de perfil validado')
                         ON DUPLICATE KEY UPDATE activo = 1, fecha_fin = NULL",
                        [$pid, $uid]
                    );
                }
            }
        }
    }

    /** Solicitudes para la pantalla de validación, con lo vigente y lo pedido ya en texto. */
    public static function listado(string $estado = 'pendiente', int $limite = 100): array
    {
        $filas = Database::todas(
            'SELECT c.*, u.nombre, u.email, r.nombre AS resolvio FROM perfil_cambios c JOIN usuarios u ON u.id = c.usuario_id
             LEFT JOIN usuarios r ON r.id = c.resuelto_por WHERE ' . ($estado === 'pendiente' ? "c.estado = 'pendiente' ORDER BY c.id" : "c.estado <> 'pendiente' ORDER BY c.resuelto_en DESC")
            . ' LIMIT ' . max(1, $limite)
        );
        return array_map(static function (array $f): array {
            $f = self::abrir($f);
            $tipo = self::tipoDe((int) $f['usuario_id'], $f['datos']);
            $actual = self::actuales((int) $f['usuario_id'], $tipo);
            $f['lineas'] = [];
            foreach ($f['datos'] as $k => $v) {
                $f['lineas'][] = ['campo' => self::CAMPOS[$k] ?? $k, 'actual' => self::texto($k, $actual[$k] ?? ''), 'nuevo' => self::texto($k, $v)];
            }
            return $f;
        }, $filas);
    }

    /** Con qué juego de datos se compara una solicitud. */
    private static function tipoDe(int $usuarioId, array $nuevo): string
    {
        if (isset($nuevo['programa_id'])) {
            return 'alumno';
        }
        foreach (array_keys($nuevo) as $k) {
            if ($k === 'programas' || str_starts_with($k, 'snii_') || str_starts_with($k, 'prodep_')) {
                return 'profesor';
            }
        }
        return Profesores::deUsuario($usuarioId) || \App\Core\AccessControl::user($usuarioId)['rol'] === 'profesor' ? 'profesor' : 'alumno';
    }

    private static function texto(string $campo, mixed $valor): string
    {
        if ($valor === '' || $valor === []) {
            return '—';
        }
        $programa = static fn($id): string => (string) Database::valor("SELECT CONCAT(siglas, ' · ', nombre) FROM programas WHERE id = ?", [(int) $id]);
        if (str_ends_with($campo, '_tiene')) {
            return $valor === 'si' ? 'Sí' : 'No';
        }
        if (str_ends_with($campo, '_inicio') || str_ends_with($campo, '_fin')) {
            return fecha_corta((string) $valor);
        }
        if ($campo === 'snii_nivel') {
            return Reconocimientos::NIVELES[$valor] ?? (string) $valor;
        }
        return match ($campo) {
            'genero' => self::GENEROS[$valor] ?? (string) $valor,
            'categoria' => Profesores::CATEGORIAS[$valor] ?? (string) $valor,
            'programa_id' => $programa($valor),
            'programas' => implode(', ', array_map($programa, (array) $valor)),
            default => (string) $valor,
        };
    }

    private static function abrir(array $f): array
    {
        $uid = (int) $f['usuario_id'];
        try {
            $f['datos'] = json_decode((string) Cifrado::descifrar((string) $f['datos'], 'perfil_cambios.datos#' . $uid), true) ?: [];
            $f['motivo'] = (string) Cifrado::descifrar((string) $f['motivo'], 'perfil_cambios.motivo#' . $uid);
        } catch (\Throwable $e) {
            error_log('Cambio de perfil ilegible ' . (int) $f['id'] . ': ' . $e->getMessage());
            $f['datos'] = [];
            $f['motivo'] = '(no se pudo leer)';
        }
        return $f;
    }

    /** @return string[] administradores activos y el titular de la Subdirección Académica. */
    private static function correosValidadores(): array
    {
        $r = array_column(Database::todas("SELECT email FROM usuarios WHERE rol = 'admin' AND activo = 1"), 'email');
        $r[] = SubdireccionFirma::correoSubdirector();
        return array_values(array_unique(array_filter(array_map(static fn($c): string => strtolower(trim((string) $c)), $r))));
    }

    /** Proveedor `pendientes` del módulo: aviso de firma UAEMéx y, para quien valida, los cambios en espera. */
    public static function pendientes(): array
    {
        $r = FirmaUaemex::pendientes();
        if (!self::puedeValidar()) {
            return $r;
        }
        foreach (Database::todas("SELECT c.creado_en, u.nombre FROM perfil_cambios c JOIN usuarios u ON u.id = c.usuario_id WHERE c.estado = 'pendiente' ORDER BY c.id") as $f) {
            $r[] = ['tipo' => 'Validar', 'texto' => 'Cambio de perfil de ' . $f['nombre'], 'enlace' => 'perfil/cambios', 'fecha' => $f['creado_en']];
        }
        return $r;
    }
}

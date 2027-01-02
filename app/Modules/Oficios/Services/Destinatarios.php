<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\Profesores;
use RuntimeException;

/**
 * Destinatarios reutilizables de los oficios de la Subdirección (tabla ofs_destinatarios): personas y grupos de profesores.
 * Además decide quién ve cada oficio firmado en «Avisos y eventos → Oficios» (tabla ofs_oficio_destinos).
 */
final class Destinatarios
{
    private static function limpio(string $s, int $max): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, $max);
    }

    /**
     * Catálogo (personas y grupos) y, si se escriben al menos 3 letras, profesores del directorio que aún no están en el catálogo
     * (llegan con id 0 y su profesor_id: al elegirlos se agregan al catálogo ya enlazados a su registro).
     * @return array<int,array<string,mixed>>
     */
    public static function buscar(string $q, int $limite = 12): array
    {
        $q = self::limpio($q, 80);
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        // (Sin «? = ''» en SQL: mezcla de intercalaciones en producción.)
        $r = Database::todas(
            'SELECT id, nombre, cargo, dependencia, tipo FROM ofs_destinatarios WHERE activo = 1' . ($q === '' ? '' : ' AND (nombre LIKE ? OR cargo LIKE ? OR dependencia LIKE ?)')
              . ' ORDER BY (tipo = \'grupo\') DESC, nombre LIMIT ' . (int) $limite,
            $q === '' ? [] : [$like, $like, $like]
        );
        if (mb_strlen($q) >= 3) {
            try {
                $filas = Database::todas(
                    "SELECT p.id, p.grado, p.nombre, p.apellido1, p.apellido2, p.genero FROM profesores p
                      WHERE CONCAT_WS(' ', p.nombre, p.apellido1, p.apellido2) LIKE ?
                        AND NOT EXISTS (SELECT 1 FROM ofs_destinatarios d WHERE d.profesor_id = p.id)
                      ORDER BY p.apellido1, p.nombre LIMIT 8",
                    [$like]
                );
            } catch (\Throwable) {
                $filas = [];
            }
            foreach ($filas as $f) {
                $r[] = ['id' => 0, 'profesor_id' => (int) $f['id'], 'tipo' => 'persona',
                    'nombre' => \App\Core\Persona::conGrado(self::titulo((string) $f['grado'], (string) $f['genero']), Profesores::nombreCompleto($f)),
                    'cargo' => ($f['genero'] === 'femenino' ? 'Profesora' : 'Profesor') . ' de la Facultad de Ingeniería', 'dependencia' => ''];
            }
        }
        return $r;
    }

    /** Título abreviado según el grado del directorio («Doctorado» → «Dra.»); si no hay grado, queda vacío (la secretaria puede crear al destinatario con su título). */
    private static function titulo(string $grado, string $genero): string
    {
        $f = $genero === 'femenino';
        return match (mb_strtolower($grado)) {
            'doctorado' => $f ? 'Dra.' : 'Dr.',
            'maestría', 'maestria' => $f ? 'Mtra.' : 'Mtro.',
            'licenciatura' => 'Lic.',
            'ingeniería', 'ingenieria' => 'Ing.',
            default => $grado,
        };
    }

    /** Índice ciego del correo (nunca se guarda en claro en los destinos): «i:» con llave de cifrado y «h:» sin ella. */
    public static function huellaCorreo(string $correo): string
    {
        $c = Identidad::normalizar($correo);
        return Cifrado::disponible() ? 'i:' . Cifrado::indiceCiego($c, 'ofs_destinatarios.correo') : 'h:' . hash('sha256', 'trazafi-oficios|' . $c);
    }

    /** Todas las formas de huella (con y sin llave) de unos correos, para buscar. @return string[] */
    private static function huellas(array $correos): array
    {
        $r = [];
        foreach ($correos as $c) {
            $c = Identidad::normalizar((string) $c);
            if ($c !== '') {
                $r[] = 'h:' . hash('sha256', 'trazafi-oficios|' . $c);
                if (Cifrado::disponible()) {
                    $r[] = 'i:' . Cifrado::indiceCiego($c, 'ofs_destinatarios.correo');
                }
            }
        }
        return array_values(array_unique($r));
    }

    /**
     * Crea (o reutiliza si ya existe) un destinatario. Si se da el correo se enlaza a la cuenta o al registro del directorio que lo tenga
     * (solo por correo, nunca por nombre); si nadie lo tiene todavía queda anotado por su correo, cifrado, y el oficio le aparecerá cuando
     * se registre y verifique ese correo.
     * @return array{id:int,nombre:string,cargo:string,dependencia:string}
     */
    public static function crear(string $nombre, string $cargo, string $dependencia, ?int $profesorId = null, ?int $usuarioId = null, ?string $correo = null): array
    {
        $nombre = self::limpio($nombre, 160);
        $cargo = self::limpio($cargo, 255);
        $dependencia = self::limpio($dependencia, 255);
        if (mb_strlen($nombre) < 3) {
            throw new RuntimeException('Escribe el nombre del destinatario (con su grado, por ejemplo «Dra. Ana López»).');
        }
        $cifrado = null;
        $huella = null;
        $correo = $correo !== null ? Identidad::normalizar($correo) : '';
        if ($correo !== '') {
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 190) {
                throw new RuntimeException('El correo del destinatario no es válido.');
            }
            $yo = Identidad::resolver($correo);
            $usuarioId ??= $yo['usuario_id'];
            $profesorId ??= $yo['profesor_id'];
            if (!$usuarioId) {
                $cifrado = Cifrado::cifrar($correo, 'ofs_destinatarios.correo_cifrado');
                $huella = self::huellaCorreo($correo);
            }
        }
        if ($usuarioId !== null && !Database::valor('SELECT id FROM usuarios WHERE id = ? AND activo = 1', [$usuarioId])) {
            $usuarioId = null;
        }
        if ($profesorId !== null && !Database::valor('SELECT id FROM profesores WHERE id = ?', [$profesorId])) {
            $profesorId = null;
        }
        $id = Database::valor('SELECT id FROM ofs_destinatarios WHERE nombre = ? AND cargo = ? AND dependencia = ?', [$nombre, $cargo, $dependencia]);
        if ($id) {
            Database::ejecutar(
                'UPDATE ofs_destinatarios SET activo = 1, profesor_id = COALESCE(profesor_id, ?), usuario_id = COALESCE(usuario_id, ?), correo_cifrado = COALESCE(correo_cifrado, ?), correo_huella = COALESCE(correo_huella, ?) WHERE id = ?',
                [$profesorId, $usuarioId, $cifrado, $huella, (int) $id]
            );
        } else {
            $id = Database::ejecutar(
                'INSERT INTO ofs_destinatarios (nombre, cargo, dependencia, profesor_id, usuario_id, correo_cifrado, correo_huella, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$nombre, $cargo, $dependencia, $profesorId, $usuarioId, $cifrado, $huella, OficiosSub::actorId() ?: null]
            );
        }
        return ['id' => (int) $id, 'nombre' => $nombre, 'cargo' => $cargo, 'dependencia' => $dependencia];
    }

    private const CTX_CORREO = 'ofs_oficios.destinatario.correo';

    /** Destinatario único de un oficio, desde el formulario: nombre, cargo (una línea por renglón) y correo (opcional, cifrado en reposo). */
    public static function desdeFormulario(string $nombre, string $cargo, string $correo): array
    {
        $nombre = self::limpio($nombre, 160);
        if (mb_strlen($nombre) < 3) {
            throw new RuntimeException('Escribe el nombre del destinatario (con su grado, por ejemplo «Dra. Ana López»).');
        }
        $lineas = array_values(array_filter(array_map(static fn($l) => self::limpio($l, 250), preg_split('/\R/u', $cargo) ?: []), static fn($l) => $l !== ''));
        $correo = $correo !== '' ? Identidad::normalizar($correo) : '';
        if ($correo !== '' && (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 190)) {
            throw new RuntimeException('El correo del destinatario no es válido.');
        }
        $usuarioId = $profesorId = null;
        $cifrado = $huella = null;
        if ($correo !== '') {
            $yo = Identidad::resolver($correo);
            $usuarioId = $yo['usuario_id'] ?: null;
            $profesorId = $yo['profesor_id'] ?: null;
            $cifrado = Cifrado::cifrar($correo, self::CTX_CORREO);
            if (!$usuarioId) {
                $huella = self::huellaCorreo($correo);      // aún sin cuenta: le aparece cuando verifique ese correo
            }
        }
        return ['nombre' => $nombre, 'cargo' => implode("\n", array_slice($lineas, 0, 4)), 'dependencia' => '', 'tipo' => 'persona', 'grupo' => null,
            'usuario_id' => $usuarioId ? (int) $usuarioId : null, 'profesor_id' => $profesorId ? (int) $profesorId : null,
            'correo_huella' => $huella, 'correo_cifrado' => $cifrado, 'bandeja' => true];
    }

    public static function correoDe(array $d): string
    {
        return !empty($d['correo_cifrado']) ? (string) Cifrado::descifrar((string) $d['correo_cifrado'], self::CTX_CORREO) : '';
    }

    /** Nombre, cargo y correo del destinatario para volver a mostrarlos al editar. */
    public static function paraFormulario(array $d): array
    {
        return ['nombre' => (string) ($d['nombre'] ?? ''), 'cargo' => trim((string) ($d['cargo'] ?? '') . (($d['dependencia'] ?? '') !== '' ? "\n" . $d['dependencia'] : '')), 'correo' => self::correoDe($d)];
    }

    /** Datos para precargar el formulario de «destinatario nuevo» al elegir una cuenta: nombre con grado y cargo probable. */
    public static function sugerencia(int $usuarioId): ?array
    {
        $u = Database::una('SELECT id, nombre, email, rol FROM usuarios WHERE id = ? AND activo = 1', [$usuarioId]);
        if (!$u) {
            return null;
        }
        $nombre = (string) $u['nombre'];
        $cargo = '';
        $dep = '';
        $profesorId = null;
        try {
            $f = Database::una('SELECT id, grado, nombre, apellido1, apellido2, genero FROM profesores WHERE usuario_id = ?', [$usuarioId]);
            if ($f) {
                $profesorId = (int) $f['id'];
                $nombre = \App\Core\Persona::conGrado(self::titulo((string) $f['grado'], (string) $f['genero']), Profesores::nombreCompleto($f));
                $cargo = ($f['genero'] === 'femenino' ? 'Profesora' : 'Profesor') . ' de la Facultad de Ingeniería';
            } elseif ($u['rol'] === 'alumno') {
                $cargo = 'Alumno(a) de la Facultad de Ingeniería';
            }
        } catch (\Throwable) {
        }
        return ['nombre' => $nombre, 'cargo' => $cargo, 'dependencia' => $dep, 'profesor_id' => $profesorId];
    }

    // ------------------------------------------------------------------ alumnos por semestre y programa

    public const SEMESTRE_MAX = 10;

    /** Programas que se pueden elegir. @return array<int,array{id:int,siglas:string,nombre:string,nivel:string}> */
    public static function programas(): array
    {
        return Database::todas('SELECT id, siglas, nombre, nivel FROM programas ORDER BY (nivel = \'licenciatura\') DESC, siglas');
    }

    /**
     * Destinatario «alumnado» con filtros: sin semestres = todos; sin programas = todos. Queda como un destinatario más del oficio
     * (se imprime como «ALUMNAS Y ALUMNOS…» con los semestres y programas en el cargo y la dependencia).
     * @param array<int,int|string> $semestres @param array<int,int|string> $programas
     * @return array<string,mixed>
     */
    public static function grupoAlumnos(array $semestres, array $programas): array
    {
        $sem = array_values(array_unique(array_filter(array_map('intval', $semestres), static fn($s) => $s >= 1 && $s <= self::SEMESTRE_MAX)));
        sort($sem);
        $validos = array_column(self::programas(), null, 'id');
        $prog = array_values(array_unique(array_filter(array_map('intval', $programas), static fn($p) => isset($validos[$p]))));
        sort($prog);
        if (!$sem) {
            $cargo = 'Todos los semestres';
        } else {
            $e = array_map(static fn($s) => $s . '.º', $sem);
            $cargo = (count($e) > 1 ? implode(', ', array_slice($e, 0, -1)) . ' y ' . end($e) : $e[0]) . ' semestre' . (count($e) > 1 ? 's' : '');
        }
        $dep = $prog ? implode(', ', array_map(static fn($p) => $validos[$p]['siglas'], $prog)) : 'Facultad de Ingeniería';
        return ['nombre' => 'Alumnas y alumnos de la Facultad de Ingeniería', 'cargo' => $cargo, 'dependencia' => $dep, 'tipo' => 'grupo', 'grupo' => 'alumnos',
            'semestres' => $sem, 'programas' => $prog, 'usuario_id' => null, 'profesor_id' => null];
    }

    /** Filtros de alumnado de una copia guardada (para volver a mostrarlos al editar), o null. */
    public static function alumnosDe(array $copia): ?array
    {
        foreach ($copia as $d) {
            if (($d['grupo'] ?? '') === 'alumnos') {
                return ['semestres' => array_map('intval', (array) ($d['semestres'] ?? [])), 'programas' => array_map('intval', (array) ($d['programas'] ?? []))];
            }
        }
        return null;
    }

    /**
     * Copia de los destinatarios elegidos, en ese orden: el oficio conserva lo que decía al momento de guardarse aunque luego se edite el catálogo.
     * @param array<int,int|string> $ids
     * @return array<int,array<string,mixed>>
     */
    /**
     * Copias de catálogo para un oficio. $edic trae lo editado en el formulario, por id de destinatario: nombre, cargo y bandeja
     * (si va a su bandeja de «Oficios»); vacío = tal como está en el catálogo y con envío a la bandeja.
     * @param array{nombre?:array,cargo?:array,bandeja?:array} $edic
     */
    public static function instantaneas(array $ids, array $edic = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $filas = Database::todas('SELECT id, nombre, cargo, dependencia, tipo, grupo, usuario_id, profesor_id, correo_huella FROM ofs_destinatarios WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        $porId = array_column($filas, null, 'id');
        $limpia = static fn($v, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''), 0, $max);
        $r = [];
        foreach ($ids as $id) {
            if (isset($porId[$id])) {
                $x = $porId[$id];
                $nombre = isset($edic['nombre'][$id]) && $limpia($edic['nombre'][$id], 160) !== '' ? $limpia($edic['nombre'][$id], 160) : (string) $x['nombre'];
                $cargo = isset($edic['cargo'][$id]) ? $limpia($edic['cargo'][$id], 250) : (string) $x['cargo'];
                $r[] = ['catalogo_id' => $id, 'nombre' => $nombre, 'cargo' => $cargo, 'dependencia' => $x['dependencia'], 'tipo' => $x['tipo'], 'grupo' => $x['grupo'],
                    'usuario_id' => $x['usuario_id'] !== null ? (int) $x['usuario_id'] : null, 'profesor_id' => $x['profesor_id'] !== null ? (int) $x['profesor_id'] : null, 'correo_huella' => $x['correo_huella'],
                    'bandeja' => $edic === [] ? true : isset($edic['bandeja'][$id])];
            }
        }
        return $r;
    }

    /**
     * Copias «c.c.p.» de un oficio: lista JSON (nombre, cargo, bandeja y, si vienen del catálogo, su enlace). Los oficios anteriores
     * guardaban una línea de texto por persona.
     * @return array<int,array<string,mixed>>
     */
    public static function copias(?string $ccp): array
    {
        $ccp = trim((string) $ccp);
        if ($ccp === '') {
            return [];
        }
        if ($ccp[0] === '[') {
            $j = json_decode($ccp, true);
            return is_array($j) ? $j : [];
        }
        $r = [];
        foreach (preg_split('/\R/u', $ccp) ?: [] as $l) {
            if (trim($l) !== '') {
                $r[] = ['nombre' => trim($l), 'cargo' => '', 'texto' => true, 'bandeja' => false];
            }
        }
        return $r;
    }

    /** Arma las copias c.c.p. desde lo posteado: ccp[k][id|nombre|cargo|bandeja]. @return string|null JSON a guardar */
    public static function copiasDesde(array $post): ?string
    {
        $limpia = static fn($v, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''), 0, $max);
        $r = [];
        foreach (array_slice(array_values($post), 0, 10) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $nombre = $limpia($c['nombre'] ?? '', 160);
            if ($nombre === '') {
                continue;
            }
            $cargo = $limpia($c['cargo'] ?? '', 250);
            $cid = (int) ($c['id'] ?? 0);
            $base = $cid ? (self::instantaneas([$cid])[0] ?? null) : null;
            $r[] = $base ? array_merge($base, ['nombre' => $nombre, 'cargo' => $cargo, 'bandeja' => !empty($c['bandeja'])])
                         : ['nombre' => $nombre, 'cargo' => $cargo, 'bandeja' => false];
        }
        return $r ? json_encode($r, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
    }

    /** Destinatarios, implicados y las copias c.c.p. que van a la bandeja, para decidir quién ve el oficio firmado. */
    public static function conCopias(array $o): array
    {
        $r = [...(array) ($o['dest'] ?? []), ...Implicados::de($o)];
        foreach (self::copias($o['ccp'] ?? null) as $c) {
            if (!empty($c['bandeja'])) {
                $r[] = $c;
            }
        }
        return $r;
    }

    /** Ids de los destinatarios de una copia guardada (para volver a mostrar los chips al editar). */
    public static function idsDe(array $copia): array
    {
        $r = [];
        foreach ($copia as $d) {
            if (($d['grupo'] ?? '') === 'alumnos') {
                continue;       // el alumnado se edita con sus propios filtros
            }
            // El cargo del oficio puede haberse editado: si no coincide exacto con el catálogo, se busca a la misma persona.
            $id = !empty($d['catalogo_id']) ? Database::valor('SELECT id FROM ofs_destinatarios WHERE id = ?', [(int) $d['catalogo_id']]) : null;
            if (!$id) {
                $id = Database::valor('SELECT id FROM ofs_destinatarios WHERE nombre = ? AND cargo = ? AND dependencia = ?', [$d['nombre'], $d['cargo'] ?? '', $d['dependencia'] ?? '']);
            }
            if (!$id) {
                $id = Database::valor('SELECT id FROM ofs_destinatarios WHERE nombre = ? AND dependencia = ? ORDER BY id LIMIT 1', [$d['nombre'], $d['dependencia'] ?? '']);
            }
            $r[] = ['id' => $id ? (int) $id : 0, 'nombre' => $d['nombre'], 'cargo' => $d['cargo'] ?? '', 'dependencia' => $d['dependencia'] ?? '', 'bandeja' => $d['bandeja'] ?? true];
        }
        return $r;
    }

    // ------------------------------------------------------------------ quién ve cada oficio firmado (Avisos y eventos → Oficios)

    /** Registra a quién le corresponde ver el oficio firmado: grupos, cuentas y registros del directorio (también por nombre, si coincide con una sola persona). */
    public static function indexar(int $oficioId, array $copia): void
    {
        Database::ejecutar('DELETE FROM ofs_oficio_destinos WHERE oficio_id = ?', [$oficioId]);
        $poner = static function (string $tipo, $ref) use ($oficioId): void {
            Database::ejecutar('INSERT IGNORE INTO ofs_oficio_destinos (oficio_id, tipo, ref) VALUES (?, ?, ?)', [$oficioId, $tipo, (string) $ref]);
        };
        foreach ($copia as $d) {
            if (($d['bandeja'] ?? true) === false) {
                continue;       // se imprime, pero no va a su bandeja de Oficios
            }
            if (($d['grupo'] ?? '') === 'alumnos') {
                // Una clave por combinación semestre × programa (0 = cualquiera): así el oficio se resuelve con una búsqueda por claves.
                foreach (($d['semestres'] ?: [0]) as $sem) {
                    foreach (($d['programas'] ?: [0]) as $prog) {
                        $poner('grupo', 'alumnos:' . (int) $sem . ':' . (int) $prog);
                    }
                }
                continue;
            }
            if (($d['tipo'] ?? 'persona') === 'grupo' && !empty($d['grupo'])) {
                $poner('grupo', $d['grupo']);
                continue;
            }
            $usuario = (int) ($d['usuario_id'] ?? 0);
            $prof = (int) ($d['profesor_id'] ?? 0);
            if ($usuario) {
                $poner('usuario', $usuario);
            }
            if ($prof) {
                $poner('profesor', $prof);
            }
            if (!$usuario && !empty($d['correo_huella'])) {
                $poner('correo', $d['correo_huella']);       // aún sin cuenta: le aparece cuando verifique ese correo
            }
        }
    }

    /** Grupos a los que pertenece la persona con sesión. */
    public static function gruposDe(): array
    {
        $uid = (int) Auth::id();
        $g = [];
        try {
            $p = Database::una('SELECT id, categoria FROM profesores WHERE usuario_id = ?', [$uid]);
            if (Auth::tieneRol('profesor') || $p) {
                $g[] = 'profesores';
            }
            if ($p && !empty($p['categoria'])) {
                $g[] = (string) $p['categoria'];
            }
            foreach (Database::todas('SELECT DISTINCT programa_id FROM programa_profesores WHERE usuario_id = ? AND activo = 1 AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())', [$uid]) as $r) {
                $g[] = 'programa:' . (int) $r['programa_id'];
            }
            if (Auth::tieneRol('alumno')) {
                $pref = \App\Modules\Eventos\Clasificacion::preferencias($uid);
                $sems = [0];
                if ($pref['semestre'] !== null && $pref['vigente']) {
                    $sems[] = (int) $pref['semestre'];       // semestre declarado este periodo; sin declarar solo ve lo dirigido a todos
                }
                foreach ($sems as $sem) {
                    foreach ([0, ...Auth::programaIds()] as $prog) {
                        $g[] = 'alumnos:' . $sem . ':' . (int) $prog;
                    }
                }
            }
        } catch (\Throwable) {
        }
        return $g;
    }

    /** Condición SQL y parámetros: oficios firmados dirigidos a la persona con sesión. */
    private static function condicionRecibidos(): array
    {
        $uid = (int) Auth::id();
        $pid = 0;
        try {
            $pid = (int) Database::valor('SELECT id FROM profesores WHERE usuario_id = ?', [$uid]);
        } catch (\Throwable) {
        }
        $grupos = self::gruposDe();
        $sql = "(d.tipo = 'usuario' AND d.ref = ?) OR (d.tipo = 'profesor' AND d.ref = ?)";
        $p = [(string) $uid, (string) $pid];
        if ($grupos) {
            $sql .= " OR (d.tipo = 'grupo' AND d.ref IN (" . implode(',', array_fill(0, count($grupos), '?')) . '))';
            array_push($p, ...$grupos);
        }
        try {
            if ($uid && Identidad::verificado($uid)) {       // por correo solo con correo verificado
                $h = self::huellas(Identidad::correosDeUsuario($uid));
                if ($h) {
                    $sql .= " OR (d.tipo = 'correo' AND d.ref IN (" . implode(',', array_fill(0, count($h), '?')) . '))';
                    array_push($p, ...$h);
                }
            }
        } catch (\Throwable) {
        }
        return ['(' . $sql . ')', $p];
    }

    /** Oficios firmados dirigidos a la persona con sesión (más recientes primero). Uno con fecha posterior (Lote) aparece hasta ese día. */
    public static function recibidos(): array
    {
        if (!Auth::id()) {
            return [];
        }
        [$c, $p] = self::condicionRecibidos();
        return Database::todas(
            "SELECT DISTINCT o.id, o.fecha, o.numero, o.numero_texto, o.asunto FROM ofs_oficios o JOIN ofs_oficio_destinos d ON d.oficio_id = o.id
              WHERE o.estado = 'firmado' AND o.pdf_firmado IS NOT NULL AND (o.fecha IS NULL OR o.fecha <= CURDATE()) AND {$c} ORDER BY o.fecha DESC, o.numero DESC",
            $p
        );
    }

    public static function leDirige(int $oficioId): bool
    {
        if (!Auth::id()) {
            return false;
        }
        [$c, $p] = self::condicionRecibidos();
        return (bool) Database::valor(
            "SELECT o.id FROM ofs_oficios o JOIN ofs_oficio_destinos d ON d.oficio_id = o.id WHERE o.id = ? AND o.estado = 'firmado' AND (o.fecha IS NULL OR o.fecha <= CURDATE()) AND {$c} LIMIT 1",
            [$oficioId, ...$p]
        );
    }
}

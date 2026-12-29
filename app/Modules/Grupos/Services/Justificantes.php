<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\CalendarioEscolar;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\PadronAlumnos;
use App\Core\Persona;
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Oficios\Services\Areas;
use App\Modules\Oficios\Services\OficiosSub;
use App\Modules\Oficios\Services\Plantillas;
use InvalidArgumentException;

/**
 * Justificantes de inasistencia (docs/ACUERDOS_DE_EVALUACION.md), con base en los criterios que aprobaron los HH. Consejos en diciembre de 2026.
 * El alumno los solicita a su coordinación con sus documentos y quien firma los oficios del área solo aprueba o niega; también puede emitirlos
 * directamente. Al aprobar se arma el oficio y las faltas de esas fechas quedan justificadas en todos los grupos.
 */
final class Justificantes
{
    public const CASOS = [
        'institucional' => ['Evento de la UAEMéx', 'Deportivo, académico, cultural u otro organizado, promovido o avalado por la Universidad.', 'Constancia de participación, convocatoria o lista que acredite que participaste.'],
        'externo' => ['Evento académico externo', 'Congreso, concurso, visita u otra actividad académica fuera de la UAEMéx; necesita el visto bueno de tu coordinación.', 'Invitación, registro, programa o constancia del evento.'],
        'salud' => ['Enfermedad o accidente', 'Con documentos médicos expedidos o convalidados por una institución pública de salud, como el IMSS o la Clínica Multidisciplinaria de Salud de la UAEMéx.', 'Receta, incapacidad o constancia médica con las fechas de atención y de reposo.'],
    ];
    public const ESTADOS = ['solicitado' => 'En revisión', 'por_subsanar' => 'Negado: puedes corregirlo', 'aprobado' => 'Aprobado', 'negado' => 'Negado'];
    /** Días naturales: para solicitar después del evento o del alta, para que responda la coordinación y para subsanar. */
    public const DIAS = 7;
    /** Los criterios cubren periodos continuos menores a dos semanas. */
    public const MAX_DIAS = 13;
    public const MAX_ARCHIVOS = 5;
    private const MAX_BYTES = 5242880;

    // ------------------------------------------------------------------ quién

    /** Coordinación que atiende al alumno (por su programa); si aún no tiene titular registrado, la Subdirección Académica. */
    public static function areaDe(int $alumnoId): ?array
    {
        $p = Database::una('SELECT p.siglas, p.nivel FROM usuarios u JOIN programas p ON p.id = u.programa_id WHERE u.id = ?', [$alumnoId]);
        return $p ? Areas::dePrograma((string) $p['siglas'], (string) $p['nivel']) ?? Areas::de(Areas::SUBDIRECCION) : null;
    }

    /** Áreas en las que la persona en sesión aprueba o niega: las que firma y atienden alumnos. @return array<string,array> */
    public static function misAreas(): array
    {
        if (!Grupos::esPersonal()) {
            return [];
        }
        return array_filter(Areas::todas(), static fn(array $a): bool => Areas::atiendeAlumnos($a) && Areas::firma($a['serie']));
    }

    public static function resuelve(): bool
    {
        return (bool) self::misAreas();
    }

    /** Área con la que la persona en sesión puede resolver esta solicitud (la suya; el Subdirector, cualquiera). */
    public static function areaPara(array $j): ?array
    {
        $mias = self::misAreas();
        return $mias[$j['serie']] ?? $mias[Areas::SUBDIRECCION] ?? null;
    }

    // ------------------------------------------------------------------ lectura

    public static function obtener(int $id): ?array
    {
        $j = Database::una('SELECT j.*, u.nombre AS alumno, u.email AS alumno_email, p.nombre AS programa, p.nivel, o.numero_texto, o.estado AS oficio_estado, o.pdf_firmado, r.nombre AS resolvio
            FROM gru_justificantes j JOIN usuarios u ON u.id = j.alumno_id LEFT JOIN programas p ON p.id = u.programa_id LEFT JOIN ofs_oficios o ON o.id = j.oficio_id LEFT JOIN usuarios r ON r.id = j.resuelto_por WHERE j.id = ?', [$id]);
        if (!$j) {
            return null;
        }
        foreach (['descripcion', 'negativa', 'negativa_final', 'subsanacion'] as $c) {
            $j[$c] = (string) Cifrado::descifrar($j[$c], 'gru_justificantes.' . $c);
        }
        $j['archivos'] = Database::todas('SELECT * FROM gru_justificante_archivos WHERE justificante_id = ? ORDER BY id', [$id]);
        return $j;
    }

    public static function deAlumno(int $alumnoId): array
    {
        return Database::todas('SELECT j.*, o.numero_texto, o.estado AS oficio_estado FROM gru_justificantes j LEFT JOIN ofs_oficios o ON o.id = j.oficio_id WHERE j.alumno_id = ? ORDER BY j.id DESC', [$alumnoId]);
    }

    /** Solicitudes y justificantes de las áreas de la persona en sesión; la Subdirección ve todas. */
    public static function bandeja(string $vista): array
    {
        $mias = self::misAreas();
        if (!$mias) {
            return [];
        }
        $todas = isset($mias[Areas::SUBDIRECCION]);
        $donde = $vista === 'resueltos' ? "j.estado IN ('aprobado','negado')" : ($vista === 'espera' ? "j.estado = 'por_subsanar'" : "j.estado = 'solicitado'");
        $series = array_keys($mias);
        return Database::todas("SELECT j.*, u.nombre AS alumno, p.siglas, o.numero_texto, o.estado AS oficio_estado FROM gru_justificantes j JOIN usuarios u ON u.id = j.alumno_id
            LEFT JOIN programas p ON p.id = u.programa_id LEFT JOIN ofs_oficios o ON o.id = j.oficio_id WHERE $donde"
            . ($todas ? '' : ' AND j.serie IN (' . implode(',', array_fill(0, count($series), '?')) . ')')
            . ' ORDER BY ' . ($vista === 'resueltos' ? 'j.resuelto_en DESC' : 'j.responder_antes, j.id') . ' LIMIT 300', $todas ? [] : $series);
    }

    /** Justificantes con efecto en las fechas del semestre del grupo. */
    public static function delGrupo(array $g): array
    {
        [$ini, $fin] = self::rango((string) $g['periodo']);
        return Database::todas("SELECT j.id, j.alumno_id, j.caso, j.inicio, j.fin, u.nombre AS alumno, o.numero_texto, o.estado AS oficio_estado FROM gru_justificantes j
            JOIN gru_alumnos al ON al.usuario_id = j.alumno_id AND al.grupo_id = ? AND al.estado = 'aceptado' JOIN usuarios u ON u.id = j.alumno_id LEFT JOIN ofs_oficios o ON o.id = j.oficio_id
            WHERE j.fin >= ? AND j.inicio <= ? AND " . Asistencias::JUS_VALIDO . ' ORDER BY j.inicio DESC', [$g['id'], $ini, $fin]);
    }

    /** Primer y último día del semestre. @return array{0:string,1:string} */
    private static function rango(string $periodo): array
    {
        $s = CalendarioEscolar::semestre($periodo);
        $ini = $s ? $s['inicio'] . '-01' : substr($periodo, 0, 4) . (str_ends_with($periodo, 'A') ? '-02-01' : '-08-01');
        return [$ini, date('Y-m-t', (int) strtotime($s ? $s['fin'] . '-01' : $ini . ' +5 months'))];
    }

    public static function fechas(array $j): string
    {
        $f = static fn(string $d): string => (int) substr($d, 8, 2) . ' de ' . CalendarioEscolar::mes(substr($d, 0, 7));
        return $j['inicio'] === $j['fin'] ? $f($j['inicio']) : 'del ' . $f($j['inicio']) . ' al ' . $f($j['fin']);
    }

    // ------------------------------------------------------------------ reglas

    /** @return array{caso:string,evento:string,inicio:string,fin:string,descripcion:string} */
    public static function validar(array $post): array
    {
        $caso = (string) ($post['caso'] ?? '');
        if (!isset(self::CASOS[$caso])) {
            throw new InvalidArgumentException('Elige el caso que corresponde.');
        }
        $evento = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($post['evento'] ?? '')) ?? ''), 0, 200);
        if ($evento === '') {
            throw new InvalidArgumentException($caso === 'salud' ? 'Escribe la institución de salud que expidió o convalidó los documentos.' : 'Escribe el nombre del evento.');
        }
        $f = [];
        foreach (['inicio', 'fin'] as $k) {
            $v = trim((string) ($post[$k] ?? ''));
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            if (!$d || $d->format('Y-m-d') !== $v) {
                throw new InvalidArgumentException('Escribe el primer y el último día de tu ausencia.');
            }
            $f[$k] = $d;
        }
        $dias = (int) $f['inicio']->diff($f['fin'])->format('%r%a') + 1;
        if ($dias < 1) {
            throw new InvalidArgumentException('El último día no puede ser anterior al primero.');
        }
        if ($dias > self::MAX_DIAS) {
            throw new InvalidArgumentException('Los criterios de los Consejos cubren ausencias menores a dos semanas. Si es más larga, la valora cada profesor junto con la coordinación: acude directamente con ellos.');
        }
        $hoy = new \DateTimeImmutable('today');
        if ($hoy > $f['fin']->modify('+' . self::DIAS . ' days')) {
            throw new InvalidArgumentException('Ya venció el plazo: ' . ($caso === 'salud' ? 'los documentos médicos se entregan a más tardar 7 días naturales después del alta o del fin del reposo.' : 'se solicita a más tardar una semana después del evento.'));
        }
        if ($caso === 'salud' && $f['inicio'] > $hoy) {
            throw new InvalidArgumentException('La fecha de la enfermedad o el accidente no puede ser futura.');
        }
        return ['caso' => $caso, 'evento' => $evento, 'inicio' => $f['inicio']->format('Y-m-d'), 'fin' => $f['fin']->format('Y-m-d'), 'descripcion' => mb_substr(trim((string) ($post['descripcion'] ?? '')), 0, 2000)];
    }

    private static function sinRepetir(int $alumnoId, array $d): void
    {
        if (Database::valor("SELECT 1 FROM gru_justificantes j WHERE j.alumno_id = ? AND j.caso = ? AND j.inicio = ? AND j.fin = ? AND (j.estado IN ('solicitado','por_subsanar') OR (" . Asistencias::JUS_VALIDO . ')) LIMIT 1',
            [$alumnoId, $d['caso'], $d['inicio'], $d['fin']])) {
            throw new InvalidArgumentException('Ya hay un justificante o una solicitud por ese mismo caso y esas fechas.');
        }
    }

    // ------------------------------------------------------------------ documentos (cifrados en disco)

    /** Valida y guarda cifrados los archivos de `documentos[]`. @return array<int,array{nombre:string,ruta:string,tipo:string,bytes:int}> */
    private static function recibir(bool $obligatorio): array
    {
        $l = $_FILES['documentos'] ?? null;
        $subidos = [];
        foreach (is_array($l['name'] ?? null) ? $l['name'] : [] as $i => $n) {
            if (($l['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $subidos[] = ['name' => (string) $n, 'tmp_name' => $l['tmp_name'][$i], 'error' => $l['error'][$i], 'size' => $l['size'][$i]];
            }
        }
        if (!$subidos && $obligatorio) {
            throw new InvalidArgumentException('Adjunta los documentos que lo comprueban.');
        }
        if (count($subidos) > self::MAX_ARCHIVOS) {
            throw new InvalidArgumentException('Máximo ' . self::MAX_ARCHIVOS . ' archivos.');
        }
        $r = [];
        try {
            foreach ($subidos as $f) {
                $rel = guardar_archivo_datos($f, 'grupos/justificantes', ['pdf', 'jpg', 'jpeg', 'png'], self::MAX_BYTES);
                $abs = Acuerdos::storage() . '/' . $rel;
                $bytes = (string) file_get_contents($abs);
                @unlink($abs);
                $destino = 'grupos/justificantes/' . bin2hex(random_bytes(16)) . '.enc';
                if (file_put_contents(Acuerdos::storage() . '/' . $destino, Cifrado::cifrar($bytes, 'gru_justificante_archivos')) === false) {
                    throw new \RuntimeException('No se pudo guardar el documento.');
                }
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                $r[] = ['nombre' => mb_substr(basename(str_replace('\\', '/', $f['name'])), 0, 200), 'ruta' => $destino, 'tipo' => $ext === 'pdf' ? 'application/pdf' : ($ext === 'png' ? 'image/png' : 'image/jpeg'), 'bytes' => strlen($bytes)];
            }
        } catch (\Throwable $e) {
            self::borrar($r);
            throw $e;
        }
        return $r;
    }

    private static function borrar(array $archivos): void
    {
        foreach ($archivos as $a) {
            @unlink(Acuerdos::storage() . '/' . $a['ruta']);
        }
    }

    private static function anexar(int $id, array $archivos, string $etapa): void
    {
        foreach ($archivos as $a) {
            Database::ejecutar('INSERT INTO gru_justificante_archivos (justificante_id, nombre, ruta, tipo, bytes, etapa) VALUES (?,?,?,?,?,?)', [$id, $a['nombre'], $a['ruta'], $a['tipo'], $a['bytes'], $etapa]);
        }
    }

    public static function contenido(array $archivo): ?string
    {
        $f = Acuerdos::storage() . '/' . $archivo['ruta'];
        return is_file($f) ? Cifrado::descifrar((string) file_get_contents($f), 'gru_justificante_archivos') : null;
    }

    private static function cifrar(string $campo, string $v): ?string
    {
        return $v === '' ? null : Cifrado::cifrar($v, 'gru_justificantes.' . $campo);
    }

    // ------------------------------------------------------------------ solicitud del alumno

    public static function solicitar(int $alumnoId, array $post): int
    {
        $area = self::areaDe($alumnoId);
        if (!$area) {
            throw new InvalidArgumentException('No encontramos la coordinación de tu carrera. Revisa en «Mi perfil» que tu carrera esté registrada; si lo está, avisa a tu coordinación.');
        }
        $d = self::validar($post);
        self::sinRepetir($alumnoId, $d);
        $archivos = self::recibir(true);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = Database::ejecutar('INSERT INTO gru_justificantes (alumno_id, serie, caso, evento, inicio, fin, descripcion, responder_antes, creado_por) VALUES (?,?,?,?,?,?,?,?,?)',
                [$alumnoId, $area['serie'], $d['caso'], $d['evento'], $d['inicio'], $d['fin'], self::cifrar('descripcion', $d['descripcion']), date('Y-m-d', strtotime('+' . self::DIAS . ' days')), $alumnoId]);
            self::anexar($id, $archivos, 'solicitud');
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            self::borrar($archivos);
            throw $e;
        }
        self::avisarArea($area, $id, 'Solicitud de justificante por revisar', 'Un alumno solicitó un justificante de inasistencia. Tienes una semana para aprobarlo o negarlo.');
        return $id;
    }

    /** Último día para subsanar. */
    public static function limiteSubsanar(array $j): string
    {
        return date('Y-m-d', (int) strtotime((string) $j['negado_en'] . ' +' . self::DIAS . ' days'));
    }

    public static function puedeSubsanar(array $j): bool
    {
        return $j['estado'] === 'por_subsanar' && date('Y-m-d') <= self::limiteSubsanar($j);
    }

    public static function subsanar(array $j, array $post): void
    {
        if (!self::puedeSubsanar($j)) {
            throw new InvalidArgumentException('El plazo para corregir esta solicitud ya terminó.');
        }
        $texto = mb_substr(trim((string) ($post['subsanacion'] ?? '')), 0, 2000);
        if ($texto === '') {
            throw new InvalidArgumentException('Explica qué corriges o aclaras.');
        }
        $archivos = self::recibir(false);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::ejecutar("UPDATE gru_justificantes SET estado = 'solicitado', subsanacion = ?, subsanado_en = NOW(), responder_antes = ? WHERE id = ? AND estado = 'por_subsanar'",
                [self::cifrar('subsanacion', $texto), date('Y-m-d', strtotime('+' . self::DIAS . ' days')), $j['id']]);
            self::anexar((int) $j['id'], $archivos, 'subsanacion');
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            self::borrar($archivos);
            throw $e;
        }
        if ($a = Areas::de((string) $j['serie'])) {
            self::avisarArea($a, (int) $j['id'], 'Justificante corregido por revisar', 'El alumno corrigió su solicitud de justificante. Tienes una semana para aprobarla o negarla.');
        }
    }

    private static function avisarArea(array $area, int $id, string $titulo, string $texto): void
    {
        if (!empty($area['firmante']['email'])) {
            Notificaciones::crear((string) $area['firmante']['email'], $titulo, $texto, 'oficios-justificantes/' . $id, 'grupos', null, true);
        }
    }

    private static function avisarAlumno(array $j, string $titulo, string $texto): void
    {
        Notificaciones::crear((string) $j['alumno_email'], $titulo, $texto, 'herramientas/mis-asistencias/justificante/' . (int) $j['id'], 'grupos', null, true);
    }

    // ------------------------------------------------------------------ decisión

    /** Niega con explicación. La primera vez el alumno puede corregir; la segunda es definitiva. */
    public static function negar(array $j, string $motivo): void
    {
        $motivo = mb_substr(trim($motivo), 0, 2000);
        if ($motivo === '') {
            throw new InvalidArgumentException('Explica por qué lo niegas.');
        }
        $final = $j['subsanado_en'] !== null;
        if (!self::apartar($j)) {
            throw new InvalidArgumentException('Esta solicitud ya se resolvió.');
        }
        $final
            ? Database::ejecutar("UPDATE gru_justificantes SET estado = 'negado', negativa_final = ?, resuelto_por = ?, resuelto_en = NOW() WHERE id = ?", [self::cifrar('negativa_final', $motivo), Auth::id(), $j['id']])
            : Database::ejecutar("UPDATE gru_justificantes SET estado = 'por_subsanar', negativa = ?, negado_en = NOW(), resuelto_por = ?, resuelto_en = NOW() WHERE id = ?", [self::cifrar('negativa', $motivo), Auth::id(), $j['id']]);
        $final
            ? self::avisarAlumno($j, 'Tu justificante se negó', 'Tu coordinación revisó la corrección y negó el justificante. Abre la solicitud para leer la explicación.')
            : self::avisarAlumno($j, 'Tu justificante necesita una corrección', 'Tu coordinación negó el justificante y explicó por qué. Puedes corregirlo una sola vez, en los próximos 7 días.');
    }

    /** Aparta la solicitud para que dos personas no la resuelvan a la vez. */
    private static function apartar(array $j): bool
    {
        $s = Database::pdo()->prepare("UPDATE gru_justificantes SET estado = 'negado' WHERE id = ? AND estado = 'solicitado'");
        $s->execute([$j['id']]);
        return $s->rowCount() === 1;
    }

    /** Aprueba: arma el oficio, lo deja en firma y justifica las faltas. @return int id del oficio */
    public static function aprobar(array $j, array $area): int
    {
        if (!self::apartar($j)) {
            throw new InvalidArgumentException('Esta solicitud ya se resolvió.');
        }
        try {
            $oficio = self::oficio($j, $area);
            Database::ejecutar("UPDATE gru_justificantes SET estado = 'aprobado', oficio_id = ?, resuelto_por = ?, resuelto_en = NOW() WHERE id = ?", [$oficio, Auth::id(), $j['id']]);
        } catch (\Throwable $e) {
            Database::ejecutar("UPDATE gru_justificantes SET estado = 'solicitado' WHERE id = ? AND oficio_id IS NULL", [$j['id']]);
            throw $e;
        }
        self::avisarAlumno($j, 'Tu justificante se aprobó', 'Tus faltas ' . (str_starts_with(self::fechas($j), 'del') ? '' : 'del ') . self::fechas($j) . ' quedaron justificadas en todas tus materias. El oficio aparece en «Mis asistencias» en cuanto se firme.');
        self::enviarAProfesores((int) $j['id']);
        return $oficio;
    }

    /** Emisión directa por la coordinación o la Subdirección, un oficio por alumno. @param int[] $alumnos @return int cuántos */
    public static function emitir(array $area, array $alumnos, array $post): int
    {
        $alumnos = array_values(array_unique(array_filter(array_map('intval', $alumnos))));
        if (!$alumnos || count($alumnos) > 60) {
            throw new InvalidArgumentException($alumnos ? 'Máximo 60 alumnos a la vez.' : 'Elige al menos un alumno.');
        }
        $d = self::validar($post);
        foreach ($alumnos as $a) {
            $u = Database::una("SELECT nombre FROM usuarios WHERE id = ? AND rol = 'alumno' AND activo = 1", [$a]);
            if (!$u) {
                throw new InvalidArgumentException('Solo se emiten justificantes a cuentas de alumno.');
            }
            if ($area['serie'] !== Areas::SUBDIRECCION && (self::areaDe($a)['serie'] ?? '') !== $area['serie']) {
                throw new InvalidArgumentException($u['nombre'] . ' no es de un programa de tu coordinación.');
            }
            try {
                self::sinRepetir($a, $d);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException($u['nombre'] . ': ' . $e->getMessage());
            }
        }
        foreach ($alumnos as $a) {
            $id = Database::ejecutar("INSERT INTO gru_justificantes (alumno_id, serie, origen, caso, evento, inicio, fin, descripcion, creado_por) VALUES (?,?,'emitido',?,?,?,?,?,?)",
                [$a, $area['serie'], $d['caso'], $d['evento'], $d['inicio'], $d['fin'], self::cifrar('descripcion', $d['descripcion']), Auth::id()]);
            try {
                self::aprobar((array) self::obtener($id), $area);
            } catch (\Throwable $e) {
                Database::ejecutar("DELETE FROM gru_justificantes WHERE id = ? AND oficio_id IS NULL", [$id]);
                throw $e;
            }
        }
        return count($alumnos);
    }

    private static function oficio(array $j, array $area): int
    {
        $cuenta = PadronAlumnos::deUsuario((int) $j['alumno_id']);
        $u = (array) Database::una('SELECT nombre, genero FROM usuarios WHERE id = ?', [$j['alumno_id']]);
        $o = Plantillas::justificanteAcuerdo([
            'alumno' => (string) $u['nombre'], 'genero' => Persona::genero($u), 'cuenta' => ($cuenta['estado'] ?? '') === 'validada' ? (string) $cuenta['cuenta'] : '',
            'programa' => (string) $j['programa'], 'nivel' => (string) $j['nivel'], 'caso' => (string) $j['caso'], 'evento' => (string) $j['evento'], 'fechas' => self::fechas($j),
        ]);
        $id = OficiosSub::guardar(null, $o['asunto'], $o['cuerpo'], ['nombre' => (string) $u['nombre'], 'cargo' => $o['cargo'], 'correo' => (string) $j['alumno_email']], [], $area['serie'], Plantillas::JUSTIFICANTE_ACUERDO, ['justificante_id' => (int) $j['id']]);
        OficiosSub::enviarAFirma($id);
        return $id;
    }

    /** Notifica a los profesores de las materias del alumno en esas fechas a quienes no se les había enviado. @return int cuántos */
    public static function enviarAProfesores(int $id): int
    {
        $j = self::obtener($id);
        if (!$j || $j['estado'] !== 'aprobado') {
            return 0;
        }
        $n = 0;
        foreach (Grupos::deAlumno((int) $j['alumno_id']) as $g) {
            [$ini, $fin] = self::rango((string) $g['periodo']);
            if ($j['fin'] < $ini || $j['inicio'] > $fin || Database::valor('SELECT 1 FROM gru_justificante_avisos WHERE justificante_id = ? AND grupo_id = ?', [$id, $g['id']])) {
                continue;
            }
            Database::ejecutar('INSERT IGNORE INTO gru_justificante_avisos (justificante_id, grupo_id) VALUES (?, ?)', [$id, $g['id']]);
            Notificaciones::crear((string) $g['profesor_email'], 'Justificante de ' . $j['alumno'], 'Se justificaron las inasistencias de ' . $j['alumno'] . ' (' . self::fechas($j) . ') en ' . $g['materia'] . ', grupo ' . $g['grupo']
                . '. El porcentaje de asistencia ya las considera; no exime de exámenes, trabajos ni prácticas.', 'acuerdos-evaluacion/' . (int) $g['id'] . '#justificantes', 'grupos');
            $n++;
        }
        return $n;
    }

    /** Proveedor de pendientes (lo llama Grupos::pendientes). */
    public static function pendientes(): array
    {
        $r = [];
        $mias = self::misAreas();
        if ($mias) {
            foreach (self::bandeja('') as $j) {
                $vencida = (string) $j['responder_antes'] < date('Y-m-d');
                if (!isset($mias[$j['serie']]) && !$vencida) {
                    continue;       // a la Subdirección solo le llega lo que una coordinación dejó vencer
                }
                $r[] = ['tipo' => 'Justificante', 'texto' => 'Justificante de ' . $j['alumno'] . ($vencida ? ' (venció el plazo de respuesta)' : ' (responder a más tardar el ' . date('d/m/Y', (int) strtotime((string) $j['responder_antes'])) . ')'),
                    'enlace' => 'oficios-justificantes/' . (int) $j['id'], 'fecha' => $j['subsanado_en'] ?? $j['creado_en']];
            }
        }
        if (Grupos::esAlumno()) {
            foreach (self::deAlumno(Auth::id()) as $j) {
                if (self::puedeSubsanar($j)) {
                    $r[] = ['tipo' => 'Justificante', 'texto' => 'Corregir tu solicitud de justificante a más tardar el ' . date('d/m/Y', (int) strtotime(self::limiteSubsanar($j))), 'enlace' => 'herramientas/mis-asistencias/justificante/' . (int) $j['id'], 'fecha' => $j['negado_en']];
                }
            }
        }
        return $r;
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

/**
 * Padrón de alumnos de la Facultad (SICDE) y número de cuenta de cada alumno con cuenta en Traza FI (migración 105).
 * Número de cuenta y nombre viven cifrados; se buscan por índice ciego. El nombre se compara sin mayúsculas, acentos,
 * eñes, partículas («de», «la»…) ni orden: «Aldo Salvador Álamo Bejarano» coincide con «ALAMO BEJARANO ALDO SALVADOR».
 */
final class PadronAlumnos
{
    private const CTX_CUENTA = 'alumnos_padron.cuenta';
    private const CTX_HUELLA = 'alumnos_padron.nombre_huella';
    private const CTX_CORREO = 'alumnos_correos.correo';

    /** Sin espacios, guiones ni ceros a la izquierda: «0244096» y «244096» son la misma cuenta. */
    public static function normalizarCuenta(string $cuenta): string
    {
        $c = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $cuenta) ?? '');
        return ltrim($c, '0');
    }

    public static function cuentaValida(string $cuenta): bool
    {
        return (bool) preg_match('/^[0-9A-Z]{5,10}$/', self::normalizarCuenta($cuenta));
    }

    public static function indice(string $cuenta): string
    {
        return Cifrado::indiceCiego(self::normalizarCuenta($cuenta), self::CTX_CUENTA);
    }

    /** Huella del nombre para comparar, en claro (no se guarda así). */
    public static function huellaNombre(string $nombre): string
    {
        return strtr(Profesores::huellaNombre($nombre), ['ñ' => 'n']);
    }

    private static function indiceNombre(string $nombre): string
    {
        return Cifrado::indiceCiego(self::huellaNombre($nombre), self::CTX_HUELLA);
    }

    /** ¿Hay padrón cargado? */
    public static function cargado(): bool
    {
        try {
            return (bool) Database::valor('SELECT 1 FROM alumnos_padron LIMIT 1');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Registros del padrón con ese número de cuenta (uno por plan cursado), el vigente primero. @return array<int,array<string,mixed>> */
    public static function porCuenta(string $cuenta): array
    {
        if (!self::cuentaValida($cuenta)) {
            return [];
        }
        $indice = self::indice($cuenta);
        $filas = Database::todas(
            "SELECT * FROM alumnos_padron WHERE cuenta_indice = ?
             ORDER BY (periodo_termino = '' AND periodo_baja = '' AND fecha_baja IS NULL) DESC, periodo_inicio DESC",
            [$indice]
        );
        foreach ($filas as &$f) {
            $f['cuenta'] = (string) Cifrado::descifrar($f['cuenta'], self::CTX_CUENTA . '#' . $indice);
            $f['nombre'] = (string) Cifrado::descifrar($f['nombre'], 'alumnos_padron.nombre#' . $indice);
        }
        return $filas;
    }

    /** ¿Hay alguien con ese nombre en el padrón? (para el registro, antes de pedir el número de cuenta) */
    public static function nombreEnPadron(string $nombre): bool
    {
        return self::huellaNombre($nombre) !== '' && (bool) Database::valor(
            'SELECT 1 FROM alumnos_padron WHERE nombre_huella = ? LIMIT 1', [self::indiceNombre($nombre)]
        );
    }

    /**
     * Compara número de cuenta y nombre con el padrón.
     * @return array{coincide:bool,registro:?array,motivo:string} motivo: '', 'sin_padron', 'no_encontrada' o 'nombre_distinto'
     */
    public static function comprobar(string $cuenta, string $nombre): array
    {
        if (!self::cargado()) {
            return ['coincide' => false, 'registro' => null, 'motivo' => 'sin_padron'];
        }
        $filas = self::porCuenta($cuenta);
        if (!$filas) {
            return ['coincide' => false, 'registro' => null, 'motivo' => 'no_encontrada'];
        }
        $huella = self::huellaNombre($nombre);
        foreach ($filas as $f) {
            if ($huella !== '' && self::huellaNombre((string) $f['nombre']) === $huella) {
                return ['coincide' => true, 'registro' => $filas[0], 'motivo' => ''];
            }
        }
        return ['coincide' => false, 'registro' => $filas[0], 'motivo' => 'nombre_distinto'];
    }

    // ------------------------------------------------------------------ número de cuenta de cada alumno

    /** @return array{cuenta:string,estado:string,origen:string,motivo:string,padron_id:?int,plan_version:?string,programa_sicde:?string,plan:?string}|null */
    public static function deUsuario(int $usuarioId): ?array
    {
        try {
            $r = Database::una(
                'SELECT c.*, p.plan_version, p.programa_sicde, p.plan FROM alumno_cuentas c LEFT JOIN alumnos_padron p ON p.id = c.padron_id WHERE c.usuario_id = ?',
                [$usuarioId]
            );
        } catch (\Throwable) {
            return null;
        }
        if (!$r) {
            return null;
        }
        $r['cuenta'] = (string) Cifrado::descifrar($r['cuenta'], 'alumno_cuentas.cuenta#' . $usuarioId);
        return $r;
    }

    /**
     * Guarda el número de cuenta que declara el alumno. Si número y nombre coinciden con el padrón y nadie más tiene ese
     * número validado, queda validado y se llena su carrera; si no, queda pendiente de la Subdirección Académica.
     * Sobre un número ya registrado (validado o en revisión) el alumno solo puede cambiarlo una vez; la administración, al actuar
     * como el alumno ($porAdministracion), sin límite. Corregir un número rechazado no cuenta como cambio.
     * @return string 'validada' o 'pendiente'
     * @throws InvalidArgumentException
     */
    public static function declarar(int $usuarioId, string $cuenta, string $nombre, bool $porAdministracion = false): string
    {
        if (!self::cuentaValida($cuenta)) {
            throw new InvalidArgumentException('Escribe tu número de cuenta tal como aparece en tu credencial (solo números).');
        }
        $actual = self::deUsuario($usuarioId);
        $esCambio = $actual && in_array($actual['estado'], ['validada', 'pendiente'], true);
        $normal = self::normalizarCuenta($cuenta);
        if ($esCambio) {
            if ($normal === self::normalizarCuenta((string) $actual['cuenta'])) {
                throw new InvalidArgumentException('Ese es el número de cuenta que ya tienes registrado.');
            }
            if (!$porAdministracion && (int) ($actual['cambios'] ?? 0) >= 1) {
                throw new InvalidArgumentException('Ya usaste tu único cambio de número de cuenta. Si hay un error, acude a la Subdirección Académica.');
            }
        }
        $indice = self::indice($normal);
        $r = self::comprobar($normal, $nombre);
        $ocupada = (bool) Database::valor(
            "SELECT 1 FROM alumno_cuentas WHERE cuenta_indice = ? AND estado = 'validada' AND usuario_id <> ?", [$indice, $usuarioId]
        );
        $estado = $r['coincide'] && !$ocupada ? 'validada' : 'pendiente';
        $motivo = $ocupada ? 'otra_cuenta' : $r['motivo'];
        if (!Identidad::verificado($usuarioId)) {
            // Sin correo comprobado nadie se queda con un número: se compara con el padrón al verificarlo (revalidarPendientes).
            [$estado, $motivo] = ['pendiente', 'sin_verificar'];
        }
        Database::ejecutar(
            "INSERT INTO alumno_cuentas (usuario_id, cuenta, cuenta_indice, estado, origen, padron_id, motivo, revisado_por, revisado_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL)
             ON DUPLICATE KEY UPDATE cuenta = VALUES(cuenta), cuenta_indice = VALUES(cuenta_indice), estado = VALUES(estado),
               origen = VALUES(origen), padron_id = VALUES(padron_id), motivo = VALUES(motivo), revisado_por = NULL, revisado_en = NULL",
            [
                $usuarioId, Cifrado::cifrar($normal, 'alumno_cuentas.cuenta#' . $usuarioId), $indice, $estado,
                $estado === 'validada' ? 'padron' : 'revision', $r['registro']['id'] ?? null, $motivo,
            ]
        );
        if ($esCambio) {
            Database::ejecutar(
                'UPDATE alumno_cuentas SET cambios = cambios + ?, cuenta_anterior = ? WHERE usuario_id = ?',
                [$porAdministracion ? 0 : 1, Cifrado::cifrar((string) $actual['cuenta'], 'alumno_cuentas.cuenta_anterior#' . $usuarioId), $usuarioId]
            );
        }
        if ($estado === 'validada') {
            self::aplicarPrograma($usuarioId, $r['registro']);
        }
        if ($estado === 'pendiente' && $motivo !== 'sin_verificar') {
            self::avisarPorValidar();
        }
        Audit::record($esCambio ? 'padron::cuenta_cambiada' : 'padron::cuenta_declarada', $estado, $esCambio && $porAdministracion ? 'Cambio hecho por la administración' : '');
        return $estado;
    }

    // ------------------------------------------------------------------ número de cuenta por correo institucional (migración 149)

    /** Índice ciego del buzón. @alumno.uaemex.mx y @uaemex.mx son el mismo buzón del alumno; cualquier otro dominio se compara completo. */
    private static function indiceCorreo(string $correo): string
    {
        $c = Identidad::normalizar($correo);
        return Cifrado::indiceCiego(preg_replace('/@(alumno\.)?uaemex\.mx$/', '', $c) ?? $c, self::CTX_CORREO);
    }

    /**
     * Carga la relación correo → número de cuenta. Repetible: cada buzón y cada número quedan una sola vez, con el último valor. Solo entra
     * lo que coincide con el padrón (número y nombre) y no se contradice dentro de la lista. Después lo aplica a las cuentas ya verificadas.
     * @param array<int,array{0:string,1:string,2:string}> $filas correo, número de cuenta y nombre
     * @return array{leidos:int,guardados:int,sin_padron:int,nombre_distinto:int,invalidos:int,repetidos:int,cuentas_asignadas:int,cuentas_en_revision:int}
     */
    public static function cargarCorreos(array $filas): array
    {
        $r = ['leidos' => count($filas), 'guardados' => 0, 'sin_padron' => 0, 'nombre_distinto' => 0, 'invalidos' => 0, 'repetidos' => 0, 'cuentas_asignadas' => 0, 'cuentas_en_revision' => 0];
        $huellas = [];
        foreach (Database::todas('SELECT DISTINCT cuenta_indice, nombre_huella FROM alumnos_padron') as $p) {
            $huellas[(string) $p['cuenta_indice']][(string) $p['nombre_huella']] = true;
        }
        $porCorreo = $porCuenta = [];
        foreach ($filas as [$correo, $cuenta, $nombre]) {
            if (!AccessControl::isUaemexEmail(Identidad::normalizar($correo)) || !self::cuentaValida($cuenta)) {
                $r['invalidos']++;
                continue;
            }
            $indice = self::indice($cuenta);
            if (!isset($huellas[$indice])) {
                $r['sin_padron']++;
            } elseif (!isset($huellas[$indice][self::indiceNombre($nombre)])) {
                $r['nombre_distinto']++;
            } else {
                $c = self::indiceCorreo($correo);
                $porCorreo[$c][$indice] = true;
                $porCuenta[$indice][$c] = true;
            }
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $borra = $pdo->prepare('DELETE FROM alumnos_correos WHERE correo_indice = ? OR cuenta_indice = ?');
            $pone = $pdo->prepare('INSERT INTO alumnos_correos (correo_indice, cuenta_indice) VALUES (?, ?)');
            foreach ($porCorreo as $c => $indices) {
                $indice = (string) array_key_first($indices);
                if (count($indices) > 1 || count($porCuenta[$indice]) > 1) {
                    $r['repetidos']++;
                    continue;
                }
                $borra->execute([(string) $c, $indice]);
                $pone->execute([(string) $c, $indice]);
                $r['guardados']++;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        foreach (Database::todas(
            "SELECT u.id FROM usuarios u LEFT JOIN alumno_cuentas c ON c.usuario_id = u.id
              WHERE u.rol = 'alumno' AND u.activo = 1 AND (c.usuario_id IS NULL OR c.estado = 'pendiente')"
        ) as $u) {
            $estado = self::asignarPorCorreo((int) $u['id']);
            $r['cuentas_asignadas'] += $estado === 'validada' ? 1 : 0;
            $r['cuentas_en_revision'] += $estado === 'pendiente' ? 1 : 0;
        }
        Audit::record('padron::correos_cargados', 'correcto', $r['guardados'] . ' correos con número de cuenta; ' . $r['cuentas_asignadas'] . ' cuentas lo recibieron');
        return $r;
    }

    /**
     * Registra el número de cuenta que corresponde al correo ya verificado del alumno, si no tiene uno validado o rechazado. El nombre de la
     * cuenta debe compartir al menos dos palabras con el del padrón (basta un nombre y un apellido); si no, o si otra cuenta ya tiene ese
     * número, queda en revisión. Un número distinto que ya escribió nunca se sustituye: queda en revisión con motivo 'correo_distinto'.
     * @return ?string 'validada', 'pendiente' o null si no hay nada que registrar
     */
    public static function asignarPorCorreo(int $usuarioId): ?string
    {
        try {
            $u = Database::una("SELECT nombre, email FROM usuarios WHERE id = ? AND rol = 'alumno' AND activo = 1", [$usuarioId]);
            if (!$u || !Identidad::verificado($usuarioId) || (Profesores::declaracion($usuarioId)['estado'] ?? '') === 'pendiente') {
                return null;
            }
            $actual = self::deUsuario($usuarioId);
            if ($actual && $actual['estado'] !== 'pendiente') {
                return null;
            }
            $indice = (string) (Database::valor('SELECT cuenta_indice FROM alumnos_correos WHERE correo_indice = ?', [self::indiceCorreo((string) $u['email'])]) ?: '');
            $fila = $indice === '' ? null : Database::una(
                "SELECT * FROM alumnos_padron WHERE cuenta_indice = ?
                 ORDER BY (periodo_termino = '' AND periodo_baja = '' AND fecha_baja IS NULL) DESC, periodo_inicio DESC LIMIT 1", [$indice]
            );
            if (!$fila) {
                return null;
            }
            if ($actual && $actual['cuenta_indice'] !== $indice) {
                if (!in_array($actual['motivo'], ['correo_distinto', 'otra_cuenta'], true)) {
                    Database::ejecutar("UPDATE alumno_cuentas SET motivo = 'correo_distinto' WHERE usuario_id = ? AND estado = 'pendiente'", [$usuarioId]);
                    Audit::record('padron::cuenta_por_correo', 'pendiente', 'Cuenta ' . $usuarioId . ': escribió un número distinto al de su correo');
                }
                return 'pendiente';
            }
            $cuenta = (string) Cifrado::descifrar($fila['cuenta'], self::CTX_CUENTA . '#' . $indice);
            $nombre = (string) Cifrado::descifrar($fila['nombre'], 'alumnos_padron.nombre#' . $indice);
            $comunes = array_intersect(array_unique(explode(' ', self::huellaNombre((string) $u['nombre']))), explode(' ', self::huellaNombre($nombre)));
            $motivo = count($comunes) < 2 ? 'nombre_distinto' : '';
            if (Database::valor("SELECT 1 FROM alumno_cuentas WHERE cuenta_indice = ? AND estado = 'validada' AND usuario_id <> ?", [$indice, $usuarioId])) {
                $motivo = 'otra_cuenta';
            }
            if ($motivo !== '' && $actual) {
                return null;   // lo que declaró ya espera revisión: no se toca
            }
            $estado = $motivo === '' ? 'validada' : 'pendiente';
            Database::ejecutar(
                'INSERT INTO alumno_cuentas (usuario_id, cuenta, cuenta_indice, estado, origen, padron_id, motivo) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE cuenta = VALUES(cuenta), cuenta_indice = VALUES(cuenta_indice), estado = VALUES(estado), origen = VALUES(origen),
                   padron_id = VALUES(padron_id), motivo = VALUES(motivo)',
                [$usuarioId, Cifrado::cifrar($cuenta, 'alumno_cuentas.cuenta#' . $usuarioId), $indice, $estado, $motivo === '' ? 'padron' : 'revision', (int) $fila['id'], $motivo]
            );
            if ($estado === 'validada') {
                self::aplicarPrograma($usuarioId, $fila);
            }
            Audit::record('padron::cuenta_por_correo', $estado, 'Cuenta ' . $usuarioId);
            return $estado;
        } catch (\Throwable $e) {
            error_log('Padrón, número por correo ' . $usuarioId . ': ' . $e->getMessage());
            return null;
        }
    }

    /** Número de cuenta que la relación de correos tiene para ese correo ('' si no está). Solo para quien valida registros. */
    public static function cuentaPorCorreo(string $correo): string
    {
        $f = Database::una('SELECT p.cuenta, p.cuenta_indice FROM alumnos_correos c JOIN alumnos_padron p ON p.cuenta_indice = c.cuenta_indice WHERE c.correo_indice = ? LIMIT 1', [self::indiceCorreo($correo)]);
        return $f ? (string) Cifrado::descifrar($f['cuenta'], self::CTX_CUENTA . '#' . $f['cuenta_indice']) : '';
    }

    /** ¿A la sesión actual (alumno) le falta registrar su número de cuenta, o se le rechazó? Para la franja del layout. */
    public static function faltaEnSesion(): bool
    {
        try {
            if (\App\Modules\Perfil\DatosRequeridos::tipo() !== 'alumno') {
                return false;
            }
            $estado = Database::valor('SELECT estado FROM alumno_cuentas WHERE usuario_id = ?', [(int) Auth::id()]);
            return $estado === null || $estado === false || $estado === 'rechazada';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Corrección de un registro por validar (Subdirección Académica o administración): nombre, correo y, en alumnos, número de cuenta.
     * El correo nuevo debe ser institucional y libre; se da por verificado porque lo corrige quien valida. Después se vuelve a comparar
     * con el padrón: si coincide, el número queda validado. $programaId (0 = sin cambio) corrige la carrera.
     * @return ?string estado del número de cuenta después de corregir (null si la cuenta no es de alumno)
     * @throws InvalidArgumentException
     */
    public static function corregirRegistro(int $usuarioId, string $nombre, string $email, string $cuenta, int $programaId = 0): ?string
    {
        $u = Database::una('SELECT id, nombre, email, rol, activo, programa_id FROM usuarios WHERE id = ?', [$usuarioId]);
        if (!$u || (int) $u['activo'] !== 1 || $u['rol'] === 'admin') {
            throw new InvalidArgumentException('Esa cuenta no se puede corregir desde aquí.');
        }
        $nombre = trim(preg_replace('/\s+/u', ' ', $nombre) ?? '');
        if (mb_strlen($nombre) < 5 || mb_strlen($nombre) > 120) {
            throw new InvalidArgumentException('Escribe el nombre completo (entre 5 y 120 caracteres).');
        }
        $correo = \App\Core\Auth::normalizarCorreoInstitucional($email);
        if ($correo === null || str_contains($correo, '+')) {
            throw new InvalidArgumentException('El correo debe ser el institucional (@uaemex.mx o un subdominio), sin agregados con «+».');
        }
        $cambios = [];
        if ($correo !== strtolower((string) $u['email'])) {
            if (!Identidad::disponible($correo, $usuarioId)) {
                throw new InvalidArgumentException('Ese correo ya pertenece a otra cuenta de Traza FI.');
            }
            $sinVerificar = !Identidad::verificado($usuarioId);
            Identidad::asignarCorreo($usuarioId, $correo, 'cambio');
            if ($sinVerificar) {
                // El correo anterior nunca se comprobó (puede ser de otra persona): no queda como alias, porque un alias sirve para recuperar el acceso.
                Database::ejecutar('DELETE FROM usuario_correos WHERE usuario_id = ? AND email = ? AND principal = 0', [$usuarioId, Identidad::normalizar((string) $u['email'])]);
            }
            try {
                Database::ejecutar('UPDATE cuenta_verificacion SET verificado_en = NOW() WHERE usuario_id = ? AND verificado_en IS NULL', [$usuarioId]);
            } catch (\Throwable) {
            }
            $cambios[] = 'correo';
        }
        if ($nombre !== (string) $u['nombre']) {
            Database::ejecutar('UPDATE usuarios SET nombre = ? WHERE id = ?', [$nombre, $usuarioId]);
            $cambios[] = 'nombre';
        }
        if ($programaId > 0 && $programaId !== (int) $u['programa_id'] && Database::valor('SELECT 1 FROM programas WHERE id = ?', [$programaId])) {
            Database::ejecutar('UPDATE usuarios SET programa_id = ? WHERE id = ?', [$programaId, $usuarioId]);
            $cambios[] = 'carrera';
        }
        $actual = self::deUsuario($usuarioId);
        $estado = $actual['estado'] ?? null;
        $cuenta = trim($cuenta);
        if ($cuenta !== '' && (!$actual || self::normalizarCuenta($cuenta) !== self::normalizarCuenta((string) $actual['cuenta']))) {
            $estado = self::declarar($usuarioId, $cuenta, $nombre, true);
            $cambios[] = 'número de cuenta';
        } elseif ($estado === 'pendiente') {
            $estado = self::revalidarPendientes($usuarioId) > 0 ? 'validada' : 'pendiente';
        }
        Audit::record('padron::registro_corregido', 'correcto', 'Cuenta ' . $usuarioId . ($cambios ? ': ' . implode(', ', $cambios) : ': sin cambios'));
        return $estado;
    }

    /** La Subdirección Académica acepta o rechaza un número de cuenta pendiente. */
    public static function resolver(int $usuarioId, bool $aceptar, int $revisorId, string $motivo = ''): void
    {
        $c = self::deUsuario($usuarioId);
        if (!$c || $c['estado'] !== 'pendiente') {
            throw new InvalidArgumentException('Esa solicitud ya no está pendiente.');
        }
        if ($aceptar && Database::valor(
            "SELECT 1 FROM alumno_cuentas WHERE cuenta_indice = ? AND estado = 'validada' AND usuario_id <> ?", [$c['cuenta_indice'], $usuarioId]
        )) {
            throw new InvalidArgumentException('Ese número de cuenta ya está validado para otra persona.');
        }
        Database::ejecutar(
            'UPDATE alumno_cuentas SET estado = ?, motivo = ?, revisado_por = ?, revisado_en = NOW() WHERE usuario_id = ?',
            [$aceptar ? 'validada' : 'rechazada', mb_substr(trim($motivo), 0, 300), $revisorId, $usuarioId]
        );
        if ($aceptar) {
            $filas = self::porCuenta($c['cuenta']);
            self::aplicarPrograma($usuarioId, $filas[0] ?? null);
        }
        Audit::record('padron::cuenta_' . ($aceptar ? 'aceptada' : 'rechazada'), 'correcto');
    }

    /** Otras cuentas que ya tienen validado el número de esta. @return int[] */
    public static function conNumeroValidado(int $usuarioId): array
    {
        return array_map('intval', array_column(Database::todas(
            "SELECT o.usuario_id FROM alumno_cuentas c JOIN alumno_cuentas o ON o.cuenta_indice = c.cuenta_indice AND o.usuario_id <> c.usuario_id AND o.estado = 'validada' WHERE c.usuario_id = ?", [$usuarioId]
        ), 'usuario_id'));
    }

    /**
     * Quien valida decide que el número es de la cuenta en revisión y no de la que ya lo tenía validado (registro repetido): esta queda
     * validada y la otra, rechazada con su motivo. No se borra ni se desactiva ninguna cuenta. @throws InvalidArgumentException
     */
    public static function pasarNumero(int $usuarioId, int $revisorId): void
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) {
            $pdo->beginTransaction();
        }
        try {
            $c = self::deUsuario($usuarioId);
            if (!$c || $c['estado'] !== 'pendiente') {
                throw new InvalidArgumentException('Esa solicitud ya no está pendiente.');
            }
            $otras = array_map('intval', array_column(Database::todas(
                "SELECT usuario_id FROM alumno_cuentas WHERE cuenta_indice = ? AND estado = 'validada' AND usuario_id <> ? FOR UPDATE", [$c['cuenta_indice'], $usuarioId]
            ), 'usuario_id'));
            if (!$otras) {
                throw new InvalidArgumentException('Ninguna otra cuenta tiene ya ese número: puedes validarlo directamente.');
            }
            foreach ($otras as $otra) {
                Database::ejecutar(
                    "UPDATE alumno_cuentas SET estado = 'rechazada', motivo = ?, revisado_por = ?, revisado_en = NOW() WHERE usuario_id = ?",
                    ['Este número de cuenta quedó en otra cuenta de Traza FI. Si tienes dos, usa la otra; si es un error, acude a la Subdirección Académica.', $revisorId, $otra]
                );
            }
            self::resolver($usuarioId, true, $revisorId);
            Audit::record('padron::cuenta_pasada', 'correcto', 'De la cuenta ' . implode(', ', $otras) . ' a la ' . $usuarioId);
            if ($propia) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Una persona, una cuenta: deja activa la cuenta $conservar con el número validado y deshabilita la repetida (no se borra; la
     * administración puede reactivarla). Nunca conserva un correo sin verificar si el otro sí lo está. Exige mismo número y mismo nombre, y que la repetida no tenga trámites ni otros registros: esos
     * se pasan antes, a mano. @throws InvalidArgumentException
     */
    public static function unificar(int $conservar, int $deshabilitar, int $revisorId): void
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) {
            $pdo->beginTransaction();
        }
        try {
            $c = self::deUsuario($conservar);
            $d = self::deUsuario($deshabilitar);
            $u = [];
            foreach (Database::todas('SELECT id, nombre, rol FROM usuarios WHERE id IN (?, ?) AND activo = 1 FOR UPDATE', [$conservar, $deshabilitar]) as $f) {
                $u[(int) $f['id']] = $f;
            }
            if ($conservar === $deshabilitar || count($u) !== 2 || !$c || !$d || $c['cuenta_indice'] !== $d['cuenta_indice']) {
                throw new InvalidArgumentException('Esas dos cuentas ya no comparten el mismo número.');
            }
            if ($u[$conservar]['rol'] !== 'alumno' || $u[$deshabilitar]['rol'] !== 'alumno'
                || self::huellaNombre((string) $u[$conservar]['nombre']) !== self::huellaNombre((string) $u[$deshabilitar]['nombre'])) {
                throw new InvalidArgumentException('Solo se unifican dos cuentas de alumno con el mismo nombre.');
            }
            if (!Identidad::verificado($conservar) && Identidad::verificado($deshabilitar)) {
                throw new InvalidArgumentException('Se conserva siempre la cuenta con el correo verificado; no se cambió nada.');
            }
            if ($n = self::registrosPropios($deshabilitar)) {
                throw new InvalidArgumentException('La cuenta que se deshabilitaría tiene registros propios (' . $n . '), como trámites o solicitudes. Hay que pasarlos a la otra cuenta antes de unificar; no se cambió nada.');
            }
            Database::ejecutar(
                "UPDATE alumno_cuentas SET estado = 'rechazada', motivo = 'Cuenta repetida: se conserva la otra cuenta de la misma persona.', revisado_por = ?, revisado_en = NOW() WHERE usuario_id = ?",
                [$revisorId, $deshabilitar]
            );
            if ($c['estado'] === 'pendiente') {
                self::resolver($conservar, true, $revisorId);
            } elseif ($c['estado'] !== 'validada') {
                throw new InvalidArgumentException('La cuenta que se conserva no tiene un número por validar.');
            }
            Database::ejecutar('UPDATE usuarios SET activo = 0 WHERE id = ?', [$deshabilitar]);
            // Valen los datos de SICDE: si la carrera de la cuenta que queda no es ninguna de las del padrón, se corrige.
            $carreras = array_values(array_filter(array_map('intval', array_column(self::porCuenta($c['cuenta']), 'programa_id'))));
            if ($carreras) {
                Database::ejecutar('UPDATE usuarios SET programa_id = ? WHERE id = ? AND (programa_id IS NULL OR programa_id NOT IN (' . implode(',', $carreras) . '))', [$carreras[0], $conservar]);
            }
            if ($propia) {
                $pdo->commit();
            }
            Audit::record('padron::cuentas_unificadas', 'correcto', 'Se conserva la cuenta ' . $conservar . '; se deshabilitó la ' . $deshabilitar);
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Registros de una cuenta fuera de los que deja el solo hecho de registrarse y navegar. */
    public static function registrosPropios(int $usuarioId): int
    {
        $ajenos = ['alumno_cuentas', 'usuario_correos', 'cuenta_verificacion', 'cuenta_activaciones', 'auditoria_acciones', 'aviso_lecturas',
            'aviso_visitas', 'aviso_preferencias', 'push_suscripciones', 'padron_avisos', 'usuarios'];
        $n = 0;
        foreach (Database::todas(
            "SELECT DISTINCT c.TABLE_NAME AS t, c.COLUMN_NAME AS col FROM information_schema.COLUMNS c
               JOIN information_schema.TABLES b ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME AND b.TABLE_TYPE = 'BASE TABLE'
               LEFT JOIN information_schema.KEY_COLUMN_USAGE k ON k.TABLE_SCHEMA = c.TABLE_SCHEMA AND k.TABLE_NAME = c.TABLE_NAME
                 AND k.COLUMN_NAME = c.COLUMN_NAME AND k.REFERENCED_TABLE_NAME = 'usuarios'
              WHERE c.TABLE_SCHEMA = DATABASE() AND (k.COLUMN_NAME IS NOT NULL OR c.COLUMN_NAME IN ('usuario_id', 'alumno_id', 'creado_por'))"
        ) as $c) {
            if (!in_array($c['t'], $ajenos, true) && !str_starts_with((string) $c['t'], 'zz_bak_')) {
                $n += (int) Database::valor('SELECT COUNT(*) FROM `' . $c['t'] . '` WHERE `' . $c['col'] . '` = ?', [$usuarioId]);
            }
        }
        return $n;
    }

    /** Cuenta activa y con correo verificado que ya tiene validado ese número: no se registra otra. @return ?array{id:int,nombre:string,email:string} */
    public static function titularDelNumero(string $cuenta): ?array
    {
        foreach (Database::todas(
            "SELECT u.id, u.nombre, u.email FROM alumno_cuentas c JOIN usuarios u ON u.id = c.usuario_id AND u.activo = 1 WHERE c.cuenta_indice = ? AND c.estado = 'validada'",
            [self::indice($cuenta)]
        ) as $u) {
            if (Identidad::verificado((int) $u['id'])) {
                return $u;
            }
        }
        return null;
    }

    /** Notificación a quien valida los números de cuenta (la Subdirección Académica). */
    public static function avisarPorValidar(): void
    {
        PorHacer::avisar(PorHacer::subdireccion(), 'Números de cuenta por validar', 'Hay números de cuenta de alumnos que no coincidieron con el padrón y esperan tu revisión.', 'padron/validar', 'padron');
    }

    /** @return array<int,array<string,mixed>> números de cuenta por revisar, con el nombre de la cuenta y lo que dice el padrón */
    public static function pendientesDeRevision(): array
    {
        try {
            $filas = Database::todas(
                "SELECT c.usuario_id, c.cuenta, c.motivo, c.creado_en, c.actualizado_en, u.nombre, u.email
                 FROM alumno_cuentas c JOIN usuarios u ON u.id = c.usuario_id
                 WHERE c.estado = 'pendiente' AND c.motivo <> 'sin_verificar' AND u.activo = 1 ORDER BY c.actualizado_en"
            );
        } catch (\Throwable) {
            return [];
        }
        foreach ($filas as &$f) {
            $f['cuenta'] = (string) Cifrado::descifrar($f['cuenta'], 'alumno_cuentas.cuenta#' . $f['usuario_id']);
            $f['padron'] = self::porCuenta($f['cuenta']);
        }
        return $filas;
    }

    /** Llena la carrera del alumno con la del padrón si aún no la tiene. */
    private static function aplicarPrograma(int $usuarioId, ?array $registro): void
    {
        if ($registro && !empty($registro['programa_id'])) {
            Database::ejecutar('UPDATE usuarios SET programa_id = ? WHERE id = ? AND programa_id IS NULL', [(int) $registro['programa_id'], $usuarioId]);
        }
    }

    // ------------------------------------------------------------------ carga del padrón

    private const COLUMNAS = ['cuenta', 'apellido_paterno', 'apellido_materno', 'nombre', 'plan_version', 'periodo_inicio', 'periodo_termino', 'periodo_baja', 'fecha_baja'];

    /**
     * Carga o actualiza el padrón desde el CSV de SICDE (columnas de padron_SICDE_*.csv). Repetible: actualiza por número de
     * cuenta y Plan-Versión, nunca borra. @return array{registros:int,nuevos:int,actualizados:int,omitidos:int}
     * @throws InvalidArgumentException
     */
    public static function cargarCsv(string $contenido, ?int $usuarioId): array
    {
        if (!Cifrado::disponible()) {
            throw new InvalidArgumentException('Falta la llave de cifrado del sitio: el padrón no se puede guardar sin ella.');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        $lineas = preg_split('/\r\n|\n|\r/', trim($contenido)) ?: [];
        $enc = array_map(static fn($c) => strtolower(trim((string) $c)), str_getcsv((string) array_shift($lineas), ',', '"', ''));
        foreach (self::COLUMNAS as $c) {
            if (!in_array($c, $enc, true)) {
                throw new InvalidArgumentException('El archivo no tiene la columna «' . $c . '». Usa el CSV exportado de SICDE.');
            }
        }
        $pos = array_flip($enc);
        $programas = [];
        foreach (Database::todas('SELECT id, siglas FROM programas') as $p) {
            $programas[strtoupper((string) $p['siglas'])] = (int) $p['id'];
        }
        $r = ['registros' => 0, 'nuevos' => 0, 'actualizados' => 0, 'omitidos' => 0];
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $cargaId = Database::ejecutar(
                'INSERT INTO alumnos_padron_cargas (archivo_sha256, cargado_por) VALUES (?, ?)', [hash('sha256', $contenido), $usuarioId]
            );
            $n = $pdo->prepare(
                'INSERT INTO alumnos_padron (cuenta_indice, cuenta, nombre, nombre_huella, plan_version, programa_sicde, plan, programa_id,
                   periodo_inicio, periodo_termino, periodo_baja, fecha_baja, carga_id)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE cuenta = VALUES(cuenta), nombre = VALUES(nombre), nombre_huella = VALUES(nombre_huella),
                   programa_sicde = VALUES(programa_sicde), plan = VALUES(plan), programa_id = VALUES(programa_id),
                   periodo_inicio = VALUES(periodo_inicio), periodo_termino = VALUES(periodo_termino), periodo_baja = VALUES(periodo_baja),
                   fecha_baja = VALUES(fecha_baja), carga_id = VALUES(carga_id)'
            );
            foreach ($lineas as $linea) {
                if (trim($linea) === '') {
                    continue;
                }
                $v = str_getcsv($linea, ',', '"', '');
                $g = static fn(string $c): string => trim((string) ($v[$pos[$c]] ?? ''));
                $cuenta = self::normalizarCuenta($g('cuenta'));
                $nombre = trim(preg_replace('/\s+/u', ' ', $g('apellido_paterno') . ' ' . $g('apellido_materno') . ' ' . $g('nombre')) ?? '');
                $pv = strtoupper($g('plan_version'));
                if (!self::cuentaValida($cuenta) || $nombre === '' || $pv === '') {
                    $r['omitidos']++;
                    continue;
                }
                $i = strrpos($pv, '-');
                $programa = $i ? substr($pv, 0, $i) : $pv;
                $fecha = \DateTime::createFromFormat('!d/m/Y', $g('fecha_baja'));
                $indice = self::indice($cuenta);
                $n->execute([
                    $indice, Cifrado::cifrar($cuenta, self::CTX_CUENTA . '#' . $indice), Cifrado::cifrar($nombre, 'alumnos_padron.nombre#' . $indice),
                    self::indiceNombre($nombre), $pv, $programa, $i ? substr($pv, $i + 1) : '', $programas[$programa] ?? null,
                    substr($g('periodo_inicio'), 0, 8), substr($g('periodo_termino'), 0, 8), substr($g('periodo_baja'), 0, 8),
                    $fecha ? $fecha->format('Y-m-d') : null, $cargaId,
                ]);
                $r['registros']++;
                $filas = $n->rowCount();
                if ($filas === 1) {
                    $r['nuevos']++;
                } elseif ($filas === 2) {
                    $r['actualizados']++;
                }
            }
            Database::ejecutar('UPDATE alumnos_padron_cargas SET registros = ?, nuevos = ?, actualizados = ? WHERE id = ?',
                [$r['registros'], $r['nuevos'], $r['actualizados'], $cargaId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        Audit::record('padron::carga', 'correcto');
        $r['revalidados'] = self::revalidarPendientes();
        return $r;
    }

    /**
     * Se llama al verificar el correo y al cargar el padrón. Vuelve a comparar los números en revisión que esperaban el correo o que no coincidieron por el padrón (sin padrón cargado, número no
     * encontrado o nombre distinto); los que ahora coinciden quedan validados como si se hubieran registrado con el padrón ya cargado.
     * Los que siguen sin coincidir, o cuyo número ya validó otra cuenta, se quedan en «Validar registros».
     * @return int cuántos quedaron validados
     */
    public static function revalidarPendientes(?int $soloUsuario = null): int
    {
        if (!self::cargado()) {
            return 0;
        }
        $n = 0;
        $filas = $soloUsuario !== null
            ? Database::todas(
                "SELECT c.usuario_id, c.cuenta, c.cuenta_indice, u.nombre FROM alumno_cuentas c JOIN usuarios u ON u.id = c.usuario_id
                  WHERE c.estado = 'pendiente' AND c.usuario_id = ?", [$soloUsuario])
            : Database::todas(
                "SELECT c.usuario_id, c.cuenta, c.cuenta_indice, u.nombre FROM alumno_cuentas c JOIN usuarios u ON u.id = c.usuario_id
                  WHERE c.estado = 'pendiente' AND c.motivo IN ('sin_padron', 'no_encontrada', 'nombre_distinto', 'sin_verificar', 'correo_distinto')"
            );
        foreach ($filas as $f) {
            $uid = (int) $f['usuario_id'];
            if (!Identidad::verificado($uid)) {
                continue;
            }
            try {
                $cuenta = (string) Cifrado::descifrar((string) $f['cuenta'], 'alumno_cuentas.cuenta#' . $uid);
                $r = self::comprobar(self::normalizarCuenta($cuenta), (string) $f['nombre']);
                if (!$r['coincide']) {
                    if ($r['motivo'] !== '') {
                        Database::ejecutar("UPDATE alumno_cuentas SET motivo = ? WHERE usuario_id = ? AND estado = 'pendiente'", [$r['motivo'], $uid]);
                    }
                    continue;
                }
                if (Database::valor("SELECT 1 FROM alumno_cuentas WHERE cuenta_indice = ? AND estado = 'validada' AND usuario_id <> ?", [$f['cuenta_indice'], $uid])) {
                    Database::ejecutar("UPDATE alumno_cuentas SET motivo = 'otra_cuenta' WHERE usuario_id = ? AND estado = 'pendiente'", [$uid]);
                    continue;
                }
                $st = Database::pdo()->prepare(
                    "UPDATE alumno_cuentas SET estado = 'validada', origen = 'padron', padron_id = ?, motivo = '' WHERE usuario_id = ? AND estado = 'pendiente'"
                );
                $st->execute([$r['registro']['id'] ?? null, $uid]);
                if ($st->rowCount() > 0) {
                    self::aplicarPrograma($uid, $r['registro']);
                    $n++;
                }
            } catch (\Throwable $e) {
                error_log('Padrón, revalidar cuenta ' . $uid . ': ' . $e->getMessage());
            }
        }
        if ($n) {
            Audit::record('padron::revalidacion', 'correcto', $n . ' números de cuenta validados con el padrón');
        }
        return $n;
    }

    /** Última carga, para mostrarla en la pantalla de carga. */
    public static function ultimaCarga(): ?array
    {
        try {
            return Database::una('SELECT c.*, u.nombre AS cargado_por_nombre FROM alumnos_padron_cargas c LEFT JOIN usuarios u ON u.id = c.cargado_por ORDER BY c.id DESC LIMIT 1');
        } catch (\Throwable) {
            return null;
        }
    }
}

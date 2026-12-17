<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Autenticación por sesión y token CSRF.
 */
final class Auth
{
    public const DURACION_SESION_NORMAL = 7200;
    public const DURACION_SESION_PERSISTENTE = 432000;

    /**
     * Acepta el usuario institucional solo o un correo completo de uaemex.mx
     * (incluidos sus subdominios) y devuelve el correo en minúsculas.
     * Cualquier otro dominio, carácter de control o formato ambiguo se rechaza.
     */
    public static function normalizarCorreoInstitucional(string $entrada): ?string
    {
        $entrada = strtolower(trim($entrada));
        if ($entrada === '' || strlen($entrada) > 75 || preg_match('/[\x00-\x20\x7f]/', $entrada)) {
            return null;
        }

        if (!str_contains($entrada, '@')) {
            $entrada .= '@uaemex.mx';
        }

        if (substr_count($entrada, '@') !== 1) {
            return null;
        }

        [$usuario, $dominio] = explode('@', $entrada, 2);
        $esDominioUaemex = $dominio === 'uaemex.mx'
            || str_ends_with($dominio, '.uaemex.mx');
        if (!$esDominioUaemex
            || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*uaemex\.mx$/D', $dominio)
            || filter_var($entrada, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $entrada;
    }

    /**
     * Correo con el que se puede iniciar sesión: el institucional o, solo si ya existe una cuenta de egresado validada por
     * Titulación (usuarios.egresado_externo), su correo personal. Nunca abre una cuenta nueva ni acepta otro dominio.
     */
    public static function normalizarCorreoAcceso(string $entrada): ?string
    {
        $inst = self::normalizarCorreoInstitucional($entrada);
        if ($inst !== null) {
            return $inst;
        }
        $e = strtolower(trim($entrada));
        if ($e === '' || strlen($e) > 120 || substr_count($e, '@') !== 1 || filter_var($e, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        try {
            return Database::valor('SELECT 1 FROM usuarios WHERE email = ? AND egresado_externo = 1 AND activo = 1', [$e]) ? $e : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Contraseñas iniciales que estuvieron escritas en el repositorio público: ya no abren ninguna cuenta,
     * aunque su hash siga guardado. La persona define una nueva con «¿Olvidaste tu contraseña?».
     */
    public static function claveRetirada(string $clave): bool
    {
        return in_array(strtolower(trim($clave)), ['fi2026'], true);
    }

    public static function intentar(string $email, string $clave): bool
    {
        $email = self::normalizarCorreoInstitucional($email) ?? '';
        if ($email === '' || self::claveRetirada($clave)) {
            return false;
        }
        $u = Database::una(
            'SELECT u.*, d.nombre AS departamento, d.clave AS depto_clave, a.nombre AS area,
                    p.siglas AS programa_siglas, p.nombre AS programa, p.nivel AS programa_nivel
               FROM usuarios u
               LEFT JOIN departamentos d ON d.id = u.departamento_id
               LEFT JOIN areas a ON a.id = d.area_id
               LEFT JOIN programas p ON p.id = u.programa_id
              WHERE u.email = ? AND u.activo = 1',
            [$email]
        );
        if ($u && (int)$u['permite_contrasena'] === 0) {
            return false;
        }
        if ($u && password_verify($clave, $u['password_hash'])) {
            $nuevosRestantes = max(0, ((int)$u['logins_contrasena_restantes']) - 1);
            $nuevoPermite = $nuevosRestantes > 0 ? 1 : 0;
            AccessControl::internal(fn()=>Database::ejecutar(
                'UPDATE usuarios SET logins_contrasena_restantes = ?, permite_contrasena = ? WHERE id = ?',
                [$nuevosRestantes, $nuevoPermite, $u['id']]
            ));
            $u['logins_contrasena_restantes'] = $nuevosRestantes;
            $u['permite_contrasena'] = $nuevoPermite;

            unset($u['password_hash']);
            session_regenerate_id(true);
            $_SESSION['usuario'] = $u;
            $_SESSION['_ultima_actividad'] = time();
            $_SESSION['_autenticado_en'] = time();
            Audit::record('inicio_sesion','correcto','Contraseña');
            return true;
        }
        return false;
    }

    public static function iniciarSesion(array $u, bool $permanecer = false): void
    {
        if (isset($u['id']) && (int)$u['logins_contrasena_restantes'] > 0) {
            $nuevosRestantes = max(0, ((int)$u['logins_contrasena_restantes']) - 1);
            $nuevoPermite = $nuevosRestantes > 0 ? 1 : 0;
            AccessControl::internal(fn()=>Database::ejecutar(
                'UPDATE usuarios SET logins_contrasena_restantes = ?, permite_contrasena = ? WHERE id = ?',
                [$nuevosRestantes, $nuevoPermite, $u['id']]
            ));
            $u['logins_contrasena_restantes'] = $nuevosRestantes;
            $u['permite_contrasena'] = $nuevoPermite;
        }

        unset($u['password_hash']);
        session_regenerate_id(true);
        $ahora = time();
        $_SESSION['usuario'] = $u;
        $_SESSION['_ultima_actividad'] = $ahora;
        if ($permanecer) {
            $expira = $ahora + self::DURACION_SESION_PERSISTENTE;
            $_SESSION['_sesion_persistente_hasta'] = $expira;
            self::emitirCookieSesion($expira);
        } else {
            unset($_SESSION['_sesion_persistente_hasta']);
        }
        $_SESSION['_autenticado_en'] = time();
        DispositivoConocido::recordar((int) $u['id']);
        Audit::record('inicio_sesion','correcto','Acceso verificado por el método de autenticación');
    }

    /** ¿La persona se identificó en los últimos minutos? Requisito para cambiar su segundo factor. */
    public static function recienAutenticado(int $segundos = 1800): bool
    {
        return time() - (int) ($_SESSION['_autenticado_en'] ?? 0) <= $segundos;
    }

    /** Expira sesiones autenticadas inactivas para reducir secuestros persistentes. */
    public static function validarVigencia(): void
    {
        if (!self::usuario()) return;
        $ahora = time();
        $expiraPersistente = (int) ($_SESSION['_sesion_persistente_hasta'] ?? 0);
        if ($expiraPersistente > 0) {
            if ($ahora > $expiraPersistente) {
                self::salir();
                redirigir('login');
            }
            $_SESSION['_ultima_actividad'] = $ahora;
            return;
        }

        $ultima = (int) ($_SESSION['_ultima_actividad'] ?? $ahora);
        if ($ahora - $ultima > self::DURACION_SESION_NORMAL) {
            self::salir();
            redirigir('login');
        }
        $_SESSION['_ultima_actividad'] = $ahora;
    }

    private static function emitirCookieSesion(int $expira): void
    {
        $parametros = session_get_cookie_params();
        $opciones = [
            'expires' => $expira,
            'path' => $parametros['path'] ?: '/',
            'secure' => (bool) ($parametros['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        if (!empty($parametros['domain'])) {
            $opciones['domain'] = $parametros['domain'];
        }
        setcookie(session_name(), session_id(), $opciones);
    }

    public static function salir(): void
    {
        Audit::record('cierre_sesion');
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    /** Usuario en sesión (o null). */
    public static function usuario(): ?array
    {
        return $_SESSION['usuario'] ?? null;
    }

    public static function departamentoId(): int
    {
        return (int) (self::usuario()['departamento_id'] ?? 0);
    }

    public static function id(): int
    {
        return (int) (self::usuario()['id'] ?? 0);
    }

    public static function rol(): string
    {
        return self::usuario()['rol'] ?? '';
    }

    /** Rol principal y los roles adicionales de la persona (sin repetir). */
    public static function roles(): array
    {
        $u = self::usuario();
        if (!$u) return [];
        $roles = [(string) ($u['rol'] ?? '')];
        foreach ($u['roles_extra'] ?? [] as $extra) $roles[] = (string) $extra['rol'];
        return array_values(array_unique(array_filter($roles)));
    }

    /** ¿El usuario tiene alguno de estos roles (el principal o uno adicional)? */
    public static function tieneRol(string ...$roles): bool
    {
        return (bool) array_intersect(self::roles(), $roles);
    }

    /** Claves de todos los departamentos o coordinaciones en los que la persona tiene adscripción. */
    public static function deptoClaves(): array
    {
        $u = self::usuario();
        if (!$u) return [];
        $claves = [(string) ($u['depto_clave'] ?? '')];
        foreach ($u['roles_extra'] ?? [] as $extra) $claves[] = (string) ($extra['depto_clave'] ?? '');
        return array_values(array_unique(array_filter($claves)));
    }

    /** Identificadores de todos los departamentos o coordinaciones de la persona. */
    public static function departamentoIds(): array
    {
        $u = self::usuario();
        if (!$u) return [];
        $ids = [(int) ($u['departamento_id'] ?? 0)];
        foreach ($u['roles_extra'] ?? [] as $extra) $ids[] = (int) $extra['departamento_id'];
        return array_values(array_unique(array_filter($ids)));
    }

    /** Programas a los que está adscrita la persona: el principal, los de sus roles adicionales y los de profesorado. */
    public static function programaIds(): array
    {
        $u = self::usuario();
        if (!$u) return [];
        $ids = [(int) ($u['programa_id'] ?? 0)];
        foreach ($u['roles_extra'] ?? [] as $extra) $ids[] = (int) $extra['programa_id'];
        foreach ($u['programas_profesor'] ?? [] as $pid) $ids[] = (int) $pid;
        return array_values(array_unique(array_filter($ids)));
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfValido(): bool
    {
        return hash_equals(self::csrfToken(), $_POST['_csrf'] ?? '');
    }

    /** Conserva únicamente destinos internos reconocidos después del login. */
    public static function recordarDestino(string $ruta): void
    {
        if (self::destinoPermitido($ruta)) {
            $_SESSION['_destino_login'] = $ruta;
        }
    }

    /** Recupera una sola vez el destino pendiente; nunca acepta una URL externa. */
    public static function consumirDestino(): string
    {
        $ruta = (string) ($_SESSION['_destino_login'] ?? '');
        unset($_SESSION['_destino_login']);
        return self::destinoPermitido($ruta) ? $ruta : '';
    }

    /**
     * ¿La petición es la apertura de una página (un enlace, el navegador)? Las llamadas en segundo plano
     * (fetch, conteos, descargas de recursos) no deben convertirse en el destino después de iniciar sesión.
     */
    public static function esNavegacion(): bool
    {
        $modo = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
        if ($modo !== '') return $modo === 'navigate';
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) return false;
        $acepta = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return $acepta === '' || str_contains($acepta, 'text/html') || str_contains($acepta, '*/*');
    }

    /**
     * Destinos internos que pueden retomarse tras iniciar sesión: cualquier página del sitio (ruta relativa,
     * sin esquema, sin «//» ni «..»), más los formatos históricos (folios de la fila, revisión de protocolos, QR).
     */
    private static function destinoPermitido(string $ruta): bool
    {
        if ($ruta === '' || strlen($ruta) > 400) return false;
        $camino = explode('?', $ruta, 2)[0];
        if (!preg_match('#^(login|logout|salir|registro|activar)(/|$)#', $camino)
            && !str_contains($camino, '//') && !str_contains($camino, '..')
            && preg_match('#^[a-z0-9][A-Za-z0-9_\-./]*(\?[A-Za-z0-9_\-.=&%+,:~]*)?$#D', $ruta)) {
            return true;
        }
        return $ruta === 'ca_dsyc'
            || (bool) preg_match('#^fila/[a-z0-9_-]{2,30}/reg\.php\?[A-Z][A-Z0-9]{1,5}-[A-Z2-9-]{30,40}$#', $ruta)
            || (bool) preg_match('#^titulacion/revision/t/[A-Za-z0-9_-]{40,50}$#', $ruta)
            || (bool) preg_match('#^eventos/\d{1,9}/asistir/[a-f0-9]{32}$#', $ruta)
            || (bool) preg_match('#^f/[a-z0-9-]{3,80}$#', $ruta)
            // Enlace del correo «Notificar dictamen» (Consejos): tras iniciar sesión regresa al dictamen.
            || (bool) preg_match('#^consejos/dictamen/[A-Za-z0-9_-]{40,50}$#', $ruta)
            // Enlaces de los avisos por correo que piden firmar o consultar algo con sesión.
            || (bool) preg_match('#^(constancias/firmar(/\d{1,9})?|constancias|posgrado/firmas|posgrado/firma/mia/\d{1,9}|titulacion/firma/mia/\d{1,9}|titulacion/pendientes|titulacion/constancias|notificaciones)$#', $ruta);
    }
}

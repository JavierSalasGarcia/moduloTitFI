<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Router con patrones tipo "GET /solicitudes/{id}".
 * Funciona con Apache (.htaccess) y con el servidor embebido de PHP.
 * Aplica sesión, roles de módulo y CSRF (todo POST) de forma central.
 * Las rutas de descarga marcadas «token» (o «publico_token») solo se atienden por /archivo/{token} (ver Descargas).
 * «previa» marca un POST que solo muestra una vista previa y no guarda nada en la base: el MCP lo ejecuta sin código de confirmación.
 */
final class Router
{
    /** @var array[] */
    private array $rutas = [];

    public function registrarModulo(array $modulo): void
    {
        foreach ($modulo['rutas'] as $patron => $destino) {
            [$metodo, $ruta] = explode(' ', $patron, 2);
            $partes = preg_split('/(\{[a-z][A-Za-z0-9_]*\})/', rtrim($ruta, '/'), -1, PREG_SPLIT_DELIM_CAPTURE);
            $regex = '';
            foreach ($partes as $parte) {
                if (preg_match('/^\{([a-z][A-Za-z0-9_]*)\}$/D', $parte, $parametro)) {
                    $regex .= '(?P<' . $parametro[1] . '>[^/]+)';
                } else {
                    $regex .= preg_quote($parte, '#');
                }
            }
            $regex = '#^' . $regex . '/?$#D';
            $this->rutas[] = [
                'metodo'  => strtoupper($metodo),
                'regex'   => $regex,
                'destino' => [$destino[0], $destino[1]],
                'publico' => !empty($modulo['publico']) || in_array($destino[2] ?? '', ['publico', 'publico_token'], true),
                'token'   => in_array($destino[2] ?? '', ['token', 'publico_token'], true),
                'auditoria_anonima' => (($destino[2] ?? '') === 'auditoria_anonima'),
                'roles'   => $modulo['roles'] ?? null,
                'modulo'  => $modulo['clave'],
                'nombre'  => (string) ($modulo['nombre'] ?? ''),
            ];
        }
    }

    public function despachar(): void
    {
        Auth::validarVigencia();
        AccessControl::refresh();
        $metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($metodo === 'POST') {
            unset($_SESSION['_pendientes']);   // una acción puede atender un pendiente: la insignia se vuelve a contar
        }
        $base   = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        $ruta   = rawurldecode(parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
        if (str_contains($ruta, "\0") || str_contains($ruta, '\\')) {
            http_response_code(400);
            exit('Ruta no válida.');
        }
        if ($base && str_starts_with($ruta, $base)) {
            $ruta = substr($ruta, strlen($base));
        }
        $ruta = '/' . trim($ruta, '/');
        if ($ruta === '/index.php') {
            $ruta = '/';
        }
        // Descarga por token: se atiende la ruta original que guarda el token, con todas sus reglas de acceso.
        $porToken = false;
        if ($metodo === 'GET' && preg_match('#^/archivo/([0-9a-f]{32})$#D', $ruta, $t)) {
            $original = Descargas::ruta($t[1]);
            if ($original !== null) {
                $ruta = $original;
                $porToken = true;
            }
        }

        // Cuenta de egresado (correo personal validado por Titulación): su alcance es solo el módulo de Titulación.
        $egresado = !empty(Auth::usuario()['egresado_externo']);
        if ($egresado && $metodo === 'GET' && $ruta === '/') {
            redirigir('titulacion/pendientes');
        }

        foreach ($this->rutas as $r) {
            if ($r['metodo'] === $metodo && $r['token'] === $porToken && preg_match($r['regex'], $ruta, $m)) {
                $usuario = Auth::usuario();
                if (!$r['publico']) {
                    if (!$usuario) {
                        // Enlace compartido a una página con sesión: se explica por qué se pide entrar y,
                        // al terminar el ingreso, se regresa a esa misma página (nunca a una URL externa).
                        if ($metodo === 'GET' && Auth::esNavegacion()) {
                            $consulta = (string) ($_SERVER['QUERY_STRING'] ?? '');
                            Auth::recordarDestino(ltrim($ruta, '/') . ($consulta !== '' ? '?' . $consulta : ''));
                            $seccion = (string) ($r['nombre'] ?? '');
                            flash('alerta', 'Para ver ' . ($seccion !== '' ? 'la sección «' . $seccion . '»' : 'esta página')
                                . ' necesitas iniciar sesión en Traza FI. Al entrar te llevaremos directo ahí.');
                        }
                        redirigir('login');
                    }
                    if ($egresado && !in_array($r['modulo'], ['titulacion', 'libros', 'auth', 'seguridad', 'herramientas'], true)) {
                        Audit::record($r['modulo'].'::acceso','denegado','Cuenta de egresado: solo Titulación');
                        http_response_code(403);
                        View::render('errores/403', ['titulo' => 'Acceso restringido']);
                        return;
                    }
                    if ($r['roles'] && !array_intersect(Auth::roles(), $r['roles']) && !Acceso::entraAlModulo((string) $r['modulo'])) {
                        Audit::record($r['modulo'].'::acceso','denegado','Permisos insuficientes');
                        http_response_code(403);
                        View::render('errores/403', ['titulo' => 'Acceso restringido']);
                        return;
                    }
                }
                if (in_array($metodo, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !Auth::csrfValido()) {
                    Audit::record($r['modulo'].'::csrf','denegado','Sesión o formulario no válido');
                    http_response_code(419);
                    exit('Sesión expirada. Regresa y vuelve a intentarlo.');
                }
                // Pasado el plazo sin verificar el correo no se entra al sitio: solo se puede verificar o salir.
                if (AccessControl::vencida() && !in_array($ruta, ['/cuenta/verificar', '/cuenta/reenviar', '/logout', '/acerca'], true)) {
                    Audit::record($r['modulo'].'::acceso','denegado','Correo sin verificar: plazo vencido');
                    redirigir('cuenta/verificar');
                }
                // Sin correo verificado no se ven documentos ni trámites: se explica cómo verificarlo (docs/CUENTAS_SIN_VERIFICAR.md).
                if (!$r['publico'] && $metodo === 'GET' && AccessControl::sinDocumentos((string) $r['modulo'], $ruta)) {
                    Audit::record($r['modulo'].'::acceso','denegado','Correo sin verificar: documentos');
                    if (!Auth::esNavegacion()) AccessControl::deny();
                    AccessControl::verAviso();
                    http_response_code(403);
                    View::render('errores/sin_verificar', ['titulo' => 'Verifica tu correo'], 'app');
                    return;
                }
                // Sin correo verificado no se consulta el directorio: un correo inventado no debe dar nombres ni correos de nadie.
                if (AccessControl::pending() && preg_match('#^/(tickets/nuevo|teams|grupos-destinatarios|firmas/nuevo|reuniones(?!/(invitacion|historial)/)|ajustes|ca_dsyc)(/|$)|/(personas|profesores|buscar-profesores|destinatarios)$#D', $ruta)) {
                    Audit::record($r['modulo'].'::acceso','denegado','Correo sin verificar: directorio de personas');
                    flash('alerta', 'Verifica tu correo para usar esta sección.');
                    redirigir('cuenta/verificar');
                }
                // Alumnado y profesorado con correo verificado completan su perfil antes de usar el sitio (Perfil\DatosRequeridos).
                if (!$r['publico'] && !in_array($r['modulo'], ['auth', 'seguridad'], true) && $ruta !== '/perfil/completar'
                    && \App\Modules\Perfil\DatosRequeridos::pendiente()) {
                    if ($metodo === 'GET') {
                        \App\Modules\Perfil\DatosRequeridos::recordarDestino(ltrim($ruta, '/'));
                    }
                    redirigir('perfil/completar');
                }
                [$clase, $accion] = $r['destino'];
                // Abrir la página a la que lleva una notificación la da por leída (nunca con «Entrar como…» ni por MCP: no la abrió la persona).
                if ($metodo === 'GET' && $usuario && !$r['publico'] && !isset($_SESSION['impersonador']) && Auth::esNavegacion() && empty($_SERVER['TRAZAFI_MCP'])) {
                    \App\Modules\Notificaciones\Notificaciones::marcarVista([...Identidad::correosDeUsuario((int) $usuario['id']), (string) $usuario['email']], $ruta);
                }
                if (isset($_SESSION['impersonador']) && ($r['modulo']==='seguridad' || $r['modulo']==='auth') && !in_array($accion,['salir','volver'],true)) {
                    http_response_code(403); exit('Vuelve a tu cuenta para gestionar credenciales o verificar un correo.');
                }
                if ($metodo !== 'GET' && AccessControl::pending() && !in_array($ruta,['/cuenta/verificar','/cuenta/reenviar','/cuenta/volver','/consulta','/logout'],true)) AccessControl::deny();
                // El editor público guarda su propia bitácora de revisiones y debe
                // poder consultarse aunque la BD principal no esté disponible.
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                $ejecutar = function () use ($r, $usuario, $accion, $clase, $params): void {
                    if (!($r['modulo'] === 'plan' && !$usuario)) {
                        Audit::record($r['modulo'].'::'.$accion,'solicitado');
                    }
                    (new $clase($r['modulo']))->$accion(...array_values($params));
                };
                if ($r['auditoria_anonima']) {
                    Audit::anonymous($ejecutar);
                } else {
                    $ejecutar();
                }
                return;
            }
        }

        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Página no encontrada'], Auth::usuario() ? 'app' : 'auth');
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Identidad;
use App\Modules\Reuniones\Services\HostingerMailer;

final class PerfilController extends Controller
{
    public function index(): void
    {
        $id = Auth::id();
        // Solo el alumnado captura una vez y pide cambios; el profesorado edita sus datos.
        $restringido = DatosRequeridos::tipo() === 'alumno' ? 'alumno' : null;
        $this->vista('index', [
            'titulo' => 'Mi perfil',
            'restringido' => $restringido,
            'datosActuales' => $restringido !== null ? Cambios::actuales((int) $id) : [],
            'cambioDatos' => $restringido !== null ? Cambios::pendienteDe((int) $id) : null,
            'alumnoCuenta' => $restringido === 'alumno' ? \App\Core\PadronAlumnos::deUsuario((int) $id) : null,
            'recon' => $this->esProfesor((int) $id) ? Reconocimientos::de((int) $id) : null,
            'misProgramasVigentes' => $this->esProfesor((int) $id) ? Adscripciones::vigentes((int) $id) : null,
            'catalogoProgramas' => Database::todas('SELECT id, siglas, nombre, nivel FROM programas ORDER BY nivel, nombre'),
            'usuarioPerfil' => Auth::usuario(),
            'responsabilidades' => Database::todas('SELECT pr.*,p.siglas,p.nombre AS programa FROM programa_responsables pr JOIN programas p ON p.id=pr.programa_id WHERE pr.usuario_id=? ORDER BY pr.activo DESC,pr.fecha_inicio DESC', [$id]),
            'adscripciones' => Database::todas('SELECT pp.*,p.siglas,p.nombre AS programa,p.nivel FROM programa_profesores pp JOIN programas p ON p.id=pp.programa_id WHERE pp.usuario_id=? ORDER BY pp.activo DESC,p.nivel,p.siglas',[$id]),
            'organos' => Database::todas('SELECT pom.*,po.tipo,p.siglas,p.nombre AS programa FROM programa_organo_miembros pom JOIN programa_organos po ON po.id=pom.organo_id JOIN programas p ON p.id=po.programa_id WHERE pom.usuario_id=? ORDER BY pom.activo DESC,p.siglas,po.tipo', [$id]),
            'cuerpos' => CuerposAcademicos::deUsuario((int) $id),
            'profesor' => \App\Core\Profesores::deUsuario((int) $id),
            'declaracion' => \App\Core\Profesores::declaracion((int) $id),
            'correos' => Identidad::correosDeUsuario((int) $id),
            'cambioCorreo' => Identidad::cambioPendiente((int) $id),
            'avisos' => \App\Modules\Eventos\Clasificacion::preferencias($id),
            'grupoAvisos' => \App\Modules\Eventos\Clasificacion::grupo(Auth::roles()),
            'fiseVigencia' => FirmaUaemex::aplica() ? FirmaUaemex::deUsuario((int) $id) : null,
            'fiseAplica' => FirmaUaemex::aplica(),
            'whatsappAplica' => $waAplica = Whatsapp::aplica(),
            'whatsapp' => $waAplica ? Whatsapp::de((int) $id) : null,
            'catalogoCa' => Database::todas("SELECT id, nombre FROM firma_grupos WHERE tipo = 'cuerpo_academico' ORDER BY nombre"),
            'organosPosgrado' => Database::todas("SELECT po.id, po.tipo, p.siglas, p.nombre AS programa,
                    EXISTS(SELECT 1 FROM programa_organo_miembros m WHERE m.organo_id = po.id AND m.usuario_id = ? AND m.activo = 1 AND (m.fecha_fin IS NULL OR m.fecha_fin >= CURDATE())) AS soy
               FROM programa_organos po JOIN programas p ON p.id = po.programa_id WHERE p.nivel = 'posgrado' AND po.activo = 1 ORDER BY p.siglas LIKE 'D%', p.siglas, po.tipo DESC", [$id]),
            'dependencias' => Database::todas('SELECT dr.*,d.nombre AS dependencia FROM departamento_responsables dr JOIN departamentos d ON d.id=dr.departamento_id WHERE dr.usuario_id=? ORDER BY dr.activo DESC,dr.fecha_inicio DESC', [$id]),
        ]);
    }

    /** Datos obligatorios para usar el sitio (alumnado y profesorado); también sirve para actualizarlos después. */
    public function completar(): void
    {
        if (DatosRequeridos::tipo() === null) {
            redirigir('perfil');
        }
        header('Cache-Control: no-store, private');
        $this->vista('completar', ['titulo' => 'Completa tu perfil'] + DatosRequeridos::formulario(), 'auth');
    }

    public function guardarCompletar(): void
    {
        if (DatosRequeridos::tipo() === null) {
            redirigir('perfil');
        }
        try {
            DatosRequeridos::guardar($_POST);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('perfil/completar');
        }
        Audit::record('perfil::datos_requeridos', 'correcto');
        flash('exito', 'Guardamos tus datos. Puedes cambiarlos en «Mi perfil».');
        redirigir(DatosRequeridos::consumirDestino());
    }

    /** El alumno registra su número de cuenta; se valida contra el padrón o pasa a la Subdirección Académica. */
    public function cuenta(): void
    {
        if (DatosRequeridos::tipo() !== 'alumno') {
            redirigir('perfil');
        }
        try {
            // Solo la administración puede actuar como otra persona (AccessControl::refresh); ella cambia el número sin límite.
            $estado = \App\Core\PadronAlumnos::declarar((int) Auth::id(), $this->post('cuenta'), (string) (Auth::usuario()['nombre'] ?? ''),
                isset($_SESSION['impersonador']));
            // Si no bastó con el padrón (por ejemplo, falta un apellido), se compara con el número de su correo.
            if ($estado === 'pendiente') {
                $estado = \App\Core\PadronAlumnos::asignarPorCorreo((int) Auth::id()) ?? $estado;
            }
            AccessControl::refresh();
            flash('exito', $estado === 'validada'
                ? 'Tu número de cuenta quedó validado con el padrón de Servicios Escolares.'
                : 'Guardamos tu número de cuenta. No coincidió con el padrón, así que la Subdirección Académica lo revisará.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil#numero-cuenta');
    }

    /** La persona corrige su grado y género (con los que se la trata en toda la plataforma) y, si es profesor, su número de empleado y categoría. */
    public function tratamiento(): void
    {
        $datos = [];
        foreach (['grado', 'genero', 'num_empleado', 'categoria'] as $k) {
            $datos[$k] = (string) ($_POST[$k] ?? '');
        }
        // Alumnado: lo ya capturado no cambia aquí; se pide con «Solicitar un cambio».
        if (DatosRequeridos::tipo() === 'alumno') {
            $actuales = Cambios::actuales((int) Auth::id());
            foreach ($actuales as $k => $v) {
                if (array_key_exists($k, $datos) && $v !== '') {
                    $datos[$k] = $v;
                }
            }
            if (trim($datos['grado']) === $actuales['grado'] && $datos['genero'] === $actuales['genero']) {
                flash('error', 'No se guardó ningún cambio. Para cambiar un dato ya capturado usa «Solicitar un cambio» y pulsa «Enviar a validación».');
                redirigir('perfil#datos');
            }
        }
        try {
            \App\Core\Profesores::guardarDatos((int) Auth::id(), $datos['grado'], $datos['genero'], $datos['num_empleado'], $datos['categoria']);
            flash('exito', 'Tus datos se actualizaron.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil');
    }

    /** SNII y PRODEP: cada profesor los completa y actualiza. */
    public function reconocimientos(): void
    {
        $id = (int) Auth::id();
        if (!$this->esProfesor($id)) {
            flash('error', 'Esta sección es para profesores.');
            redirigir('perfil');
        }
        try {
            $datos = Reconocimientos::editar($id, $_POST);
            Reconocimientos::guardar($id, $datos);
            Audit::record('perfil::reconocimientos', 'correcto', implode(', ', array_keys($datos)));
            flash('exito', 'Guardamos tus datos de SNII y PRODEP.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil#reconocimientos');
    }

    /** El profesorado actualiza por sí mismo los programas y carreras donde participa. */
    public function programas(): void
    {
        $id = (int) Auth::id();
        if (!$this->esProfesor($id)) {
            flash('error', 'Esta sección es para profesores.');
            redirigir('perfil');
        }
        try {
            $marcados = (array) ($_POST['programas'] ?? []);
            Adscripciones::guardar($id, $marcados);
            AccessControl::refresh();
            Audit::record('perfil::programas', 'correcto', implode(',', array_map('intval', $marcados)));
            flash('exito', 'Guardamos los programas y carreras donde participas.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil#programas');
    }

    private function esProfesor(int $id): bool
    {
        return Auth::tieneRol('profesor') || \App\Core\Profesores::deUsuario($id) !== null;
    }

    public function solicitarCambio(): void
    {
        try {
            Cambios::solicitar($_POST);
            flash('exito', 'Enviamos tu solicitud. Tus datos cambian cuando la Administración o la Subdirección Académica la validen.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil#datos');
    }

    public function cambios(): void
    {
        $this->soloValidadores();
        header('Cache-Control: no-store, private');
        $this->vista('cambios', ['titulo' => 'Cambios de perfil por validar', 'pendientes' => Cambios::listado(), 'atendidos' => Cambios::listado('atendidos', 30)]);
    }

    public function resolverCambio(string $id): void
    {
        $this->soloValidadores();
        $accion = (string) ($_POST['accion'] ?? '');
        try {
            if (!in_array($accion, ['aprobar', 'rechazar'], true)) {
                throw new \InvalidArgumentException('Elige aprobar o rechazar.');
            }
            Cambios::resolver((int) $id, $accion === 'aprobar', (string) ($_POST['nota'] ?? ''));
            flash('exito', $accion === 'aprobar' ? 'Cambio aprobado y aplicado.' : 'Solicitud rechazada.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil/cambios');
    }

    private function soloValidadores(): void
    {
        if (!Cambios::puedeValidar()) {
            Audit::record('perfil::cambios', 'denegado', 'Permisos insuficientes');
            http_response_code(403);
            \App\Core\View::render('errores/403', ['titulo' => 'Acceso restringido']);
            exit;
        }
    }

    /**
     * Vigencia de la firma electrónica UAEMéx (la del SICDE, https://fise.uaemex.mx/): la persona la declara, la corrige
     * o la borra. No la ven los alumnos de licenciatura.
     */
    public function firmaUaemex(): void
    {
        if (!FirmaUaemex::aplica()) {
            http_response_code(404);
            \App\Core\View::render('errores/404', ['titulo' => 'Página no encontrada']);
            return;
        }
        $fecha = trim((string) ($_POST['fise_vigencia'] ?? ''));
        $borrar = ($_POST['accion'] ?? '') === 'borrar' || $fecha === '';
        if (!$borrar && !FirmaUaemex::fechaValida($fecha)) {
            flash('error', 'La vigencia de tu firma electrónica UAEMéx no es una fecha válida.');
            redirigir('perfil#firma-uaemex');
        }
        FirmaUaemex::guardar((int) Auth::id(), $borrar ? null : $fecha, 'Mi perfil');
        unset($_SESSION['_fise_aviso_en']);
        flash('exito', $borrar ? 'Borramos la vigencia de tu firma electrónica UAEMéx.' : 'Guardamos la vigencia de tu firma electrónica UAEMéx: ' . FirmaUaemex::fechaLarga($fecha) . '.');
        redirigir('perfil#firma-uaemex');
    }

    /** WhatsApp registrados: solo la Subdirección Académica. */
    public function whatsappRegistrados(): void
    {
        if (!Whatsapp::puedeVer()) {
            http_response_code(404);
            \App\Core\View::render('errores/404', ['titulo' => 'Página no encontrada']);
            return;
        }
        header('Cache-Control: no-store, private');
        $filas = Whatsapp::registrados();
        Audit::record('perfil::whatsapp', 'correcto', 'Consulta de ' . count($filas) . ' número(s)');
        $this->vista('whatsapp', ['titulo' => 'WhatsApp registrados', 'filas' => $filas]);
    }

    /** WhatsApp opcional de alumnado y profesorado, solo para notificaciones académicas; vacío o «Borrar» lo elimina. */
    public function whatsapp(): void
    {
        if (!Whatsapp::aplica()) {
            http_response_code(404);
            \App\Core\View::render('errores/404', ['titulo' => 'Página no encontrada']);
            return;
        }
        try {
            $quedo = Whatsapp::guardar((int) Auth::id(), ($_POST['accion'] ?? '') === 'borrar' ? '' : $this->post('whatsapp'), ($_POST['acepta'] ?? '') === '1');
            flash('exito', $quedo ? 'Guardamos tu WhatsApp. Lo usaremos solamente para notificaciones académicas.' : 'No tienes un WhatsApp registrado.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil#whatsapp');
    }

    /** El profesor del directorio corrige acentos y mayúsculas de su nombre. */
    public function nombre(): void
    {
        try {
            \App\Core\Profesores::corregirNombre((int) Auth::id(), (string) ($_POST['nombre'] ?? ''), (string) ($_POST['apellido1'] ?? ''), (string) ($_POST['apellido2'] ?? ''));
            flash('exito', 'Tu nombre se actualizó.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('perfil');
    }

    /**
     * Cambio de correo institucional (por ejemplo, de @profesor.uaemex.mx a @uaemex.mx): se envía un código al correo NUEVO y, al
     * confirmarlo, la cuenta sigue siendo la misma (mismas constancias, adscripciones y accesos); el correo anterior queda como alias.
     */
    public function solicitarCorreo(): void
    {
        $id = (int) Auth::id();
        $nuevo = Auth::normalizarCorreoInstitucional((string) ($_POST['email'] ?? ''));
        if ($nuevo === null || !AccessControl::isUaemexEmail($nuevo)) {
            flash('error', 'Escribe tu correo institucional (uaemex.mx) como te lo asignó la Universidad, sin agregados con «+».');
        } elseif ($nuevo === strtolower((string) (Auth::usuario()['email'] ?? ''))) {
            flash('error', 'Ese ya es tu correo.');
        } elseif (AccessControl::limited('cambio-correo:' . $id, 5, 3600)) {
            flash('error', 'Ya solicitaste varios códigos. Intenta de nuevo en una hora.');
        } elseif (!Identidad::disponible($nuevo, $id)) {
            flash('error', 'No se puede usar ese correo: ya pertenece a otra cuenta. Si es tuyo, pide ayuda a la Subdirección Académica.');
        } else {
            $codigo = Identidad::iniciarCambio($id, $nuevo);
            $ok = (new HostingerMailer())->enviar($nuevo, 'Confirma tu nuevo correo · Traza FI', "Tu código para cambiar el correo de tu cuenta es: $codigo

Es válido durante 10 minutos. Si no lo solicitaste, ignora este mensaje: tu cuenta no cambia.");
            Audit::record('cambio_correo_solicitado', $ok ? 'correcto' : 'error');
            flash($ok ? 'exito' : 'error', $ok ? 'Enviamos un código de 6 dígitos a tu correo nuevo. Escríbelo abajo para confirmar.' : 'No pudimos enviar el código. Intenta de nuevo en un minuto.');
        }
        redirigir('perfil');
    }

    public function confirmarCorreo(): void
    {
        $id = (int) Auth::id();
        $ok = Identidad::confirmarCambio($id, trim((string) ($_POST['codigo'] ?? '')));
        Audit::record('cambio_correo', $ok ? 'correcto' : 'denegado');
        if ($ok) {
            Identidad::vincularDatos($id);   // el correo recién verificado puede traer registros previos
            AccessControl::reset();
        }
        flash($ok ? 'exito' : 'error', $ok ? 'Tu correo se actualizó. Sigue siendo la misma cuenta: conservas tus constancias y accesos; ya puedes entrar con el correo nuevo.' : 'Código incorrecto, vencido o sin intentos disponibles. Solicita otro.');
        redirigir('perfil');
    }

    /**
     * El profesor declara su Cuerpo Académico y si integra el NAB o la CAP de cada posgrado. Queda vigente de inmediato;
     * la Subdirección Académica puede corregirlo en Organización. Solo se cierran las membresías que la persona desmarca.
     */
    public function academico(): void
    {
        $id = (int) Auth::id();
        if (!Auth::tieneRol('profesor') && !\App\Core\Profesores::deUsuario($id)) {
            flash('error', 'Esta sección es para profesores.');
            redirigir('perfil');
        }
        $ca = (int) ($_POST['cuerpo_academico'] ?? 0);
        $marcados = array_map('intval', (array) ($_POST['organos'] ?? []));
        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();
            Database::ejecutar("DELETE gm FROM firma_grupo_miembros gm JOIN firma_grupos g ON g.id = gm.grupo_id WHERE gm.usuario_id = ? AND g.tipo = 'cuerpo_academico'", [$id]);
            if ($ca > 0 && Database::valor("SELECT 1 FROM firma_grupos WHERE id = ? AND tipo = 'cuerpo_academico'", [$ca])) {
                Database::ejecutar('INSERT IGNORE INTO firma_grupo_miembros (grupo_id, usuario_id) VALUES (?, ?)', [$ca, $id]);
            }
            foreach (Database::todas("SELECT po.id FROM programa_organos po JOIN programas p ON p.id = po.programa_id WHERE p.nivel = 'posgrado' AND po.activo = 1") as $o) {
                $oid = (int) $o['id'];
                $actual = Database::una('SELECT id FROM programa_organo_miembros WHERE organo_id = ? AND usuario_id = ? AND activo = 1 AND (fecha_fin IS NULL OR fecha_fin >= CURDATE()) LIMIT 1', [$oid, $id]);
                if (in_array($oid, $marcados, true) && !$actual) {
                    Database::ejecutar("INSERT INTO programa_organo_miembros (organo_id, usuario_id, cargo, fecha_inicio, observaciones) VALUES (?, ?, 'miembro', CURDATE(), 'Declarado por el profesor en Mi perfil')
                        ON DUPLICATE KEY UPDATE activo = 1, fecha_fin = NULL, observaciones = VALUES(observaciones)", [$oid, $id]);
                } elseif (!in_array($oid, $marcados, true) && $actual) {
                    Database::ejecutar('UPDATE programa_organo_miembros SET activo = 0, fecha_fin = CURDATE() WHERE id = ?', [(int) $actual['id']]);
                }
            }
            $pdo->commit();
            Audit::record('perfil::academico', 'correcto', 'CA ' . $ca . '; órganos ' . implode(',', $marcados));
            flash('exito', 'Se guardaron tu Cuerpo Académico y tus órganos de posgrado.');
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Perfil académico: ' . $e->getMessage());
            flash('error', 'No fue posible guardar. Intenta de nuevo.');
        }
        redirigir('perfil#academico');
    }
}

<?php
declare(strict_types=1);
namespace App\Modules\Auth;
use App\Core\{AccessControl,Audit,Auth,Controller,Database};
use App\Modules\Reuniones\Services\HostingerMailer;

final class RegistroController extends Controller
{
    private function ready(): void { if (!AccessControl::ready()) { http_response_code(503); exit('El autorregistro aún no está disponible. Intenta más tarde.'); } }
    public function formulario(): void
    {
        $this->ready(); if (Auth::id()) redirigir('');
        $this->vista('registro',['titulo'=>'Crear cuenta'],'auth');
    }
    /** ¿El nombre escrito coincide con un profesor del directorio? Solo responde sí/no (y la lista de posgrados): no expone datos. */
    public function profesor(): void
    {
        $this->ready();
        header('Content-Type: application/json; charset=utf-8');
        if (Auth::id() || AccessControl::limited('prof-nombre:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 300, 3600)) {
            echo json_encode(['coincide' => false]);
            return;
        }
        $coincide = AccessControl::internal(fn() => \App\Core\Profesores::fichaLibrePorNombre((string) ($_GET['nombre'] ?? '')) !== null);
        echo json_encode(['coincide' => $coincide]);
    }
    public function crear(): void
    {
        $this->ready(); if (Auth::id()) redirigir('');
        if (AccessControl::limited('registro:'.($_SERVER['REMOTE_ADDR']??''),80,3600)) { flash('error','Se alcanzó el límite de registros. Intenta más tarde.'); redirigir('registro'); }
        // Campo trampa: las personas no lo ven; si llega con texto, lo llenó un programa automático y no se crea la cuenta.
        if (trim((string)($_POST['comentario_adicional']??''))!=='') { Audit::record('registro_automatico_detenido','denegado'); flash('error','No se pudo completar el registro. Vuelve a cargar la página e inténtalo de nuevo.'); redirigir('registro'); }
        [$gradoEnNombre, $nombre] = \App\Core\Persona::separarGrado($this->post('nombre')); $email=Auth::normalizarCorreoInstitucional((string)($_POST['email']??''))??''; $password=(string)($_POST['clave']??''); $grado=mb_substr(trim((string)($_POST['grado']??'')),0,30)?:null; if ($grado===null && $gradoEnNombre!=='') { $grado=$gradoEnNombre; } $genero=in_array(($_POST['genero']??''),['masculino','femenino','no_binario'],true)?$_POST['genero']:null;
        if ($nombre==='' || mb_strlen($nombre)>120 || strlen($email)>120 || !AccessControl::isUaemexEmail($email) || $genero===null || strlen($password)<10 || strlen($password)>72 || $password!==($_POST['confirmacion']??'')) {
            flash('error','Revisa tu nombre, correo UAEMEX y las contraseñas: se admite uaemex.mx y cualquiera de sus subdominios, sin agregados con «+»; las contraseñas deben coincidir y tener entre 10 y 72 caracteres.'); redirigir('registro');
        }
        // «Soy profesor»: solo si el nombre coincide con una ficha libre del directorio. Si además estudia un posgrado, debe elegirlo.
        $fichaId = null; $posgradoId = null;
        if (($_POST['es_profesor'] ?? '') === '1') {
            if (\App\Core\Identidad::esCorreoDeAlumno($email)) { flash('error','Para identificarte como profesor(a) regístrate con tu correo institucional de personal, no con uno de alumno.'); redirigir('registro'); }
            $fichaId = AccessControl::internal(fn() => \App\Core\Profesores::fichaLibrePorNombre($nombre));
            if ($fichaId === null) { flash('error','Tu nombre ya no coincide con el directorio de profesores. Desmarca «Soy profesor(a)» o escríbelo como aparece en tus oficios.'); redirigir('registro'); }
            if (($_POST['es_estudiante_posgrado'] ?? '') === '1') {
                $pid=(int)($_POST['posgrado_id']??0);
                $posgradoId=AccessControl::internal(fn()=>Database::valor("SELECT id FROM programas WHERE id=? AND nivel='posgrado'",[$pid]));
                if (!$posgradoId) { flash('error','Elige el posgrado de la Facultad en el que estudias.'); redirigir('registro'); }
                $posgradoId=(int)$posgradoId;
            }
        }
        // Alumnado: número de cuenta obligatorio. Al verificar el correo se compara con el padrón (número y nombre) y con la relación de correos.
        $cuenta = ($_POST['es_profesor'] ?? '') === '1' ? '' : trim((string) ($_POST['cuenta'] ?? ''));
        if (($_POST['es_profesor'] ?? '') !== '1' && !\App\Core\PadronAlumnos::cuentaValida($cuenta)) {
            flash('error', 'Escribe tu número de cuenta, tal como aparece en tu credencial.'); redirigir('registro');
        }
        // Una persona, una cuenta: si el correo ya existe (alta de Titulación, Organización o la administración) no se crea
        // otra; se activa la existente con un código enviado a ese correo.
        $existente=AccessControl::internal(fn()=>Database::una('SELECT id, activo FROM usuarios WHERE email=?',[$email]));
        if ($existente) { $_SESSION['_registro_cuenta']=$cuenta; $this->iniciarActivacion($existente,$email,$password,$grado,$genero); }
        // La persona ya tiene cuenta con otro correo (por ejemplo, el de @profesor.uaemex.mx antes de pasar a @uaemex.mx): no se crea otra.
        $previa=\App\Core\Profesores::cuentaConOtroCorreo($email);
        if ($previa!==null) {
            flash('error','Ya tienes una cuenta con el correo '.\App\Core\Identidad::enmascarar($previa).'. Inicia sesión con ella y, si cambió tu correo institucional, actualízalo en «Mi perfil».'); redirigir('login');
        }
        // Una persona, una cuenta: el número ya es de una cuenta activa y verificada.
        $titular = $cuenta !== '' ? AccessControl::internal(fn() => \App\Core\PadronAlumnos::titularDelNumero($cuenta)) : null;
        if ($titular !== null) {
            $suya = \App\Core\PadronAlumnos::huellaNombre((string) $titular['nombre']) === \App\Core\PadronAlumnos::huellaNombre($nombre);
            flash('error', $suya
                ? 'Ya tienes una cuenta en Traza FI con el correo ' . \App\Core\Identidad::enmascarar((string) $titular['email']) . '. Solo se permite una por persona: inicia sesión con ella. Si ya no usas ese correo, acude a la Subdirección Académica.'
                : 'Ese número de cuenta ya está registrado en Traza FI. Revisa que lo hayas escrito bien; si es el tuyo, acude a la Subdirección Académica.');
            redirigir($suya ? 'login' : 'registro');
        }
        try {
            $id=AccessControl::internal(function() use($nombre,$email,$password,$genero,$grado,$fichaId,$posgradoId): int {
                $pdo=Database::pdo(); $pdo->beginTransaction();
                try {
                    $id=Database::ejecutar("INSERT INTO usuarios (nombre,grado,genero,email,password_hash,rol,activo,permite_contrasena,logins_contrasena_restantes) VALUES (?,?,?,?,?,'alumno',1,1,20)",[$nombre,$grado,$genero,$email,password_hash($password,PASSWORD_DEFAULT)]);
                    Database::ejecutar('INSERT INTO cuenta_verificacion (usuario_id,creado_en) VALUES (?,?)',[$id,date('Y-m-d H:i:s')]);
                    if ($fichaId!==null) {
                        // Ambas asociaciones quedan en el perfil: como estudiante (programa de la cuenta) y como profesor (declaración que Recursos Humanos o el correo verificado enlazan).
                        if ($posgradoId!==null) Database::ejecutar('UPDATE usuarios SET programa_id=? WHERE id=?',[$posgradoId,$id]);
                        Database::ejecutar('INSERT INTO profesor_declaraciones (usuario_id,profesor_id,posgrado_programa_id) VALUES (?,?,?)',[$id,$fichaId,$posgradoId]);
                    }
                    try { Database::ejecutar("INSERT IGNORE INTO usuario_correos (usuario_id,email,principal,origen) VALUES (?,?,1,'cuenta')",[$id,$email]); } catch(\Throwable) {}
                    $pdo->commit(); return $id;
                } catch(\Throwable $e) { $pdo->rollBack(); throw $e; }
            });
        } catch(\PDOException $e) {
            if ($e->getCode()!=='23000') throw $e;
            flash('error','No se pudo registrar ese correo. Si ya tienes cuenta, inicia sesión o recupera tu acceso.'); redirigir('registro');
        }
        // El número de cuenta se guarda ya: al verificar el correo se compara con el padrón; si no coincide, lo revisa la Subdirección Académica.
        if ($cuenta !== '') {
            try { AccessControl::internal(fn() => \App\Core\PadronAlumnos::declarar($id, $cuenta, $nombre)); }
            catch (\Throwable $e) { error_log('Registro, número de cuenta: ' . $e->getMessage()); }
        }
        // Nada se vincula aquí: el correo aún no está verificado (docs/VINCULACION_DE_CUENTAS.md).
        AccessControl::reset(); Auth::iniciarSesion(AccessControl::user($id)); Audit::record('autorregistro');
        $this->send(); redirigir('cuenta/verificar');
    }
    /** Envía el código para activar una cuenta que ya existía con ese correo; la contraseña elegida espera al código. */
    private function iniciarActivacion(array $u, string $email, string $password, ?string $grado, ?string $genero): never
    {
        $id=(int)$u['id'];
        if ((int)$u['activo']!==1 || AccessControl::limited('activacion:'.$id,5,3600)) { flash('error','No se pudo registrar ese correo. Si ya tienes cuenta, inicia sesión o recupera tu acceso.'); redirigir('registro'); }
        $code=(string)random_int(100000,999999);
        AccessControl::internal(fn()=>Database::ejecutar('REPLACE INTO cuenta_activaciones (usuario_id,codigo_hash,password_hash,grado,genero,expira_en,intentos,enviado_en) VALUES (?,?,?,?,?,?,0,?)',
            [$id,password_hash($code,PASSWORD_DEFAULT),password_hash($password,PASSWORD_DEFAULT),$grado,$genero,date('Y-m-d H:i:s',time()+600),date('Y-m-d H:i:s')]));
        $ok=(new HostingerMailer())->enviar($email,'Activa tu cuenta · Traza FI',"Tu código para activar tu cuenta de Traza FI es: $code\n\nYa tenías una cuenta con este correo (por ejemplo, la creó Titulación o la administración). Al escribir el código se activa esa misma cuenta con la contraseña que elegiste; no se crea otra.\n\nEs válido durante 10 minutos. Si no lo solicitaste, ignora este mensaje: tu cuenta no cambia.");
        Audit::record('activacion_cuenta_enviada',$ok?'correcto':'error');
        $_SESSION['_activacion']=$id; $_SESSION['_registro_email']=$email;
        flash($ok?'exito':'error',$ok?'Ese correo ya tiene una cuenta. Te enviamos un código para activarla con tu contraseña; no se crea una cuenta nueva.':'No pudimos enviar el código. Intenta de nuevo en unos minutos.');
        redirigir($ok?'registro/activar':'registro');
    }
    public function activar(): void
    {
        $this->ready(); if (Auth::id()) redirigir('');
        if (empty($_SESSION['_activacion'])) redirigir('registro');
        $this->vista('activar',['titulo'=>'Activar cuenta','email'=>(string)($_SESSION['_registro_email']??'')],'auth');
    }
    public function confirmarActivacion(): void
    {
        $this->ready(); if (Auth::id()) redirigir('');
        $id=(int)($_SESSION['_activacion']??0); if (!$id) redirigir('registro');
        $code=$this->post('codigo');
        $ok=AccessControl::internal(function() use($id,$code): bool {
            $pdo=Database::pdo(); $pdo->beginTransaction();
            try {
                $row=Database::una('SELECT * FROM cuenta_activaciones WHERE usuario_id=? FOR UPDATE',[$id]);
                if (!$row || strtotime($row['expira_en'])<time() || (int)$row['intentos']>=5) { $pdo->rollBack(); return false; }
                Database::ejecutar('UPDATE cuenta_activaciones SET intentos=intentos+1 WHERE usuario_id=?',[$id]);
                if (!preg_match('/^\d{6}$/D',$code) || !password_verify($code,$row['codigo_hash'])) { $pdo->commit(); return false; }
                Database::ejecutar('UPDATE usuarios SET password_hash=?, permite_contrasena=1, logins_contrasena_restantes=GREATEST(COALESCE(logins_contrasena_restantes,0),20), grado=COALESCE(grado,?), genero=COALESCE(genero,?) WHERE id=? AND activo=1',
                    [$row['password_hash'],$row['grado'],$row['genero'],$id]);
                $ahora=date('Y-m-d H:i:s');
                Database::ejecutar('INSERT INTO cuenta_verificacion (usuario_id,verificado_en,creado_en) VALUES (?,?,?) ON DUPLICATE KEY UPDATE verificado_en=COALESCE(verificado_en,VALUES(verificado_en)),codigo_hash=NULL,expira_en=NULL',[$id,$ahora,$ahora]);
                Database::ejecutar('DELETE FROM cuenta_activaciones WHERE usuario_id=?',[$id]);
                $email=(string)Database::valor('SELECT email FROM usuarios WHERE id=?',[$id]);
                \App\Modules\Formularios\Formularios::ligarCuenta($id,$email);
                $pdo->commit(); return true;
            } catch(\Throwable $e) { $pdo->rollBack(); throw $e; }
        });
        Audit::record('activacion_cuenta',$ok?'correcto':'denegado');
        if (!$ok) { flash('error','Código incorrecto, vencido o sin intentos disponibles. Regístrate de nuevo para recibir otro.'); redirigir('registro/activar'); }
        $numero=(string)($_SESSION['_registro_cuenta']??'');
        unset($_SESSION['_activacion'],$_SESSION['_registro_email'],$_SESSION['_registro_cuenta']);
        try { AccessControl::internal(fn()=>\App\Core\Identidad::vincularDatos($id)); }
        catch (\Throwable $e) { error_log('Vinculación al activar: '.$e->getMessage()); }
        // El número que escribió al registrarse, si la cuenta que ya existía es de alumno y no tenía uno.
        if ($numero!=='') {
            try { AccessControl::internal(function() use($id,$numero): void {
                $u=Database::una("SELECT nombre FROM usuarios WHERE id=? AND rol='alumno'",[$id]);
                if ($u && \App\Core\PadronAlumnos::deUsuario($id)===null) \App\Core\PadronAlumnos::declarar($id,$numero,(string)$u['nombre']);
            }); } catch (\Throwable $e) { error_log('Activación, número de cuenta: '.$e->getMessage()); }
        }
        $avisoCuenta=$this->compararCuenta($id);
        // Con segundo factor ya configurado, el código de correo no basta: se entra por el inicio de sesión normal.
        $conMfa=(bool)AccessControl::internal(fn()=>Database::valor('SELECT 1 FROM usuarios u WHERE u.id=? AND (u.totp_secret IS NOT NULL OR EXISTS (SELECT 1 FROM usuarios_biometria b WHERE b.usuario_id=u.id))',[$id]));
        if ($conMfa) { flash('exito','Tu cuenta quedó activada. Entra con tu correo, tu contraseña y tu segundo factor.'); redirigir('login'); }
        AccessControl::reset(); Auth::iniciarSesion(AccessControl::user($id));
        flash('exito','Tu cuenta quedó activada. Conservas tus datos, programas e historial; desde ahora entras con tu correo y tu contraseña.'.$avisoCuenta);
        redirigir(Auth::consumirDestino());
    }
    /**
     * Con el correo ya verificado: el número de cuenta que estaba en espera se compara con el padrón y con el de ese
     * correo; uno distinto queda en revisión, nunca se sustituye. Devuelve lo que el alumno debe hacer ahora ('' si no es alumno o no hay nada que decirle).
     */
    private function compararCuenta(int $id): string
    {
        try {
            return AccessControl::internal(function() use($id): string {
                \App\Core\PadronAlumnos::revalidarPendientes($id);
                \App\Core\PadronAlumnos::asignarPorCorreo($id);
                if ((\App\Core\Profesores::declaracion($id)['estado'] ?? '')==='pendiente') \App\Core\PorHacer::avisar(\App\Core\PorHacer::subdireccion(),'Cuentas de profesores por confirmar','Hay cuentas que declararon ser de un profesor del directorio y esperan confirmación.','profesores/rrhh','profesores');
                $numero=\App\Core\PadronAlumnos::deUsuario($id);
                if (($numero['estado'] ?? '')==='pendiente' && ($numero['motivo'] ?? '')!=='sin_verificar') \App\Core\PadronAlumnos::avisarPorValidar();
                if (Database::valor('SELECT rol FROM usuarios WHERE id=?',[$id])!=='alumno' || \App\Core\Profesores::declaracion($id)!==null) return '';
                if (($numero['estado'] ?? '')==='pendiente' && ($numero['motivo'] ?? '')==='correo_distinto') return ' El número de cuenta que escribiste no es el que tenemos para tu correo: compáralo con tu credencial en «Mi perfil» y corrígelo si está mal. Si está bien, la Subdirección Académica lo revisará.';
                return match ($numero['estado'] ?? '') {
                    'validada' => ' Tu número de cuenta ya quedó registrado: revisa que tu número, tu nombre y tu carrera estén bien.',
                    'pendiente' => ' La Subdirección Académica revisará tu número de cuenta.',
                    default => ' Falta tu número de cuenta: escríbelo en «Mi perfil».',
                };
            });
        } catch (\Throwable $e) { error_log('Número de cuenta al verificar: '.$e->getMessage()); return ''; }
    }
    public function verificar(): void
    {
        $this->ready(); if (!Auth::id()) redirigir('login');
        $plazo=AccessControl::verAviso(); $vencida=AccessControl::vencida();
        $this->vista('verificar',['titulo'=>'Verificar correo','pendiente'=>AccessControl::pending(),'plazo'=>$plazo,'vencida'=>$vencida],$vencida?'auth':'app');
    }
    public function reenviar(): void
    {
        $this->ready(); if (!Auth::id()) redirigir('login');
        if (AccessControl::pending()) $this->send();
        redirigir('cuenta/verificar');
    }
    private function send(): void
    {
        if (AccessControl::limited('codigo:'.Auth::id(),5,3600)) { flash('error','Ya solicitaste varios códigos. Intenta de nuevo en una hora.'); return; }
        $code=(string)random_int(100000,999999);
        $saved=AccessControl::internal(function() use($code): bool {
            $pdo=Database::pdo(); $pdo->beginTransaction();
            try {
                $row=Database::una('SELECT * FROM cuenta_verificacion WHERE usuario_id=? FOR UPDATE',[Auth::id()]);
                if (!$row || $row['verificado_en'] || ($row['enviado_en'] && strtotime($row['enviado_en'])>time()-60)) { $pdo->rollBack(); return false; }
                Database::ejecutar('UPDATE cuenta_verificacion SET codigo_hash=?,expira_en=?,intentos=0,enviado_en=? WHERE usuario_id=?',[password_hash($code,PASSWORD_DEFAULT),date('Y-m-d H:i:s',time()+600),date('Y-m-d H:i:s'),Auth::id()]);
                $pdo->commit(); return true;
            } catch(\Throwable $e) { $pdo->rollBack(); throw $e; }
        });
        if (!$saved) { flash('alerta','Espera un minuto antes de pedir otro código.'); return; }
        $ok=(new HostingerMailer())->enviar(Auth::usuario()['email'],'Verifica tu correo · Traza FI',"Tu código de verificación es: $code\n\nEs válido durante 10 minutos y solo puede usarse una vez. Verifica tu correo en Traza FI para habilitar la escritura. No compartas este código.\n\nSi no solicitaste esta cuenta, ignora el mensaje.");
        Audit::record('codigo_verificacion_enviado',$ok?'correcto':'error');
        flash($ok?'exito':'error',$ok?'Enviamos un código de 6 dígitos a tu correo. Revisa también la carpeta de spam.':'Tu cuenta está creada en modo lectura, pero no pudimos confirmar el envío del correo. Puedes solicitar otro código en un minuto.');
    }
    public function confirmar(): void
    {
        $this->ready(); if (!Auth::id()) redirigir('login');
        if (!AccessControl::pending()) redirigir('cuenta/verificar');
        $code=$this->post('codigo');
        $ok=AccessControl::internal(function() use($code): bool {
            $pdo=Database::pdo(); $pdo->beginTransaction();
            try {
                $row=Database::una('SELECT * FROM cuenta_verificacion WHERE usuario_id=? FOR UPDATE',[Auth::id()]);
                if (!$row || $row['verificado_en'] || !$row['codigo_hash'] || strtotime($row['expira_en'])<time() || $row['intentos']>=5) { $pdo->rollBack(); return false; }
                Database::ejecutar('UPDATE cuenta_verificacion SET intentos=intentos+1 WHERE usuario_id=?',[Auth::id()]);
                $valid=preg_match('/^\d{6}$/D',$code) && password_verify($code,$row['codigo_hash']);
                if ($valid) Database::ejecutar('UPDATE cuenta_verificacion SET verificado_en=?,codigo_hash=NULL,expira_en=NULL WHERE usuario_id=?',[date('Y-m-d H:i:s'),Auth::id()]);
                $pdo->commit(); return (bool)$valid;
            } catch(\Throwable $e) { $pdo->rollBack(); throw $e; }
        });
        AccessControl::reset(); Audit::record('verificacion_correo',$ok?'correcto':'denegado');
        if ($ok) AccessControl::internal(fn()=>\App\Core\Identidad::vincularDatos((int)Auth::id()));
        $avisoCuenta=$ok?$this->compararCuenta((int)Auth::id()):'';
        flash($ok?'exito':'error',$ok?'Correo verificado. Ya puedes enviar solicitudes y participar.'.$avisoCuenta:'Código incorrecto, vencido o sin intentos disponibles. Revisa el código o solicita otro.');
        redirigir($ok?'':'cuenta/verificar');
    }
}

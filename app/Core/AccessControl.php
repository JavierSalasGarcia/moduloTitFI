<?php
declare(strict_types=1);
namespace App\Core;

final class AccessControl
{
    /** Días para verificar el correo, contados desde que la cuenta ve el aviso por primera vez. */
    public const PLAZO_DIAS = 7;

    /** Módulos con documentos o trámites de personas: no se abren sin correo verificado (docs/CUENTAS_SIN_VERIFICAR.md). */
    public const CON_DOCUMENTOS = ['alumnos','asuntos','calendario','comisiones','concesiones','consejos','constancias','fila','firmas','formularios','grupos',
        'ingesta','justificantes','libros','notificaciones','oficios','padron','posgrado','profesores','puestos','reinscripciones','reuniones','solicitudes','teams','tickets','titulacion'];
    /** Partes con documentos de módulos que sí se abren (avisos, concursos, perfil). */
    public const RUTAS_CON_DOCUMENTOS = '#^/(eventos/(oficios|expediente|acreditacion|evidencia|asistencia|estadisticas)|concursos/(gestion|[^/]+/recibos)|perfil/cambios)(/|$)#D';

    private static int $internal = 0;
    private static ?bool $ready = null;
    private static array $pending = [];
    public static function internal(callable $fn): mixed { self::$internal++; try { return $fn(); } finally { self::$internal--; } }
    public static function isInternal(): bool { return self::$internal > 0; }
    public static function reset(): void { self::$ready=null; self::$pending=[]; }
    public static function isUaemexEmail(string $email): bool
    {
        // Sin «+algo» (usuario+prueba@…): apunta al mismo buzón y permitiría abrir varias cuentas con un solo correo.
        return !str_contains($email, '+') && Auth::normalizarCorreoInstitucional($email) !== null;
    }
    public static function ready(): bool
    {
        return self::$ready ??= (int) Database::valor("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('cuenta_verificacion','auditoria_acciones','acceso_limites')") === 3;
    }
    public static function pending(): bool
    {
        $id=Auth::id(); if (!$id || !self::ready()) return false;
        if (isset($_SESSION['impersonador'])) return false;   // «Entrar como…»: actúa la administración, que ya está identificada
        return self::$pending[$id] ??= (bool) Database::valor('SELECT COUNT(*) FROM cuenta_verificacion WHERE usuario_id=? AND verificado_en IS NULL',[$id]);
    }
    /** ¿La cuenta en sesión aún no puede ver sus documentos por no haber verificado el correo? */
    public static function sinDocumentos(string $modulo = '', string $ruta = ''): bool
    {
        if ($modulo !== '' && ($ruta === '/notificaciones/app' || (!in_array($modulo, self::CON_DOCUMENTOS, true) && !preg_match(self::RUTAS_CON_DOCUMENTOS, $ruta)))) return false;
        return self::pending();
    }
    /** Fin del plazo (marca de tiempo) de la cuenta en sesión sin verificar; null si ya verificó o aún no ha visto el aviso. */
    public static function plazo(): ?int
    {
        if (!self::pending()) return null;
        try { $visto = Database::valor('SELECT aviso_plazo_en FROM cuenta_verificacion WHERE usuario_id=?', [Auth::id()]); }
        catch (\Throwable) { return null; }   // base sin la migración 078
        return $visto ? strtotime($visto . ' +' . self::PLAZO_DIAS . ' days') : null;
    }
    /** Se llama al mostrar el aviso: la primera vez arranca el plazo. Quien actúa como otra persona no lo arranca. */
    public static function verAviso(): ?int
    {
        if (!self::pending() || isset($_SESSION['impersonador'])) return self::plazo();
        try {
            self::internal(fn() => Database::ejecutar('UPDATE cuenta_verificacion SET aviso_plazo_en=? WHERE usuario_id=? AND verificado_en IS NULL AND aviso_plazo_en IS NULL',
                [date('Y-m-d H:i:s'), Auth::id()]));
        } catch (\Throwable $e) { error_log('Aviso de verificación: ' . $e->getMessage()); }
        return self::plazo();
    }
    /** Pasó el plazo sin verificar: la cuenta solo puede verificar su correo o salir. */
    public static function vencida(): bool
    {
        if (isset($_SESSION['impersonador'])) return false;
        $fin = self::plazo();
        return $fin !== null && time() >= $fin;
    }
    /**
     * Exige correo verificado para participar (subir obras, votar, crear encuestas). Hoy el Router ya impide todo POST a una cuenta
     * pendiente; esta guardia lo hace explícito en cada acción y explica a la persona qué debe hacer.
     */
    public static function exigirCorreoVerificado(string $accion): void
    {
        if (!self::pending()) return;
        Audit::record('participacion_bloqueada','denegado',$accion);
        flash('alerta','Verifica tu correo para '.$accion.'. Te enviamos un código de 6 dígitos; ingrésalo aquí.');
        redirigir('cuenta/verificar');
    }
    public static function assertSql(string $sql): void
    {
        if (self::isInternal()) return;
        if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql) && !preg_match('/\b(INTO\s+(OUTFILE|DUMPFILE)|FOR\s+UPDATE)\b/i',$sql)) return;
        if (!self::pending()) return;
        // Deny by default: includes INSERT, UPDATE, DELETE, REPLACE, CALL and CTEs.
        if (!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i',$sql) || preg_match('/\b(INTO\s+(OUTFILE|DUMPFILE)|FOR\s+UPDATE)\b/i',$sql)) self::deny();
    }
    public static function deny(): never
    {
        Audit::record('escritura_bloqueada','denegado');
        http_response_code(403);
        if (str_contains($_SERVER['HTTP_ACCEPT']??'','application/json') || isset($_SERVER['HTTP_X_FI_UPLOAD'])) {
            header('Content-Type: application/json'); echo json_encode(['ok'=>false,'error'=>'Verifica tu correo para habilitar la escritura.','verificar'=>url('cuenta/verificar')]);
        } else { View::render('errores/solo_lectura',['titulo'=>'Verifica tu correo'],'app'); }
        exit;
    }
    public static function user(int $id): ?array
    {
        $u=Database::una('SELECT u.*, d.nombre AS departamento,d.clave AS depto_clave,a.nombre AS area,p.siglas AS programa_siglas,p.nombre AS programa,p.nivel AS programa_nivel FROM usuarios u LEFT JOIN departamentos d ON d.id=u.departamento_id LEFT JOIN areas a ON a.id=d.area_id LEFT JOIN programas p ON p.id=u.programa_id WHERE u.id=? AND u.activo=1',[$id]);
        if ($u) {
            $u['tiene_totp']=!empty($u['totp_secret']);
            // Huella de la contraseña vigente: si cambia, las sesiones abiertas con la anterior se cierran (refresh).
            $u['huella']=substr(hash('sha256','sesion|'.$u['password_hash']),0,16);
            unset($u['password_hash'],$u['totp_secret']);
            [$u['roles_extra'],$u['programas_profesor']]=self::rolesAdicionales($id);
            $u=Puestos::aplicar($u);   // el puesto vigente define rol y dependencia (docs/PUESTOS.md)
        }
        return $u;
    }
    /** Roles adicionales (usuario_roles) y programas de profesorado; si las tablas aún no existen, la cuenta solo tiene su rol principal. */
    private static function rolesAdicionales(int $id): array
    {
        try {
            $extra=Database::todas('SELECT r.rol,r.departamento_id,r.programa_id,r.cargo,d.clave AS depto_clave,d.nombre AS departamento FROM usuario_roles r LEFT JOIN departamentos d ON d.id=r.departamento_id WHERE r.usuario_id=? ORDER BY r.id',[$id]);
            $prog=array_map('intval',array_column(Database::todas("SELECT programa_id FROM programa_profesores WHERE usuario_id=? AND activo=1 AND (fecha_fin IS NULL OR fecha_fin>=CURDATE())",[$id]),'programa_id'));
            return [$extra,$prog];
        } catch (\Throwable) { return [[],[]]; }
    }
    public static function refresh(): void
    {
        if (!Auth::id()) return;
        if (isset($_SESSION['impersonador'])) {
            $actor=self::user((int)$_SESSION['impersonador']['id']);
            if (!$actor || $actor['rol']!=='admin') { Auth::salir(); redirigir('login'); }
            $_SESSION['impersonador']=$actor;
            if (time() >= (int)($_SESSION['impersonacion_expira']??0)) {
                Audit::record('impersonacion_fin','correcto','Tiempo agotado');
                $_SESSION['usuario']=$actor; unset($_SESSION['impersonador'],$_SESSION['impersonacion_expira'],$_SESSION['_csrf']); session_regenerate_id(true); redirigir('ajustes/accesos');
            }
        }
        $u=self::user(Auth::id());
        if (!$u) { Auth::salir(); redirigir('login'); }
        $huella=(string)($_SESSION['usuario']['huella']??'');
        if ($huella!=='' && !isset($_SESSION['impersonador']) && !hash_equals($huella,$u['huella'])) {
            Audit::record('sesion_cerrada_por_cambio_de_clave','correcto');
            Auth::salir(); redirigir('login');
        }
        if (!empty($u['egresado_externo']) && !isset($_SESSION['impersonador'])) {
            // Vigencia de la cuenta de egresado: 24 meses sin actividad; cada mes de uso la renueva.
            $vence=(string)($u['egresado_vence']??'');
            if ($vence!=='' && $vence<date('Y-m-d')) {
                self::internal(fn()=>Database::ejecutar('UPDATE usuarios SET activo=0 WHERE id=? AND egresado_externo=1',[$u['id']]));
                Audit::record('egresado_vencido','correcto');
                Auth::salir(); flash('alerta','Tu acceso de egresado venció por inactividad. Solicítalo de nuevo si aún lo necesitas.'); redirigir('registro/egresado');
            }
            if ($vence!=='' && $vence<date('Y-m-d',strtotime('+23 months'))) {
                $nuevo=date('Y-m-d',strtotime('+24 months'));
                self::internal(fn()=>Database::ejecutar('UPDATE usuarios SET egresado_vence=? WHERE id=?',[$nuevo,$u['id']])); $u['egresado_vence']=$nuevo;
            }
        }
        $_SESSION['usuario']=$u;
    }
    /** Devuelve un intento contado por limited(): para topes que solo deben acumular los fallos. */
    public static function devolver(string $purpose,int $seconds): void
    {
        $key=hash('sha256',$purpose); $window=(int)floor(time()/$seconds);
        self::internal(fn()=>Database::ejecutar('UPDATE acceso_limites SET cantidad=cantidad-1 WHERE clave=? AND ventana=? AND cantidad>0',[$key,$window]));
    }
    public static function limited(string $purpose,int $limit,int $seconds): bool
    {
        $key=hash('sha256',$purpose); $window=(int)floor(time()/$seconds);
        return self::internal(function() use($key,$window,$limit): bool {
            Database::ejecutar('INSERT INTO acceso_limites (clave,ventana,cantidad) VALUES (?,?,1) ON DUPLICATE KEY UPDATE cantidad=IF(ventana=VALUES(ventana),cantidad+1,1),ventana=VALUES(ventana)',[$key,$window]);
            return (int)Database::valor('SELECT cantidad FROM acceso_limites WHERE clave=?',[$key]) > $limit;
        });
    }
}

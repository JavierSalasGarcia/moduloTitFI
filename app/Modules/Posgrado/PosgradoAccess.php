<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\Acceso;
use App\Core\App;
use App\Core\Auth;

/** Autorización del módulo: personal de Apoyo a Grado frente a egresados de posgrado. */
final class PosgradoAccess
{
    /**
     * El módulo solo se muestra cuando `posgrado.publicado` está activo en la configuración; mientras tanto únicamente
     * la administración puede entrar para probarlo.
     */
    public static function publicado(): bool
    {
        return (bool) App::config('posgrado.publicado', false) || ((Auth::usuario()['rol'] ?? '') === 'admin');
    }

    /**
     * Publicación real del módulo, sin la excepción de la administración: las rutas públicas de firma por enlace solo
     * operan cuando `posgrado.publicado` es true.
     */
    public static function publicadoGlobal(): bool
    {
        return (bool) App::config('posgrado.publicado', false);
    }

    /** Correo de la sesión, en minúsculas. */
    public static function correoSesion(): string
    {
        return strtolower(trim((string) (Auth::usuario()['email'] ?? '')));
    }

    /** Correos con los que se reconoce a la persona con sesión (el vigente y sus alias anteriores). @return string[] */
    public static function correosSesion(): array
    {
        $u = Auth::usuario();
        if (!$u) {
            return [];
        }
        $c = [self::correoSesion()];
        try {
            $c = array_merge($c, \App\Core\Identidad::correosDeUsuario((int) $u['id']));
        } catch (\Throwable) {
            // Sin la tabla de alias, solo el correo principal.
        }
        return array_values(array_unique(array_filter(array_map(static fn($e): string => strtolower(trim((string) $e)), $c))));
    }

    /**
     * Firma por la Coordinación de Estudios Avanzados: la cuenta cuyo correo es el ajuste `posgrado_coordinador_correo`
     * o una cuenta con rol titular en una dependencia de `posgrado.departamentos`. La administración no firma por la
     * Coordinación salvo que cumpla lo mismo.
     */
    public static function puedeFirmarCoordinacion(): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        $correo = strtolower(trim(Configuracion::valor('posgrado_coordinador_correo')));
        if ($correo !== '' && in_array($correo, self::correosSesion(), true)) {
            return true;
        }
        $deptos = (array) App::config('posgrado.departamentos', []);
        if (($u['rol'] ?? '') === 'titular' && in_array((string) ($u['depto_clave'] ?? ''), $deptos, true)) {
            return true;
        }
        foreach ($u['roles_extra'] ?? [] as $r) {
            if (($r['rol'] ?? '') === 'titular' && in_array((string) ($r['depto_clave'] ?? ''), $deptos, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Correos de quien firma por la Coordinación de Estudios Avanzados: el del ajuste y el de la cuenta titular de la
     * Coordinación. Sirven para saber si esa persona está en el sínodo (por correo, nunca por nombre). @return string[]
     */
    public static function correosCoordinacion(): array
    {
        $c = [strtolower(trim(Configuracion::valor('posgrado_coordinador_correo')))];
        try {
            $titular = \App\Modules\Titulacion\Services\Autoridades::titularDe((array) App::config('posgrado.departamentos', []));
            if ($titular) {
                $c[] = $titular['email'];
                $c = array_merge($c, \App\Core\Identidad::correosDeUsuario((int) $titular['id']));
            }
        } catch (\Throwable) {
            // Sin base de datos (pruebas), solo el correo del ajuste.
        }
        return array_values(array_unique(array_filter(array_map(static fn($e): string => strtolower(trim((string) $e)), $c))));
    }

    /**
     * Firma por la Dirección de la Facultad: los oficios y constancias dirigidos a quien firma por la Coordinación (cuando
     * está en el sínodo o en la dirección de tesis) los firma el Director o Directora vigente.
     */
    public static function puedeFirmarDireccion(): bool
    {
        $id = (int) (Auth::usuario()['id'] ?? 0);
        try {
            return $id > 0 && $id === (int) (\App\Modules\Titulacion\Services\Autoridades::director()['id'] ?? 0);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Condición de menú «Posgrado: firmas»: firma por la Coordinación, por la Dirección (si hay algo) o tiene firmas pedidas a su correo. */
    public static function tieneFirmas(): bool
    {
        if (!Auth::usuario() || !self::publicado()) {
            return false;
        }
        return self::esSupervision() || self::puedeFirmarCoordinacion() || Services\Firmas::hayDeCorreo(self::correosSesion())
            || (self::puedeFirmarDireccion() && (Services\Firmas::pendientesCoordinacion('direccion_fi') || Services\Firmas::firmadasCoordinacion(1, 'direccion_fi')));
    }

    /** Condición de menú de «Estado de mi trámite de grado». */
    public static function tieneTramite(): bool
    {
        return Auth::usuario() !== null && self::publicado() && PosgradoRepository::delAlumno(Auth::id()) !== [];
    }

    /** Condición de menú «Posgrado: comités y protocolos»: la Coordinación de posgrado (Estudios Avanzados y la de cada programa). */
    public static function menuComites(): bool
    {
        return Auth::usuario() !== null && self::publicado() && Services\Comites::esCoordinacion();
    }

    /** El responsable de titulación sube las copias con sello y firma de cotejo. */
    public static function menuCopias(): bool
    {
        return Auth::usuario() !== null && self::publicado() && \App\Modules\Titulacion\TitulacionAccess::esPersonal();
    }

    /** Condición de menú de la bandeja del personal. */
    public static function menuGestion(): bool
    {
        return self::publicado() && self::esPersonal();
    }

    /**
     * Supervisión: la administración y el Subdirector Académico ven Posgrado completo (trámites, bandeja, configuración y
     * firmas) aunque no participen. El Subdirector solo consulta: no opera la bandeja ni firma por la Coordinación salvo
     * que cumpla puedeFirmarCoordinacion().
     */
    public static function esSupervision(): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        if (($u['rol'] ?? '') === 'admin') {
            return true;
        }
        try {
            return \App\Modules\Titulacion\Services\SubdireccionFirma::esSubdirector();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Personal de Apoyo a Grado que opera trámites (valida, coteja, emite); incluye a la administración. */
    public static function esPersonalOperativo(): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        if (($u['rol'] ?? '') === 'admin' || Acceso::puede('posgrado.personal', [], null, null, 'usar', false)) {
            return true;
        }
        $email = strtolower(trim((string) ($u['email'] ?? '')));
        $gestores = array_map(static fn($v): string => strtolower(trim((string) $v)), (array) App::config('posgrado.gestores', []));
        if ($email !== '' && in_array($email, $gestores, true)) {
            return true;
        }
        $deptos = (array) App::config('posgrado.departamentos', []);
        // Papel «Apoyo a Grado»: cualquier rol adscrito a esa dependencia (no da firma ni otros permisos).
        $apoyo = (array) App::config('posgrado.apoyo', []);
        if (in_array((string) ($u['depto_clave'] ?? ''), $apoyo, true) || array_intersect(array_column($u['roles_extra'] ?? [], 'depto_clave'), $apoyo)) {
            return true;
        }
        if (in_array(Auth::id(), array_column(\App\Core\Puestos::cuentasDe(array_merge($deptos, $apoyo)), 'id'), true)) {
            return true;
        }
        if (in_array((string) ($u['rol'] ?? ''), ['titular', 'operativo', 'coordinador'], true) && in_array((string) ($u['depto_clave'] ?? ''), $deptos, true)) {
            return true;
        }
        foreach ($u['roles_extra'] ?? [] as $r) {
            if (in_array((string) ($r['rol'] ?? ''), ['titular', 'operativo', 'coordinador'], true) && in_array((string) ($r['depto_clave'] ?? ''), $deptos, true)) {
                return true;
            }
        }
        return false;
    }

    /** Ve la bandeja y los expedientes: personal de Apoyo a Grado o supervisión. */
    public static function esPersonal(): bool
    {
        return self::esPersonalOperativo() || self::esSupervision();
    }

    /** Alumno o egresado de un programa de posgrado. */
    public static function esAlumnoPosgrado(): bool
    {
        $u = Auth::usuario();
        return $u !== null && ($u['rol'] ?? '') === 'alumno' && (string) ($u['programa_nivel'] ?? '') === 'posgrado';
    }

    public static function esDueno(array $tramite): bool
    {
        return Auth::id() > 0 && (int) $tramite['alumno_id'] === Auth::id();
    }

    /** Egresado, personal de Apoyo a Grado (y supervisión) y su director o codirector de tesis: ven el expediente. */
    public static function puedeVer(array $tramite): bool
    {
        return self::esDueno($tramite) || self::esPersonal() || self::rolDireccion($tramite) !== null;
    }

    /**
     * 'director' o 'codirector' si la sesión dirige la tesis del trámite: su correo (el vigente o uno anterior verificado de su
     * cuenta, nunca el nombre) es el que el egresado capturó para su director o codirector. null si no.
     */
    public static function rolDireccion(array $tramite): ?string
    {
        if (self::esDueno($tramite)) {
            return null;
        }
        $correos = self::correosSesion();
        foreach (['director', 'codirector'] as $rol) {
            $c = strtolower(trim((string) ($tramite['datos']['interesado'][$rol . '_correo'] ?? '')));
            if ($c !== '' && in_array($c, $correos, true)) {
                return $rol;
            }
        }
        return null;
    }

    /**
     * Capturar los datos y subir los PDF: el egresado y, para ayudarle, su director o codirector. Pedir el voto, firmar, proponer
     * el sínodo, el folio del SICDE y dejar el trámite siguen siendo solo del egresado (puedeEditar).
     */
    public static function puedeCapturar(array $tramite): bool
    {
        return self::puedeEditar($tramite) || ($tramite['estado'] === 'abierto' && self::rolDireccion($tramite) !== null);
    }

    /** Dirige o codirige la tesis de algún egresado con trámite: ve «Mis asesorados» de Obtención de grado. */
    public static function tieneAsesorados(): bool
    {
        static $cache = [];
        $u = Auth::usuario();
        if (!$u || ($u['rol'] ?? '') === 'alumno' || !self::publicado()) {
            return false;
        }
        $id = (int) $u['id'];
        if (!array_key_exists($id, $cache)) {
            try {
                $cache[$id] = PosgradoRepository::dirigidos(self::correosSesion()) !== [];
            } catch (\Throwable) {
                $cache[$id] = false;
            }
        }
        return $cache[$id];
    }

    /** El egresado solo captura y sube mientras el trámite siga abierto. */
    public static function puedeEditar(array $tramite): bool
    {
        return self::esDueno($tramite) && $tramite['estado'] === 'abierto';
    }

    /** Administración o alumno de un programa de posgrado. */
    public static function puedeIniciar(): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        return ($u['rol'] ?? '') === 'admin' || self::esAlumnoPosgrado();
    }

    /**
     * Entrada «Posgrado: obtener mi grado»: solo sus actores (alumnos de posgrado y personal de Apoyo a Grado) y la
     * supervisión. Un profesor o personal de otra área sin participación no la ve; un alumno de licenciatura tampoco.
     */
    public static function veTramite(): bool
    {
        if (!Auth::usuario() || !self::publicado()) {
            return false;
        }
        return self::esSupervision() || self::esAlumnoPosgrado() || self::esPersonal();
    }
}

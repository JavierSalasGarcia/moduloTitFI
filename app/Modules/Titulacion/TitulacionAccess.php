<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Acceso;
use App\Core\App;
use App\Core\Auth;

/** Autorización del módulo: personal de Titulación frente a pasantes. */
final class TitulacionAccess
{
    /** Semestre desde el que el alumnado de licenciatura ve y puede iniciar su titulación. */
    public const SEMESTRE_MINIMO = 7;

    public static function esPersonal(): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        if (($u['rol'] ?? '') === 'admin' || Acceso::puede('titulacion.personal', [], null, null, 'usar', false)) {
            return true;
        }
        $email = strtolower(trim((string) ($u['email'] ?? '')));
        $gestores = array_map(static fn($v): string => strtolower(trim((string) $v)), (array) App::config('titulacion.gestores', []));
        if ($email !== '' && in_array($email, $gestores, true)) {
            return true;
        }
        if (in_array(Auth::id(), array_column(\App\Core\Puestos::cuentasDe((array) App::config('titulacion.departamentos', [])), 'id'), true)) {
            return true;
        }
        return in_array((string) ($u['rol'] ?? ''), ['titular', 'operativo', 'coordinador'], true)
            && in_array((string) ($u['depto_clave'] ?? ''), (array) App::config('titulacion.departamentos', []), true);
    }

    public static function esDueno(array $tramite): bool
    {
        return Auth::id() > 0 && (int) $tramite['alumno_id'] === Auth::id();
    }

    /** Pasante, personal de Titulación y su asesoría (asesor o coasesor del protocolo, por su correo): ven el expediente. */
    public static function puedeVer(array $tramite): bool
    {
        return self::esDueno($tramite) || self::esPersonal() || Services\Asesorias::rol($tramite) !== null;
    }

    /** El pasante solo captura y sube mientras el trámite siga abierto. */
    public static function puedeEditar(array $tramite): bool
    {
        return self::esDueno($tramite) && $tramite['estado'] === 'abierto';
    }

    /**
     * Llenar los datos y subir los PDF de la etapa en curso: el pasante y, para ayudarle, su asesoría. Firmar, confirmar, decir
     * «No me aplica» o dejar el trámite siguen siendo solo del pasante (puedeEditar).
     */
    public static function puedeCapturar(array $tramite): bool
    {
        return self::puedeEditar($tramite) || ($tramite['estado'] === 'abierto' && Services\Asesorias::rol($tramite) !== null);
    }

    /** Asesora o coasesora a algún estudiante de licenciatura: ve «Mis asesorados». */
    public static function tieneAsesorados(): bool
    {
        return Services\Asesorias::hay();
    }

    /**
     * Doble ciego: ¿la sesión puede saber quiénes revisaron el protocolo de este trámite? Solo Titulación, la supervisión, el
     * responsable del comité de la carrera y su Coordinador de Docencia. Nunca el pasante ni su asesoría.
     */
    public static function veRevisores(array $tramite): bool
    {
        if (self::esPersonal() || self::esSupervision()) {
            return true;
        }
        $carrera = (string) ($tramite['datos']['datos']['carrera'] ?? '');
        if ($carrera === '') {
            return false;
        }
        $email = self::correoSesion();
        return in_array($carrera, self::carrerasEncargado(), true)
            || ($email !== '' && strtolower((string) (Services\Autoridades::coordinadorDocencia($carrera)['email'] ?? '')) === $email);
    }

    public static function puedeIniciar(): bool
    {
        return Auth::tieneRol('admin') || self::alumnoElegible();
    }

    /**
     * ¿La cuenta de alumno puede iniciar o seguir su titulación de licenciatura? Carrera de licenciatura y semestre
     * declarado (este periodo) de 7.º en adelante, o estudios concluidos. No pierden el acceso quien ya tiene un trámite
     * en curso o en pausa ni las cuentas de egresado validadas por Titulación.
     */
    public static function alumnoElegible(): bool
    {
        $u = Auth::usuario();
        if (!$u || !Auth::tieneRol('alumno')) {
            return false;
        }
        if (!empty($u['egresado_externo']) || self::hayTramite(['abierto', 'abandonado'], 'licenciatura')) {
            return true;
        }
        if (($u['programa_nivel'] ?? '') !== 'licenciatura') {
            return false;
        }
        try {
            $e = \App\Modules\Eventos\Clasificacion::preferencias(Auth::id());
        } catch (\Throwable) {
            return false;
        }
        return $e['concluido'] || ($e['vigente'] && $e['semestre'] >= self::SEMESTRE_MINIMO);
    }

    /**
     * ¿Se le muestran las opciones de titulación (páginas, manuales y formatos)? A una cuenta de alumno, solo si cumple
     * el requisito o ya tiene un trámite; a las demás (profesorado, personal, supervisión) para consulta.
     */
    public static function veOpciones(): bool
    {
        if (Auth::rol() !== 'alumno' || self::esSupervision() || self::esPersonal()) {
            return true;
        }
        return self::alumnoElegible() || self::hayTramite([], 'licenciatura');
    }

    /** ¿La persona con sesión tiene un trámite propio (en alguno de esos estados)? */
    private static function hayTramite(array $estados = [], string $nivel = ''): bool
    {
        if (Auth::id() <= 0) {
            return false;
        }
        $donde = $estados ? ' AND estado IN (' . implode(',', array_fill(0, count($estados), '?')) . ')' : '';
        $p = [Auth::id(), ...$estados];
        if ($nivel !== '') {
            $donde .= ' AND nivel = ?';
            $p[] = $nivel;
        }
        try {
            return (bool) \App\Core\Database::valor('SELECT 1 FROM tit_tramites WHERE alumno_id = ?' . $donde . ' LIMIT 1', $p);
        } catch (\Throwable) {
            return false;
        }
    }

    // --- condiciones de menú: cada persona solo ve lo que le toca hacer ---

    public static function nivelAlumno(): ?string
    {
        $u = Auth::usuario();
        return $u && ($u['rol'] ?? '') === 'alumno' ? ((string) ($u['programa_nivel'] ?? '') ?: null) : null;
    }

    /** El pasante de posgrado no ve licenciatura (ni a la inversa). */
    public static function veLicenciatura(): bool
    {
        return self::nivelAlumno() !== 'posgrado';
    }

    public static function vePosgrado(): bool
    {
        return self::nivelAlumno() !== 'licenciatura';
    }

    /** Administración y Subdirección Académica supervisan el módulo completo: siempre lo ven. */
    public static function esSupervision(): bool
    {
        $u = Auth::usuario();
        return $u !== null && (($u['rol'] ?? '') === 'admin' || Services\SubdireccionFirma::esSubdirector());
    }

    /** Entrada de menú «Mi trámite de licenciatura»: alumnado que cumple el requisito, personal de Titulación y supervisión. */
    public static function menuLicenciatura(): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        return self::esSupervision() || self::esPersonal() || (($u['rol'] ?? '') === 'alumno' && self::nivelAlumno() !== 'posgrado' && self::veOpciones());
    }

    /**
     * ¿La persona es actor de la titulación de licenciatura? Solo entonces ve el módulo en el menú: pasante, personal,
     * supervisión, quien evalúa o encabeza una comisión, quien firma, quien tiene constancias y quien participa en algún
     * trámite como asesoría, sinodal o coordinación de docencia.
     */
    public static function esActor(): bool
    {
        static $cache = [];
        $id = Auth::id();
        if ($id <= 0) {
            return false;
        }
        return $cache[$id] ??= self::calcularActor();
    }

    private static function calcularActor(): bool
    {
        if (self::menuLicenciatura() || self::esEvaluador() || self::esEncargado()) {
            return true;
        }
        try {
            if (Services\SubdireccionFirma::puedeFirmar() || self::tieneConstancias() || Services\Asesorias::hay()) {
                return true;
            }
            $email = self::correoSesion();
            if ($email === '') {
                return false;
            }
            return (bool) \App\Core\Database::valor(
                "SELECT 1 FROM tit_firmas_externas WHERE email = ?
                 UNION SELECT 1 FROM tit_sinodales WHERE email = ?
                 UNION SELECT 1 FROM tit_asignaciones_jurado WHERE coord_email = ?
                 LIMIT 1",
                [$email, $email, $email]
            );
        } catch (\Throwable) {
            return false;
        }
    }

    /** Correo de la sesión, en minúsculas. */
    public static function correoSesion(): string
    {
        return strtolower(trim((string) (Auth::usuario()['email'] ?? '')));
    }

    private static function pertenencias(): array
    {
        static $cache = [];
        $email = self::correoSesion();
        if ($email === '') {
            return [];
        }
        try {
            return $cache[$email] ??= RevisionRepository::pertenencias($email);
        } catch (\Throwable) {
            return [];
        }
    }

    public static function esEvaluador(): bool
    {
        return self::pertenencias() !== [];
    }

    public static function esEncargado(): bool
    {
        return self::carrerasEncargado() !== [];
    }

    /** Administración ve todas las funciones del módulo; el resto, las de su ámbito. */
    public static function menuRevision(): bool
    {
        return Auth::tieneRol('admin') || self::esEvaluador();
    }

    public static function menuComite(): bool
    {
        return Auth::tieneRol('admin') || self::esEncargado();
    }

    /** @return string[] */
    public static function carrerasEncargado(): array
    {
        return array_values(array_map(static fn(array $m): string => $m['carrera'], array_filter(self::pertenencias(), static fn(array $m): bool => $m['rol'] === 'encargado')));
    }

    /** Pasante con al menos un trámite (y administración): ve «Estado». */
    public static function tieneTramites(): bool
    {
        return Auth::tieneRol('admin') || (Auth::tieneRol('alumno') && self::hayTramite());
    }

    /** Quien revisa protocolos o ya tiene constancias ve «Constancias → Protocolos». */
    public static function tieneConstancias(): bool
    {
        if (self::esEvaluador()) {
            return true;
        }
        $email = self::correoSesion();
        try {
            if ($email === '') {
                return false;
            }
            [$de, $par] = \App\Core\Identidad::condicion('c', $email);
            return (bool) \App\Core\Database::valor("SELECT 1 FROM tit_constancias c WHERE $de LIMIT 1", $par);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * ¿La persona con sesión participa en el trámite? Pasante, personal de Titulación, asesoría, comité de su
     * carrera, Coordinador de Docencia, sinodales, autoridades que firman y quien tenga una firma o constancia en él.
     * Quien revisó el protocolo cuenta solo cuando ya se aprobó y se emitió su constancia: antes no sabe de quién es (doble ciego).
     */
    public static function participa(array $tramite): bool
    {
        if (self::puedeVer($tramite)) {
            return true;
        }
        $email = self::correoSesion();
        if ($email === '') {
            return false;
        }
        if (Services\SubdireccionFirma::puedeFirmar()) {
            return true;
        }
        $p = $tramite['datos']['protocolo'] ?? [];
        if (in_array($email, [strtolower((string) ($p['asesor_correo'] ?? '')), strtolower((string) ($p['coasesor_correo'] ?? ''))], true)) {
            return true;
        }
        $carrera = (string) ($tramite['datos']['datos']['carrera'] ?? '');
        if (in_array($carrera, self::carrerasEncargado(), true) || (Services\Autoridades::coordinadorDocencia($carrera)['email'] ?? '') === $email) {
            return true;
        }
        $tid = (int) $tramite['id'];
        try {
            return (bool) \App\Core\Database::valor(
                "SELECT 1 FROM tit_firmas_externas WHERE tramite_id = ? AND email = ?
                 UNION SELECT 1 FROM tit_sinodales WHERE tramite_id = ? AND email = ?
                 UNION SELECT 1 FROM tit_asignaciones_jurado WHERE tramite_id = ? AND coord_email = ?
                 UNION SELECT 1 FROM tit_revision_asignaciones a JOIN tit_revisiones r ON r.id = a.revision_id JOIN tit_comision_miembros m ON m.id = a.miembro_id WHERE r.tramite_id = ? AND m.email = ?
                       AND EXISTS (SELECT 1 FROM tit_revisiones ra WHERE ra.tramite_id = r.tramite_id AND ra.estado = 'dictaminada' AND ra.dictamen = 'aprobado')
                 LIMIT 1",
                [$tid, $email, $tid, $email, $tid, $email, $tid, $email]
            );
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Carreras cuyos protocolos (en curso y registrados) puede ver la persona con sesión; null = todas. Titulación,
     * supervisión (administración y Subdirección Académica) las ven todas; quien encabeza un comité y el Coordinador de
     * la carrera, las de su carrera. Arreglo vacío: no ve ninguna.
     * @return string[]|null
     */
    public static function carrerasProtocolos(): ?array
    {
        if (self::esPersonal() || self::esSupervision()) {
            return null;
        }
        $carreras = self::carrerasEncargado();
        $email = self::correoSesion();
        if ($email !== '') {
            try {
                foreach (array_keys(Catalogo::carreras()) as $c) {
                    if ((Services\Autoridades::coordinadorDocencia($c)['email'] ?? '') === $email) {
                        $carreras[] = $c;
                    }
                }
            } catch (\Throwable) {
            }
        }
        return array_values(array_unique($carreras));
    }

    /**
     * Carreras cuya trazabilidad conjunta puede ver la persona; null = todas. Quienes ven los protocolos de una carrera (Titulación,
     * supervisión, responsable del comité, Coordinador de la carrera) ven su trazabilidad; quien solo revisa protocolos la ve de las
     * carreras de sus comités, sin nombres.
     * @return string[]|null
     */
    public static function carrerasTrazabilidad(): ?array
    {
        $c = self::carrerasProtocolos();
        if ($c === null) {
            return null;
        }
        foreach (self::pertenencias() as $m) {
            $c[] = (string) $m['carrera'];
        }
        return array_values(array_unique($c));
    }

    public static function veTrazabilidad(): bool
    {
        $c = self::carrerasTrazabilidad();
        return $c === null || $c !== [];
    }

    /** Doble ciego: quien solo revisa protocolos ve el avance de los trámites por folio, nunca el nombre del pasante, el título ni su asesoría. */
    public static function veIdentidadTrazabilidad(): bool
    {
        return self::carrerasProtocolos() !== [];
    }

    public static function veTodosProtocolos(): bool
    {
        $c = self::carrerasProtocolos();
        return $c === null || $c !== [];
    }
}

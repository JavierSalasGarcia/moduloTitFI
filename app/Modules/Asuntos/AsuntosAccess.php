<?php
declare(strict_types=1);

namespace App\Modules\Asuntos;

use App\Core\AccessControl;
use App\Core\Acceso;
use App\Core\App;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Puestos;

final class AsuntosAccess
{
    public const CUERPO_FOLIO = '(?:[2-9A-HJ-NP-Z]{5}-){4}[2-9A-HJ-NP-Z]{6}';

    public static function oficinaPorRuta(string $ruta): ?array
    {
        $ruta = strtolower(trim($ruta));
        foreach ((array) App::config('asuntos.oficinas', []) as $codigo => $oficina) {
            if (strtolower((string) ($oficina['ruta'] ?? '')) === $ruta) {
                $oficina['codigo'] = strtoupper((string) $codigo);
                return $oficina;
            }
        }
        return null;
    }

    public static function folioSolicitud(string $codigoOficina): string
    {
        $consulta = rawurldecode((string) ($_SERVER['QUERY_STRING'] ?? ''));
        $folio = strtoupper(rtrim(trim($consulta), '='));   // el MCP arma la consulta como «folio=»
        $regex = '/^' . preg_quote(strtoupper($codigoOficina), '/') . '-' . self::CUERPO_FOLIO . '$/D';
        return preg_match($regex, $folio) ? $folio : '';
    }

    public static function esGestor(array $oficina): bool
    {
        $u = Auth::usuario();
        if (!$u) {
            return false;
        }
        $email = strtolower(trim((string) ($u['email'] ?? '')));
        $gestores = array_map(static fn($valor): string => strtolower(trim((string) $valor)), (array) ($oficina['gestores'] ?? []));
        if (in_array($email, $gestores, true) || Acceso::puede('asuntos.gestor', [], null, null, 'usar', false)) {
            return true;
        }
        if (in_array(Auth::id(), array_column(Puestos::cuentasDe((array) ($oficina['departamentos'] ?? [])), 'id'), true)) {
            return true;   // ocupa un puesto en la dependencia de la oficina
        }
        return in_array((string) ($u['rol'] ?? ''), ['admin', 'titular', 'operativo'], true)
            && (($u['rol'] ?? '') === 'admin'
                || in_array((string) ($u['depto_clave'] ?? ''), (array) ($oficina['departamentos'] ?? []), true));
    }

    /** Lo mismo para una cuenta identificada por llave de API (sin sesión). */
    public static function esGestorDeCuenta(array $oficina, int $usuarioId, string $correo): bool
    {
        $correo = strtolower(trim($correo));
        $gestores = array_map(static fn($valor): string => strtolower(trim((string) $valor)), (array) ($oficina['gestores'] ?? []));
        $deptos = (array) ($oficina['departamentos'] ?? []);
        if ($correo !== '' && in_array($correo, $gestores, true)) {
            return true;
        }
        if (in_array($usuarioId, array_column(Puestos::cuentasDe($deptos), 'id'), true)) {
            return true;
        }
        return in_array('subdireccion_academica', $deptos, true)
            && \App\Modules\Titulacion\Services\SubdireccionFirma::esCuentaDelSubdirector($usuarioId, $correo);
    }

    /** Condición del menú «Seguimiento»: gestiona los expedientes de alguna oficina. */
    public static function esGestorDeAlguna(): bool
    {
        foreach ((array) App::config('asuntos.oficinas', []) as $oficina) {
            if (self::esGestor($oficina)) {
                return true;
            }
        }
        return false;
    }

    public static function puedeVer(int $expedienteId): bool
    {
        $email = strtolower(trim((string) (Auth::usuario()['email'] ?? '')));
        return $email !== '' && (int) Database::valor(
            'SELECT COUNT(*) FROM asunto_expediente_accesos WHERE expediente_id = ? AND email = ?',
            [$expedienteId, $email]
        ) > 0;
    }

    /** Situación de la sesión como persona del caso (quien envió su oficio o fue vinculada): '' si no lo es. */
    public static function estadoPersona(int $expedienteId): string
    {
        return (string) (Database::valor('SELECT estado FROM asunto_expediente_personas WHERE expediente_id = ? AND usuario_id = ?', [$expedienteId, Auth::id()]) ?: '');
    }

    /** ¿Tiene la sesión algún asunto propio (envió un oficio o se le vinculó)? Condición del menú «Seguimiento». */
    public static function tieneAsuntos(): bool
    {
        return Auth::id() > 0 && (bool) Database::valor("SELECT 1 FROM asunto_expediente_personas WHERE usuario_id = ? AND estado <> 'descartada' LIMIT 1", [Auth::id()]);
    }

    public static function enMenu(): bool
    {
        return self::esGestorDeAlguna() || self::tieneAsuntos();
    }

    /**
     * Qué puede ver la sesión de un caso: 'todo' (gestiona la oficina y está en la lista de acceso), 'invitada' (está en la lista: todo salvo lo
     * reservado), 'persona' (persona confirmada del caso: lo no reservado de la oficina y lo suyo), 'propio' (envió su oficio y falta
     * confirmarla: solo lo suyo) o '' (nada). Un alumno en la lista de acceso cuenta como persona del caso.
     */
    public static function alcance(array $oficina, int $expedienteId): string
    {
        if (self::puedeVer($expedienteId)) {
            return self::esGestor($oficina) ? 'todo' : ((Auth::usuario()['rol'] ?? '') === 'alumno' ? 'persona' : 'invitada');
        }
        return ['confirmada' => 'persona', 'por_confirmar' => 'propio', 'descartada' => 'propio'][self::estadoPersona($expedienteId)] ?? '';
    }

    /** ¿Se le muestra esta nota o archivo? $deOtraPersona: lo envió otra persona del caso, no la oficina. */
    public static function visible(string $alcance, bool $reservada, int $autorId, bool $deOtraPersona): bool
    {
        if ($alcance === 'todo' || ($alcance !== '' && $autorId === Auth::id())) {
            return true;
        }
        return !$reservada && ($alcance === 'invitada' || ($alcance === 'persona' && !$deOtraPersona));
    }

    /** El folio salió de una bitácora impresa (se guarda su huella, nunca el folio). */
    public static function folioImpreso(string $oficina, string $folio): bool
    {
        return (bool) Database::valor('SELECT 1 FROM asunto_folios_impresos WHERE oficina = ? AND huella = ?', [$oficina, hash('sha256', $folio)]);
    }

    public static function limitarConsulta(): void
    {
        $limite = (int) App::config('asuntos.max_consultas_15_min', 120);
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'sin-ip');
        $usuario = Auth::id();
        $excedido = AccessControl::limited('asuntos:ip:' . $ip, max(30, $limite * 2), 900)
            || ($usuario > 0 && AccessControl::limited('asuntos:usuario:' . $usuario, max(20, $limite), 900));
        if ($excedido) {
            Audit::record('asuntos::limite', 'denegado', 'Demasiadas consultas de folios');
            http_response_code(429);
            header('Retry-After: 900');
            exit('Demasiadas consultas. Intenta de nuevo dentro de 15 minutos.');
        }
    }

    public static function emailInstitucional(string $email): bool
    {
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $dominio = substr(strrchr($email, '@') ?: '', 1);
        foreach ((array) App::config('asuntos.dominios_correo', ['uaemex.mx']) as $permitido) {
            $permitido = strtolower(trim((string) $permitido));
            if ($dominio === $permitido || str_ends_with($dominio, '.' . $permitido)) {
                return true;
            }
        }
        return false;
    }
}

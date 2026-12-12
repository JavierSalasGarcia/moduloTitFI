<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Identidad;
use App\Modules\Titulacion\TitulacionRepository;

/**
 * Asesoría y coasesoría de licenciatura: quien aparece como asesor o coasesor en el protocolo de un trámite (por su correo, el
 * vigente o uno anterior verificado de su cuenta; nunca por nombre) ve cómo va cada estudiante que asesora, consulta su
 * expediente y le ayuda a llenar los datos y a subir los PDF de la etapa en curso. Firmar, confirmar, decir «No me aplica» o
 * dejar el trámite siguen siendo del pasante. La revisión del protocolo es doble ciego: la asesoría nunca ve a los revisores.
 */
final class Asesorias
{
    /** @var array<int,string[]> */
    private static array $correos = [];

    /** Correos con los que se reconoce a la persona con sesión, en minúsculas. @return string[] */
    public static function correos(): array
    {
        $id = Auth::id();
        if ($id <= 0) {
            return [];
        }
        if (!isset(self::$correos[$id])) {
            $lista = [(string) (Auth::usuario()['email'] ?? '')];
            try {
                $lista = [...$lista, ...Identidad::correosDeUsuario($id)];
            } catch (\Throwable) {
                // Sin la tabla de alias: solo el correo principal.
            }
            self::$correos[$id] = array_values(array_unique(array_filter(array_map(static fn($e): string => strtolower(trim((string) $e)), $lista))));
        }
        return self::$correos[$id];
    }

    /** 'asesor', 'coasesor' o null si la sesión no asesora ese trámite. */
    public static function rol(array $tramite): ?string
    {
        $correos = self::correos();
        if (!$correos || ($tramite['nivel'] ?? 'licenciatura') !== 'licenciatura') {
            return null;
        }
        $p = $tramite['datos']['protocolo'] ?? [];
        foreach (['asesor', 'coasesor'] as $rol) {
            $c = strtolower(trim((string) ($p[$rol . '_correo'] ?? '')));
            if ($c !== '' && in_array($c, $correos, true)) {
                return $rol;
            }
        }
        return null;
    }

    /** @return array{0:string,1:string[]} condición SQL y parámetros: el trámite tiene a la sesión como asesor o coasesor */
    private static function condicion(): array
    {
        $correos = self::correos();
        $marcas = implode(',', array_fill(0, count($correos), '?'));
        return [
            "t.nivel = 'licenciatura' AND t.historico = 0 AND t.estado <> 'cancelado'
             AND (LOWER(JSON_UNQUOTE(JSON_EXTRACT(t.datos, '$.protocolo.asesor_correo'))) IN ($marcas)
               OR LOWER(JSON_UNQUOTE(JSON_EXTRACT(t.datos, '$.protocolo.coasesor_correo'))) IN ($marcas))",
            [...$correos, ...$correos],
        ];
    }

    /** ¿La sesión asesora o coasesora a alguien? (entrada «Mis asesorados» del menú) */
    public static function hay(): bool
    {
        static $cache = [];
        $id = Auth::id();
        if ($id <= 0 || !self::correos()) {
            return false;
        }
        if (!array_key_exists($id, $cache)) {
            try {
                [$donde, $par] = self::condicion();
                $cache[$id] = (bool) Database::valor("SELECT 1 FROM tit_tramites t WHERE $donde LIMIT 1", $par);
            } catch (\Throwable) {
                $cache[$id] = false;
            }
        }
        return $cache[$id];
    }

    /** Trámites de licenciatura que asesora o coasesora la sesión: primero los que siguen en curso. @return array<int,array> */
    public static function tramites(): array
    {
        if (!self::correos()) {
            return [];
        }
        [$donde, $par] = self::condicion();
        $ids = array_column(Database::todas("SELECT t.id FROM tit_tramites t WHERE $donde ORDER BY t.estado = 'abierto' DESC, t.actualizado_en DESC LIMIT 200", $par), 'id');
        $out = [];
        foreach ($ids as $id) {
            $t = TitulacionRepository::obtener((int) $id);
            if ($t !== null && self::rol($t) !== null) {
                $out[] = $t;
            }
        }
        return $out;
    }

    /** ¿El campo del protocolo es de la asesoría? La asesoría no los cambia: los registra el pasante o el personal. */
    public static function campoDeAsesoria(array $campo): bool
    {
        return isset($campo['prof']) || isset($campo['prof_correo']) || isset($campo['prof_grado']) || isset($campo['prof_genero']);
    }
}

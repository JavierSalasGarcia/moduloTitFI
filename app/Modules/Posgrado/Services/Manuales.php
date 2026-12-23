<?php
declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Posgrado\Catalogo;
use App\Modules\Posgrado\PosgradoAccess;
use App\Modules\Posgrado\PosgradoRepository;

/**
 * Manuales en PDF de la evaluación de grado (posgrado): uno general por papel y, solo para quien se gradúa, uno por modalidad.
 *
 * Los produce `tools/manuales_publicar.sh` (fuentes en docs/manuales/posgrado/latex) y viven fuera de public/, en
 * storage/manuales/posgrado/<actor>/consolidado.pdf (general) y storage/manuales/posgrado/egresado/<modalidad>.pdf. Actor y
 * modalidad se validan contra estas listas antes de armar cualquier ruta.
 */
final class Manuales
{
    /** Clave del manual general de un papel (y nombre de su archivo). */
    public const GENERAL = 'consolidado';
    /** Papeles cuyo manual es por modalidad: no tienen general. */
    private const POR_MODALIDAD = ['egresado'];

    /** [nombre corto, título del manual] */
    public const ACTORES = [
        'egresado' => ['Egresado(a)', 'Manual del egresado'],
        'director' => ['Director(a) de tesis', 'Manual del director de tesis'],
        'sinodal' => ['Sinodal', 'Manual del sinodal'],
        'coordinacion' => ['Coordinación de Estudios Avanzados', 'Manual de la Coordinación de Estudios Avanzados'],
        'apoyo_grado' => ['Auxiliar de Estudios Avanzados', 'Manual de la Auxiliar de Estudios Avanzados'],
        'supervision' => ['Supervisión', 'Manual de supervisión (administración y Subdirección)'],
    ];

    /**
     * Qué cambia en la plataforma según la modalidad. El recorrido (cuatro momentos, firmas y oficios) es el mismo en
     * todas; cambia cómo se nombra el trabajo en los oficios y la casilla del formato de integración.
     */
    public static function descripcion(string $modalidad): string
    {
        return match ($modalidad) {
            'tesis' => 'Presentas y defiendes tu tesis ante tu sínodo. Es la modalidad que la plataforma toma como referencia: los oficios hablan de «su tesis».',
            'trabajo_terminal' => 'Presentas y defiendes tu trabajo terminal de grado ante tu sínodo. El recorrido es el mismo que el de tesis; los oficios lo nombran «trabajo terminal de grado» y la notificación al director habla «del Trabajo Terminal de Grado».',
            'proyecto_terminal' => 'Presentas y defiendes tu proyecto terminal ante tu sínodo. El recorrido es el mismo que el de tesis; los oficios lo nombran «proyecto terminal».',
            'articulos' => 'Presentas tu tesis integrada por artículos especializados o un capítulo para libro. El recorrido es el mismo que el de tesis; los oficios la nombran «tesis por artículos especializados».',
            default => '',
        };
    }

    public static function esActor(string $actor): bool
    {
        return isset(self::ACTORES[$actor]);
    }

    public static function valido(string $actor, string $modalidad): bool
    {
        return self::esActor($actor)
            && (self::porModalidad($actor) ? array_key_exists($modalidad, Catalogo::modalidades()) : $modalidad === self::GENERAL);
    }

    /** ¿El manual de este papel depende de la modalidad? */
    public static function porModalidad(string $actor): bool
    {
        return in_array($actor, self::POR_MODALIDAD, true);
    }

    /**
     * A dónde llevan las direcciones que ya no tienen PDF propio: papel con modalidad → su manual general; el general de quien
     * se gradúa → la lista por modalidad. Null si la dirección nunca existió.
     */
    public static function reemplazo(string $actor, string $modalidad): ?string
    {
        if (!self::esActor($actor)) {
            return null;
        }
        if (self::porModalidad($actor)) {
            return $modalidad === self::GENERAL ? 'posgrado/manuales' : null;
        }
        return array_key_exists($modalidad, Catalogo::modalidades()) ? self::url($actor) : null;
    }

    public static function archivo(string $actor, string $modalidad): ?string
    {
        if (!self::valido($actor, $modalidad)) {
            return null;
        }
        $ruta = rtrim((string) App::config('archivos.storage'), '/\\') . '/manuales/posgrado/' . $actor . '/' . $modalidad . '.pdf';
        return is_file($ruta) ? $ruta : null;
    }

    public static function existe(string $actor, string $modalidad = self::GENERAL): bool
    {
        return self::archivo($actor, $modalidad) !== null;
    }

    public static function url(string $actor, string $modalidad = self::GENERAL): string
    {
        return 'posgrado/manual/' . $actor . '/' . $modalidad;
    }

    public static function nombreArchivo(string $actor, string $modalidad): string
    {
        return (self::ACTORES[$actor][1] ?? 'Manual') . ($modalidad === self::GENERAL ? '' : ' - ' . (Catalogo::modalidades()[$modalidad] ?? $modalidad)) . '.pdf';
    }

    /** Quién puede ver y descargar los manuales: la misma visibilidad del módulo (sus actores y la supervisión). */
    public static function puedeVer(): bool
    {
        return PosgradoAccess::veTramite() || PosgradoAccess::tieneFirmas();
    }

    /**
     * Manuales de los papeles que tiene la persona con sesión. A quien se gradúa se le da el de la modalidad de su trámite; si
     * aún no la elige, la lista por modalidad.
     * @return array<string,array{titulo:string,url:string,pdf:bool}> por actor
     */
    public static function deLaSesion(): array
    {
        if (!Auth::usuario()) {
            return [];
        }
        $out = [];
        if (PosgradoAccess::esAlumnoPosgrado()) {
            $out[] = 'egresado';
        }
        if (PosgradoAccess::esPersonalOperativo()) {
            $out[] = 'apoyo_grado';
        }
        if (PosgradoAccess::puedeFirmarCoordinacion()) {
            $out[] = 'coordinacion';
        }
        if (PosgradoAccess::esSupervision()) {
            $out[] = 'supervision';
        }
        $correos = PosgradoAccess::correosSesion();
        if ($correos) {
            try {
                $marcas = implode(',', array_fill(0, count($correos), '?'));
                foreach (Database::todas("SELECT DISTINCT rol FROM pos_firmas WHERE LOWER(email) IN ($marcas)", $correos) as $r) {
                    if (in_array($r['rol'], Firmas::POR_ENLACE, true)) {
                        $out[] = $r['rol'] === 'sinodal' ? 'sinodal' : 'director';
                    }
                }
            } catch (\Throwable) {
                // Sin la tabla de firmas solo se ofrece lo ya calculado.
            }
        }
        $res = [];
        foreach (array_keys(self::ACTORES) as $a) {
            if (!in_array($a, $out, true)) {
                continue;
            }
            if (self::porModalidad($a)) {
                $m = self::modalidadDeLaSesion();
                $pdf = $m !== '' && self::existe($a, $m);
                $res[$a] = ['titulo' => self::ACTORES[$a][1] . ($pdf ? ': ' . Catalogo::modalidades()[$m] : ''), 'url' => $pdf ? self::url($a, $m) : 'posgrado/manuales', 'pdf' => $pdf];
            } elseif (self::existe($a)) {
                $res[$a] = ['titulo' => self::ACTORES[$a][1], 'url' => self::url($a), 'pdf' => true];
            }
        }
        return $res;
    }

    /** Modalidad del trámite de la persona con sesión (el abierto o, si no hay, el más reciente que la tenga); '' si no la ha elegido. */
    private static function modalidadDeLaSesion(): string
    {
        $mis = array_filter(PosgradoRepository::delAlumno(Auth::id()), static fn(array $t): bool => ($t['modalidad'] ?? '') !== '' && in_array($t['estado'], ['abierto', 'concluido'], true));
        usort($mis, static fn(array $a, array $b): int => ($b['estado'] === 'abierto') <=> ($a['estado'] === 'abierto'));
        return $mis && array_key_exists((string) $mis[0]['modalidad'], Catalogo::modalidades()) ? (string) $mis[0]['modalidad'] : '';
    }
}

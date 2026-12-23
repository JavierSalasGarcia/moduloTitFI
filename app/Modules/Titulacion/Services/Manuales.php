<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Titulacion\Catalogo;
use App\Modules\Titulacion\TitulacionAccess;

/**
 * Manuales en PDF de Titulación de licenciatura: uno general por papel y, solo para el pasante, uno por opción.
 *
 * Los produce `tools/manuales_publicar.sh` (fuentes en docs/manuales/titulacion/latex) y viven fuera de public/, en
 * storage/manuales/licenciatura/<actor>/consolidado.pdf (general) y storage/manuales/licenciatura/pasante/<opción>.pdf. Actor y
 * opción se validan contra estas listas antes de armar cualquier ruta.
 */
final class Manuales
{
    /** Clave del manual general de un papel (y nombre de su archivo). */
    public const GENERAL = 'consolidado';
    /** Papeles cuyo manual es por opción: no tienen general. */
    private const POR_OPCION = ['pasante'];

    /** Actores, en el orden en que se muestran: [nombre corto, a quién va dirigido el manual]. */
    public const ACTORES = [
        'pasante' => ['Pasante', 'Manual del pasante'],
        'asesor' => ['Asesor', 'Manual del asesor'],
        'coasesor' => ['Coasesor', 'Manual del coasesor'],
        'comision_protocolos' => ['Comité', 'Manual del comité de revisión de protocolos'],
        'coordinador_carrera' => ['Coordinación', 'Manual de la Coordinación de carrera'],
        'sinodal' => ['Sinodal', 'Manual del sinodal'],
        'responsable_titulacion' => ['Titulación', 'Manual del Departamento de Titulación'],
        'subdirector' => ['Subdirección', 'Manual de la Subdirección Académica'],
        'servicios_escolares' => ['Servicios Escolares', 'Guía de Servicios Escolares'],
    ];

    /** Quiénes intervienen en las opciones sin trabajo escrito (las demás opciones involucran a todos). */
    public const SIN_TRABAJO = ['pasante', 'responsable_titulacion', 'subdirector', 'servicios_escolares'];

    public static function esActor(string $actor): bool
    {
        return isset(self::ACTORES[$actor]);
    }

    /** @return string[] actores que intervienen en la opción (coasesor, solo donde la opción lo admite) */
    public static function actoresDe(string $opcion): array
    {
        $m = Catalogo::modalidad($opcion);
        if ($m === null) {
            return [];
        }
        $todos = $m['tipo'] === 'sin_trabajo' ? self::SIN_TRABAJO : array_keys(self::ACTORES);
        return array_values(array_filter($todos, static fn(string $a): bool => $a !== 'coasesor' || Catalogo::admiteCoasesor($opcion)));
    }

    /** ¿El manual de este papel depende de la opción? */
    public static function porOpcion(string $actor): bool
    {
        return in_array($actor, self::POR_OPCION, true);
    }

    /** ¿Hay (o puede haber) un PDF en esa dirección? El pasante tiene uno por opción; los demás, solo el general. */
    public static function valido(string $actor, string $opcion): bool
    {
        return self::esActor($actor)
            && (self::porOpcion($actor) ? Catalogo::modalidad($opcion) !== null : $opcion === self::GENERAL);
    }

    /**
     * A dónde llevan las direcciones que ya no tienen PDF propio: papel con opción → su manual general; el general del pasante →
     * la lista por opción. Null si la dirección nunca existió.
     */
    public static function reemplazo(string $actor, string $opcion): ?string
    {
        if (!self::esActor($actor)) {
            return null;
        }
        if (self::porOpcion($actor)) {
            return $opcion === self::GENERAL ? 'titulacion/manuales' : null;
        }
        $m = Catalogo::modalidad($opcion);
        return $m !== null && ($m['tipo'] !== 'sin_trabajo' || in_array($actor, self::SIN_TRABAJO, true)) ? self::url($actor) : null;
    }

    /** Ruta absoluta del PDF (solo para combinaciones válidas) o null. */
    public static function archivo(string $actor, string $opcion): ?string
    {
        if (!self::valido($actor, $opcion)) {
            return null;
        }
        $ruta = rtrim((string) App::config('archivos.storage'), '/\\') . '/manuales/licenciatura/' . $actor . '/' . $opcion . '.pdf';
        return is_file($ruta) ? $ruta : null;
    }

    public static function existe(string $actor, string $opcion = self::GENERAL): bool
    {
        return self::archivo($actor, $opcion) !== null;
    }

    public static function url(string $actor, string $opcion = self::GENERAL): string
    {
        return 'titulacion/manual/' . $actor . '/' . $opcion;
    }

    /** Nombre legible del archivo descargado: «Manual del pasante - Tesis (licenciatura).pdf». */
    public static function nombreArchivo(string $actor, string $opcion): string
    {
        return (self::ACTORES[$actor][1] ?? 'Manual') . ($opcion === self::GENERAL ? '' : ' - ' . (Catalogo::modalidad($opcion)['nombre'] ?? $opcion)) . ' (licenciatura).pdf';
    }

    /**
     * Manuales generales que le corresponden a la persona con sesión por lo que hace en el trámite de otras personas. El del
     * pasante no va aquí: es el de su opción y se ofrece en «Mi trámite de licenciatura».
     * @return array<string,string> actor => etiqueta
     */
    public static function deLaSesion(): array
    {
        if (!Auth::usuario()) {
            return [];
        }
        $out = [];
        $email = TitulacionAccess::correoSesion();
        try {
            if (TitulacionAccess::esPersonal()) {
                $out[] = 'responsable_titulacion';
            }
            if (SubdireccionFirma::esSubdirector() || SubdireccionFirma::esAsistente()) {
                $out[] = 'subdirector';
            }
            if (TitulacionAccess::esEvaluador() || TitulacionAccess::esEncargado()) {
                $out[] = 'comision_protocolos';
            }
            if ($email !== '') {
                foreach (Database::todas('SELECT DISTINCT rol FROM tit_firmas_externas WHERE email = ?', [$email]) as $r) {
                    if (in_array($r['rol'], ['asesor', 'coasesor'], true)) {
                        $out[] = $r['rol'];
                    } elseif ($r['rol'] === 'revisor') {
                        $out[] = 'sinodal';   // los revisores del trabajo escrito son los sinodales del examen previo
                    }
                }
                if (Database::valor('SELECT 1 FROM tit_sinodales WHERE email = ? LIMIT 1', [$email])) {
                    $out[] = 'sinodal';
                }
                if (Database::valor('SELECT 1 FROM tit_asignaciones_jurado WHERE coord_email = ? LIMIT 1', [$email])) {
                    $out[] = 'coordinador_carrera';
                }
            }
        } catch (\Throwable) {
            // Sin las tablas (instalación parcial) solo se ofrece lo que ya se calculó.
        }
        $res = [];
        foreach (array_keys(self::ACTORES) as $a) {
            if (in_array($a, $out, true) && self::existe($a)) {
                $res[$a] = self::ACTORES[$a][1];
            }
        }
        return $res;
    }
}

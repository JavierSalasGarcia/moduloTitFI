<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Persona;
use App\Core\Puestos;
use App\Modules\Consejos\ConsejosAccess;
use App\Modules\Titulacion\Catalogo;
use App\Modules\Titulacion\Services\Autoridades;
use App\Modules\Titulacion\Services\NumeroOficio;

/**
 * Áreas que emiten oficios (docs/OFICIOS.md): la Subdirección Académica y toda dependencia con titular vigente en Puestos y relevos
 * (Coordinaciones de Docencia, de Estudios Avanzados, Departamentos…). Cada área tiene su serie de numeración (columna `serie` de
 * ofs_oficios y contador de tit_oficio_series), su firmante (el titular vigente) y quién puede redactar por ella.
 *
 * Serie: «subdireccion» (Subdirección Académica) y «jefatura» (Evaluación Profesional y Grado) conservan sus contadores de siempre;
 * el resto usa «dep_<id>». La e.firma del SAT solo está habilitada para la Subdirección; las demás áreas firman con firma autógrafa.
 */
final class Areas
{
    public const SUBDIRECCION = 'subdireccion';

    /** Coordinación de Docencia (clave de departamento) de cada licenciatura del catálogo. */
    private const DOCENCIA = [
        'civil' => 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_civil',
        'mecanica' => 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_mecanica',
        'computacion' => 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_computacion',
        'electronica' => 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_electronica',
        'sistemas' => 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_sistemas_energeticos_sustentables',
        'ia' => 'coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_inteligencia_artificial',
    ];

    private const ESTUDIOS_AVANZADOS = 'coordinacion_de_estudios_avanzados';

    /** Series que ya existían antes de las áreas (comparten contador con Titulación y los Consejos). */
    private const SERIES_PROPIAS = ['subdireccion_academica' => 'subdireccion', 'departamento_de_evaluacion_profesional_y_grado' => 'jefatura'];

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $cache = null;

    /**
     * Todas las áreas que hoy tienen quien firme, por serie.
     * @return array<string,array{serie:string,clave:string,departamento_id:int,nombre:string,siglas:string,firmante:?array,cargo:array<int,string>,efirma:bool,formato:string}>
     */
    public static function todas(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $areas = [];
        try {
            $deptos = Database::todas('SELECT id, clave, nombre FROM departamentos WHERE id > 0 ORDER BY nombre');
        } catch (\Throwable) {
            return self::$cache = [];
        }
        $carreraDe = array_flip(self::DOCENCIA);
        foreach ($deptos as $d) {
            $clave = (string) $d['clave'];
            $serie = self::SERIES_PROPIAS[$clave] ?? 'dep_' . (int) $d['id'];
            $firmante = self::titular($clave, $carreraDe[$clave] ?? null);
            if ($firmante === null && $serie !== self::SUBDIRECCION) {
                continue;   // sin titular vigente no hay quien firme: el área no aparece
            }
            $siglas = isset($carreraDe[$clave]) ? (Catalogo::carreras()[$carreraDe[$clave]]['siglas'][0] ?? '') : ($clave === 'direccion' ? 'DIR' : self::siglasDe((string) $d['nombre']));
            $areas[$serie] = [
                'serie' => $serie, 'clave' => $clave, 'departamento_id' => (int) $d['id'], 'nombre' => (string) $d['nombre'], 'siglas' => $siglas,
                'firmante' => $firmante, 'cargo' => self::cargo((string) $d['nombre'], $firmante),
                'efirma' => $serie === self::SUBDIRECCION,
                'formato' => self::formatoDe($serie, isset($carreraDe[$clave]) ? 'FI/CD-' . $siglas : 'FI/' . $siglas),
            ];
        }
        // Siglas repetidas (p. ej. Inglés e Investigación → CI): se distinguen con las tres primeras letras de la última palabra.
        $cuenta = array_count_values(array_map(static fn(array $x): string => $x['formato'], $areas));
        foreach ($areas as $k => $x) {
            if ($cuenta[$x['formato']] > 1 && !isset(self::DOCENCIA[$x['clave']]) && !isset(self::SERIES_PROPIAS[$x['clave']]) && !isset(NumeroOficio::FORMATOS[$k])) {
                $pal = array_values(array_filter(preg_split('/\s+/u', $x['nombre']) ?: [], static fn(string $w): bool => !in_array(mb_strtolower($w), ['de', 'la', 'el', 'los', 'las', 'del', 'en', 'y', 'e'], true)));
                $ult = (string) end($pal);
                $ult = strtoupper(preg_replace('/[^A-Za-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $ult) ?: $ult));
                $sig = mb_strtoupper(mb_substr((string) ($pal[0] ?? 'F'), 0, 1)) . substr($ult, 0, 3);
                $areas[$k]['siglas'] = $sig;
                $areas[$k]['formato'] = self::formatoDe($k, 'FI/' . $sig);
            }
        }
        uasort($areas, static fn(array $a, array $b): int => ($a['serie'] === self::SUBDIRECCION ? 0 : 1) <=> ($b['serie'] === self::SUBDIRECCION ? 0 : 1) ?: strcmp($a['nombre'], $b['nombre']));
        return self::$cache = $areas;
    }

    public static function de(string $serie): ?array
    {
        return self::todas()[$serie] ?? null;
    }

    /** Área que atiende a los alumnos de un programa: su Coordinación de Docencia o, en posgrado, la Coordinación de Estudios Avanzados. */
    public static function dePrograma(string $siglas, string $nivel): ?array
    {
        $clave = $nivel === 'posgrado' ? self::ESTUDIOS_AVANZADOS : (self::DOCENCIA[Catalogo::carreraPorSiglas($siglas)] ?? '');
        foreach ($clave !== '' ? self::todas() : [] as $a) {
            if ($a['clave'] === $clave) {
                return $a;
            }
        }
        return null;
    }

    /** ¿El área atiende alumnos (Subdirección, Coordinaciones de Docencia o Estudios Avanzados)? */
    public static function atiendeAlumnos(array $a): bool
    {
        return $a['serie'] === self::SUBDIRECCION || $a['clave'] === self::ESTUDIOS_AVANZADOS || in_array($a['clave'], self::DOCENCIA, true);
    }

    /** Formato del número de la serie: el que haya fijado la administración, el histórico o «prefijo/{n}/{AAAA}». */
    public static function formatoDe(string $serie, string $prefijo): string
    {
        if (isset(NumeroOficio::FORMATOS[$serie])) {
            return NumeroOficio::formato($serie);
        }
        return (string) \ajuste('titulacion_oficio_formato_' . $serie, $prefijo . '/{n}/{AAAA}');
    }

    /** Formato de una serie (lo consulta NumeroOficio para las series «dep_<id>»). */
    public static function formato(string $serie): string
    {
        $a = self::de($serie);
        return $a !== null ? $a['formato'] : '{n}/{AAAA}';
    }

    // ------------------------------------------------------------------ quién

    /** Titular vigente de la dependencia (Puestos y relevos); en las Coordinaciones de Docencia, el de la licenciatura si no hay registro. */
    private static function titular(string $claveDepto, ?string $carrera): ?array
    {
        if (isset(self::SERIES_PROPIAS[$claveDepto])) {
            return $claveDepto === 'subdireccion_academica' ? Autoridades::subdirector() : Autoridades::jefeTitulacion();
        }
        $c = Puestos::cuentasDe([$claveDepto], ['titular'])[0] ?? null;
        if ($c !== null) {
            return Database::una('SELECT id, nombre, grado, genero, email FROM usuarios WHERE id = ?', [$c['id']]) ?: null;
        }
        return $carrera !== null ? Autoridades::coordinadorDocencia($carrera) : null;
    }

    /** Cargo para la firma: «Coordinador de Docencia de…», «Jefe del Departamento de…», «Subdirector Académico». */
    private static function cargo(string $depto, ?array $p): array
    {
        $f = static fn(string $m, string $fm): string => $p ? Persona::f($p, $m, $fm) : $m;
        if ($depto === 'Subdirección Académica') {
            $c = $f('Subdirector Académico', 'Subdirectora Académica');
        } elseif ($depto === 'Dirección') {
            $c = $f('Director', 'Directora');
        } elseif (str_starts_with($depto, 'Coordinación de Docencia de la Licenciatura en ')) {
            $c = $f('Coordinador', 'Coordinadora') . ' de Docencia de la Licenciatura en ' . substr($depto, strlen('Coordinación de Docencia de la Licenciatura en '));
        } elseif (str_starts_with($depto, 'Coordinación ')) {
            $c = $f('Coordinador', 'Coordinadora') . ' ' . substr($depto, strlen('Coordinación '));
        } elseif (str_starts_with($depto, 'Departamento ')) {
            $c = $f('Jefe', 'Jefa') . ' del ' . $depto;
        } elseif (str_starts_with($depto, 'Subdirección ')) {
            $c = $f('Subdirector', 'Subdirectora') . ' ' . substr($depto, strlen('Subdirección '));
        } else {
            $c = $f('Titular', 'Titular') . ' de ' . $depto;
        }
        return [mb_strtoupper($c), 'DE LA FACULTAD DE INGENIERÍA'];
    }

    /** Siglas del número de oficio a partir del nombre: iniciales de las palabras con contenido («Coordinación de Estudios Avanzados» → CEA). */
    private static function siglasDe(string $nombre): string
    {
        $s = '';
        foreach (preg_split('/\s+/u', $nombre) ?: [] as $w) {
            if ($w !== '' && !in_array(mb_strtolower($w), ['de', 'la', 'el', 'los', 'las', 'del', 'en', 'y', 'e'], true)) {
                $s .= mb_strtoupper(mb_substr($w, 0, 1));
            }
        }
        return $s !== '' ? $s : 'FI';
    }

    // ------------------------------------------------------------------ permisos

    /** ¿La persona en sesión puede redactar oficios de esta área? */
    public static function puedeRedactarEn(string $serie): bool
    {
        $a = self::de($serie);
        if ($a === null || Auth::id() === null) {
            return false;
        }
        if ($serie === self::SUBDIRECCION) {
            return ConsejosAccess::esDeSubdireccion() || self::firma($serie);
        }
        // Administración puede ayudar a cualquier área menos la Subdirección (que tiene su regla propia).
        return Auth::tieneRol('admin') || self::firma($serie) || in_array(Auth::id(), array_column(Puestos::cuentasDe([$a['clave']]), 'id'), true);
    }

    /** ¿La persona en sesión es quien firma los oficios de esta área? */
    public static function firma(string $serie): bool
    {
        $a = self::de($serie);
        return $a !== null && $a['firmante'] !== null && Auth::id() !== null && (int) $a['firmante']['id'] === (int) Auth::id();
    }

    /** Áreas en las que la persona puede redactar. @return array<string,array> */
    public static function disponibles(): array
    {
        return array_filter(self::todas(), static fn(array $a): bool => self::puedeRedactarEn($a['serie']));
    }

    /** Series cuyos oficios firma la persona. @return string[] */
    public static function queFirma(): array
    {
        return array_values(array_filter(array_keys(self::todas()), static fn(string $s): bool => self::firma($s)));
    }

    /** Siguiente número que tomaría el área (texto completo). */
    public static function siguiente(string $serie): string
    {
        return NumeroOficio::texto($serie, NumeroOficio::siguiente($serie), (int) date('Y'));
    }

    /** Para pruebas: olvida lo calculado en esta petición. */
    public static function reiniciar(): void
    {
        self::$cache = null;
    }
}

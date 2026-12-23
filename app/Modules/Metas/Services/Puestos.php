<?php
declare(strict_types=1);

namespace App\Modules\Metas\Services;

use App\Core\Auth;
use App\Core\CacheSolicitud;
use App\Core\Roles;
use App\Modules\Titulacion\Services\Autoridades;

/**
 * Las metas se asignan a puestos, no a personas: quien ocupa hoy el puesto (titular del departamento o coordinador de docencia
 * de la carrera, según Organización y Ajustes → Puestos) ve sus metas y recibe los avisos; si cambia la persona, lo hereda.
 * `superior` es quien revisa las evidencias del puesto y recibe copia de los avisos atrasados.
 */
final class Puestos
{
    public const PUESTOS = [
        'ICI'  => ['nombre' => 'Coordinación de Docencia de Ingeniería Civil', 'carrera' => 'civil', 'deptos' => ['coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_civil'], 'superior' => 'SA'],
        'IME'  => ['nombre' => 'Coordinación de Docencia de Ingeniería Mecánica', 'carrera' => 'mecanica', 'deptos' => ['coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_mecanica'], 'superior' => 'SA'],
        'ICO'  => ['nombre' => 'Coordinación de Docencia de Ingeniería en Computación', 'carrera' => 'computacion', 'deptos' => ['coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_computacion'], 'superior' => 'SA'],
        'IEL'  => ['nombre' => 'Coordinación de Docencia de Ingeniería en Electrónica', 'carrera' => 'electronica', 'deptos' => ['coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_electronica'], 'superior' => 'SA'],
        'ISES' => ['nombre' => 'Coordinación de Docencia de Ingeniería en Sistemas Energéticos Sustentables', 'carrera' => 'sistemas', 'deptos' => ['coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_sistemas_energeticos_sustentables'], 'superior' => 'SA'],
        'IIA'  => ['nombre' => 'Coordinación de Docencia de Ingeniería en Inteligencia Artificial', 'carrera' => 'ia', 'deptos' => ['coordinacion_de_docencia_de_la_licenciatura_en_ingenieria_en_inteligencia_artificial'], 'superior' => 'SA'],
        'TUT'  => ['nombre' => 'Departamento de Tutoría Académica', 'deptos' => ['departamento_de_tutoria_academica'], 'superior' => 'SA'],
        'EPG'  => ['nombre' => 'Departamento de Evaluación Profesional y Grado', 'deptos' => ['departamento_de_evaluacion_profesional_y_grado'], 'superior' => 'SA'],
        'ING'  => ['nombre' => 'Coordinación de Inglés', 'deptos' => ['coordinacion_de_ingles'], 'superior' => 'SA'],
        'PROP' => ['nombre' => 'Departamento de Materias Propedéuticas', 'deptos' => ['departamento_de_materias_propedeuticas'], 'superior' => 'SA'],
        'SA'   => ['nombre' => 'Subdirección Académica', 'deptos' => ['subdireccion_academica', 'titular_de_la_subdireccion_academica'], 'superior' => 'DIR'],
        'INV'  => ['nombre' => 'Coordinación de Investigación', 'deptos' => ['coordinacion_de_investigacion'], 'superior' => 'CIEA'],
        'CEA'  => ['nombre' => 'Coordinación de Estudios Avanzados', 'deptos' => ['coordinacion_de_estudios_avanzados'], 'superior' => 'CIEA'],
        'CIEA' => ['nombre' => 'Coordinación de Investigación y Estudios Avanzados', 'deptos' => ['titular_de_la_coordinacion_de_investigacion_y_estudios_avanzados'], 'superior' => 'DIR'],
        'DIF'  => ['nombre' => 'Coordinación de Difusión Cultural', 'deptos' => ['coordinacion_de_difusion_cultural'], 'superior' => 'DCEV'],
        'EXT'  => ['nombre' => 'Coordinación de Extensión y Vinculación', 'deptos' => ['coordinacion_de_extension_y_vinculacion'], 'superior' => 'DCEV'],
        'EC'   => ['nombre' => 'Departamento de Educación Continua', 'deptos' => ['departamento_de_educacion_continua'], 'superior' => 'DCEV'],
        'DCEV' => ['nombre' => 'Coordinación de Difusión Cultural, Extensión y Vinculación', 'deptos' => ['titular_de_la_coordinacion_de_difusion_cultural_extension_y_vinculacion'], 'superior' => 'DIR'],
        'TIC'  => ['nombre' => 'Departamento de Tecnologías de la Información y Comunicaciones', 'deptos' => ['departamento_de_tecnologias_de_la_informacion_y_comunicaciones'], 'superior' => 'SAD'],
        'SAD'  => ['nombre' => 'Subdirección Administrativa', 'deptos' => ['subdireccion_administrativa', 'titular_de_la_subdireccion_administrativa'], 'superior' => 'DIR'],
        'PLA'  => ['nombre' => 'Coordinación de Planeación', 'deptos' => ['coordinacion_de_planeacion', 'titular_de_la_coordinacion_de_planeacion'], 'superior' => 'DIR'],
        'DIR'  => ['nombre' => 'Dirección', 'deptos' => ['direccion'], 'superior' => null],
    ];

    /** Puestos que ven todas las metas de todas las áreas y configuran la programación (con la Subdirección Académica). */
    public const VEN_TODO = ['DIR', 'PLA', 'SAD'];
    public const CONFIGURAN = ['DIR', 'PLA', 'SAD', 'SA'];
    /** Quienes ven el tablero general del plan: Planeación, Subdirección Académica y Dirección. */
    public const TABLERO = ['PLA', 'SA', 'DIR'];
    /** Coordinaciones de docencia: el tablero de la Subdirección Académica. */
    public const DOCENCIA = ['ICI', 'IME', 'ICO', 'IEL', 'ISES', 'IIA'];

    public static function nombre(string $p): string
    {
        return self::PUESTOS[$p]['nombre'] ?? $p;
    }

    /** Quien ocupa hoy el puesto, o null. @return array{id:int,nombre:string,email:string}|null */
    public static function titular(string $p): ?array
    {
        $def = self::PUESTOS[$p] ?? null;
        if (!$def) {
            return null;
        }
        return CacheSolicitud::recordar('metas.titular|' . $p, static function () use ($def): ?array {
            $t = isset($def['carrera']) ? Autoridades::coordinadorDocencia($def['carrera']) : null;
            return $t ?? Autoridades::titularDe($def['deptos']);
        });
    }

    /**
     * Puestos que ocupa la sesión: aquellos cuyo titular vigente (o coordinador de docencia) es esta cuenta. La sola
     * adscripción a un departamento no basta: el personal operativo no recibe las metas del titular.
     * @return string[]
     */
    public static function mios(): array
    {
        return CacheSolicitud::recordar('metas.mios|' . Auth::id(), static function (): array {
            $id = (int) Auth::id();
            if ($id <= 0) {
                return [];
            }
            return array_values(array_filter(array_keys(self::PUESTOS), static fn(string $p): bool => (int) (self::titular($p)['id'] ?? 0) === $id));
        });
    }

    public static function esAdmin(): bool
    {
        return in_array(Roles::ADMIN, Auth::roles(), true);
    }

    public static function veTodo(): bool
    {
        return self::esAdmin() || (bool) array_intersect(self::VEN_TODO, self::mios());
    }

    /** Tablero general del Plan de Desarrollo y de Acreditaciones (condición del menú y de sus rutas). */
    public static function veTablero(): bool
    {
        return self::esAdmin() || (bool) array_intersect(self::TABLERO, self::mios());
    }

    public static function configura(): bool
    {
        return self::esAdmin() || (bool) array_intersect(self::CONFIGURAN, self::mios());
    }

    /** Puestos que supervisa directamente quien ocupa `$p`. @return string[] */
    public static function subordinados(string $p): array
    {
        return array_keys(array_filter(self::PUESTOS, static fn(array $d): bool => ($d['superior'] ?? null) === $p));
    }

    /**
     * Puestos cuyas metas ve la sesión: los suyos y los que supervisa (y, quien ve todo, todos).
     * @return string[]
     */
    public static function visibles(): array
    {
        if (self::veTodo()) {
            return array_keys(self::PUESTOS);
        }
        $r = [];
        foreach (self::mios() as $p) {
            $r[] = $p;
            foreach (array_keys(self::PUESTOS) as $s) {
                if (in_array($p, self::cadena($s), true)) {
                    $r[] = $s;   // todo lo que supervisa, directa o indirectamente
                }
            }
        }
        return array_values(array_unique($r));
    }

    /** Cadena de superiores del puesto, del inmediato a la Dirección. @return string[] */
    public static function cadena(string $p): array
    {
        $r = [];
        while (($p = self::PUESTOS[$p]['superior'] ?? null) !== null && !in_array($p, $r, true)) {
            $r[] = $p;
        }
        return $r;
    }

    /** Quien supervisa el puesto: el primer superior de la cadena que tiene titular registrado. */
    public static function supervisor(string $p): ?array
    {
        foreach (self::cadena($p) as $s) {
            if ($t = self::titular($s)) {
                return $t;
            }
        }
        return null;
    }

    /**
     * ¿La sesión revisa (acepta o regresa) las evidencias de este puesto? Cualquier superior de su cadena (si el inmediato
     * no tiene titular registrado, revisa el siguiente), la Dirección o administración.
     */
    public static function revisa(string $p): bool
    {
        return self::esAdmin() || (bool) array_intersect(self::cadena($p), self::mios());
    }

    /** ¿Hay algo que mostrarle a la sesión? (condición del menú). */
    public static function disponible(): bool
    {
        return self::mios() !== [] || self::esAdmin() || Comisiones::mias() !== [] || \App\Core\Auth::tieneRol('profesor');
    }

    /** Sin puesto de área ni administración: solo ve los catálogos y sus propias comisiones. */
    public static function soloComisiones(): bool
    {
        return self::mios() === [] && !self::esAdmin() && !self::veTodo();
    }

    /**
     * Puesto que valida las evidencias de una tarea sin comisión: la Subdirección Académica si es de una coordinación de
     * docencia o de Estudios Avanzados (Posgrado); Planeación si es de cualquier otra área (y la Dirección, las de Planeación).
     */
    public static function validador(string $p): string
    {
        if (in_array($p, array_merge(self::DOCENCIA, ['CEA']), true)) {
            return 'SA';
        }
        return $p === 'PLA' ? 'DIR' : 'PLA';
    }

    /**
     * ¿La sesión acepta o regresa esta entrega? Con comisión aprobada, quien ocupa el puesto (la coordinación); sin ella,
     * el validador del puesto. La administración, siempre.
     */
    public static function revisaEntrega(array $e): bool
    {
        if (self::esAdmin()) {
            return true;
        }
        $quien = Comisiones::aprobada($e) ? $e['puesto'] : self::validador($e['puesto']);
        return in_array($quien, self::mios(), true);
    }

    /** Titular de quien valida la entrega (para avisarle que hay evidencia por revisar). */
    public static function quienRevisa(array $e): ?array
    {
        return self::titular(Comisiones::aprobada($e) ? $e['puesto'] : self::validador($e['puesto'])) ?? self::supervisor($e['puesto']);
    }

    /** ¿Ve todas las comisiones? (Subdirección Académica, quienes ven todo y administración). */
    public static function veComisiones(): bool
    {
        return self::veTodo() || in_array('SA', self::mios(), true);
    }
}

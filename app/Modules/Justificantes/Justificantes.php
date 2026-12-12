<?php
declare(strict_types=1);

namespace App\Modules\Justificantes;

use App\Core\{Auth, Persona};
use App\Modules\Titulacion\Catalogo;
use App\Modules\Titulacion\Services\Autoridades;

/**
 * Quién firma los justificantes que se generaron con la pantalla anterior (tabla jus_oficios, hoy sin registros). Los nuevos se emiten con
 * «Emitir oficio» (plantilla justificante, App\Modules\Oficios\Services\Plantillas).
 */
final class Justificantes
{
    // ------------------------------------------------------------------ quién puede redactar

    /**
     * Quién puede firmar los oficios de la persona en sesión: la Subdirección Académica o la Coordinación de Docencia
     * de cada licenciatura que atiende. La administración los ve todos.
     * @return array<string,array{clave:string,nombre:string,cargo:string,persona:array,sufijo:string}>
     */
    public static function firmantes(): array
    {
        $todos = [];
        try {
            $sub = Autoridades::subdirector();
            if ($sub) {
                $todos['subdirector'] = [
                    'clave' => 'subdirector', 'nombre' => mb_strtoupper(Persona::tratamiento($sub)), 'persona' => $sub,
                    'cargo' => Persona::f($sub, 'Subdirector', 'Subdirectora') . ' Académic' . Persona::f($sub, 'o', 'a'),
                    'sufijo' => 'subdireccion',
                ];
            }
            foreach (Catalogo::carreras() as $clave => $carrera) {
                $c = Autoridades::coordinadorDocencia($clave);
                if ($c) {
                    $todos['coord_' . $clave] = [
                        'clave' => 'coord_' . $clave, 'nombre' => mb_strtoupper(Persona::tratamiento($c)), 'persona' => $c,
                        'cargo' => Persona::f($c, 'Coordinador', 'Coordinadora') . ' de Docencia de la Licenciatura en ' . $carrera['nombre'],
                        'sufijo' => (string) ($carrera['siglas'][0] ?? strtoupper($clave)),
                    ];
                }
            }
        } catch (\Throwable) {
            return [];
        }
        if (Auth::tieneRol('admin')) {
            return $todos;
        }
        $email = strtolower(trim((string) (Auth::usuario()['email'] ?? '')));
        return $email === '' ? [] : array_filter($todos, static fn(array $f): bool => strtolower((string) ($f['persona']['email'] ?? '')) === $email);
    }

    public static function puede(): bool
    {
        return self::firmantes() !== [];
    }
}

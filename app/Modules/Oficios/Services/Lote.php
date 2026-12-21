<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Persona;
use RuntimeException;

/**
 * Oficios emitidos por lote (el mismo asunto para muchas personas, un oficio a cada una). Sus opciones viven en `ofs_oficios.datos`:
 * fecha fija (también decide el año del número y la leyenda), formato de una página y entrega externa (al firmarse no sale correo ni
 * notificación). Se crean como borradores sin número; la revisión, el envío a firma y la firma en lote son los de siempre.
 */
final class Lote
{
    public const PLANTILLA = 'lote';

    /** Opciones del lote, o [] si el oficio no es de un lote. */
    public static function datos(array $o): array
    {
        if (($o['plantilla'] ?? '') !== self::PLANTILLA) {
            return [];
        }
        return json_decode((string) ($o['datos'] ?? ''), true) ?: [];
    }

    /** Fecha fija del oficio (AAAA-MM-DD) o null. */
    public static function fecha(array $o): ?string
    {
        $f = (string) (self::datos($o)['fecha'] ?? '');
        return self::fechaValida($f) ? $f : null;
    }

    public static function entregaExterna(array $o): bool
    {
        return (self::datos($o)['entrega'] ?? '') === 'externa';
    }

    private static function fechaValida(string $f): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $f, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Tratamiento antes del nombre: el título si lo hay; si no, «Profr.» o «Profra.» según el sexo registrado; sin ninguno de los dos,
     * nada. Nunca «Profr(a).». «Licenciatura» no dice si es Ing., Lic. o Arq., así que cuenta como sin título.
     */
    public static function tratamiento(?string $grado, ?string $genero): string
    {
        $g = trim((string) $grado);
        $f = $genero === 'femenino';
        $m = $genero === 'masculino';
        $clave = mb_strtolower(rtrim($g, '.'));
        if ($clave === 'doctorado' || $clave === 'maestría' || $clave === 'maestria') {
            return $f ? ($clave === 'doctorado' ? 'Dra.' : 'Mtra.') : ($m ? ($clave === 'doctorado' ? 'Dr.' : 'Mtro.') : '');
        }
        if ($g !== '' && $clave !== 'licenciatura') {
            return match ($clave) {
                'ing', 'ingeniería', 'ingenieria' => 'Ing.',
                'arq', 'arquitecto', 'arquitecta' => 'Arq.',
                default => $g,
            };
        }
        return $f ? 'Profra.' : ($m ? 'Profr.' : '');
    }

    /** «ha sido comisionado», «ha sido comisionada» o, sin sexo registrado, «se le comisiona». */
    public static function comisionado(?string $genero): string
    {
        return match ($genero) {
            'masculino' => 'ha sido comisionado',
            'femenino' => 'ha sido comisionada',
            default => 'se le comisiona',
        };
    }

    /**
     * Crea los borradores del lote (todos o ninguno). Es repetible: a quien ya tiene un oficio no cancelado de ese lote no se le crea otro.
     * En el cuerpo y el asunto, {comisionado} se sustituye según el sexo de cada persona.
     *
     * @param string $lote clave del lote, p. ej. «didepa-2027»
     * @param array{asunto:string,fecha:string,cargo:string,compacto?:bool,tabla_pesos?:float[],entrega_externa?:bool} $op
     * @param array<int,array{clave:string,nombre:string,grado?:?string,genero?:?string,correo?:string,cuerpo:string}> $personas
     * @return array{creados:int[],existentes:int}
     */
    public static function crear(string $lote, array $op, array $personas, int $usuarioId, string $serie = Areas::SUBDIRECCION): array
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,39}$/', $lote)) {
            throw new RuntimeException('La clave del lote solo lleva minúsculas, números y guiones.');
        }
        if (!self::fechaValida((string) ($op['fecha'] ?? ''))) {
            throw new RuntimeException('La fecha del lote debe ser AAAA-MM-DD.');
        }
        return OficiosSub::comoActor($usuarioId, static function () use ($lote, $op, $personas, $serie): array {
            $pdo = Database::pdo();
            $pdo->beginTransaction();
            try {
                $ya = [];
                foreach (Database::todas("SELECT datos FROM ofs_oficios WHERE plantilla = ? AND serie = ? AND estado <> 'cancelado' FOR UPDATE", [self::PLANTILLA, $serie]) as $f) {
                    $d = json_decode((string) $f['datos'], true) ?: [];
                    if (($d['lote'] ?? '') === $lote) {
                        $ya[(string) ($d['clave'] ?? '')] = true;
                    }
                }
                $creados = [];
                $existentes = 0;
                foreach ($personas as $p) {
                    $clave = (string) $p['clave'];
                    if ($clave === '') {
                        throw new RuntimeException('Cada persona del lote necesita una clave.');
                    }
                    if (isset($ya[$clave])) {
                        $existentes++;
                        continue;
                    }
                    $ya[$clave] = true;
                    $datos = ['lote' => $lote, 'clave' => $clave, 'fecha' => $op['fecha'], 'compacto' => !empty($op['compacto']), 'entrega' => !empty($op['entrega_externa']) ? 'externa' : 'plataforma'];
                    if (!empty($op['tabla_pesos'])) {
                        $datos['tabla_pesos'] = array_map('floatval', $op['tabla_pesos']);
                    }
                    $genero = $p['genero'] ?? null;
                    $sust = ['{comisionado}' => self::comisionado($genero)];
                    $creados[] = OficiosSub::guardar(null, strtr((string) $op['asunto'], $sust), strtr((string) $p['cuerpo'], $sust), [
                        'nombre' => Persona::conGrado(self::tratamiento($p['grado'] ?? null, $genero), (string) $p['nombre']),
                        'cargo' => (string) $op['cargo'],
                        'correo' => (string) ($p['correo'] ?? ''),
                    ], [], $serie, self::PLANTILLA, $datos);
                }
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
            Audit::record('oficios_sub', 'correcto', 'Lote «' . $lote . '»: ' . count($creados) . ' borrador(es) creados, ' . $existentes . ' ya existían');
            return ['creados' => $creados, 'existentes' => $existentes];
        });
    }
}

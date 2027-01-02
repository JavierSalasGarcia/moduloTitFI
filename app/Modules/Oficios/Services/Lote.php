<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Persona;
use RuntimeException;

/**
 * Oficios emitidos por lote (el mismo asunto para muchas personas, un oficio a cada una). Sus opciones viven en `ofs_oficios.datos`:
 * fecha fija (también decide el año del número y la leyenda), formato de una página, QR a una dirección y entrega externa (al firmarse no sale correo ni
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

    /** Fecha fija del oficio (AAAA-MM-DD) o null: la del lote o la que se capturó en un oficio libre. */
    public static function fecha(array $o): ?string
    {
        $d = ($o['plantilla'] ?? 'libre') === 'libre' ? (json_decode((string) ($o['datos'] ?? ''), true) ?: []) : self::datos($o);
        $f = is_string($d['fecha'] ?? null) ? $d['fecha'] : '';
        return self::fechaValida($f) ? $f : null;
    }

    public static function entregaExterna(array $o): bool
    {
        return (self::datos($o)['entrega'] ?? '') === 'externa';
    }

    public static function fechaValida(string $f): bool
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

    /** Nombre del destinatario con su tratamiento. Quien no está en el directorio lleva el que trae la lista (`tratamiento`). */
    public static function nombre(array $p): string
    {
        return Persona::conGrado((string) ($p['tratamiento'] ?? self::tratamiento($p['grado'] ?? null, $p['genero'] ?? null)), (string) $p['nombre']);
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

    /** Lo que se cambia en el texto según la persona. */
    public static function sustituciones(array $p): array
    {
        return ['{comisionado}' => self::comisionado($p['genero'] ?? null)];
    }

    /** Opciones que se guardan con cada oficio (`datos`). */
    public static function opciones(string $lote, array $op, array $p): array
    {
        $datos = ['lote' => $lote, 'clave' => (string) $p['clave'], 'fecha' => $op['fecha'], 'compacto' => !empty($op['compacto']), 'entrega' => !empty($op['entrega_externa']) ? 'externa' : 'plataforma'];
        if (!empty($op['tabla_pesos'])) {
            $datos['tabla_pesos'] = array_map('floatval', $op['tabla_pesos']);
        }
        if (!empty($op['qr'])) {
            $datos['qr'] = $op['qr'];
        }
        if (!empty($op['confirmar'])) {
            $datos['confirmar'] = true;      // el PDF lleva el enlace personal de «Ya lo hice» (Confirmacion)
        }
        if (!empty($op['avisar'])) {
            $datos['avisar'] = true;         // notificación en Traza FI en la fecha del oficio, aunque el correo salga por fuera (AvisoLote)
        }
        if (($p['grupo'] ?? '') !== '') {
            $datos['grupo'] = (string) $p['grupo'];
        }
        return $datos;
    }

    /** Oficios no cancelados del lote: clave de la persona => id y estado. */
    public static function claves(string $lote, string $serie, bool $bloquear = false): array
    {
        $ya = [];
        foreach (Database::todas("SELECT id, estado, datos FROM ofs_oficios WHERE plantilla = ? AND serie = ? AND estado <> 'cancelado'" . ($bloquear ? ' FOR UPDATE' : ''), [self::PLANTILLA, $serie]) as $f) {
            $d = json_decode((string) $f['datos'], true) ?: [];
            if (($d['lote'] ?? '') === $lote) {
                $ya[(string) ($d['clave'] ?? '')] = ['id' => (int) $f['id'], 'estado' => (string) $f['estado']];
            }
        }
        return $ya;
    }

    /**
     * Crea los borradores del lote (todos o ninguno). Es repetible: a quien ya tiene un oficio no cancelado de ese lote no se le crea otro;
     * con `actualizar`, su oficio se cambia por el texto nuevo si todavía es borrador.
     * En el cuerpo y el asunto, {comisionado} se sustituye según el sexo de cada persona.
     *
     * @param string $lote clave del lote, p. ej. «didepa-2027»
     * @param array{asunto:string,fecha:string,cargo:string,compacto?:bool,tabla_pesos?:float[],entrega_externa?:bool,qr?:?array{url:string,texto:string},confirmar?:bool,actualizar?:bool} $op
     * @param array<int,array{clave:string,nombre:string,grado?:?string,genero?:?string,correo?:string,cuerpo:string,grupo?:string,tratamiento?:string}> $personas
     * @return array{creados:int[],existentes:int,actualizados:int}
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
                $ya = self::claves($lote, $serie, true);
                $creados = [];
                $existentes = 0;
                $actualizados = 0;
                foreach ($personas as $p) {
                    $clave = (string) $p['clave'];
                    if ($clave === '') {
                        throw new RuntimeException('Cada persona del lote necesita una clave.');
                    }
                    $previo = $ya[$clave] ?? null;
                    if ($previo !== null && (empty($op['actualizar']) || $previo['estado'] !== 'borrador')) {
                        $existentes++;
                        continue;
                    }
                    $ya[$clave] = ['id' => 0, 'estado' => 'nuevo'];
                    $datos = self::opciones($lote, $op, $p);
                    $sust = self::sustituciones($p);
                    $id = OficiosSub::guardar($previo['id'] ?? null, strtr((string) $op['asunto'], $sust), strtr((string) $p['cuerpo'], $sust), [
                        'nombre' => self::nombre($p),
                        'cargo' => (string) $op['cargo'],
                        'correo' => (string) ($p['correo'] ?? ''),
                    ], [], $serie, self::PLANTILLA, $datos);
                    if ($previo === null) {
                        $creados[] = $id;
                    } else {
                        $actualizados++;
                    }
                }
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
            Audit::record('oficios_sub', 'correcto', 'Lote «' . $lote . '»: ' . count($creados) . ' borrador(es) creados, ' . $actualizados . ' actualizados, ' . $existentes . ' ya existían');
            return ['creados' => $creados, 'existentes' => $existentes, 'actualizados' => $actualizados];
        });
    }
}

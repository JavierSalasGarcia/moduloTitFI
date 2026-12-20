<?php
declare(strict_types=1);

namespace App\Modules\Reuniones\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\Puestos;
use App\Modules\Reuniones\Repositories\ReunionRepository;

/**
 * «Convocar varias reuniones en tabla» (docs/REUNIONES_PRESIDENTE_Y_LOTES.md): cada fila es una reunión con su asunto, su
 * presidente (siempre con cuenta) y sus convocados, que pueden ser cuentas de Traza FI o personas externas con nombre y
 * correo. El periodo y las horas propuestas son comunes al lote. Al crear, las convocatorias salen en segundo plano con
 * ConvocatoriaService (un solo correo por persona; los externos reciben un enlace con token que solo deja responder la
 * disponibilidad).
 */
final class TablaReuniones
{
    public const MAX_FILAS = 20;
    public const MAX_PERSONAS = 40;
    public const MAX_DIAS = 31;
    public const MAX_FRANJAS = 120;

    /** Coordinaciones de docencia y de posgrado: rol coordinador, posgrado asignado en Reuniones o puesto vigente (no de asistente). */
    public static function puede(int $usuarioId, ReunionRepository $repo): bool
    {
        if (Auth::tieneRol('admin', 'coordinador') || $repo->posgradosDe($usuarioId) !== []) {
            return true;
        }
        foreach (Puestos::vigentes($usuarioId) as $p) {
            $clave = (string) ($p['depto_clave'] ?? '');
            if ($p['cargo'] !== 'asistente' && (str_starts_with($clave, 'coordinacion_de_docencia')
                || in_array($clave, ['coordinadores_de_docencia', 'coordinacion_de_estudios_avanzados'], true))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Revisa el lote que manda la tabla. Entrada: {inicio, fin, horarios:[{inicio,fin}], filas:[{asunto, presidente_id,
     * personas:[{id} | {nombre, correo}]}]}.
     * @return array{errores: list<string>, filas: list<array<string,mixed>>, inicio?: string, fin?: string, horarios?: list<array{inicio:string,fin:string}>}
     */
    public function validar(mixed $datos): array
    {
        $errores = [];
        if (!is_array($datos)) {
            return ['errores' => ['Los datos de la tabla no son válidos.'], 'filas' => []];
        }
        $inicio = (string) ($datos['inicio'] ?? '');
        $fin = (string) ($datos['fin'] ?? '');
        $fechaOk = static fn (string $f): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/D', $f) && \DateTimeImmutable::createFromFormat('!Y-m-d', $f) !== false;
        if (!$fechaOk($inicio) || !$fechaOk($fin) || $inicio > $fin) {
            $errores[] = 'Elige una fecha inicial y una final válidas.';
        } elseif ((new \DateTimeImmutable($inicio))->diff(new \DateTimeImmutable($fin))->days >= self::MAX_DIAS) {
            $errores[] = 'El periodo puede abarcar hasta ' . self::MAX_DIAS . ' días.';
        }
        $horarios = [];
        foreach ((array) ($datos['horarios'] ?? []) as $h) {
            if (!is_array($h) || !isset($h['inicio'], $h['fin'])) continue;
            try { $a = new \DateTimeImmutable((string) $h['inicio']); $b = new \DateTimeImmutable((string) $h['fin']); }
            catch (\Throwable) { continue; }
            if ($a->format('Y-m-d') >= $inicio && $b->format('Y-m-d') <= $fin && ($b->getTimestamp() - $a->getTimestamp()) === 3600) {
                $horarios[$a->format('Y-m-d H:i:s')] = ['inicio' => $a->format('Y-m-d H:i:s'), 'fin' => $b->format('Y-m-d H:i:s')];
            }
        }
        if (!$errores && (!$horarios || count($horarios) > self::MAX_FRANJAS)) {
            $errores[] = 'Marca entre 1 y ' . self::MAX_FRANJAS . ' horas en la cuadrícula.';
        }
        ksort($horarios);

        $filasEntrada = array_values(array_filter((array) ($datos['filas'] ?? []), 'is_array'));
        if (!$filasEntrada || count($filasEntrada) > self::MAX_FILAS) {
            $errores[] = 'La tabla debe tener entre 1 y ' . self::MAX_FILAS . ' reuniones.';
            return ['errores' => $errores, 'filas' => []];
        }
        $filas = [];
        foreach ($filasEntrada as $n => $f) {
            $etq = 'Fila ' . ($n + 1) . ': ';
            $asunto = trim((string) ($f['asunto'] ?? ''));
            if ($asunto === '' || mb_strlen($asunto) > 180) {
                $errores[] = $etq . 'escribe un asunto de hasta 180 caracteres.';
            }
            $presidente = $this->interno((int) ($f['presidente_id'] ?? 0));
            if (!$presidente) {
                $errores[] = $etq . 'elige un presidente con cuenta en Traza FI.';
            }
            $vistos = $presidente ? [strtolower((string) $presidente['email']) => true] : [];
            $personas = [];
            $entrada = array_values(array_filter((array) ($f['personas'] ?? []), 'is_array'));
            if (count($entrada) > self::MAX_PERSONAS) {
                $errores[] = $etq . 'puede tener hasta ' . self::MAX_PERSONAS . ' convocados.';
                continue;
            }
            foreach ($entrada as $p) {
                $persona = $this->persona($p);
                if ($persona === null) {
                    $errores[] = $etq . 'hay una persona sin nombre o con un correo no válido.';
                    continue;
                }
                $clave = strtolower($persona['correo']);
                if (isset($vistos[$clave])) {
                    $errores[] = $etq . $persona['nombre'] . ' está repetida (o es quien preside).';
                    continue;
                }
                $vistos[$clave] = true;
                $personas[] = $persona;
            }
            if (!$personas) {
                $errores[] = $etq . 'agrega al menos a una persona convocada.';
            }
            $filas[] = ['asunto' => $asunto, 'presidente' => $presidente, 'personas' => $personas];
        }
        return ['errores' => array_values(array_unique($errores)), 'filas' => $filas, 'inicio' => $inicio, 'fin' => $fin, 'horarios' => array_values($horarios)];
    }

    /** Crea las reuniones ya validadas (borradores) y deja el envío de convocatorias para después de responder. @return int[] */
    public function crear(array $lote, array $creador, ReunionRepository $repo): array
    {
        $creadas = [];
        $estado = Auth::tieneRol('coordinador') ? 'precargada' : 'borrador';
        foreach ($lote['filas'] as $f) {
            $pres = $f['presidente'];
            $invitados = [];
            foreach ($f['personas'] as $p) {
                $invitados[] = ['usuario_id' => $p['usuario_id'], 'nombre' => $p['nombre'], 'correo' => $p['correo']];
            }
            $creadas[] = $repo->crear([
                'asunto' => $f['asunto'], 'descripcion' => '', 'creador_id' => (int) $creador['id'],
                'organizador_id' => (int) $pres['id'], 'organizador_correo' => $pres['email'], 'organizador_nombre' => $pres['nombre'],
                'posgrado_id' => null, 'estado' => $estado, 'rango_inicio' => $lote['inicio'], 'rango_fin' => $lote['fin'],
                'hora_inicio' => '08:00:00', 'hora_fin' => '20:00:00', 'invitados' => $invitados, 'horarios' => $lote['horarios'],
            ]);
        }
        foreach ($creadas as $id) {
            $repo->auditar($id, (int) $creador['id'], 'creacion_tabla', ['lote' => count($creadas)]);
        }
        return $creadas;
    }

    private function interno(int $id): ?array
    {
        return $id > 0 ? Database::una('SELECT id, nombre, email FROM usuarios WHERE id = ? AND activo = 1', [$id]) : null;
    }

    /** Una celda de persona: una cuenta por id, o un externo con nombre y correo (si el correo ya es de una cuenta, se usa la cuenta). */
    private function persona(array $p): ?array
    {
        if (isset($p['id']) && (int) $p['id'] > 0) {
            $u = $this->interno((int) $p['id']);
            return $u ? ['usuario_id' => (int) $u['id'], 'nombre' => (string) $u['nombre'], 'correo' => strtolower((string) $u['email'])] : null;
        }
        $nombre = trim(preg_replace('/\s+/u', ' ', (string) ($p['nombre'] ?? '')) ?? '');
        $correo = strtolower(trim((string) ($p['correo'] ?? '')));
        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 120 || strlen($correo) > 120 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/[\x00-\x1f<>]/u', $nombre . $correo)) {
            return null;
        }
        $u = Identidad::usuarioPorCorreo($correo);
        if ($u) {
            return ['usuario_id' => (int) $u['id'], 'nombre' => (string) $u['nombre'], 'correo' => strtolower((string) $u['email'])];
        }
        return ['usuario_id' => null, 'nombre' => $nombre, 'correo' => $correo];
    }
}

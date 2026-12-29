<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use Throwable;

/**
 * Vigencia de la firma electrónica institucional de la UAEMéx (la del SICDE, con la que los sinodales firman el acta en
 * Servicios Escolares; se consulta en https://fise.uaemex.mx/). No es el sello que estampa Traza FI en sus documentos.
 *
 * La persona la declara en «Mi perfil» (usuarios.fise_vigencia) o, si es sinodal de posgrado, al firmar el visto bueno.
 * Cuando falta un mes o menos para que venza, recibe un aviso en su bandeja de Notificaciones, una sola vez por fecha
 * (usuarios.fise_avisada). No hay tareas programadas: el aviso lo genera pendientes(), que la plataforma consulta en
 * cada página para la insignia de Notificaciones (App\Core\Pendientes, como máximo cada 90 segundos por sesión).
 */
final class FirmaUaemex
{
    public const URL = 'https://fise.uaemex.mx/';
    public const AYUDA = 'Puedes verificar la fecha de validez de tu firma entrando a https://fise.uaemex.mx/';

    /** La ven todas las cuentas salvo los alumnos de licenciatura. */
    public static function aplica(?array $u = null): bool
    {
        $u ??= Auth::usuario();
        if (!$u) {
            return false;
        }
        return !(($u['rol'] ?? '') === 'alumno' && (string) ($u['programa_nivel'] ?? '') === 'licenciatura');
    }

    /** Fecha real AAAA-MM-DD entre 2000 y 2100. */
    public static function fechaValida(string $v): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v && $v >= '2000-01-01' && $v <= '2100-12-31';
    }

    public static function deUsuario(int $id): ?string
    {
        $v = $id > 0 ? Database::valor('SELECT fise_vigencia FROM usuarios WHERE id = ?', [$id]) : null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    /** Cuenta activa con ese correo (principal), con su vigencia declarada. @return array{id:int,fise_vigencia:?string}|null */
    public static function cuentaDe(string $email): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }
        $f = Database::una('SELECT id, fise_vigencia FROM usuarios WHERE email = ? AND activo = 1 LIMIT 1', [$email]);
        return $f ? ['id' => (int) $f['id'], 'fise_vigencia' => $f['fise_vigencia'] !== null ? (string) $f['fise_vigencia'] : null] : null;
    }

    /**
     * Guarda (o borra, con null) la vigencia de una cuenta y lo deja en la auditoría.
     * $interna: escritura que hace la plataforma por la persona (p. ej. al firmar un visto bueno por enlace, sin sesión).
     */
    public static function guardar(int $usuarioId, ?string $fecha, string $origen, bool $interna = false): void
    {
        if ($fecha !== null && !self::fechaValida($fecha)) {
            throw new \InvalidArgumentException('Escribe una fecha válida.');
        }
        $escribir = static fn() => Database::ejecutar('UPDATE usuarios SET fise_vigencia = ? WHERE id = ?', [$fecha, $usuarioId]);
        $interna ? AccessControl::internal($escribir) : $escribir();
        Audit::record('perfil::fise_vigencia', 'correcto', 'Cuenta ' . $usuarioId . ' · ' . ($fecha ?? 'borrada') . ' · ' . $origen);
    }

    /** ¿Vence en un mes o menos (o ya venció)? */
    public static function porVencer(?string $vigencia, ?string $hoy = null): bool
    {
        if ($vigencia === null || !self::fechaValida($vigencia)) {
            return false;
        }
        $hoy ??= date('Y-m-d');
        return $vigencia <= self::masUnMes($hoy);
    }

    /** Misma fecha un mes después (31 de enero → 28 o 29 de febrero, sin desbordarse al mes siguiente). */
    public static function masUnMes(string $iso): string
    {
        $d = new \DateTimeImmutable($iso);
        $sig = $d->modify('first day of next month');
        return $sig->setDate((int) $sig->format('Y'), (int) $sig->format('n'), min((int) $d->format('j'), (int) $sig->format('t')))->format('Y-m-d');
    }

    /** «30 de junio de 2027» */
    public static function fechaLarga(string $iso): string
    {
        $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
        return $d ? $d->format('j') . ' de ' . $meses[(int) $d->format('n')] . ' de ' . $d->format('Y') : $iso;
    }

    /**
     * Deja el aviso en la bandeja si a la vigencia le falta un mes o menos, una sola vez por fecha: el UPDATE condicional
     * marca la fecha avisada y solo quien lo logra (una fila afectada) crea la notificación.
     * @return bool true si se creó el aviso
     */
    public static function avisar(int $usuarioId, string $email, ?string $hoy = null): bool
    {
        $hoy ??= date('Y-m-d');
        $limite = self::masUnMes($hoy);
        $n = AccessControl::internal(static function () use ($usuarioId, $limite): int {
            $st = Database::pdo()->prepare(
                'UPDATE usuarios SET fise_avisada = fise_vigencia
                  WHERE id = ? AND fise_vigencia IS NOT NULL AND fise_vigencia <= ? AND (fise_avisada IS NULL OR fise_avisada <> fise_vigencia)'
            );
            $st->execute([$usuarioId, $limite]);
            return $st->rowCount();
        });
        if ($n !== 1) {
            return false;
        }
        $vigencia = (string) self::deUsuario($usuarioId);
        $vencida = $vigencia < $hoy;
        \App\Modules\Notificaciones\Notificaciones::crear(
            $email,
            ($vencida ? 'Tu firma electrónica UAEMéx venció el ' : 'Tu firma electrónica UAEMéx vence el ') . self::fechaLarga($vigencia),
            ($vencida ? 'Tu firma electrónica UAEMéx venció el ' : 'Tu firma electrónica UAEMéx vence el ') . self::fechaLarga($vigencia)
                . '; renuévala en ' . self::URL . ' y actualiza la fecha en Mi perfil. Es la firma con la que se firman las actas en el SICDE de Servicios Escolares.',
            url('perfil') . '#firma-uaemex',
            'perfil',
            null,
            true
        );
        Audit::record('perfil::fise_aviso', 'correcto', 'Cuenta ' . $usuarioId . ' · vigencia ' . $vigencia);
        return true;
    }

    /** Días naturales antes del examen definitivo en que el sinodal debe tener registrada su vigencia renovada. */
    public const DIAS_ANTES_EXAMEN = 5;

    /**
     * Vigencia de cada sinodal al programar un examen definitivo (licenciatura o posgrado). No impide programar: a quien no
     * tenga vigencia registrada o la tenga vencida a la fecha del examen se le manda un aviso urgente (bandeja, push y
     * correo) para que renueve su firma en fise.uaemex.mx y registre la nueva vigencia en Traza FI al menos
     * DIAS_ANTES_EXAMEN días naturales antes del examen.
     *
     * La vigencia sale del registro de la cuenta con ese correo (usuarios.fise_vigencia, «Mi perfil»); si no hay cuenta, de
     * la que declaró al firmar (p. ej. el visto bueno de posgrado), en $p['vigencia'].
     *
     * @param array<int,array{nombre:string,email:string,vigencia?:?string}> $personas
     * @return array<int,array{nombre:string,email:string,vigencia:?string,limite:string}> los que no están vigentes
     */
    public static function revisarParaExamen(array $personas, string $fechaExamen, string $alumno, string $examen = 'examen definitivo'): array
    {
        if (!self::fechaValida($fechaExamen)) {
            return [];
        }
        $limite = (new \DateTimeImmutable($fechaExamen))->modify('-' . self::DIAS_ANTES_EXAMEN . ' days')->format('Y-m-d');
        $hoy = date('Y-m-d');
        $fuera = [];
        $vistos = [];
        foreach ($personas as $p) {
            $email = strtolower(trim((string) ($p['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || isset($vistos[$email])) {
                continue;
            }
            $vistos[$email] = true;
            $cuenta = self::cuentaDe($email);
            $vig = $cuenta['fise_vigencia'] ?? null;
            if ($vig === null && !empty($p['vigencia']) && self::fechaValida((string) $p['vigencia'])) {
                $vig = (string) $p['vigencia'];
            }
            if ($vig !== null && $vig >= $fechaExamen) {
                continue;
            }
            $nombre = trim((string) ($p['nombre'] ?? ''));
            $fuera[] = ['nombre' => $nombre, 'email' => $email, 'vigencia' => $vig, 'limite' => $limite];
            $estado = $vig === null ? 'no tiene vigencia registrada en Traza FI' : ($vig < $hoy ? 'venció el ' . self::fechaLarga($vig) : 'vence el ' . self::fechaLarga($vig) . ', antes del examen');
            $cuando = $limite >= $hoy ? 'a más tardar el ' . self::fechaLarga($limite) . ' (' . self::DIAS_ANTES_EXAMEN . ' días naturales antes del examen)' : 'de inmediato: faltan menos de ' . self::DIAS_ANTES_EXAMEN . ' días para el examen';
            $texto = 'Se programó el ' . $examen . ' de ' . $alumno . ' para el ' . self::fechaLarga($fechaExamen) . ' y usted forma parte del sínodo. '
                . 'Su firma electrónica UAEMéx (FISE, con la que se firma el acta en el SICDE de Servicios Escolares) ' . $estado . ".\n\n"
                . 'Renuévela en ' . self::URL . ' y registre su nueva fecha de vigencia en Traza FI (Mi perfil → Firma electrónica UAEMéx) ' . $cuando . '. '
                . ($cuenta === null ? 'Si aún no tiene cuenta en Traza FI, créela con este mismo correo (' . $email . '). ' : '')
                . 'La programación del examen sigue en pie, pero sin firma vigente no podrá firmar el acta.';
            try {
                \App\Modules\Titulacion\Services\Correo::enviar($email, $nombre, 'URGENTE: renueve su firma electrónica UAEMéx antes del ' . self::fechaLarga($fechaExamen), $texto,
                    'Registrar mi vigencia', \App\Modules\Titulacion\Services\Correo::enlace('perfil') . '#firma-uaemex', 'fise_urgente', null);
            } catch (Throwable $e) {
                error_log('Firma UAEMéx: no se envió el aviso urgente: ' . $e->getMessage());
            }
            Audit::record('perfil::fise_urgente', 'correcto', $email . ' · examen ' . $fechaExamen . ' · vigencia ' . ($vig ?? 'sin registro'));
        }
        return $fuera;
    }

    /** Texto para el personal: «Nombre: sin vigencia registrada / vence el …». */
    public static function textoNoVigente(array $f): string
    {
        return $f['nombre'] . ': firma UAEMéx ' . ($f['vigencia'] === null ? 'sin vigencia registrada' : 'vigente solo hasta el ' . self::fechaLarga((string) $f['vigencia']))
            . '; se le envió un aviso urgente para registrar la nueva vigencia a más tardar el ' . self::fechaLarga($f['limite']) . '.';
    }

    /**
     * Proveedor «pendientes» del módulo Perfil (module.json). No agrega renglones a la lista de pendientes: aprovecha que
     * la plataforma lo consulta al navegar para generar, una sola vez por fecha, el aviso de vigencia por vencer.
     */
    public static function pendientes(): array
    {
        $u = Auth::usuario();
        if (!$u || !self::aplica($u) || (int) ($_SESSION['_fise_aviso_en'] ?? 0) > time() - 300) {
            return [];
        }
        $_SESSION['_fise_aviso_en'] = time();
        try {
            self::avisar((int) $u['id'], (string) $u['email']);
        } catch (Throwable $e) {
            error_log('Firma UAEMéx: no se generó el aviso: ' . $e->getMessage());
        }
        return [];
    }
}

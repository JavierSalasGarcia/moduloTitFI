<?php
declare(strict_types=1);

namespace App\Modules\Padron\Services;

use App\Core\App;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\PadronAlumnos;
use App\Core\Persona;
use App\Modules\Reuniones\Services\HostingerMailer;
use App\Modules\Titulacion\Services\Autoridades;
use App\Modules\Titulacion\Services\Correo;
use App\Modules\Titulacion\Services\SubdireccionFirma;
use InvalidArgumentException;
use Throwable;

/**
 * Correo al alumno cuando quien valida cambia sus datos en «Validar registros» (migración 112): se prepara un borrador con lo que cambió y
 * quién lo hizo; quien valida lo revisa y lo envía u omite. El alumno acusa de recibido con su sesión, así la copia no puede acusar por él.
 */
final class Avisos
{
    private const ESTADOS = ['validada' => 'validado', 'pendiente' => 'en revisión', 'rechazada' => 'rechazado'];
    public const ASUNTO = 'Cambio en tus datos de Traza FI: acusa de recibido';

    // ------------------------------------------------------------------ preparar

    /** Datos del alumno en este momento, para comparar antes y después de un cambio. @return array<string,string> */
    public static function foto(int $usuarioId): array
    {
        $u = Database::una("SELECT u.nombre, u.email, CONCAT(p.siglas, ' · ', p.nombre) AS programa FROM usuarios u LEFT JOIN programas p ON p.id = u.programa_id WHERE u.id = ?", [$usuarioId]) ?? [];
        $c = PadronAlumnos::deUsuario($usuarioId);
        return [
            'Nombre' => (string) ($u['nombre'] ?? ''),
            'Correo' => (string) ($u['email'] ?? ''),
            'Carrera' => (string) ($u['programa'] ?? ''),
            'Número de cuenta' => (string) ($c['cuenta'] ?? ''),
            'Estado del número de cuenta' => self::ESTADOS[$c['estado'] ?? ''] ?? '',
        ];
    }

    /**
     * Prepara (o completa, si ya hay uno sin enviar) el borrador con lo que cambió desde la foto. Nunca impide el cambio ya hecho.
     * @param array<string,string> $antes @return bool si quedó un borrador
     */
    public static function preparar(int $usuarioId, array $antes, string $nota = '', bool $aunqueIgual = false): bool
    {
        try {
            $lineas = [];
            foreach (self::foto($usuarioId) as $campo => $valor) {
                if ($valor !== ($antes[$campo] ?? '')) {
                    $lineas[$campo] = [$antes[$campo] ?? '', $valor];
                }
            }
            if (!$lineas && !$aunqueIgual) {
                return false;
            }
            $previo = Database::una("SELECT * FROM padron_avisos WHERE usuario_id = ? AND estado = 'borrador' AND creado_por = ? ORDER BY id DESC LIMIT 1", [$usuarioId, Auth::id()]);
            $notas = [];
            if ($previo) {
                $d = self::leer($previo['cambios'], 'cambios', $usuarioId);
                foreach ($d['lineas'] ?? [] as $campo => [$a, $b]) {
                    $lineas[$campo] = [$a, $lineas[$campo][1] ?? $b];
                }
                $lineas = array_filter($lineas, static fn(array $l): bool => $l[0] !== $l[1]);
                $notas = $d['notas'] ?? [];
            }
            if ($nota !== '') {
                $notas[] = $nota;
            }
            $datos = self::cerrar((string) json_encode(['cuenta' => self::foto($usuarioId)['Número de cuenta'], 'lineas' => $lineas, 'notas' => array_values(array_unique($notas))], JSON_UNESCAPED_UNICODE), 'cambios', $usuarioId);
            if ($previo) {
                Database::ejecutar("UPDATE padron_avisos SET cambios = ?, firma = ?, creado_en = NOW() WHERE id = ? AND estado = 'borrador'", [$datos, self::firma(), (int) $previo['id']]);
            } else {
                Database::ejecutar('INSERT INTO padron_avisos (usuario_id, cambios, creado_por, firma) VALUES (?, ?, ?, ?)', [$usuarioId, $datos, Auth::id(), self::firma()]);
            }
            return true;
        } catch (Throwable $e) {
            error_log('Padrón: no se preparó el correo al alumno: ' . $e->getMessage());
            return false;
        }
    }

    public static function notaUnificada(string $queda, string $baja): string
    {
        return 'Tenías dos cuentas en Traza FI y solo se permite una por persona, así que se unificaron. Tu única cuenta activa es la del correo ' . $queda
            . '; entra siempre con ella. La cuenta con el correo ' . $baja . ' quedó deshabilitada y ya no se puede usar.';
    }

    /** Quien hizo el cambio, con su nombre y su cargo. Solo quien ocupa la Subdirección firma como tal. */
    private static function firma(): string
    {
        if (SubdireccionFirma::esSubdirector()) {
            $s = Autoridades::subdirector() ?? [];
            return Persona::tratamiento($s) . ', ' . Persona::f($s, 'Subdirector Académico', 'Subdirectora Académica') . ' de la Facultad de Ingeniería';
        }
        return Persona::tratamiento(Auth::usuario() ?? []) . ', Administración de Traza FI, Facultad de Ingeniería';
    }

    /** @param array{cuenta?:string,lineas?:array<string,array{0:string,1:string}>,notas?:string[]} $d */
    private static function redactar(array $d, string $firma): string
    {
        $t = 'Te informamos que se hizo el siguiente cambio en tu registro de Traza FI:' . (empty($d['lineas']) ? '' : "\n");
        foreach ($d['lineas'] ?? [] as $campo => [$a, $b]) {
            $t .= "\n• " . $campo . ($campo === 'Estado del número de cuenta' && ($d['cuenta'] ?? '') !== '' ? ' ' . $d['cuenta'] : '') . ': ' . ($a !== '' ? $a : 'sin registrar') . ' → ' . ($b !== '' ? $b : 'sin registrar');
        }
        foreach ($d['notas'] ?? [] as $n) {
            $t .= "\n\n" . $n;
        }
        return $t . "\n\nHizo el cambio: " . $firma . ".\n\nTe pedimos acusar de recibido este correo con el botón de abajo, entrando con tu cuenta de Traza FI. Si algún dato no es correcto, acude a la Subdirección Académica.";
    }

    // ------------------------------------------------------------------ bandeja de quien valida

    /** @return array<int,array<string,mixed>> borradores con el texto propuesto y el correo verificado al que irían ('' si no tiene) */
    public static function borradores(): array
    {
        return array_map(static function (array $f): array {
            $f['mensaje'] = self::redactar(self::leer($f['cambios'], 'cambios', (int) $f['usuario_id']), (string) $f['firma']);
            $f['para'] = Identidad::verificado((int) $f['usuario_id']) ? (string) $f['email'] : '';
            return $f;
        }, self::filas("a.estado = 'borrador' ORDER BY a.id"));
    }

    /** @return array<int,array<string,mixed>> */
    public static function enviados(int $limite = 50): array
    {
        return array_map(static function (array $f): array {
            $f['para'] = (string) Cifrado::descifrar((string) $f['destinatario'], 'padron_avisos.destinatario#' . $f['usuario_id']);
            $f['mensaje'] = (string) Cifrado::descifrar((string) $f['mensaje'], 'padron_avisos.mensaje#' . $f['usuario_id']);
            return $f;
        }, self::filas("a.estado = 'enviado' ORDER BY a.enviado_en DESC LIMIT " . max(1, $limite)));
    }

    private static function filas(string $cola): array
    {
        try {
            return Database::todas('SELECT a.*, u.nombre, u.email FROM padron_avisos a JOIN usuarios u ON u.id = a.usuario_id AND u.activo = 1 WHERE ' . $cola);
        } catch (Throwable) {
            return [];
        }
    }

    public static function copiaPorDefecto(): string
    {
        return trim((string) ajuste('padron_correo_copia', 'academica_fi@uaemex.mx'));
    }

    public static function omitir(int $id): void
    {
        Database::ejecutar("UPDATE padron_avisos SET estado = 'omitido' WHERE id = ? AND estado = 'borrador'", [$id]);
        Audit::record('padron::aviso_omitido', 'correcto', 'Aviso ' . $id);
    }

    /** Envía el borrador al correo verificado del alumno. @param ?callable $mensajero (para, cc, asunto, texto, html): bool; solo para pruebas @throws InvalidArgumentException */
    public static function enviar(int $id, string $mensaje, string $copia, ?callable $mensajero = null): void
    {
        $f = self::filas("a.estado = 'borrador' AND a.id = " . $id)[0] ?? null;
        if (!$f) {
            throw new InvalidArgumentException('Ese correo ya se envió o se omitió.');
        }
        $uid = (int) $f['usuario_id'];
        if (!Identidad::verificado($uid)) {
            throw new InvalidArgumentException('El alumno no tiene un correo verificado: no se envió nada.');
        }
        $mensaje = trim(str_replace("\r\n", "\n", $mensaje));
        if (mb_strlen($mensaje) < 20 || mb_strlen($mensaje) > 5000) {
            throw new InvalidArgumentException('Escribe el mensaje (entre 20 y 5000 caracteres).');
        }
        $cc = preg_split('/[\s,;]+/', strtolower($copia), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($cc as $c) {
            if (!filter_var($c, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Revisa el correo de la copia: ' . $c);
            }
        }
        if (strlen(implode(', ', $cc)) > 255) {
            throw new InvalidArgumentException('Son demasiados correos en la copia.');
        }
        // La identificación de quien hizo el cambio no depende de lo que se edite en el mensaje.
        if (!str_contains($mensaje, (string) $f['firma'])) {
            $mensaje .= "\n\nHizo el cambio: " . $f['firma'] . '.';
        }
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        // Se aparta antes de enviar: dos clics no mandan dos correos.
        $st = Database::pdo()->prepare("UPDATE padron_avisos SET estado = 'enviado', enviado_en = NOW(), mensaje = ?, destinatario = ?, copia = ?, token_hash = ? WHERE id = ? AND estado = 'borrador'");
        $st->execute([self::cerrar($mensaje, 'mensaje', $uid), self::cerrar((string) $f['email'], 'destinatario', $uid), $cc ? implode(', ', $cc) : null, hash('sha256', $token), $id]);
        if ($st->rowCount() !== 1) {
            throw new InvalidArgumentException('Ese correo ya se envió o se omitió.');
        }
        $url = Correo::enlace('padron/acuse/' . $token);
        $persona = Persona::completar(['nombre' => (string) $f['nombre']], (string) $f['email']);
        $persona['grado'] = null;   // en el alumnado el grado dice «Estudiante»: no va en el saludo
        $saludo = Persona::saludo($persona);
        $esc = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $html = "<div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:8px'>"
            . "<h2 style='color:#2C5234;margin-top:0'>Subdirección Académica · Facultad de Ingeniería</h2><p style='color:#334155;font-size:14px'><strong>" . $esc($saludo) . '</strong>:</p>'
            . "<div style='color:#334155;font-size:14px;line-height:1.5'>" . texto_enlazado($mensaje) . '</div>'
            . "<p style='margin:22px 0'><a href='" . $esc($url) . "' style='background:#2C5234;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:bold'>Acusar de recibido</a></p>"
            . "<p style='color:#64748b;font-size:12px'>Si el botón no abre, usa este enlace:<br>" . $esc($url) . '</p>'
            . "<hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0'><p style='color:#94a3b8;font-size:11px;text-align:center'>Traza FI · Facultad de Ingeniería · UAEMéx</p></div>";
        $texto = $saludo . ":\n\n" . $mensaje . "\n\nAcusar de recibido: " . $url . "\n\nTraza FI · Facultad de Ingeniería UAEMéx";
        $ok = false;
        try {
            $ok = $mensajero ? (bool) $mensajero((string) $f['email'], $cc, self::ASUNTO, $texto, $html)
                : (string) App::config('correo.api_token', '') !== '' && (new HostingerMailer())->enviarCompleto([(string) $f['email']], self::ASUNTO, $texto, $html, [], $cc);
        } catch (Throwable $e) {
            error_log('Padrón: error al enviar el correo al alumno: ' . $e->getMessage());
        }
        if (!$ok) {
            Database::ejecutar("UPDATE padron_avisos SET estado = 'borrador', enviado_en = NULL, mensaje = NULL, destinatario = NULL, copia = NULL, token_hash = NULL WHERE id = ?", [$id]);
            throw new InvalidArgumentException('El correo no se pudo enviar. El borrador sigue aquí: intenta de nuevo en unos minutos.');
        }
        Audit::record('padron::aviso_enviado', 'correcto', 'Aviso ' . $id . ' · cuenta ' . $uid);
    }

    // ------------------------------------------------------------------ acuse del alumno

    /**
     * El correo enviado, por el código de su enlace y solo para la cuenta a la que se dirigió. El número consecutivo solo sirve para los
     * que se enviaron antes de que hubiera código (migración 113).
     */
    public static function propio(string $ref): ?array
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $ref)) {
            $cual = "a.token_hash = '" . hash('sha256', $ref) . "'";
        } elseif (preg_match('/^\d{1,9}$/D', $ref)) {
            $cual = 'a.token_hash IS NULL AND a.id = ' . (int) $ref;
        } else {
            return null;
        }
        $f = self::filas("a.estado = 'enviado' AND " . $cual . ' AND a.usuario_id = ' . (int) Auth::id())[0] ?? null;
        if ($f) {
            $f['mensaje'] = (string) Cifrado::descifrar((string) $f['mensaje'], 'padron_avisos.mensaje#' . $f['usuario_id']);
        }
        return $f;
    }

    public static function acusar(int $id): void
    {
        Database::ejecutar("UPDATE padron_avisos SET acuse_en = NOW() WHERE id = ? AND usuario_id = ? AND estado = 'enviado' AND acuse_en IS NULL", [$id, Auth::id()]);
        \App\Core\FirmaAusencia::registrar('padron_acuse', $id, Auth::id());
        Audit::record('padron::aviso_acuse', 'correcto', 'Aviso ' . $id);
    }

    private static function cerrar(string $valor, string $campo, int $uid): string
    {
        return Cifrado::cifrar($valor, 'padron_avisos.' . $campo . '#' . $uid);
    }

    private static function leer(string $valor, string $campo, int $uid): array
    {
        return json_decode((string) Cifrado::descifrar($valor, 'padron_avisos.' . $campo . '#' . $uid), true) ?: [];
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Profesores;
use App\Modules\Titulacion\Services\SubdireccionFirma;
use InvalidArgumentException;

/**
 * WhatsApp opcional de alumnado y profesorado («Mi perfil»). Se pide SOLO para notificaciones académicas: no usarlo para otra cosa,
 * solo lo ve la Subdirección Académica (puedeVer) y no se incluye en directorios, búsquedas o exportaciones. Se guarda cifrado y la persona lo cambia o
 * lo borra cuando quiera. La plataforma todavía no envía mensajes por WhatsApp.
 */
final class Whatsapp
{
    /** Alumnado y profesorado, con su propia sesión (quien «entra como» otra persona no ve ni captura su número). */
    public static function aplica(): bool
    {
        $u = Auth::usuario();
        if (!$u || !empty($u['egresado_externo']) || isset($_SESSION['impersonador'])) {
            return false;
        }
        return Auth::tieneRol('alumno', 'profesor') || Profesores::deUsuario((int) $u['id']) !== null;
    }

    /** Solo la Subdirección Académica: quien ocupa la Subdirección y su asistente, con su propia sesión. La administración no. */
    public static function puedeVer(): bool
    {
        if (Auth::usuario() === null || isset($_SESSION['impersonador'])) {
            return false;
        }
        try {
            return SubdireccionFirma::esSubdirector() || SubdireccionFirma::esAsistente();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Registrados de cuentas activas, por nombre. Quien llama ya comprobó puedeVer(). @return array<int,array<string,string>> */
    public static function registrados(): array
    {
        $r = [];
        foreach (Database::todas("SELECT w.usuario_id, w.numero, w.acepta_en, u.nombre, u.email, u.rol FROM usuario_whatsapp w JOIN usuarios u ON u.id = w.usuario_id AND u.activo = 1 ORDER BY u.nombre") as $f) {
            $n = Cifrado::descifrar((string) $f['numero'], self::contexto((int) $f['usuario_id']));
            if ($n !== null && $n !== '') {
                $r[] = ['nombre' => (string) $f['nombre'], 'email' => (string) $f['email'], 'tipo' => $f['rol'] === 'alumno' ? 'Alumno' : 'Profesor', 'numero' => self::visible($n), 'acepta_en' => (string) $f['acepta_en']];
            }
        }
        return $r;
    }

    /** Número en formato internacional (+527221234567) o null. */
    public static function de(int $usuarioId): ?string
    {
        try {
            $v = Database::valor('SELECT numero FROM usuario_whatsapp WHERE usuario_id = ?', [$usuarioId]);
            return is_string($v) && $v !== '' ? Cifrado::descifrar($v, self::contexto($usuarioId)) : null;
        } catch (\Throwable $e) {
            error_log('WhatsApp del perfil: ' . $e->getMessage());   // p. ej. sin la migración 126
            return null;
        }
    }

    /** Guarda el número con su consentimiento y la fecha en que se dio; vacío borra los dos. @return bool true si quedó un número guardado */
    public static function guardar(int $usuarioId, string $texto, bool $acepta): bool
    {
        if (trim($texto) === '') {
            Database::ejecutar('DELETE FROM usuario_whatsapp WHERE usuario_id = ?', [$usuarioId]);
            Audit::record('perfil::whatsapp', 'correcto', 'Borrado');
            return false;
        }
        $numero = self::normalizar($texto);
        if (!$acepta) {
            throw new InvalidArgumentException('Para guardar tu número, marca que aceptas recibir notificaciones académicas por WhatsApp.');
        }
        $cifrado = Cifrado::cifrar($numero, self::contexto($usuarioId));
        Database::ejecutar('INSERT INTO usuario_whatsapp (usuario_id, numero, acepta_en) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE numero = VALUES(numero), acepta_en = VALUES(acepta_en)', [$usuarioId, $cifrado]);
        Audit::record('perfil::whatsapp', 'correcto', 'Guardado');   // el número nunca va a la auditoría
        return true;
    }

    /** 10 dígitos = México; de otro país, con «+» y su clave. @throws InvalidArgumentException */
    public static function normalizar(string $texto): string
    {
        $texto = trim($texto);
        $d = preg_replace('/\D/', '', $texto) ?? '';
        if (preg_match('/^[0-9+() .\-]{8,25}$/D', $texto)) {
            if (!str_starts_with($texto, '+') && strlen($d) === 10 && $d[0] !== '0') {
                return '+52' . $d;
            }
            // México: 52 + 10 dígitos, con o sin el «1» que antes llevaban los celulares.
            if (preg_match('/^521?([1-9]\d{9})$/D', $d, $m)) {
                return '+52' . $m[1];
            }
            if (str_starts_with($texto, '+') && !str_starts_with($d, '52') && preg_match('/^[1-9]\d{7,14}$/D', $d)) {
                return '+' . $d;
            }
        }
        throw new InvalidArgumentException('Escribe tu número de WhatsApp a 10 dígitos. Si es de otro país, empieza con + y la clave del país.');
    }

    /** Para el formulario: 10 dígitos si es de México; si no, con su clave. */
    public static function visible(?string $numero): string
    {
        return preg_replace('/^\+52(\d{10})$/D', '$1', (string) $numero) ?? '';
    }

    private static function contexto(int $usuarioId): string
    {
        return 'usuario_whatsapp.numero#' . $usuarioId;
    }
}

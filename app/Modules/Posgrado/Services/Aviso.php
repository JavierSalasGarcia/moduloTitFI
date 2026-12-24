<?php
declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Core\App;
use Throwable;

/**
 * Avisos al egresado: deja la notificación en su bandeja (módulo Notificaciones) y le manda un correo que lo alerta.
 * Un fallo de la bandeja o del correo nunca interrumpe la acción que lo origina.
 */
final class Aviso
{
    public static function enlace(string $ruta): string
    {
        // La URL pública manda: un script que corre fuera del front controller (instaladores, tareas) daría otra base con url().
        $publica = rtrim((string) App::config('app.url_publica', ''), '/');
        return $publica !== '' ? $publica . '/' . ltrim($ruta, '/') : url($ruta);
    }

    /** @param bool $correo false: solo la bandeja de notificaciones (p. ej. cada documento validado, para no saturar el correo) */
    public static function egresado(array $t, string $asunto, string $texto, bool $correo = true): void
    {
        $para = strtolower(trim((string) ($t['alumno_email'] ?? '')));
        if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $enlace = self::enlace('posgrado/tramite/' . (int) $t['id']);
        try {
            if (class_exists(\App\Modules\Notificaciones\Notificaciones::class)) {
                // tramite_id de notificaciones se refiere a Titulación: aquí va nulo y el enlace lleva al trámite.
                \App\Modules\Notificaciones\Notificaciones::crear($para, $asunto, $texto, $enlace, 'posgrado', null);
            }
        } catch (Throwable $e) {
            error_log('Posgrado: no se dejó la notificación: ' . $e->getMessage());
        }
        if (!$correo) {
            return;
        }
        try {
            self::correo($para, (string) ($t['alumno_nombre'] ?? ''), $asunto, $texto, $enlace);
        } catch (Throwable $e) {
            error_log('Posgrado: no se envió el correo: ' . $e->getMessage());
        }
    }

    /**
     * Aviso al director y al codirector de tesis (los correos que capturó el egresado): bandeja, si tienen cuenta con ese
     * correo, y correo con el enlace al expediente, que pueden abrir con su sesión.
     */
    public static function direccion(array $t, string $asunto, string $texto): void
    {
        $i = $t['datos']['interesado'] ?? [];
        $enlace = self::enlace('posgrado/tramite/' . (int) $t['id']);
        $vistos = [];
        foreach (['director', 'codirector'] as $rol) {
            $para = strtolower(trim((string) ($i[$rol . '_correo'] ?? '')));
            if (!filter_var($para, FILTER_VALIDATE_EMAIL) || isset($vistos[$para])) {
                continue;
            }
            $vistos[$para] = true;
            $nombre = \App\Core\Persona::conGrado((string) ($i[$rol . '_grado'] ?? ''), (string) ($i[$rol . '_nombre'] ?? ''));
            try {
                if (class_exists(\App\Modules\Notificaciones\Notificaciones::class)) {
                    \App\Modules\Notificaciones\Notificaciones::crear($para, $asunto, $texto, $enlace, 'posgrado', null);
                }
            } catch (Throwable $e) {
                error_log('Posgrado: no se dejó la notificación a la dirección de tesis: ' . $e->getMessage());
            }
            try {
                self::correo($para, $nombre, $asunto, $texto, $enlace, 'Ver el trámite', 'Ver el trámite');
            } catch (Throwable $e) {
                error_log('Posgrado: no se envió el correo a la dirección de tesis: ' . $e->getMessage());
            }
        }
    }

    /** Aviso en la bandeja y por correo a la Auxiliar de Estudios Avanzados, con el enlace al expediente. */
    public static function apoyo(array $t, string $asunto, string $texto): void
    {
        try {
            $enlace = self::enlace('posgrado/gestion/' . (int) $t['id']);
            foreach (\App\Modules\Titulacion\RevisionRepository::correosPersonal((array) App::config('posgrado.departamentos', []), (array) App::config('posgrado.gestores', [])) as $email => $nombre) {
                if (class_exists(\App\Modules\Notificaciones\Notificaciones::class)) {
                    \App\Modules\Notificaciones\Notificaciones::crear((string) $email, $asunto, $texto, $enlace, 'posgrado', null);
                }
                self::personal((string) $email, (string) $nombre, $asunto, $texto, $enlace);
            }
        } catch (Throwable $e) {
            error_log('Posgrado: no se avisó a la Auxiliar de Estudios Avanzados: ' . $e->getMessage());
        }
    }

    /** Aviso a quien firma por la Coordinación de Estudios Avanzados (correo configurado), con el enlace a «Posgrado: firmas». */
    public static function coordinacion(string $asunto, string $texto): void
    {
        $para = strtolower(trim(\App\Modules\Posgrado\Configuracion::valor('posgrado_coordinador_correo')));
        if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $enlace = self::enlace('posgrado/firmas');
        try {
            if (class_exists(\App\Modules\Notificaciones\Notificaciones::class)) {
                \App\Modules\Notificaciones\Notificaciones::crear($para, $asunto, $texto, $enlace, 'posgrado', null);
            }
            self::correo($para, \App\Modules\Posgrado\Configuracion::firmante(), $asunto, $texto, $enlace, 'Ir a firmar', 'Ir a firmar');
        } catch (Throwable $e) {
            error_log('Posgrado: no se avisó a la Coordinación: ' . $e->getMessage());
        }
    }

    /** Correo con el enlace personal de firma a un firmante (director o sinodal) que puede no tener cuenta. */
    public static function firmante(string $para, string $nombre, string $asunto, string $texto, string $enlace, string $boton): void
    {
        try {
            self::correo(strtolower(trim($para)), $nombre, $asunto, $texto, $enlace, $boton, 'Revisar y firmar');
        } catch (Throwable $e) {
            error_log('Posgrado: no se envió el enlace de firma: ' . $e->getMessage());
        }
    }

    /** Correo a la Auxiliar de Estudios Avanzados con el enlace al expediente (la notificación de la bandeja la deja quien llama). */
    public static function personal(string $para, string $nombre, string $asunto, string $texto, string $enlace): void
    {
        try {
            self::correo(strtolower(trim($para)), $nombre, $asunto, $texto, $enlace, 'Abrir el expediente', 'Abrir el expediente');
        } catch (Throwable $e) {
            error_log('Posgrado: no se envió el aviso al personal: ' . $e->getMessage());
        }
    }

    private static function correo(string $para, string $nombre, string $asunto, string $texto, string $enlace, string $boton = 'Ver mi trámite', string $etiquetaPlano = 'Ver mi trámite'): void
    {
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $saludo = $nombre !== '' ? 'Hola, ' . $nombre : 'Hola';
        $html = "<div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:8px'>"
            . "<h2 style='color:#2C5234;margin-top:0'>Evaluación de grado · Facultad de Ingeniería</h2>"
            . "<p style='color:#334155;font-size:14px'><strong>" . $esc($saludo) . '</strong>:</p>'
            . "<div style='color:#334155;font-size:14px;line-height:1.5'>" . nl2br($esc($texto)) . '</div>'
            . "<p style='margin:22px 0'><a href='" . $esc($enlace) . "' style='background:#2C5234;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:bold'>" . $esc($boton) . "</a></p>"
            . "<hr style='border:0;border-top:1px solid #e2e8f0;margin:20px 0'><p style='color:#94a3b8;font-size:11px;text-align:center'>Traza FI · Coordinación de Estudios Avanzados · UAEMéx</p></div>";
        $plano = "$saludo:\n\n$texto\n\n$etiquetaPlano: $enlace\n\nTraza FI · Facultad de Ingeniería UAEMéx";
        if (\App\Core\CorreoRetenido::retener('posgrado', $para, $asunto, $plano, $html)) {
            return;   // en vacaciones espera al regreso
        }
        if ((string) App::config('correo.api_token', '') !== '' && class_exists(\App\Modules\Reuniones\Services\HostingerMailer::class)) {
            (new \App\Modules\Reuniones\Services\HostingerMailer())->enviar($para, $asunto, $plano, $html);
        } elseif (App::config('app.debug')) {
            // Solo en pruebas: deja el mensaje en storage/logs para revisarlo.
            $dir = rtrim((string) App::config('archivos.storage'), '/\\') . '/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            @file_put_contents($dir . '/posgrado-correos.log', '=== ' . date('c') . " a $para ===\n$asunto\n$plano\n\n", FILE_APPEND);
        }
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Database;

/**
 * Videos tutoriales publicados (YouTube) que acompañan a los avisos de titulación: a cada quien le llega, junto con lo que
 * se le pide, el enlace del video que explica cómo hacerlo. Catálogo y criterio en docs/TUTORIALES_VIDEO.md.
 *
 * Las direcciones se capturan en Titulación → Configuración → Videos tutoriales (ajustes «tutorial_video_<clave>»);
 * mientras un video no tenga dirección, los avisos salen igual que siempre, sin enlace.
 */
final class VideosTutoriales
{
    /** Modalidades con trabajo escrito: sus tres hitos son protocolo, examen previo y examen definitivo. */
    private const HITO_ESCRITO = ['datos' => 1, 'protocolo' => 1, 'desarrollo' => 2, 'revision' => 2];
    /** Modalidades sin trabajo escrito: etapa → hito (las que no aparecen son del último hito). */
    private const HITO_SIN_ESCRITO = [
        'aprovechamiento' => ['datos' => 1, 'solicitud' => 1],
        'egel' => ['datos' => 1, 'solicitud' => 1, 'ceneval' => 2],
        'creditos' => ['datos' => 1, 'solicitud' => 1, 'estudios' => 2],
    ];
    private const ULTIMO_SIN_ESCRITO = ['aprovechamiento' => 2, 'egel' => 3, 'creditos' => 3];

    /** Títulos de los hitos del alumno, por modalidad. */
    private const HITOS_ALUMNO = [
        'escrito' => [1 => 'Tu protocolo: entrega y revisión', 2 => 'Trámite para tu examen previo', 3 => 'Trámite para tu examen definitivo'],
        'aprovechamiento' => [1 => 'Iniciar tu trámite y presentar tu solicitud', 2 => 'Documentación y toma de protesta'],
        'egel' => [1 => 'Iniciar y solicitar el EGEL', 2 => 'Registrar tu examen y tu resultado', 3 => 'Documentación y toma de protesta'],
        'creditos' => [1 => 'Iniciar y solicitar la opción', 2 => 'Acreditar tus estudios avanzados', 3 => 'Documentación y toma de protesta'],
    ];

    /** Videos de los demás actores: por hito y para todas las modalidades (reciben solicitudes mezcladas). */
    public const ACTORES = [
        'coordinador.1' => ['Coordinación de carrera', 'Hito 1 · Protocolos: turnar a revisores y dictaminar'],
        'coordinador.2' => ['Coordinación de carrera', 'Hito 2 · Examen previo: ratificar el sínodo'],
        'coordinador.3' => ['Coordinación de carrera', 'Hito 3 · Examen definitivo: ratificar el jurado'],
        'revisor.1' => ['Revisores de protocolo', 'Revisar un protocolo (doble ciego)'],
        'firmante.firmar' => ['Asesoría y firmantes', 'Firmar un documento de titulación desde tu correo'],
        'sinodal.oficio' => ['Sínodo y jurado', 'Tu oficio de sinodal: consultarlo y firmar de recibido'],
        'autoridad.firmas' => ['Jefatura y Subdirección', 'Firmar los oficios de titulación en «Por firmar»'],
        'personal.protocolos' => ['Personal de titulación', 'Protocolos recibidos y dictámenes que requieren al coordinador'],
        'personal.seguimiento' => ['Personal de titulación', 'Seguimiento y rezagos de los trámites'],
    ];

    /** Aviso (tipo de Correo::enviar) → video, cuando no va dirigido al propio pasante. */
    private const POR_TIPO = [
        'turno_comision' => 'coordinador.1', 'listo_dictamen' => 'coordinador.1', 'recordatorio_copia' => 'coordinador.1',
        'solicitud_jurado' => 'coordinador.?', 'recordatorio_jurado' => 'coordinador.?',
        'asignacion' => 'revisor.1', 'recordatorio' => 'revisor.1',
        'firma_externa' => 'firmante.firmar', 'recordatorio_firma' => 'firmante.firmar',
        'oficio_sinodal' => 'sinodal.oficio', 'recordatorio_sinodal' => 'sinodal.oficio',
        'oficio_aprobacion' => 'autoridad.firmas',
        'protocolo_recibido' => 'personal.protocolos', 'requiere_coord' => 'personal.protocolos',
        'abandono' => 'personal.seguimiento',
    ];

    /** Todos los videos publicables, en el orden en que se muestran: clave => [actor, título]. */
    public static function catalogo(): array
    {
        $lista = [];
        foreach (\App\Modules\Titulacion\Catalogo::modalidades() as $mod => $m) {
            if (($m['nivel'] ?? 'licenciatura') !== 'licenciatura') {
                continue;
            }
            foreach (self::HITOS_ALUMNO[self::grupo($mod)] as $n => $titulo) {
                $lista['alumno.' . $mod . '.' . $n] = ['Alumnos · ' . (string) ($m['nombre'] ?? $mod), 'Hito ' . $n . ' · ' . $titulo];
            }
        }
        return $lista + self::ACTORES;
    }

    /** Dirección del video, o null si aún no se publica. */
    public static function url(string $clave): ?string
    {
        $url = trim(\ajuste('tutorial_video_' . $clave, ''));
        return $url !== '' && self::valida($url) ? $url : null;
    }

    /** Solo enlaces de YouTube con https. */
    public static function valida(string $url): bool
    {
        return (bool) preg_match('~^https://(www\.|m\.)?(youtube\.com/(watch\?v=|shorts/|playlist\?list=)|youtu\.be/)[A-Za-z0-9_\-=&?.]+$~', $url);
    }

    public static function guardar(string $clave, string $url, string $descripcion): void
    {
        Database::ejecutar('INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
            ['tutorial_video_' . $clave, $url, mb_substr('Video tutorial (YouTube): ' . $descripcion, 0, 250)]);
    }

    /**
     * El video que explica lo que se le pide a quien recibe el aviso: al pasante, el del hito en que va su trámite; a los
     * demás, el de su papel (y, para la Coordinación, el del examen del que se trata).
     * @return array{titulo:string,url:string}|null
     */
    public static function paraAviso(string $tipo, string $para, ?int $tramiteId): ?array
    {
        try {
            $t = $tramiteId ? Database::una('SELECT t.modalidad, t.nivel, t.etapa_actual, u.email FROM tit_tramites t LEFT JOIN usuarios u ON u.id = t.alumno_id WHERE t.id = ?', [$tramiteId]) : null;
            if ($t && strcasecmp((string) $t['email'], $para) === 0) {
                $clave = ($t['nivel'] ?? 'licenciatura') === 'licenciatura' ? self::claveAlumno((string) $t['modalidad'], (string) $t['etapa_actual']) : null;
            } else {
                $clave = self::POR_TIPO[$tipo] ?? null;
                if ($clave === 'coordinador.?') {
                    $examen = $tramiteId ? (string) Database::valor("SELECT tipo FROM tit_asignaciones_jurado WHERE tramite_id = ? ORDER BY id DESC LIMIT 1", [$tramiteId]) : '';
                    $clave = $examen === 'definitivo' ? 'coordinador.3' : 'coordinador.2';
                }
            }
            if ($clave === null || ($url = self::url($clave)) === null) {
                return null;
            }
            return ['titulo' => self::catalogo()[$clave][1] ?? 'Video tutorial', 'url' => $url];
        } catch (\Throwable $e) {
            error_log('Titulación: no se eligió el video del aviso: ' . $e->getMessage());
            return null;
        }
    }

    public static function claveAlumno(string $modalidad, string $etapa): ?string
    {
        $grupo = self::grupo($modalidad);
        if ($grupo === 'escrito') {
            $n = self::HITO_ESCRITO[$etapa] ?? 3;
        } else {
            $n = self::HITO_SIN_ESCRITO[$grupo][$etapa] ?? self::ULTIMO_SIN_ESCRITO[$grupo];
        }
        return 'alumno.' . $modalidad . '.' . $n;
    }

    private static function grupo(string $modalidad): string
    {
        return isset(self::HITO_SIN_ESCRITO[$modalidad]) ? $modalidad : 'escrito';
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Modules\Posgrado\PosgradoRepository;
use RuntimeException;

/**
 * Recordatorios a quien no ha hecho su parte: el egresado, su director o codirector y la Auxiliar de Estudios Avanzados (la
 * Coordinación de Estudios Avanzados) ven quién falta y le mandan un recordatorio con un botón.
 *
 * - A un firmante por enlace (director o sinodal): se le reenvía su enlace personal (el anterior deja de servir).
 * - A la Coordinación: aviso de los documentos que esperan su firma.
 * - A la Auxiliar de Estudios Avanzados: aviso del paso que le toca.
 * - Al egresado (lo mandan su dirección de tesis o el personal): aviso del paso que le toca.
 *
 * Cada destinatario recibe a lo más un recordatorio cada HORAS horas por trámite; queda en la bitácora quién lo mandó.
 */
final class Recordatorios
{
    public const HORAS = 12;

    /**
     * A quién se le puede recordar ahora.
     * @param string $quien 'egresado' | 'direccion' | 'personal' (quien mira)
     * @return array<string,array{a:string,que:string,ultimo:?string,disponible:bool}> clave => destinatario
     */
    public static function pendientes(array $t, array $ev, string $quien): array
    {
        if ($t['estado'] !== 'abierto' || $ev['completo']) {
            return [];
        }
        $r = [];
        foreach ($ev['firmas'] as $doc => $info) {
            foreach ($info['firmas'] as $f) {
                if ($f['estado'] !== 'pendiente') {
                    continue;
                }
                if (in_array($f['rol'], Firmas::POR_ENLACE, true) && $f['enviada_en'] !== null && filter_var((string) $f['email'], FILTER_VALIDATE_EMAIL)) {
                    $r['f' . (int) $f['id']] = ['a' => $f['nombre'] . ' (' . mb_strtolower(Firmas::etiquetaRol($f)) . ')', 'que' => Firmas::nombreDocumento((string) $doc)];
                } elseif ($f['rol'] === 'coordinacion') {
                    $r['coordinacion']['a'] = 'Coordinación de Estudios Avanzados';
                    $r['coordinacion']['docs'][] = Firmas::nombreDocumento((string) $doc);
                }
            }
        }
        if (isset($r['coordinacion'])) {
            $r['coordinacion']['que'] = 'Firmar: ' . implode(', ', array_unique($r['coordinacion']['docs']));
            unset($r['coordinacion']['docs']);
        }
        $paso = $ev['paso'];
        if ($paso['turno'] === 'personal' && $quien !== 'personal') {
            $r['apoyo'] = ['a' => 'Auxiliar de Estudios Avanzados', 'que' => $paso['titulo']];
        }
        if ($paso['turno'] === 'tuyo' && $quien !== 'egresado') {
            $r['egresado'] = ['a' => trim((string) ($t['datos']['interesado']['nombre'] ?? $t['alumno_nombre'] ?? 'El egresado')) . ' (egresado)', 'que' => $paso['titulo']];
        }
        foreach ($r as $clave => $x) {
            $ultimo = self::ultimo((int) $t['id'], $clave);
            $r[$clave]['ultimo'] = $ultimo;
            $r[$clave]['disponible'] = $ultimo === null || strtotime($ultimo) <= time() - self::HORAS * 3600;
        }
        return $r;
    }

    private static function ultimo(int $tramiteId, string $clave): ?string
    {
        $v = Database::valor('SELECT MAX(creado_en) FROM pos_eventos WHERE tramite_id = ? AND tipo = ?', [$tramiteId, 'rec:' . $clave]);
        return $v !== null && $v !== '' ? (string) $v : null;
    }

    /**
     * Manda el recordatorio. @param string $remitente nombre de quien lo manda (va en el texto)
     * @return string texto para el aviso de pantalla
     */
    public static function enviar(array $t, array $ev, string $quien, string $clave, int $usuarioId, string $remitente): string
    {
        $pend = self::pendientes($t, $ev, $quien);
        $x = $pend[$clave] ?? null;
        if ($x === null) {
            throw new RuntimeException('Ese pendiente ya no está: actualiza la página.');
        }
        if (!$x['disponible']) {
            throw new RuntimeException('A ' . $x['a'] . ' ya se le recordó el ' . date('d/m/Y \a \l\a\s H:i', strtotime((string) $x['ultimo'])) . '. Puedes volver a recordarle ' . self::HORAS . ' horas después.');
        }
        $alumno = trim((string) ($t['datos']['interesado']['nombre'] ?? $t['alumno_nombre'] ?? ''));
        $folio = (string) $t['folio'];
        if (str_starts_with($clave, 'f')) {
            if (!Firmas::enviar((int) substr($clave, 1), true)) {
                throw new RuntimeException('No hay un correo válido para ' . $x['a'] . '.');
            }
        } elseif ($clave === 'coordinacion') {
            Aviso::coordinacion('Recordatorio de firma · ' . $folio, $remitente . ' le recuerda que en el trámite de grado ' . $folio . ' (' . $alumno . ') esperan su firma: ' . mb_substr($x['que'], 8) . '. Puede firmarlos en «Posgrado: firmas» o en «Firmas → Por firmar».');
            Aviso::apoyo($t, 'Recordatorio a la Coordinación · ' . $folio, $remitente . ' recordó a la Coordinación de Estudios Avanzados que en el trámite ' . $folio . ' esperan su firma: ' . mb_substr($x['que'], 8) . '.');
        } elseif ($clave === 'apoyo') {
            Aviso::apoyo($t, 'Recordatorio · ' . $folio, $remitente . ' te recuerda el trámite de grado ' . $folio . ' (' . $alumno . '): «' . $ev['paso']['titulo'] . '». ' . $ev['paso']['texto']);
        } elseif ($clave === 'egresado') {
            Aviso::egresado($t, 'Recordatorio: ' . $ev['paso']['titulo'], $remitente . ' te recuerda tu siguiente paso en tu trámite de grado ' . $folio . ': «' . $ev['paso']['titulo'] . '». ' . $ev['paso']['texto']);
        } else {
            throw new RuntimeException('Destinatario desconocido.');
        }
        PosgradoRepository::evento((int) $t['id'], $usuarioId, 'rec:' . $clave, 'Recordatorio a ' . $x['a'] . ' (' . $x['que'] . '), enviado por ' . $remitente . '.');
        Audit::record('posgrado::recordatorio', 'correcto', 'Trámite ' . (int) $t['id'] . ' · ' . $clave);
        return 'Enviamos el recordatorio a ' . $x['a'] . (str_starts_with($clave, 'f') ? ' con un enlace nuevo (el anterior ya no funciona).' : '.');
    }

    /** Fecha corta del último recordatorio, para mostrar junto al botón. */
    public static function hace(?string $ultimo): string
    {
        return $ultimo === null ? '' : 'Último recordatorio: ' . date('d/m/Y H:i', strtotime($ultimo));
    }
}

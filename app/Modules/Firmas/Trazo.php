<?php
declare(strict_types=1);

namespace App\Modules\Firmas;

use App\Core\Cifrado;
use App\Core\Database;
use App\Modules\Oficios\Services\FirmaAutografa;
use RuntimeException;

/**
 * Relevo celular → computadora del garabato para firmar documentos del módulo Firmas (misma mecánica que los oficios:
 * enlace de un solo uso de 10 minutos mostrado como QR, página sin sesión en el celular, trazo cifrado que solo ve quien lo pidió y
 * que se borra al usarse o al vencer).
 */
final class Trazo
{
    private const VIDA_ENLACE = 600;
    private const VIDA_TRAZO = 1800;

    /**
     * @param ?string $contexto null = solicitud del módulo Firmas; «titulacion» = firma de un trámite de titulación (tit_firmas_externas)
     * @return array{id:int,token:string}
     */
    public static function crear(int $solicitudId, int $usuarioId, ?string $contexto = null): array
    {
        Database::ejecutar('DELETE FROM firma_trazos WHERE vence_en < NOW()');
        Database::ejecutar('DELETE FROM firma_trazos WHERE solicitud_id = ? AND usuario_id = ? AND contexto <=> ?', [$solicitudId, $usuarioId, $contexto]);
        $token = bin2hex(random_bytes(24));
        $id = Database::ejecutar(
            'INSERT INTO firma_trazos (contexto, solicitud_id, usuario_id, token_hash, vence_en) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . self::VIDA_ENLACE . ' SECOND))',
            [$contexto, $solicitudId, $usuarioId, hash('sha256', $token)]
        );
        return ['id' => (int) $id, 'token' => $token];
    }

    public static function porToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        return Database::una(
            "SELECT t.id, t.solicitud_id, COALESCE(s.folio, tt.folio, pt.folio) AS folio FROM firma_trazos t
               LEFT JOIN firma_solicitudes s ON t.contexto IS NULL AND s.id = t.solicitud_id AND s.estado = 'en_ruta'
               LEFT JOIN tit_firmas_externas fe ON t.contexto = 'titulacion' AND fe.id = t.solicitud_id AND fe.estado = 'pendiente'
               LEFT JOIN tit_tramites tt ON tt.id = fe.tramite_id
               LEFT JOIN pos_firmas pf ON t.contexto = 'posgrado' AND pf.id = t.solicitud_id AND pf.estado = 'pendiente'
               LEFT JOIN pos_tramites pt ON pt.id = pf.tramite_id
              WHERE t.token_hash = ? AND t.trazo IS NULL AND t.vence_en > NOW() AND (s.id IS NOT NULL OR fe.id IS NOT NULL OR pf.id IS NOT NULL)",
            [hash('sha256', $token)]
        );
    }

    public static function recibir(string $token, string $dataUrl): void
    {
        $t = self::porToken($token);
        if (!$t) {
            throw new RuntimeException('El enlace ya se usó o venció. Pide uno nuevo en la computadora.');
        }
        $limpio = FirmaAutografa::limpiarTrazo(self::png($dataUrl));
        Database::ejecutar(
            'UPDATE firma_trazos SET trazo = ?, recibido_en = NOW(), vence_en = DATE_ADD(NOW(), INTERVAL ' . self::VIDA_TRAZO . ' SECOND) WHERE id = ? AND trazo IS NULL',
            [Cifrado::cifrar(base64_encode($limpio), 'firma_trazos.trazo'), (int) $t['id']]
        );
    }

    public static function ver(int $id, int $solicitudId, int $usuarioId, ?string $contexto = null): ?string
    {
        $v = Database::valor('SELECT trazo FROM firma_trazos WHERE id = ? AND solicitud_id = ? AND usuario_id = ? AND contexto <=> ? AND vence_en > NOW()', [$id, $solicitudId, $usuarioId, $contexto]);
        if ($v === false || $v === null || $v === '') {
            return null;
        }
        $png = base64_decode((string) Cifrado::descifrar((string) $v, 'firma_trazos.trazo'), true);
        return $png === false ? null : $png;
    }

    public static function borrar(int $id): void
    {
        Database::ejecutar('DELETE FROM firma_trazos WHERE id = ?', [$id]);
    }

    public static function png(string $dataUrl): string
    {
        $b64 = preg_replace('#^data:image/png;base64,#', '', trim($dataUrl)) ?? '';
        $bytes = strlen($b64) <= 2_000_000 ? base64_decode($b64, true) : false;
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('El trazo no es válido.');
        }
        return $bytes;
    }
}

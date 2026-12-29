<?php
declare(strict_types=1);

namespace App\Modules\Firmas;

use App\Core\AccessControl;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;

/**
 * Verificación pública de un PDF que ya salió de la plataforma: se sube el archivo, se calcula su huella SHA-256 (el archivo no se
 * guarda) y se compara con el registro de firmas (`firma_autografas`). También lee el código que el PDF lleva en sus metadatos para
 * distinguir «nunca salió de la plataforma» de «salió y fue modificado».
 */
final class VerificarPdfController extends Controller
{
    private const MAX = 25 * 1024 * 1024;

    public function formulario(): void
    {
        $this->vista('verificar_pdf', ['titulo' => 'Verificar un PDF firmado', 'r' => null], Auth::usuario() ? 'app' : 'publico');
    }

    public function verificar(): void
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (AccessControl::limited('verificar_pdf|' . $ip, 30, 600)) {
            http_response_code(429);
            exit('Demasiadas consultas. Intenta de nuevo en unos minutos.');
        }
        header('Cache-Control: no-store, private');
        $f = $_FILES['pdf'] ?? null;
        $r = ['estado' => 'error', 'mensaje' => 'Elige un archivo PDF.'];
        if ($f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file((string) $f['tmp_name'])) {
            if ((int) $f['size'] > self::MAX) {
                $r = ['estado' => 'error', 'mensaje' => 'El archivo es demasiado grande (máximo 25 MB).'];
            } else {
                $bytes = (string) file_get_contents((string) $f['tmp_name']);
                $r = str_starts_with($bytes, '%PDF') ? self::analizar($bytes) : ['estado' => 'error', 'mensaje' => 'El archivo no es un PDF.'];
            }
        }
        $this->vista('verificar_pdf', ['titulo' => 'Verificar un PDF firmado', 'r' => $r], Auth::usuario() ? 'app' : 'publico');
    }

    /** @return array<string,mixed> */
    private static function analizar(string $bytes): array
    {
        $sha = hash('sha256', $bytes);
        $fila = Database::una('SELECT * FROM firma_autografas WHERE sha256_despues = ? ORDER BY id DESC LIMIT 1', [$sha]);
        if ($fila) {
            // contexto «titulacion»: documento de un trámite de titulación (solicitud_id = firma de tit_firmas_externas).
            $ctx = $fila['contexto'] ?? null;
            $cadena = Database::todas('SELECT codigo, nombre_firmante, orden, creado_en, sha256_despues FROM firma_autografas WHERE documento_id = ? AND contexto <=> ? AND id <= ? ORDER BY id', [$fila['documento_id'], $ctx, $fila['id']]);
            $posteriores = (int) Database::valor('SELECT COUNT(*) FROM firma_autografas WHERE documento_id = ? AND contexto <=> ? AND id > ?', [$fila['documento_id'], $ctx, $fila['id']]);
            $folio = $ctx === 'asuntos' ? '' : (string) ($ctx === 'titulacion'
                ? Database::valor('SELECT t.folio FROM tit_firmas_externas f JOIN tit_tramites t ON t.id = f.tramite_id WHERE f.id = ?', [$fila['solicitud_id']])
                : ($ctx === 'posgrado'
                    ? Database::valor('SELECT t.folio FROM pos_firmas f JOIN pos_tramites t ON t.id = f.tramite_id WHERE f.id = ?', [$fila['solicitud_id']])
                    : Database::valor('SELECT folio FROM firma_solicitudes WHERE id = ?', [$fila['solicitud_id']])));
            return ['estado' => 'integro', 'sha' => $sha, 'cadena' => $cadena, 'posteriores' => $posteriores, 'folio' => $folio];
        }
        // No coincide con ninguna versión registrada: ¿decía haber salido de la plataforma?
        $codigo = null;
        if (preg_match('/\/TrazaFI_Codigo\s*\(([A-Z0-9]{16})\)/', $bytes, $m) || preg_match('/TrazaFI_Codigo\s*\(?([A-Z0-9]{16})/', $bytes, $m)) {
            $codigo = $m[1];
        }
        if ($codigo !== null) {
            $reg = Database::una('SELECT nombre_firmante, creado_en FROM firma_autografas WHERE codigo = ?', [$codigo]);
            if ($reg) {
                return ['estado' => 'modificado', 'sha' => $sha, 'codigo' => $codigo, 'firmante' => $reg['nombre_firmante'], 'fecha' => $reg['creado_en']];
            }
        }
        return ['estado' => 'desconocido', 'sha' => $sha];
    }
}

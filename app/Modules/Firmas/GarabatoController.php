<?php
declare(strict_types=1);

namespace App\Modules\Firmas;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\GarabatoGuardado;

/** Garabato guardado de quien firma muchos documentos. Responde JSON para el lienzo (oficios-trazo.js). */
final class GarabatoController extends Controller
{
    private function json(int $codigo, array $datos): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($datos, JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** A quien no puede guardar su garabato se le responde como si la dirección no existiera. */
    private function exigir(): int
    {
        if (!GarabatoGuardado::permitido()) {
            $this->json(404, ['ok' => false]);
        }
        return (int) Auth::id();
    }

    public function ver(): void
    {
        $id = $this->exigir();
        $this->json(200, ['ok' => true, 'png' => GarabatoGuardado::obtener($id), 'csrf' => Auth::csrfToken()]);
    }

    public function guardar(): void
    {
        $id = $this->exigir();
        try {
            GarabatoGuardado::guardar($id, (string) ($_POST['png'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            $this->json(422, ['ok' => false, 'error' => $e->getMessage()]);
        }
        Audit::record('firmas::garabato', 'correcto', 'Garabato guardado');
        $this->json(200, ['ok' => true]);
    }

    public function quitar(): void
    {
        $id = $this->exigir();
        GarabatoGuardado::quitar($id);
        Audit::record('firmas::garabato', 'correcto', 'Garabato guardado eliminado');
        $this->json(200, ['ok' => true]);
    }
}

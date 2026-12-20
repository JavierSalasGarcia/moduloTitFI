<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\Auth;
use App\Core\Controller;

/** Herramientas para todas las cuentas. Trabajan en el navegador: lo que se captura no se envía ni se guarda (docs/HERRAMIENTAS.md). */
final class HerramientasController extends Controller
{
    public function index(): void
    {
        // La cuenta de egresado no usa páginas de sección.
        redirigir(empty(Auth::usuario()['egresado_externo']) ? 'seccion/herramientas' : 'herramientas/qr');
    }

    public function qr(): void
    {
        $u = Auth::usuario() ?? [];
        $this->vista('qr', ['titulo' => 'Generador de QR', 'misDatos' => [
            'nombre' => (string) ($u['nombre'] ?? ''),
            'correo' => (string) ($u['email'] ?? ''),
            'org' => 'Facultad de Ingeniería, UAEMéx',
        ]]);
    }
}

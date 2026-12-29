<?php
declare(strict_types=1);

namespace App\Modules\Registros;

use App\Core\Controller;
use App\Core\View;
use App\Modules\Registros\Services\Registros;
use App\Modules\Padron\PadronController;

/** Registros de alumnos y profesores por intervalo de fechas (docs/REGISTROS.md). Solo muestra totales, nunca nombres. */
final class RegistrosController extends Controller
{
    /** La administración y el Subdirector Académico, sin suplantación. */
    public static function puedeVer(): bool
    {
        return PadronController::puedeValidar();
    }

    private function autorizar(): void
    {
        if (!self::puedeVer()) {
            http_response_code(403);
            View::render('errores/403', ['titulo' => 'Página no encontrada']);
            exit;
        }
    }

    public function index(): void
    {
        $this->autorizar();
        $hoy = new \DateTimeImmutable('today');
        $hasta = Registros::fecha((string) ($_GET['hasta'] ?? '')) ?? $hoy;
        $desde = Registros::fecha((string) ($_GET['desde'] ?? '')) ?? $hasta->modify('-29 days');
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        if ($desde < $hasta->modify('-3 years')) {
            $desde = $hasta->modify('-3 years');
        }
        $agrupar = in_array($_GET['agrupar'] ?? '', ['dia', 'semana', 'mes'], true) ? (string) $_GET['agrupar'] : Registros::agrupacion($desde, $hasta);
        if ($agrupar === 'dia' && $desde->diff($hasta)->days > 120) {
            $agrupar = 'semana';
        }
        header('Cache-Control: no-store, private');
        $this->vista('index', [
            'titulo' => 'Registros por fechas',
            'desde' => $desde, 'hasta' => $hasta, 'agrupar' => $agrupar, 'hoy' => $hoy,
            'resumen' => Registros::resumen($desde, $hasta),
            'serie' => Registros::serie($desde, $hasta, $agrupar),
        ]);
    }
}

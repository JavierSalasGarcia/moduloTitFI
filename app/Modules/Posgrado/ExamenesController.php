<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\Auth;

/** «Periodo y modalidad de exámenes» de Obtención de grado: la misma página que en Titulación, con los trámites de posgrado. */
final class ExamenesController extends \App\Modules\Titulacion\ExamenesController
{
    protected const NIVEL = 'posgrado';
    protected const RUTA = 'posgrado/configuracion/examenes';

    protected function privado(): void
    {
        parent::privado();
        if (!PosgradoAccess::publicado()) {
            $this->noEncontrado();
        }
    }

    protected function anotar(int $tramiteId, string $texto): void
    {
        PosgradoRepository::evento($tramiteId, Auth::id(), 'configuracion', $texto);
    }

    protected function avisar(int $tramiteId, string $asunto, string $texto): void
    {
        $t = PosgradoRepository::obtener($tramiteId);
        if ($t) {
            Services\Aviso::egresado($t, $asunto, $texto);
        }
    }
}

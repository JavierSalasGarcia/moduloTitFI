<?php
declare(strict_types=1);

namespace App\Modules\Grupos;

use App\Core\Controller;
use App\Core\View;

/** Lo común de los controladores del módulo: página no encontrada, JSON y avisos de error. */
abstract class Base extends Controller
{
    protected function noEncontrado(): never
    {
        http_response_code(404);
        View::render('errores/403', ['titulo' => 'Página no encontrada']);
        exit;
    }

    protected function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Ejecuta la acción; si los datos no son válidos avisa y regresa a $regreso. */
    protected function intentar(callable $accion, string $regreso): mixed
    {
        try {
            return $accion();
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            if (!$e instanceof \InvalidArgumentException) {
                error_log('Grupos: ' . $e->getMessage());
            }
            flash('error', $e->getMessage());
            redirigir($regreso);
        }
    }
}

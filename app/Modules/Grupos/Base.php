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

    /**
     * Ubicación de una página de «Mis grupos» para el menú y las migas: Inicio / Mis clases / Mis grupos / asignatura / paso / página.
     * $padres son los niveles entre la asignatura y la página, como [ruta, texto]; con $raiz la página es la de la asignatura.
     */
    protected function enGrupo(array $g, array $datos, array $padres = [], bool $raiz = false): array
    {
        $miga = [['ruta' => 'herramientas/asistencias', 'texto' => 'Mis grupos']];
        if (!$raiz) {
            $miga[] = ['ruta' => 'herramientas/asistencias/' . (int) $g['id'], 'texto' => (string) $g['materia']];
        }
        foreach ($padres as [$ruta, $texto]) {
            $miga[] = ['ruta' => $ruta, 'texto' => $texto];
        }
        return $datos + ['rutaMenu' => 'herramientas/asistencias', 'migaPadre' => $miga];
    }

    /** Páginas de «Mis grupos» que no son de un grupo: agregar grupo y disponibilidad. */
    protected function enMisGrupos(array $datos): array
    {
        return $datos + ['rutaMenu' => 'herramientas/asistencias', 'migaPadre' => [['ruta' => 'herramientas/asistencias', 'texto' => 'Mis grupos']]];
    }

    /** Lo mismo para las páginas de «Mis asistencias». */
    protected function enMisAsistencias(array $datos): array
    {
        return $datos + ['rutaMenu' => 'herramientas/mis-asistencias', 'migaPadre' => [['ruta' => 'herramientas/mis-asistencias', 'texto' => 'Mis asistencias']]];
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

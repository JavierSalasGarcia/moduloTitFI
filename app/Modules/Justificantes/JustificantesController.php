<?php
declare(strict_types=1);

namespace App\Modules\Justificantes;

use App\Core\{App, Audit, Auth, Controller, Database};

/** Justificantes: la emisión pasó a «Emitir oficio» (docs/OFICIOS.md). Solo queda la descarga de los PDF generados con la pantalla anterior. */
final class JustificantesController extends Controller
{
    private function soloAutorizados(): array
    {
        $firmantes = Justificantes::firmantes();
        if (!$firmantes) {
            Audit::record('justificantes_acceso', 'denegado');
            http_response_code(403);
            \App\Core\View::render('errores/403', ['titulo' => 'Acceso restringido']);
            exit;
        }
        return $firmantes;
    }

    private function raiz(): string
    {
        return rtrim((string) App::config('archivos')['storage'], '/\\');
    }

    /** Los justificantes ya no tienen pantallas propias: se emiten con «Emitir oficio» (plantilla «Justificante de faltas de alumnos»). */
    public function index(): void
    {
        redirigir('oficios/subdireccion/nuevo?plantilla=justificante');
    }

    public function nuevo(): void
    {
        redirigir('oficios/subdireccion/nuevo?plantilla=justificante');
    }

    public function archivo(string $id): void
    {
        $firmantes = $this->soloAutorizados();
        $o = Database::una('SELECT * FROM jus_oficios WHERE id = ?', [(int) $id]);
        if (!$o || (!Auth::tieneRol('admin') && !isset($firmantes[$o['firmante']]))) {
            Audit::record('justificantes_acceso', 'denegado');
            http_response_code(404);
            exit('Oficio no disponible.');
        }
        $base = realpath($this->raiz());
        $ruta = $base ? realpath($base . '/' . $o['archivo']) : false;
        if (!$ruta || !is_file($ruta) || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR)) {
            http_response_code(404);
            exit('Archivo no encontrado.');
        }
        Audit::record('justificantes_descargar', 'correcto', 'Oficio #' . $o['id']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="justificacion-faltas-' . (int) $o['id'] . '.pdf"');
        header('Content-Length: ' . filesize($ruta));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        readfile($ruta);
        exit;
    }
}
